<?php
declare(strict_types=1);

const DATA_FILE = __DIR__ . "/../data/events.json";
const DB_INIT_ADVISORY_LOCK = 9331092026;
const DB_SEED_META_KEY = "seed_v1_done";

/** True when explicitly running with APP_ENV=production (set in Dockerfile.vercel / Vercel). */
function isProductionEnv(): bool
{
    $env = getenv("APP_ENV");
    return $env !== false && strtolower(trim($env)) === "production";
}

/** Return the configured Neon/PostgreSQL URL (pooled preferred), or null in local JSON mode. */
function databaseUrl(): ?string
{
    foreach (["DATABASE_URL_POOLED", "DATABASE_URL"] as $key) {
        $val = getenv($key);
        if ($val !== false && trim($val) !== "") {
            return trim($val);
        }
    }
    return null;
}

/** True when PostgreSQL storage is configured. */
function isDatabaseMode(): bool
{
    return databaseUrl() !== null;
}

/**
 * Parse a PostgreSQL URI (postgresql:// or postgres://) into a PDO DSN and credentials.
 * Never includes the input URL or credentials in thrown exception messages.
 *
 * @return array{dsn: string, user: string, pass: string}
 */
function parsePostgresDsn(string $url): array
{
    $parts = parse_url($url);
    if (!is_array($parts)) {
        throw new InvalidArgumentException("Invalid PostgreSQL connection URL.");
    }

    $scheme = strtolower((string) ($parts["scheme"] ?? ""));
    if ($scheme !== "postgres" && $scheme !== "postgresql") {
        throw new InvalidArgumentException("Invalid PostgreSQL URL scheme.");
    }

    $host = (string) ($parts["host"] ?? "");
    $dbName = ltrim((string) ($parts["path"] ?? ""), "/");
    if ($host === "" || $dbName === "" || str_contains($host, ";") || str_contains($dbName, ";")) {
        throw new InvalidArgumentException("PostgreSQL URL is missing a valid host or database name.");
    }

    $port = isset($parts["port"]) ? (int) $parts["port"] : 5432;
    if ($port < 1 || $port > 65535) {
        throw new InvalidArgumentException("PostgreSQL URL contains an invalid port.");
    }

    $query = [];
    if (!empty($parts["query"])) {
        parse_str((string) $parts["query"], $query);
    }

    $allowedSsl = ["disable", "allow", "prefer", "require", "verify-ca", "verify-full"];
    $sslMode = isset($query["sslmode"]) ? strtolower((string) $query["sslmode"]) : "require";
    if (!in_array($sslMode, $allowedSsl, true)) {
        $sslMode = "require";
    }

    $dsn = sprintf("pgsql:host=%s;port=%d;dbname=%s;sslmode=%s", $host, $port, $dbName, $sslMode);
    $user = isset($parts["user"]) ? rawurldecode((string) $parts["user"]) : "";
    $pass = isset($parts["pass"]) ? rawurldecode((string) $parts["pass"]) : "";

    return ["dsn" => $dsn, "user" => $user, "pass" => $pass];
}

/** Log only step, exception class, and SQLSTATE code so credentials/DSNs never reach logs. */
function logDbError(string $context, Throwable $e): void
{
    $code = $e instanceof PDOException ? (string) $e->getCode() : "n/a";
    error_log(sprintf("[storage] %s (%s, code=%s)", $context, get_class($e), $code));
}

/** Read seed/local events from data/events.json. Returns [] when missing, empty, or damaged. */
function loadJsonEvents(): array
{
    if (!is_file(DATA_FILE)) {
        return [];
    }
    $json = file_get_contents(DATA_FILE);
    if ($json === false || trim($json) === "") {
        return [];
    }
    try {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return [];
    }
    return is_array($data) ? $data : [];
}

