<?php
declare(strict_types=1);

const DATA_FILE = __DIR__ . "/../data/events.json";

/** Read all events. Returns an empty list when the file is missing, empty or damaged. */
function loadEvents(): array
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

/** Write all events. LOCK_EX stops two requests from writing at the same moment. */
function saveEvents(array $events): bool
{
    $json = json_encode(array_values($events), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    return file_put_contents(DATA_FILE, $json . "\n", LOCK_EX) !== false;
}

/** The next free id: one more than the largest id in use. */
function nextId(array $events): int
{
    return $events === [] ? 1 : max(array_column($events, "id")) + 1;
}

/** Find one event by id, or null. */
function findEvent(array $events, int $id): ?array
{
    foreach ($events as $event) {
        if ($event["id"] === $id) {
            return $event;
        }
    }
    return null;
}
