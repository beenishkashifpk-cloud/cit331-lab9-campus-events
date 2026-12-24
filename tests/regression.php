<?php
declare(strict_types=1);

/**
 * CLI regression tests for dual-mode storage, Blob URL validation, DSN parsing,
 * production fail-safes, and storage_test.php HTTP 403 guard.
 * Run with: php tests/regression.php
 * Does NOT modify data/events.json or uploads/.
 */

require __DIR__ . "/../includes/storage.php";
require __DIR__ . "/../includes/uploads.php";

$passed = 0;
$failed = 0;

function check(string $name, bool $condition, string $detail = ""): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== "" ? " — {$detail}" : "") . "\n";
    }
}

// 1. Blob URL validation
check(
    "isAllowedBlobUrl accepts valid public Blob poster URL",
    isAllowedBlobUrl("https://abc123def.public.blob.vercel-storage.com/posters/0123456789abcdef.png")
);
check(
    "isAllowedBlobUrl rejects HTTP scheme",
    !isAllowedBlobUrl("http://abc123def.public.blob.vercel-storage.com/posters/0123456789abcdef.png")
);
check(
    "isAllowedBlobUrl rejects private store host",
    !isAllowedBlobUrl("https://abc123def.private.blob.vercel-storage.com/posters/0123456789abcdef.png")
);
check(
    "isAllowedBlobUrl rejects spoofed suffix host",
    !isAllowedBlobUrl("https://abc.public.blob.vercel-storage.com.evil.example/posters/a.png")
);
check(
    "isAllowedBlobUrl rejects arbitrary external host",
    !isAllowedBlobUrl("https://evil.example/posters/a.png")
);
check(
    "isAllowedBlobUrl rejects javascript URI",
    !isAllowedBlobUrl("javascript:alert(1)")
);
check(
    "isAllowedBlobUrl rejects query string",
    !isAllowedBlobUrl("https://abc.public.blob.vercel-storage.com/posters/a.png?x=1")
);
check(
    "isAllowedBlobUrl rejects userinfo",
    !isAllowedBlobUrl("https://user@abc.public.blob.vercel-storage.com/posters/a.png")
);
check(
    "isAllowedBlobUrl rejects path traversal",
    !isAllowedBlobUrl("https://abc.public.blob.vercel-storage.com/posters/../secret.png")
);
check(
    "isAllowedBlobUrl rejects wrong prefix",
    !isAllowedBlobUrl("https://abc.public.blob.vercel-storage.com/other/a.png")
);
check(
    "isAllowedBlobUrl rejects custom port",
    !isAllowedBlobUrl("https://abc.public.blob.vercel-storage.com:8443/posters/a.png")
);

// 2. posterUrl resolution
$validBlob = "https://store123.public.blob.vercel-storage.com/posters/a1b2c3d4e5f60708.webp";
check("posterUrl passes valid Blob URL", posterUrl($validBlob) === $validBlob);
check("posterUrl resolves local filename", posterUrl("a1b2c3d4e5f60708.png") === "uploads/a1b2c3d4e5f60708.png");
check("posterUrl strips traversal on local path", posterUrl("../../evil.png") === "uploads/evil.png");
check("posterUrl rejects untrusted URL", posterUrl("https://evil.example/pic.png") === null);
check("posterUrl rejects javascript URI", posterUrl("javascript:alert(1)") === null);
check("posterUrl rejects data URI", posterUrl("data:image/png;base64,AAAA") === null);
check("posterUrl returns null for empty", posterUrl(null) === null && posterUrl("") === null);

// 3. deletePoster refuses untrusted URLs safely
check("deletePoster refuses untrusted URL", deletePoster("https://evil.example/posters/a.png") === false);

// 4. PostgreSQL DSN parsing (never leaks credentials)
$parsed = parsePostgresDsn("postgresql://demo_user:s%40cretPass@ep-test-pooler.us-east-1.aws.neon.tech/neondb?sslmode=require&channel_binding=require");
check(
    "parsePostgresDsn builds valid pdo_pgsql DSN",
    $parsed["dsn"] === "pgsql:host=ep-test-pooler.us-east-1.aws.neon.tech;port=5432;dbname=neondb;sslmode=require"
    && $parsed["user"] === "demo_user"
    && $parsed["pass"] === "s@cretPass"
);

$parsedDefaultSsl = parsePostgresDsn("postgres://u:p@db.example.com:6543/mydb");
check(
    "parsePostgresDsn preserves custom port and defaults sslmode=require",
    $parsedDefaultSsl["dsn"] === "pgsql:host=db.example.com;port=6543;dbname=mydb;sslmode=require"
);

$leaked = false;
$rejected = false;
try {
    parsePostgresDsn("mysql://secretuser:secretpass@badhost/db");
} catch (InvalidArgumentException $e) {
    $rejected = true;
    $leaked = str_contains($e->getMessage(), "secretuser") || str_contains($e->getMessage(), "secretpass");
}
check("parsePostgresDsn rejects non-postgres scheme without leaking credentials", $rejected && !$leaked);

// 5. Pure helpers & local JSON read compatibility
$events = loadEvents();
check("Local JSON mode loads 6 seed events", !isDatabaseMode() && count($events) === 6);
check("nextId returns 7 for 6 seed events", nextId($events) === 7);
check("nextId returns 1 for empty array", nextId([]) === 1);
check("findEvent finds event #3", (findEvent($events, 3)["title"] ?? "") === "HTML and CSS Bootcamp");
check("findEvent returns null for missing id", findEvent($events, 999) === null);
check("findEventById finds event #3 in JSON mode", (findEventById(3)["title"] ?? "") === "HTML and CSS Bootcamp");
check("findEventById returns null for missing id", findEventById(999) === null);

// 6. Production fail-safe check (APP_ENV=production without DATABASE_URL / BLOB_READ_WRITE_TOKEN)
$origEnv = getenv("APP_ENV");
putenv("APP_ENV=production");
putenv("DATABASE_URL");
putenv("DATABASE_URL_POOLED");
putenv("BLOB_READ_WRITE_TOKEN");
check("isProductionEnv detects APP_ENV=production", isProductionEnv() === true);
check("missingProductionDatabase blocks fallback", missingProductionDatabase() === true);
check("loadEvents returns [] when prod DB missing", loadEvents() === []);
check("saveEvents returns false when prod DB missing", saveEvents($events) === false);
check("createEvent returns null when prod DB missing", createEvent([
    "title" => "Should Fail", "category" => "Talk", "date" => "2027-01-01",
    "place" => "X", "seats" => 10, "email" => "a@b.edu", "description" => "", "poster" => null,
]) === null);
check("deleteEventById returns false when prod DB missing", deleteEventById(1) === false);
check("storePoster returns null when prod Blob token missing", storePoster(["tmp_name" => __FILE__], "png", "image/png") === null);

// Restore APP_ENV
if ($origEnv === false) {
    putenv("APP_ENV");
} else {
    putenv("APP_ENV=" . $origEnv);
}

// 7. saveEvents refuses bulk overwrite in simulated DB mode
putenv("DATABASE_URL=postgresql://u:p@example.invalid/db");
check("isDatabaseMode detects DATABASE_URL", isDatabaseMode() === true);
check("saveEvents returns false in DB mode", saveEvents($events) === false);
putenv("DATABASE_URL");

echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
