<?php
declare(strict_types=1);
require __DIR__ . "/includes/functions.php";
$pageTitle = "Arrays";
require __DIR__ . "/includes/header.php";
?>
<h2>Array practice</h2>
<?php
$days = ["Mon", "Tue", "Wed"];
$days[] = "Thu";
array_push($days, "Fri");
array_unshift($days, "Sun");
$last = array_pop($days);
?>
<h3>1. Indexed arrays</h3>
<p>Items: <?= implode(", ", $days) ?> · count <?= count($days) ?> · first <?= $days[0] ?> · popped: <?= $last ?></p>
<p>Position of "Wed": <?= array_search("Wed", $days) ?> · contains "Sat"? <?= in_array("Sat", $days, true) ? "yes" : "no" ?></p>
<p>Slice (start 1, length 3): <?= implode(", ", array_slice($days, 1, 3)) ?></p>

<?php
$event = ["title" => "HTML Bootcamp", "seats" => 40, "tags" => ["web", "html", "css"]];
$event["place"] = "Lab 2";
unset($event["tags"][1]);
?>
<h3>2. Associative arrays</h3>
<?php foreach ($event as $key => $value): ?>
  <p><strong><?= e($key) ?>:</strong> <?= is_array($value) ? e(implode(", ", $value)) : e((string) $value) ?></p>
<?php endforeach; ?>
<p>Has "seats"? <?= array_key_exists("seats", $event) ? "yes" : "no" ?> · missing key with default: <?= e($event["room"] ?? "none") ?></p>

<?php
$events = [
    ["id" => 1, "title" => "HTML and CSS Bootcamp", "category" => "Workshop", "seats" => 40],
    ["id" => 2, "title" => "JavaScript in the Browser", "category" => "Workshop", "seats" => 30],
    ["id" => 3, "title" => "Careers in Web Development", "category" => "Talk", "seats" => 120],
    ["id" => 4, "title" => "Hack the Campus", "category" => "Competition", "seats" => 60],
    ["id" => 5, "title" => "Portfolio Showdown", "category" => "Competition", "seats" => 50],
];
?>
<h3>3. An array of records</h3>
<table>
  <tr><th>ID</th><th>Title</th><th>Category</th><th>Seats</th></tr>
  <?php foreach ($events as $ev): ?>
    <tr><td><?= $ev["id"] ?></td><td><?= e($ev["title"]) ?></td><td><?= e($ev["category"]) ?></td><td><?= $ev["seats"] ?></td></tr>
  <?php endforeach; ?>
</table>

<?php
$titles = array_column($events, "title");
$seatList = array_column($events, "seats");
$totalSeats = array_sum($seatList);
$big = array_filter($events, fn (array $ev) => $ev["seats"] >= 50);
$short = array_map(fn (array $ev) => strtoupper(substr($ev["title"], 0, 10)), $events);
$perCategory = array_count_values(array_column($events, "category"));
$reduced = array_reduce($events, fn (int $carry, array $ev) => $carry + $ev["seats"], 0);
$sorted = $events;
usort($sorted, fn (array $a, array $b) => $b["seats"] <=> $a["seats"]);
$grouped = [];
foreach ($events as $ev) {
    $grouped[$ev["category"]][] = $ev["title"];
}
?>
<h3>4. Array functions</h3>
<ul>
  <li>array_column (titles): <?= e(implode(" | ", $titles)) ?></li>
  <li>array_sum of seats: <?= $totalSeats ?> · array_reduce gives the same: <?= $reduced ?></li>
  <li>array_filter (50 seats or more): keys <?= implode(", ", array_keys($big)) ?> → <?= count($big) ?> events</li>
  <li>array_map (first 10 letters, upper case): <?= e(implode(" | ", $short)) ?></li>
  <li>array_count_values: <?php foreach ($perCategory as $cat => $n) { echo e($cat) . "=" . $n . " "; } ?></li>
  <li>usort (most seats first): <?= e(implode(", ", array_column($sorted, "id"))) ?></li>
</ul>
<p><strong>Grouped by category:</strong></p>
<ul>
  <?php foreach ($grouped as $cat => $list): ?>
    <li><?= e($cat) ?>: <?= e(implode(", ", $list)) ?></li>
  <?php endforeach; ?>
</ul>

<?php
$csvLine = "web, html ,css,web,php";
$tags = array_map("trim", explode(",", $csvLine));
$unique = array_values(array_unique($tags));
$more = ["js", "sql"];
$all = [...$unique, ...$more];
sort($all);
?>
<h3>5. explode, implode, unique, spread, sort</h3>
<ul>
  <li>explode and trim: <?= e(implode(" | ", $tags)) ?> (<?= count($tags) ?> items)</li>
  <li>array_unique: <?= e(implode(" | ", $unique)) ?></li>
  <li>spread and sort: <?= e(implode(" | ", $all)) ?></li>
  <li>Words in a sentence: <?= str_word_count("PHP arrays are very useful") ?></li>
</ul>
<?php require __DIR__ . "/includes/footer.php"; ?>
