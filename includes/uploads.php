<?php
declare(strict_types=1);

const UPLOAD_DIR = __DIR__ . "/../uploads/";
const BLOB_API_BASE = "https://blob.vercel-storage.com";
const BLOB_API_VERSION = "13";

/** Return the Vercel Blob read-write token from env, or null in local uploads mode. */
function blobToken(): ?string
{
    $token = getenv("BLOB_READ_WRITE_TOKEN");
    if ($token === false || trim($token) === "") {
        return null;
    }
    return trim($token);
}

/** True when Vercel Blob storage is configured. */
function isBlobMode(): bool
{
    return blobToken() !== null;
}

/**
 * Strictly validate that a URL points to a public Vercel Blob poster object.
 * Rejects non-HTTPS, custom ports, userinfo, query strings, fragments, private stores,
 * traversal segments, and untrusted external hosts.
 */
function isAllowedBlobUrl(string $url): bool
{
    if ($url === "" || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        return false;
    }

    if (
        isset($parts["user"]) ||
        isset($parts["pass"]) ||
        isset($parts["port"]) ||
        isset($parts["query"]) ||
        isset($parts["fragment"])
    ) {
        return false;
    }

    $scheme = strtolower((string) ($parts["scheme"] ?? ""));
    $host = strtolower((string) ($parts["host"] ?? ""));
    $path = (string) ($parts["path"] ?? "");

    if ($scheme !== "https") {
        return false;
    }

    if (preg_match('/^[a-z0-9-]+\.public\.blob\.vercel-storage\.com$/', $host) !== 1) {
        return false;
    }

    if (str_contains($path, "..") || preg_match('/^\/posters\/[a-zA-Z0-9._-]+$/', $path) !== 1) {
        return false;
    }

    return true;
}

/**
 * Resolve a stored poster value into a safe browser src attribute value, or null.
 * Only validated public Vercel Blob HTTPS URLs or local basenames under uploads/ are allowed.
 */
function posterUrl(?string $poster): ?string
{
    if ($poster === null || trim($poster) === "") {
        return null;
    }

    $poster = trim($poster);
    if (str_contains($poster, "://") || str_starts_with(strtolower($poster), "javascript:") || str_starts_with(strtolower($poster), "data:")) {
        return isAllowedBlobUrl($poster) ? $poster : null;
    }

    $name = basename($poster);
    if ($name === "" || $name === "." || $name === ".." || preg_match('/^[a-zA-Z0-9._-]+$/', $name) !== 1) {
        return null;
    }

    return "uploads/" . $name;
}

/**
 * Store a validated poster image in Vercel Blob (production) or uploads/ (local XAMPP).
 * Returns the stored Blob URL (production) or random filename (local), or null on failure.
 */
function storePoster(array $file, string $ext, string $mime): ?string
{
    $allowedExt = ["jpg", "png", "webp"];
    $allowedMime = ["image/jpeg", "image/png", "image/webp"];
    if (!in_array($ext, $allowedExt, true) || !in_array($mime, $allowedMime, true)) {
        return null;
    }

    $filename = bin2hex(random_bytes(8)) . "." . $ext;

    if (isBlobMode()) {
        $bytes = file_get_contents((string) $file["tmp_name"]);
        if ($bytes === false) {
            error_log("[uploads] Failed to read validated temporary upload.");
            return null;
        }

        $token = blobToken();
        $endpoint = BLOB_API_BASE . "/?pathname=" . rawurlencode("posters/" . $filename);
        $ch = curl_init($endpoint);
        if ($ch === false) {
            error_log("[uploads] Failed to initialize cURL for Vercel Blob PUT.");
            return null;
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => "PUT",
            CURLOPT_POSTFIELDS => $bytes,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer " . $token,
                "x-api-version: " . BLOB_API_VERSION,
                "x-vercel-blob-access: public",
                "x-content-type: " . $mime,
                "x-add-random-suffix: 0",
                "Content-Type: " . $mime,
            ],
        ]);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_errno($ch);
        curl_close($ch);

        if ($curlErr !== 0 || $status < 200 || $status >= 300 || !is_string($body)) {
            $errDetail = "";
            if (is_string($body) && $body !== "") {
                $errJson = json_decode($body, true);
                if (is_array($errJson) && isset($errJson["error"]) && is_array($errJson["error"])) {
                    $code = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string) ($errJson["error"]["code"] ?? ""));
                    $msg = substr(preg_replace('/vercel_blob_rw_\S+/i', '[redacted]', (string) ($errJson["error"]["message"] ?? "")) ?? "", 0, 140);
                    $errDetail = sprintf(" code=%s msg=%s", $code, $msg);
                }
            }
            error_log(sprintf("[uploads] Vercel Blob PUT failed (http=%d, curl_errno=%d%s).", $status, $curlErr, $errDetail));
            return null;
        }

        try {
            $data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            error_log("[uploads] Vercel Blob PUT returned invalid JSON.");
            return null;
        }

        $url = isset($data["url"]) && is_string($data["url"]) ? $data["url"] : "";
        if (!isAllowedBlobUrl($url)) {
            error_log("[uploads] Vercel Blob PUT returned a URL that failed host/path validation.");
            return null;
        }

        return $url;
    }

    if (function_exists("isProductionEnv") && isProductionEnv()) {
        error_log("[uploads] Poster upload blocked: BLOB_READ_WRITE_TOKEN is required when APP_ENV=production.");
        return null;
    }

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }

    if (!move_uploaded_file((string) $file["tmp_name"], UPLOAD_DIR . $filename)) {
        error_log("[uploads] move_uploaded_file() failed for local poster upload.");
        return null;
    }

    return $filename;
}

/**
 * Delete a poster from Vercel Blob (validated public URL) or local uploads/.
 * Logs safe orphan-cleanup details on failure without exposing tokens.
 */
function deletePoster(?string $poster): bool
{
    if ($poster === null || trim($poster) === "") {
        return true;
    }

    $poster = trim($poster);
    if (str_contains($poster, "://")) {
        if (!isAllowedBlobUrl($poster)) {
            error_log("[uploads] Refused to delete untrusted poster URL.");
            return false;
        }

        $pathname = (string) (parse_url($poster, PHP_URL_PATH) ?? "");
        $token = blobToken();
        if ($token === null) {
            error_log(sprintf("[uploads] Orphan Blob cleanup required (missing token) for path=%s.", $pathname));
            return false;
        }

        $payload = json_encode(["urls" => [$poster]], JSON_UNESCAPED_SLASHES);
        $ch = curl_init(BLOB_API_BASE . "/delete");
        if ($ch === false || $payload === false) {
            error_log(sprintf("[uploads] Orphan Blob cleanup required (init error) for path=%s.", $pathname));
            return false;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer " . $token,
                "x-api-version: " . BLOB_API_VERSION,
                "Content-Type: application/json",
            ],
        ]);

        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_errno($ch);
        curl_close($ch);

        if ($curlErr !== 0 || $status < 200 || $status >= 300) {
            error_log(sprintf("[uploads] Orphan Blob cleanup required (http=%d, curl_errno=%d) for path=%s.", $status, $curlErr, $pathname));
            return false;
        }

        return true;
    }

    $file = UPLOAD_DIR . basename($poster);
    if (is_file($file)) {
        if (!unlink($file)) {
            error_log(sprintf("[uploads] Orphan local poster cleanup required for file=%s.", basename($poster)));
            return false;
        }
    }

    return true;
}
