# Lab 9 notes

## Task 1: arrays
1. What does `unset()` leave behind in the keys of an indexed array?
   It leaves a gap in the numeric keys instead of renumbering them. After `unset($event["tags"][1])`, the remaining values `"web"` and `"css"` keep keys `0` and `2` (key `1` is missing). Use `array_values()` if you need sequential `0, 1, ...` keys again.
2. Why did `array_filter` print keys 2, 3, 4? How do I get a fresh list?
   `array_filter()` preserves the original array keys of the elements that matched the callback (the three events with 50 or more seats were at positions `2`, `3`, and `4`). Wrap the result in `array_values()` to reindex it as `0, 1, 2`.
3. What is the PHP equivalent of JavaScript's `map`, `filter` and `reduce`?
   `array_map($fn, $array)`, `array_filter($array, $fn)`, and `array_reduce($array, $fn, $initial)`. Note the argument order differs: `array_map` takes the callback first, while `array_filter` and `array_reduce` take the array first.
4. What does `usort` need as its second argument, and what does `<=>` return?
   A comparison callback (callable) that takes two elements `($a, $b)` and returns a negative integer, `0`, or a positive integer. The spaceship operator `<=>` returns `-1` if the left value is smaller, `0` if equal, and `1` if larger.
5. Why is an array of records the same shape as JSON?
   An indexed PHP array of associative arrays maps directly to a JSON array of objects (`[{ "key": value }, ...]`), which is exactly what `json_decode($json, true)` returns and what `json_encode(array_values($events))` produces.

## Task 2: storage
1. What does `LOCK_EX` do and why does a web application need it?
   `LOCK_EX` acquires an exclusive file lock while `file_put_contents()` writes `data/events.json`, so two concurrent HTTP requests cannot interleave writes and corrupt the JSON file.
2. What does `loadEvents` return when the file is damaged? Why not let the error show?
   It catches `JsonException` and returns an empty array `[]`. Showing raw PHP exception details to visitors breaks the page and leaks internal file paths and implementation details. (In testing, when the final `]` was removed, `storage_test.php` did not crash and reported `0, 1, yes, 1, yes, yes, 0`; when the file was renamed to `events.bak`, it also returned `0, 1, yes, 1, yes, yes, 0` and recreated an empty `events.json`.)
3. Why is the `data` folder blocked with `.htaccess`?
   `Require all denied` stops Apache from serving `data/events.json` directly over HTTP (it returns `403 Forbidden`), while PHP can still read and write the file directly from disk. This prevents visitors from downloading the raw data file (including organiser email addresses).
4. What did the test page print for each row?
   Events before: `6`; Next id: `7`; Saved with a temporary event: `yes`; Events while the temporary one exists: `7`; `findEvent(7)` found it: `yes`; Restored the original list: `yes`; Events after restoring: `6`.
5. What would happen to the data if two visitors saved at the same instant without a lock?
   Their writes could overlap or overwrite each other: one request could truncate or partially write the file while the other writes, leaving broken/invalid JSON, or one visitor's saved event could be silently lost (race condition / lost update).

## Task 3: list
| Address | Events shown |
| --- | --- |
| `category=Workshop` | 2 |
| `when=upcoming` | 4 |
| `when=past` | 2 |
| `q=lab` | 3 |
| `category=Talk&when=past` | 0 |

Extra whitelist checks:
- `events.php?category=<script>`: ignored (not in `CATEGORIES`), showed all `6` events.
- `events.php?msg=added`: showed `"The event was added."`.
- `events.php?msg=<b>hi</b>`: ignored (not in `$messages`), no flash message shown.

1. What does `use ($category, $when, $q, $today)` do in the filter function?
   In PHP, regular anonymous functions (`function (...)`) do not automatically inherit outer variables. `use ($category, $when, $q, $today)` imports those four variables from the surrounding scope into the closure so the filter callback can read them.
2. Why is the date compared as a string (`"2027-01-12" < "2027-02-01"`) and why does this work?
   ISO-8601 dates (`YYYY-MM-DD`) put the most significant unit first (year, then month, then day) with zero-padding, so alphabetical (lexicographical) order matches chronological order exactly.
3. Why are the flash messages looked up in an array instead of printed?
   Printing `$_GET["msg"]` directly would allow reflected XSS (an attacker could craft a URL with `<script>` or phishing text in `msg`). Looking up the key in `$messages` whitelists only fixed, trusted messages; any unknown value produces `null` and shows nothing.
