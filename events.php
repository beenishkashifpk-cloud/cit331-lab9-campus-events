<?php
declare(strict_types=1);
require __DIR__ . "/includes/functions.php";
require __DIR__ . "/includes/storage.php";
require __DIR__ . "/includes/uploads.php";

const CATEGORIES = ["Workshop", "Talk", "Competition", "Social"];

$events = loadEvents();

// Read and whitelist the query string
$category = in_array($_GET["category"] ?? "", CATEGORIES, true) ? $_GET["category"] : "";
$when = in_array($_GET["when"] ?? "", ["upcoming", "past"], true) ? $_GET["when"] : "all";
$q = trim((string) ($_GET["q"] ?? ""));
$today = date("Y-m-d");

// Filter and sort
$shown = array_filter($events, function (array $ev) use ($category, $when, $q, $today): bool {
    if ($category !== "" && $ev["category"] !== $category) {
        return false;
    }
    if ($when === "upcoming" && $ev["date"] < $today) {
        return false;
    }
    if ($when === "past" && $ev["date"] >= $today) {
        return false;
    }
    if ($q !== "" && stripos($ev["title"] . " " . $ev["place"], $q) === false) {
        return false;
    }
    return true;
});
usort($shown, fn (array $a, array $b) => $a["date"] <=> $b["date"]);

// Statistics on ALL events
$upcoming = array_filter($events, fn (array $ev) => $ev["date"] >= $today);
$totalSeats = array_sum(array_column($events, "seats"));
$perCategory = array_count_values(array_column($events, "category"));

// Messages the page may show (a whitelist: never print the raw query string)
$messages = [
    "added" => "The event was added.",
    "deleted" => "The event was deleted.",
    "notfound" => "That event does not exist.",
];
$flash = $messages[$_GET["msg"] ?? ""] ?? null;

$pageTitle = "Events";
require __DIR__ . "/includes/header.php";
?>
<h2>Events</h2>

<?php if ($flash): ?>
  <div class="flash"><?= e($flash) ?></div>
<?php endif; ?>

<div class="stats">
  <div class="stat"><strong><?= count($events) ?></strong>events</div>
  <div class="stat"><strong><?= count($upcoming) ?></strong>upcoming</div>
  <div class="stat"><strong><?= $totalSeats ?></strong>seats in total</div>
  <div class="stat"><strong><?= count($perCategory) ?></strong>categories</div>
</div>

<form class="card toolbar" method="get" action="events.php">
  <div>
    <label for="q">Search</label>
    <input id="q" name="q" value="<?= e($q) ?>" placeholder="title or place">
  </div>
  <div>
    <label for="category">Category</label>
    <select id="category" name="category">
      <option value="">All</option>
      <?php foreach (CATEGORIES as $c): ?>
        <option value="<?= e($c) ?>"<?= $c === $category ? " selected" : "" ?>><?= e($c) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label for="when">When</label>
    <select id="when" name="when">
      <option value="all"<?= $when === "all" ? " selected" : "" ?>>All dates</option>
      <option value="upcoming"<?= $when === "upcoming" ? " selected" : "" ?>>Upcoming</option>
      <option value="past"<?= $when === "past" ? " selected" : "" ?>>Past</option>
    </select>
  </div>
  <div><button type="submit">Filter</button></div>
</form>

<p><?= count($shown) ?> of <?= count($events) ?> events shown.
  <a href="events.php">Clear filters</a> · <a href="add.php">Add an event</a> · <a href="export.php">Download CSV</a></p>

<table>
  <tr><th>Poster</th><th>Title</th><th>Category</th><th>Date</th><th>Place</th><th>Seats</th><th></th></tr>
  <?php foreach ($shown as $ev): ?>
    <tr class="<?= $ev["date"] < $today ? "past" : "" ?>">
      <td>
        <?php $imgSrc = posterUrl(isset($ev["poster"]) ? (string) $ev["poster"] : null); ?>
        <?php if ($imgSrc !== null): ?>
          <img class="thumb" src="<?= e($imgSrc) ?>" alt="Poster of <?= e($ev["title"]) ?>">
        <?php endif; ?>
      </td>
      <td><strong><?= e($ev["title"]) ?></strong><br><small><?= e($ev["description"]) ?></small></td>
      <td><span class="tag"><?= e($ev["category"]) ?></span></td>
      <td><?= e(formatDate($ev["date"])) ?></td>
      <td><?= e($ev["place"]) ?></td>
      <td><?= (int) $ev["seats"] ?></td>
      <td>
        <form method="post" action="delete.php" onsubmit="return confirm('Delete this event?');">
          <input type="hidden" name="id" value="<?= (int) $ev["id"] ?>">
          <button type="submit" class="danger">Delete</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (count($shown) === 0): ?>
    <tr><td colspan="7">No events match your filters.</td></tr>
  <?php endif; ?>
</table>
<?php require __DIR__ . "/includes/footer.php"; ?>
