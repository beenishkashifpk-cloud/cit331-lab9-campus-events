<?php
declare(strict_types=1);

date_default_timezone_set("Asia/Karachi");

/** Escape text for safe output inside HTML. Use it on EVERY value you print. */
function e(?string $text): string
{
    return htmlspecialchars($text ?? "", ENT_QUOTES, "UTF-8");
}

/** Send the browser to another page and stop the script. */
function redirect(string $url): never
{
    header("Location: " . $url);
    exit;
}

/** "2027-01-12" becomes "12 Jan 2027". Returns the input when it is not a valid date. */
function formatDate(string $iso): string
{
    $date = DateTimeImmutable::createFromFormat("!Y-m-d", $iso);
    return $date && $date->format("Y-m-d") === $iso ? $date->format("d M Y") : $iso;
}