4. Which array functions calculate the statistics?
   `count()` (total events, upcoming events, and number of categories), `array_filter()` (upcoming events), `array_sum()` with `array_column()` (total seats), and `array_count_values()` with `array_column()` (counts per category).

## Task 4: add
1. What is Post-Redirect-Get and which problem does it solve?
   After handling a valid `POST` request, the server responds with a redirect (`302 Found` to `events.php?msg=added`) instead of rendering HTML directly. The browser then sends a harmless `GET` request. If the visitor presses F5 to refresh, the browser only repeats the `GET` instead of asking to resubmit the form and creating duplicate events.
2. Which function validated the seats? What does it return for `"ten"`?
   `filter_var($old["seats"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => 500]])`. For `"ten"` (and also for `0` or `501`), it returns `false`.
3. How is the date validated (two checks)?
   First, `DateTimeImmutable::createFromFormat("!Y-m-d", $old["date"])` paired with `$date->format("Y-m-d") === $old["date"]` checks that it is a real calendar date in `YYYY-MM-DD` format (rejecting things like `2027-02-31`). Second, `$date < new DateTimeImmutable("today")` rejects dates in the past.
4. What was the message when I changed the category value in DevTools?
   `"Choose a category from the list."` Server-side validation with `in_array($old["category"], CATEGORIES, true)` rejects `"Hacking"` even if the client alters the `<select>` option in DevTools.
5. Where should text be escaped: when it is saved or when it is printed? Why?
   When it is printed (output escaping with `e()`). Storing data raw keeps `data/events.json` honest and reusable for other outputs such as CSV and JSON APIs, while escaping at output time prevents HTML/script injection in HTML pages without corrupting the stored text (for example, `<b>Bold</b><script>alert(1)</script>` is stored literally in JSON and rendered as `&lt;b&gt;Bold&lt;/b&gt;&lt;script&gt;alert(1)&lt;/script&gt;` in HTML).

## Task 5: delete and export
| Address | Status | What the page shows |
| --- | --- | --- |
| `events.php` | 200 | The Campus Events Manager page with stats tiles, filter form, and events table |
| `delete.php` (typed in the address bar) | 405 | `405 Method Not Allowed: use the Delete button on the events page.` (with `Allow: POST` header) |
| `nonexistent.php` | 404 | Apache's 404 Not Found error page |
| `data/events.json` | 403 | Apache's 403 Forbidden error page (blocked by `data/.htaccess`) |
| `export.php` | 200 | Triggers download of `events-2026-12-24.csv` with UTF-8 BOM, header row, and one row per event |

1. Why must delete use POST?
   A `GET` link like `delete.php?id=3` can be triggered accidentally by browser link prefetching, search crawlers, or an attacker embedding `<img src="delete.php?id=3">` on another site. State-changing actions must use `POST` (and in production also include a CSRF token and authentication).
2. What do the two headers in `export.php` do?
   `Content-Type: text/csv; charset=utf-8` tells the browser the response is UTF-8 CSV data, and `Content-Disposition: attachment; filename="events-YYYY-MM-DD.csv"` tells it to download the response as a named file instead of displaying it inline.
3. Why does `delete.php` use `basename()` before `unlink()`?
   `basename()` strips any directory components such as `../` from the stored poster value, preventing path traversal so `unlink()` can only delete a file directly inside `uploads/`.
4. What does `fputcsv` do for a value that contains a comma?
   It wraps the field in double quotes so the comma stays inside one cell rather than splitting it into two columns. It also doubles any literal double quotes inside the value (`Intro to "PHP", part 1` is written as `"Intro to ""PHP"", part 1"`).

## Task 6: upload
| Test | Result |
| --- | --- |
| Normal PNG | Accepted (`302` to `events.php?msg=added`), saved under random name `6e540304d618be46.png`, thumbnail shown in `events.php`; deleted automatically when the event was deleted |
| File over 1 MB | Refused with `"The poster must be smaller than 1 MB."`; nothing saved |
| `fake.jpg` (really text) | Refused with `"The poster must be a real JPG, PNG or WEBP image."`; nothing saved |
| `shell.png` (really PHP) | Refused with `"The poster must be a real JPG, PNG or WEBP image."`; nothing saved |

