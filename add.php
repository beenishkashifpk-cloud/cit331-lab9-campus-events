<?php
declare(strict_types=1);
require __DIR__ . "/includes/functions.php";
require __DIR__ . "/includes/storage.php";

const CATEGORIES = ["Workshop", "Talk", "Competition", "Social"];
const UPLOAD_DIR = __DIR__ . "/uploads/";

$old = ["title" => "", "category" => "", "date" => "", "place" => "", "seats" => "", "email" => "", "description" => ""];
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    foreach ($old as $key => $_) {
        $old[$key] = trim((string) ($_POST[$key] ?? ""));
    }

    $titleLength = mb_strlen($old["title"]);
    if ($titleLength < 3 || $titleLength > 80) {
        $errors[] = "Title must be 3 to 80 characters long.";
    }
    if (!in_array($old["category"], CATEGORIES, true)) {
        $errors[] = "Choose a category from the list.";
    }

    $date = DateTimeImmutable::createFromFormat("!Y-m-d", $old["date"]);
    if (!$date || $date->format("Y-m-d") !== $old["date"]) {
        $errors[] = "Date must be a real date in the form YYYY-MM-DD.";
    } elseif ($date < new DateTimeImmutable("today")) {
        $errors[] = "The date cannot be in the past.";
    }

    if ($old["place"] === "" || mb_strlen($old["place"]) > 60) {
        $errors[] = "Place is required (up to 60 characters).";
    }

    $seats = filter_var($old["seats"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => 500]]);
    if ($seats === false) {
        $errors[] = "Seats must be a whole number from 1 to 500.";
    }

    if (!filter_var($old["email"], FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Enter a valid organiser email address.";
    }
    if (mb_strlen($old["description"]) > 300) {
        $errors[] = "Description can have at most 300 characters.";
    }

    $poster = null;
    // UPLOAD-LOGIC

    // MOVE-UPLOAD

    if (count($errors) === 0) {
        $events = loadEvents();
        $events[] = [
            "id" => nextId($events),
            "title" => $old["title"],
            "category" => $old["category"],
            "date" => $old["date"],
            "place" => $old["place"],
            "seats" => $seats,
            "email" => $old["email"],
            "description" => $old["description"],
            "poster" => $poster,
        ];
        if (saveEvents($events)) {
            redirect("events.php?msg=added");
        }
        $errors[] = "The event could not be saved. Try again later.";
    }
}

$pageTitle = "Add event";
require __DIR__ . "/includes/header.php";
?>
<h2>Add an event</h2>

<?php if ($errors): ?>
  <div class="errors">
    <strong>Please fix these problems:</strong>
    <ul>
      <?php foreach ($errors as $error): ?>
        <li><?= e($error) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form class="card" method="post" action="add.php" enctype="multipart/form-data" novalidate>
  <label for="title">Title</label>
  <input id="title" name="title" value="<?= e($old["title"]) ?>">

  <label for="category">Category</label>
  <select id="category" name="category">
    <option value="">Choose...</option>
    <?php foreach (CATEGORIES as $c): ?>
      <option value="<?= e($c) ?>"<?= $c === $old["category"] ? " selected" : "" ?>><?= e($c) ?></option>
    <?php endforeach; ?>
  </select>

  <label for="date">Date</label>
  <input id="date" name="date" type="date" value="<?= e($old["date"]) ?>">

  <label for="place">Place</label>
  <input id="place" name="place" value="<?= e($old["place"]) ?>">

  <label for="seats">Seats (1 to 500)</label>
  <input id="seats" name="seats" value="<?= e($old["seats"]) ?>" inputmode="numeric">

  <label for="email">Organiser email</label>
  <input id="email" name="email" value="<?= e($old["email"]) ?>">

  <label for="description">Description (up to 300 characters)</label>
  <textarea id="description" name="description" rows="3"><?= e($old["description"]) ?></textarea>

  <!-- UPLOAD-FIELD -->

  <button type="submit">Save event</button>
</form>
<?php require __DIR__ . "/includes/footer.php"; ?>
