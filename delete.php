<?php
declare(strict_types=1);
require __DIR__ . "/includes/functions.php";
require __DIR__ . "/includes/storage.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("405 Method Not Allowed: use the Delete button on the events page.");
}

$id = filter_var($_POST["id"] ?? "", FILTER_VALIDATE_INT);
$events = loadEvents();
$event = $id === false ? null : findEvent($events, $id);

if ($event === null) {
    redirect("events.php?msg=notfound");
}

// Remove the poster file as well, if there is one. basename() blocks path tricks.
if (!empty($event["poster"])) {
    $file = __DIR__ . "/uploads/" . basename((string) $event["poster"]);
    if (is_file($file)) {
        unlink($file);
    }
}

$events = array_filter($events, fn (array $ev) => $ev["id"] !== $id);
saveEvents($events);
redirect("events.php?msg=deleted");
