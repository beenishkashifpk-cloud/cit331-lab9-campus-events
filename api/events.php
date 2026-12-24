<?php
declare(strict_types=1);
require __DIR__ . "/../includes/storage.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

function sendJson(mixed $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    sendJson(["error" => "Method not allowed"], 405);
}

$events = loadEvents();

// One event: api/events.php?id=3
if (isset($_GET["id"])) {
    $id = filter_var($_GET["id"], FILTER_VALIDATE_INT);
    $event = $id === false ? null : findEvent($events, $id);
    if ($event === null) {
        sendJson(["error" => "Event not found"], 404);
    }
    sendJson($event);
}

// A list: api/events.php?category=Talk&when=upcoming
$category = (string) ($_GET["category"] ?? "");
$when = (string) ($_GET["when"] ?? "all");
$today = date("Y-m-d");
$list = array_filter($events, function (array $ev) use ($category, $when, $today): bool {
    if ($category !== "" && $ev["category"] !== $category) {
        return false;
    }
    if ($when === "upcoming" && $ev["date"] < $today) {
        return false;
    }
    return true;
});
usort($list, fn (array $a, array $b) => $a["date"] <=> $b["date"]);

sendJson(["count" => count($list), "events" => array_values($list)]);
