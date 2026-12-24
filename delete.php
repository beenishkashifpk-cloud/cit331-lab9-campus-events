<?php
declare(strict_types=1);
require __DIR__ . "/includes/functions.php";
require __DIR__ . "/includes/storage.php";
require __DIR__ . "/includes/uploads.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("405 Method Not Allowed: use the Delete button on the events page.");
}

$id = filter_var($_POST["id"] ?? "", FILTER_VALIDATE_INT);
$event = $id === false ? null : findEventById($id);

if ($event === null) {
    redirect("events.php?msg=notfound");
}

// Delete the event record first so a storage outage never leaves a broken image link.
if (!deleteEventById($id)) {
    http_response_code(500);
    header("Content-Type: text/plain; charset=utf-8");
    exit("Could not delete the event. Please try again later.");
}

// Best-effort poster cleanup. Failures are logged safely for manual orphan cleanup.
if (!empty($event["poster"])) {
    deletePoster((string) $event["poster"]);
}

redirect("events.php?msg=deleted");
