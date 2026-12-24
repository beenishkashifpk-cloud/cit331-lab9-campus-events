<?php
declare(strict_types=1);
require __DIR__ . "/includes/storage.php";

$events = loadEvents();
usort($events, fn (array $a, array $b) => $a["date"] <=> $b["date"]);

header("Content-Type: text/csv; charset=utf-8");
header('Content-Disposition: attachment; filename="events-' . date("Y-m-d") . '.csv"');

$out = fopen("php://output", "w");
fwrite($out, "\xEF\xBB\xBF");   // byte order mark, so Excel reads the file as UTF-8
fputcsv($out, ["ID", "Title", "Category", "Date", "Place", "Seats", "Email"]);
foreach ($events as $ev) {
    fputcsv($out, [$ev["id"], $ev["title"], $ev["category"], $ev["date"], $ev["place"], $ev["seats"], $ev["email"]]);
}
fclose($out);
