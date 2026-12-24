<?php
// Template: the page that includes this file sets $pageTitle first.
$pageTitle = $pageTitle ?? "Campus Events";
$current = basename($_SERVER["SCRIPT_NAME"]);
$nav = [
    "arrays.php" => "Arrays",
    "events.php" => "Events",
    "add.php"    => "Add event",
    "live.html"  => "Live (fetch)",
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle) ?> · Campus Events</title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
<header class="site-header">
  <h1>Campus Events Manager</h1>
  <nav>
    <?php foreach ($nav as $file => $label): ?>
      <a href="<?= $file ?>"<?= $file === $current ? ' class="active"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
  </nav>
</header>
<main class="page">
