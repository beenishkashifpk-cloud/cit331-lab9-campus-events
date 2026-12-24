<?php
declare(strict_types=1);
require __DIR__ . "/includes/functions.php";
require __DIR__ . "/includes/storage.php";

if (isProductionEnv() || isDatabaseMode()) {
    http_response_code(403);
    header("Content-Type: text/plain; charset=utf-8");
    exit("403 Forbidden: storage_test.php is disabled in production.");
}

$pageTitle = "Storage test";
require __DIR__ . "/includes/header.php";

$before = loadEvents();
$id = nextId($before);

$test = $before;
$test[] = ["id" => $id, "title" => "Temporary", "category" => "Talk", "date" => "2030-01-01",
           "place" => "Nowhere", "seats" => 1, "email" => "t@example.edu", "description" => "test", "poster" => null];
$savedOk = saveEvents($test);
$during = loadEvents();

$restoreOk = saveEvents($before);
$after = loadEvents();
?>
<h2>Storage test</h2>
<table>
  <tr><th>Step</th><th>Result</th></tr>
  <tr><td>Events before</td><td><?= count($before) ?></td></tr>
  <tr><td>Next id</td><td><?= $id ?></td></tr>
  <tr><td>Saved with a temporary event</td><td><?= $savedOk ? "yes" : "NO" ?></td></tr>
  <tr><td>Events while the temporary one exists</td><td><?= count($during) ?></td></tr>
  <tr><td>findEvent(<?= $id ?>) found it</td><td><?= findEvent($during, $id) !== null ? "yes" : "NO" ?></td></tr>
  <tr><td>Restored the original list</td><td><?= $restoreOk ? "yes" : "NO" ?></td></tr>
  <tr><td>Events after restoring</td><td><?= count($after) ?></td></tr>
</table>
<?php require __DIR__ . "/includes/footer.php"; ?>
