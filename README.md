# National Examination Results Portal
Ministry of Education and Science, Republic of Somaliland

A database-driven national high-school examination results system: a public student portal (roll number + year -> results + printable slip) and a secure Ministry administration dashboard (students, exams, marks, publishing, reports, users, audit, backups).

Stack: PHP 8.1+ (tested on 8.3), MySQL/MariaDB, Bootstrap 5 (bundled locally - works offline), no Composer needed.

## 1. Install on XAMPP (local)
1. Copy this folder to `C:\xampp\htdocs\somaliland-results`.
2. In XAMPP Control Panel start **Apache** and **MySQL**. In `php.ini` make sure `extension=zip`, `extension=mbstring`, `extension=pdo_mysql` are enabled (they are by default).
3. Open `http://localhost/somaliland-results/install.php`.
4. Enter the database details (XAMPP default: host `localhost`, user `root`, empty password), choose a database name, and create the **Super Administrator** (password 10+ characters, letters and numbers). Tick *Load demo data* only for evaluation.
5. **Delete `install.php`** when finished. The installer locks itself with `storage/installed.lock`.
6. Public portal: `http://localhost/somaliland-results/` - Admin: `http://localhost/somaliland-results/admin/login.php`

Command-line alternative: `php database/install_cli.php <admin_user> <admin_password> [--demo]` (or import `database/schema.sql` in phpMyAdmin, then create a user with the CLI script).

## 2. Typical workflow
1. **Administration > Geography** - check regions, districts and add schools (codes such as `HGS001`).
2. **Exams & Subjects** - create the year, create the session (Main/Supplementary), assign subjects with maximum marks, set the pass percentage and the **grading scale**.
3. **Students** - register individually or **Import Students** (Excel/CSV). Each student is registered for an exam with a roll number.
4. **Enter Marks** (grid; Enter moves down) or **Import Marks** (Excel/CSV, columns = subject codes). Totals, percentage, grade and PASS/FAIL are calculated automatically.
5. **Results & Preview** - check any student's slip exactly as the public will see it. **Reports** - pass/fail statistics.
6. **Publish Results** - type PUBLISH to confirm. Marks lock. To correct anything, *Unpublish* (reason required, logged), fix, republish.

Marks cell codes: number = score, `A` = absent (counts as 0 but the subject maximum still counts), `-` = subject not taken, blank = pending. A result with any pending subject is "incomplete" and the student is told it is not yet complete.

## 3. Roles
| Role | Can do |
|---|---|
| Super Administrator | Everything, including users, backups, geography |
| Ministry Administrator | All national records: exams, subjects, grading, marks, publishing, reports, audit trail |
| Regional Officer | Students, marks and reports **only in their assigned region** |
| School Officer | Students, marks and reports **only for their assigned school** |

Students have no accounts: they can only open their own published result by roll number + year.

## 4. Import file formats
`students` (.xlsx/.csv): `roll_number, full_name, gender (M/F), school_code, date_of_birth (optional YYYY-MM-DD)`
`marks`: `roll_number, SOM, ARB, ENG, ...` (subject codes of that exam; blank = leave unchanged). Use *Validate only* first. Templates and a pre-filled marks sheet can be downloaded from the pages.

## 5. Reports and export
National performance, by region / district / school, subject analysis, top students, statistics by year. **Export Excel** produces a real `.xlsx`. **Export PDF** opens a branded print view - choose *Save as PDF* in the browser's print dialog (no PDF library needed on the server).

## 6. Security built in
- Passwords hashed with bcrypt (`password_hash`); strong-password policy; forced change on first sign-in for created/reset accounts.
- Role-based access control + data scoping (region/school) enforced in SQL on every query and on every write.
- All SQL uses real prepared statements (PDO, emulation off); all output HTML-escaped; strict Content-Security-Policy (no inline scripts); CSRF token on every form.
- Account lockout (5 failures -> 15 min), per-IP login limit, session regeneration at login, idle timeout (30 min), HttpOnly/SameSite cookies.
- **Rate limiting on the public portal**: failed roll-number guesses (8 per 15 min) and total lookups (25 per 10 min) per IP; identical message for "not found" and "not published".
- **No predictable URLs**: results are shown at `result.php?t=<random token>` that only works in the browser session that did the successful lookup; roll numbers never appear in URLs.
- Only published results are visible; unpublishing removes access immediately.
- **Audit**: every mark insert/change/status change (old value, new value, who, when, IP, source, reason) in `mark_audit`; logins, imports, publishing, user/exam/grading changes in `audit_logs`.
- Automatic backups: gzip SQL dump taken when an admin signs in if the last is older than 24 h, plus `php cron/backup.php` for a scheduled job. Last 30 kept in `storage/backups` (web access denied).
- `.htaccess` denies web access to `includes`, `config`, `database`, `storage`, `cron`, `tests`.

### Production checklist (VPS / cloud)
1. Install a TLS certificate (Let's Encrypt) and set `'force_https' => true` in `config/config.local.php`; if behind a proxy also `'trust_proxy' => true`.
2. Delete `install.php`; use a dedicated MySQL user with rights only on this database (not `root`); keep `'debug' => false`.
3. Apache: `AllowOverride All` for this folder. **Nginx** (no `.htaccess`): add
   `location ~ ^/(includes|config|database|storage|cron|tests)/ { deny all; }` and pass `*.php` to PHP-FPM.
4. Schedule the nightly backup (cron `0 2 * * * php /var/www/.../cron/backup.php`, or Windows Task Scheduler) and copy backups off the server.
5. Set `upload_max_filesize`/`post_max_size` >= 10M for large imports.

## 7. Things the Ministry must confirm before real use
- **Grading scale & pass mark**: shipped defaults (A>=80, B>=70, C>=60, D>=50, E>=40, F; pass 50%) are placeholders. Enter the Ministry's approved scheme per exam under *Exams > Configure*.
- **Districts list** is a starter set; verify/edit under *Geography*.
- **Emblem**: `assets/img/logo.svg` is a neutral placeholder - replace with the official logo (same file name, or edit `includes/layout.php`).
- Pass/fail rule is overall percentage >= pass mark. If the Ministry also requires minimum marks in specific subjects, that rule is added in `recompute_results()` (`includes/grading.php`).

## 8. Layout
`index.php result.php slip.php` public portal - `admin/` dashboard pages - `includes/` core (auth, grading, tabular, backup, layout) - `database/schema.sql` - `config/` - `storage/` backups & temp - `cron/backup.php` - `tests/http_smoke.sh` (end-to-end smoke test: `tests/http_smoke.sh http://localhost/somaliland-results admin 'password'`).

## 9. Performance
Tested with 300,000 students / 2.4 million mark rows on an untuned MariaDB: public lookup ~10 ms, admin lists 1-3 s, full recalculation of all results ~20 s, national subject report ~8 s. Results are pre-computed in `result_summaries` and re-calculated set-based, so large exams stay fast. Use a proper MySQL configuration (InnoDB buffer pool sized to RAM) on the production server.