1. Why is the real type checked with `finfo` and not with the file name or the browser's type?
   Both the original filename (`$_FILES["poster"]["name"]`) and the MIME type sent by the browser (`$_FILES["poster"]["type"]`) come from the client and can be forged easily (for example, renaming a PHP file to `shell.png` and sending `Content-Type: image/png`). `finfo(FILEINFO_MIME_TYPE)` inspects the actual file bytes on disk, and `getimagesize()` verifies that the file is a valid image header.
2. Why does the file get a random name?
   Generating a random hex name with `bin2hex(random_bytes(8))` plus a whitelisted extension prevents attackers from overwriting existing files, injecting path traversal sequences (like `../../index.php`), or picking executable extensions like `.php.jpg`.
3. What does `.htaccess` in `uploads` protect against?
   `<FilesMatch "\.(php|phtml|phar|php[0-9])$"> Require all denied </FilesMatch>` blocks Apache from executing or serving PHP script files placed in `uploads/` (`403 Forbidden`), and `Options -Indexes` disables directory listing (`403 Forbidden`).
4. Which PHP settings limit upload size? (Search `upload_max_filesize` in `php.ini`.)
   `upload_max_filesize` (limits a single uploaded file — set to `40M` in this XAMPP `C:\xampp\php\php.ini`), `post_max_size` (limits the entire POST body — also set to `40M`), and `file_uploads` (`On`).

## Task 7: attack table
| # | What I did | What happened | Code that stopped it |
| --- | --- | --- | --- |
| 1 | Added an event with title `<img src=x onerror=alert(1)>` via `add.php` | Saved literally in JSON (`302` redirect), displayed as escaped text `&lt;img src=x onerror=alert(1)&gt;` with no script execution | `e()` (`htmlspecialchars(..., ENT_QUOTES, "UTF-8")`) in `includes/functions.php`, called when printing in `events.php` |
| 2 | Opened `events.php?q=<script>alert(1)</script>` | Displayed literally inside the search box as `value="&lt;script&gt;alert(1)&lt;/script&gt;"`, no alert | `e($q)` in `events.php` |
| 3 | Sent a `GET` request to `delete.php` (as in typing it in the address bar) | Returned HTTP `405` with `Allow: POST` and `"405 Method Not Allowed: use the Delete button on the events page."`; no data changed | `if ($_SERVER["REQUEST_METHOD"] !== "POST")` with `http_response_code(405)` in `delete.php` |
| 4 | Sent a `POST` request to `delete.php` with `id=abc` | Redirected (`302`) to `events.php?msg=notfound` showing `"That event does not exist."`; event count remained `6` | `filter_var($_POST["id"] ?? "", FILTER_VALIDATE_INT)` returning `false` and `findEvent()` returning `null` in `delete.php` |
| 5 | Uploaded a 2 MB PNG (`big2mb.png`) to `add.php` | Rejected with `"The poster must be smaller than 1 MB."`; nothing saved to `uploads/` or `data/events.json` | `elseif ($file["size"] > 1_000_000)` in `add.php` |
| 6 | Uploaded a plain text file renamed to `fake.png` (with spoofed `Content-Type: image/png`) | Rejected with `"The poster must be a real JPG, PNG or WEBP image."`; nothing saved | `(new finfo(FILEINFO_MIME_TYPE))->file($file["tmp_name"])` with `$allowed` whitelist and `getimagesize()` in `add.php` |
| 7 | Requested `data/events.json` and `uploads/` directly in the browser | Both returned HTTP `403 Forbidden` (no file download and no directory listing) | `Require all denied` in `data/.htaccess` and `Options -Indexes` in `uploads/.htaccess` |
| 8 | Requested `api/events.php?id=1%20OR%201=1` | Returned HTTP `404` JSON error `{"error":"Event not found"}` | `filter_var($_GET["id"], FILTER_VALIDATE_INT)` returning `false` and `sendJson(["error" => "Event not found"], 404)` in `api/events.php` |

Something I would still improve (hint: CSRF tokens for forms, login for the admin pages, a real database):
- Add authentication (login with `password_hash()`/`password_verify()` and PHP sessions) so only authorised organisers can add, delete, or export events.
- Add CSRF tokens to the `add.php` and `delete.php` POST forms (and verify them on the server) to stop cross-site request forgery.
- Replace the flat JSON file with a real database (such as MySQL with PDO prepared statements) for concurrent writes, indexing, and larger datasets.
- Move data storage outside the web root instead of relying only on `.htaccess` rules, and whitelist `category` in `api/events.php` as well as in `events.php`.
- Note on privacy: `api/events.php` currently returns organiser `email` addresses publicly; consider omitting or restricting `email` in the public API response.