/** Write all events to data/events.json. LOCK_EX prevents concurrent local writes from colliding. */
function saveJsonEvents(array $events): bool
{
    $json = json_encode(array_values($events), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    return file_put_contents(DATA_FILE, $json . "\n", LOCK_EX) !== false;
}

/** Normalize a database row into the exact associative array shape used across Lab 9. */
function normalizeEventRow(array $row): array
{
    return [
        "id" => (int) $row["id"],
        "title" => (string) $row["title"],
        "category" => (string) $row["category"],
        "date" => (string) $row["date"],
        "place" => (string) $row["place"],
        "seats" => (int) $row["seats"],
        "email" => (string) $row["email"],
        "description" => (string) ($row["description"] ?? ""),
        "poster" => $row["poster"] === null || $row["poster"] === "" ? null : (string) $row["poster"],
    ];
}

/**
 * Create schema and seed the 6 original events once, safely guarded by a transaction
 * and pg_advisory_xact_lock so concurrent cold starts cannot double-seed.
 */
function ensureDatabaseInitialized(PDO $pdo): void
{
    $step = "begin";
    $pdo->beginTransaction();
    try {
        $step = "advisory_lock";
        $lockStmt = $pdo->query("SELECT pg_advisory_xact_lock(" . DB_INIT_ADVISORY_LOCK . ")");
        if ($lockStmt !== false) {
            $lockStmt->closeCursor();
        }

        $step = "create_app_meta";
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS app_meta (
                key VARCHAR(64) PRIMARY KEY,
                value TEXT NOT NULL,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )"
        );

        $step = "create_events";
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS events (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                title VARCHAR(80) NOT NULL,
                category VARCHAR(32) NOT NULL,
                date DATE NOT NULL,
                place VARCHAR(60) NOT NULL,
                seats INTEGER NOT NULL CHECK (seats BETWEEN 1 AND 500),
                email VARCHAR(255) NOT NULL,
                description VARCHAR(300) NOT NULL DEFAULT '',
                poster TEXT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )"
        );

        $step = "select_app_meta";
        $metaStmt = $pdo->prepare("SELECT value FROM app_meta WHERE key = :key");
        $metaStmt->execute([":key" => DB_SEED_META_KEY]);
        $alreadySeeded = $metaStmt->fetchColumn();
        $metaStmt->closeCursor();

        if ($alreadySeeded === false) {
            $step = "count_events";
            $countStmt = $pdo->query("SELECT COUNT(*) FROM events");
            $count = (int) $countStmt->fetchColumn();
            $countStmt->closeCursor();

            if ($count === 0) {
                $step = "seed_insert";
                $seeds = loadJsonEvents();
                $insert = $pdo->prepare(
                    "INSERT INTO events (id, title, category, date, place, seats, email, description, poster)
                     VALUES (:id, :title, :category, :date, :place, :seats, :email, :description, :poster)
                     ON CONFLICT (id) DO NOTHING"
                );
                foreach ($seeds as $ev) {
                    $insert->execute([
                        ":id" => (int) $ev["id"],
                        ":title" => (string) $ev["title"],
                        ":category" => (string) $ev["category"],
                        ":date" => (string) $ev["date"],
                        ":place" => (string) $ev["place"],
                        ":seats" => (int) $ev["seats"],
                        ":email" => (string) $ev["email"],
                        ":description" => (string) ($ev["description"] ?? ""),
                        ":poster" => $ev["poster"] ?? null,
                    ]);
                }
            }

            // Advance identity sequence past the highest existing ID so the next insert gets id 7+
            $step = "setval";
            $seqStmt = $pdo->query(
                "SELECT setval(
                    pg_get_serial_sequence('events', 'id'),
                    COALESCE((SELECT MAX(id) FROM events), 1),
                    (SELECT COUNT(*) > 0 FROM events)
                )"
            );
            if ($seqStmt !== false) {
                $seqStmt->closeCursor();
            }

            $step = "mark_seeded";
            $mark = $pdo->prepare(
                "INSERT INTO app_meta (key, value) VALUES (:key, 'true')
                 ON CONFLICT (key) DO NOTHING"
            );
            $mark->execute([":key" => DB_SEED_META_KEY]);
        }

        $step = "commit";
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msg = "";
        if ($e instanceof PDOException && isset($e->errorInfo[2])) {
            // Strip any URI/host/credentials defensively; log only short diagnostic SQL text.
            $raw = (string) $e->errorInfo[2];
            $msg = " detail=" . substr(preg_replace('/postgres(ql)?:\/\/\S+/i', '[redacted]', $raw) ?? "", 0, 180);
        }
        logDbError("database initialization failed at step={$step}{$msg}", $e);
        throw new RuntimeException("Database initialization failed.");
    }
}

/** Lazy per-request PDO connection for Neon PostgreSQL. */
function getDb(): PDO
{
    static $pdo = null;
    static $initialized = false;

    if ($pdo === null) {
        $url = databaseUrl();
        if ($url === null) {
            throw new RuntimeException("DATABASE_URL is not configured.");
        }
        $cfg = parsePostgresDsn($url);
        try {
            $pdo = new PDO($cfg["dsn"], $cfg["user"], $cfg["pass"], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Emulated prepares avoid server-side statement clashes on PgBouncer transaction pooling.
                PDO::ATTR_EMULATE_PREPARES => true,
                PDO::ATTR_TIMEOUT => 10,
            ]);
        } catch (Throwable $e) {
            logDbError("database connection failed", $e);
            throw new RuntimeException("Database connection failed.");
        }
    }

    if (!$initialized) {
        ensureDatabaseInitialized($pdo);
        $initialized = true;
    }

    return $pdo;
}

/** Guard against silently falling back to ephemeral local JSON when APP_ENV=production. */
function missingProductionDatabase(): bool
{
    if (isProductionEnv() && !isDatabaseMode()) {
        error_log("[storage] DATABASE_URL is required when APP_ENV=production.");
        return true;
    }
    return false;
}

/** Read all events. Uses PostgreSQL when DATABASE_URL is set, otherwise data/events.json. */
function loadEvents(): array
{
    if (isDatabaseMode()) {
        try {
            $stmt = getDb()->query(
                "SELECT id, title, category, date, place, seats, email, description, poster
                 FROM events ORDER BY id ASC"
            );
            return array_map("normalizeEventRow", $stmt->fetchAll());
        } catch (Throwable $e) {
            logDbError("loadEvents failed", $e);
            return [];
        }
    }

    if (missingProductionDatabase()) {
        return [];
    }

    return loadJsonEvents();
}

/**
 * Bulk-write all events (local JSON mode only).
 * In PostgreSQL mode use createEvent() and deleteEventById() so concurrent writes are atomic.
 */
function saveEvents(array $events): bool
{
    if (isDatabaseMode()) {
        error_log("[storage] saveEvents() is disabled in PostgreSQL mode; use createEvent()/deleteEventById().");
        return false;
    }

    if (missingProductionDatabase()) {
        return false;
    }

    return saveJsonEvents($events);
}

/** The next free id: one more than the largest id in use. */
function nextId(array $events): int
{
    return $events === [] ? 1 : max(array_column($events, "id")) + 1;
}

/** Find one event by id in an already-loaded array, or null. */
function findEvent(array $events, int $id): ?array
{
    foreach ($events as $event) {
        if ((int) $event["id"] === $id) {
            return $event;
        }
    }
    return null;
}

/** Find a single event by id directly from the active storage backend, or null. */
function findEventById(int $id): ?array
{
    if (isDatabaseMode()) {
        try {
            $stmt = getDb()->prepare(
                "SELECT id, title, category, date, place, seats, email, description, poster
                 FROM events WHERE id = :id"
            );
            $stmt->execute([":id" => $id]);
            $row = $stmt->fetch();
            return $row === false ? null : normalizeEventRow($row);
        } catch (Throwable $e) {
            logDbError("findEventById failed", $e);
            return null;
        }
    }

    if (missingProductionDatabase()) {
        return null;
    }

    return findEvent(loadJsonEvents(), $id);
}

/** Atomically create one event and return its new id, or null on failure. */
function createEvent(array $record): ?int
{
    if (isDatabaseMode()) {
        try {
            $stmt = getDb()->prepare(
                "INSERT INTO events (title, category, date, place, seats, email, description, poster)
                 VALUES (:title, :category, :date, :place, :seats, :email, :description, :poster)
                 RETURNING id"
            );
            $stmt->execute([
                ":title" => (string) $record["title"],
                ":category" => (string) $record["category"],
                ":date" => (string) $record["date"],
                ":place" => (string) $record["place"],
                ":seats" => (int) $record["seats"],
                ":email" => (string) $record["email"],
                ":description" => (string) ($record["description"] ?? ""),
                ":poster" => $record["poster"] ?? null,
            ]);
            $id = $stmt->fetchColumn();
            return $id === false ? null : (int) $id;
        } catch (Throwable $e) {
            logDbError("createEvent failed", $e);
            return null;
        }
    }

    if (missingProductionDatabase()) {
        return null;
    }

    $events = loadJsonEvents();
    $id = nextId($events);
    $events[] = [
        "id" => $id,
        "title" => (string) $record["title"],
        "category" => (string) $record["category"],
        "date" => (string) $record["date"],
        "place" => (string) $record["place"],
        "seats" => (int) $record["seats"],
        "email" => (string) $record["email"],
        "description" => (string) ($record["description"] ?? ""),
        "poster" => $record["poster"] ?? null,
    ];

    return saveJsonEvents($events) ? $id : null;
}

/** Atomically delete one event by id. Returns true only when a record was deleted. */
function deleteEventById(int $id): bool
{
    if (isDatabaseMode()) {
        try {
            $stmt = getDb()->prepare("DELETE FROM events WHERE id = :id");
            $stmt->execute([":id" => $id]);
            return $stmt->rowCount() > 0;
        } catch (Throwable $e) {
            logDbError("deleteEventById failed", $e);
            return false;
        }
    }

    if (missingProductionDatabase()) {
        return false;
    }

    $events = loadJsonEvents();
    if (findEvent($events, $id) === null) {
        return false;
    }

    $remaining = array_filter($events, fn (array $ev) => (int) $ev["id"] !== $id);
    return saveJsonEvents($remaining);
}
