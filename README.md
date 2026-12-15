# BDOZ (PHP port)

Plain PHP 8.1+ port of the Flask "Best Data Offer Zone" app. No Composer, PDO, MySQL in
production (StormerHost / cPanel), SQLite for local development. Intended to
reuse the Flask app's database schema; compatibility remains to be verified.

**Work in progress:** feature, schema and visual parity with the Flask application
have not been verified. Do not use this port for live payments or production data
until the missing integrations and data compatibility have been tested.
API-key and webhook settings, data ordering, and selected read-only public API
endpoints are available. Checker and SMM ordering, API withdrawals, and
outgoing webhook delivery have not yet been ported.

Run the schema migrator before using the data-order API. A provider timeout or
ambiguous response leaves an order on hold and returns HTTP 202 with its
reference; clients must check its status rather than submit it again.

For a restored Python database, `php bin/migrate_additional_tables.php
--database=STAGING_DATABASE` checks the target without changing it. After backing up
and verifying the isolated staging database, repeat with `--apply` to create only the
six newer PHP tables. The command refuses to proceed if any target table already
exists. MySQL/MariaDB DDL is not transactional; if it stops after creating tables,
review the reported changes before retrying. This does not resolve other schema,
data, or feature compatibility gaps; do not use it as approval for a live cutover.

## Run locally

```powershell
Copy-Item .env.example .env
C:\php\php.exe bin\migrate.php
C:\php\php.exe -S 127.0.0.1:8000 -t public public\router.php
```

The router script serves existing static files directly and forwards all other paths, including
dotted URLs such as `/manifest.json` and password-reset tokens, to the front controller.

To use database backups, set `DB_BACKUP_DIR` in `.env` to an absolute, private directory outside
the public website. Backups are not scheduled by the application: configure the hosting provider's
cron/task scheduler to run `php /path/to/bin/backup.php` at the desired interval. The backup page
does not verify that schedule or test restores. Downloads are compressed but not encrypted.

For Frog SMS, configure `WIGAL_USERNAME`, `WIGAL_API_KEY`, and an approved
`WIGAL_SENDER_ID` privately on the server. An accepted response means the message
was queued, not necessarily delivered.

## Seasonal prices and music

Run `php bin/migrate.php` on the intended database before serving the updated site;
seasonal music, seasonal prices and USSD orders require its tables. On **My Prices**,
administrators can save separate Christmas, New Year and New
Month agent, API and customer prices and manually enable one season. Empty fields use
regular prices; turning seasonal pricing off restores regular prices without changing
them. Provider/base costs and agent-owned selling prices are not overwritten. Seasonal
pricing is independent of the visual theme.

USSD buyers confirm and pay the selected vendor's customer price. A confirmation is
valid for ten minutes and can be used once; price changes after confirmation do not
change its charge. Quotes older than one day are removed when another confirmation is
created. Agent sellers receive their margin when delivery is confirmed. If
delivery is subsequently reversed, the margin is reversed too, which can make a
commission balance negative if it was already withdrawn.

Admins can upload and remove MP3s under **Seasonal Music** in the admin sidebar
or from **Branding & Theme**. Upload
at least five tracks per season to build each playlist. Only upload recordings you
have permission to host and publicly play. Files are publicly accessible and stored
in `public/uploads/seasonal-music`; include them in backups and deployments.
The host needs PHP's `fileinfo` extension and upload/post limits large enough for
the chosen files (the application limit is 20 MB per track). The music player
appears when the active visual season has tracks, and playback begins only on request.
No recordings are bundled.

## Layout

```
public/            web root (index.php front controller, .htaccess, assets/)
app/Core/          framework: App, Router, Request, Response, View, DB, Session, Auth, Middleware, Settings, Env
app/Controllers/   one class per feature area, methods take (Request $req)
app/Services/      provider/payment/SMS/e-mail clients and business logic (ports of app/services/*.py)
app/helpers.php    e(), url(), csrf_field(), view(), redirect(), money(), dt(), setting() ...
routes/modules/    NN_name.php, each `return function (Router $r): void { ... };`
views/             PHP templates; views/layouts/{base,dashboard}.php
database/schema/   NN_name.sql, MySQL style, idempotent (CREATE TABLE IF NOT EXISTS), applied by bin/migrate.php
bin/               CLI scripts (migrate, cron jobs such as poll_orders)
```

## Conventions (all modules must follow)

* URLs, HTTP methods, form field names, JSON response shapes and status codes match the Flask app exactly.
* Controllers return `Response`, an HTML string, or an array (JSON). Use `view('dir/page', $data, 'layouts/dashboard')`.
* Escape every dynamic value in templates with `e()`. Every POST form contains `<?= csrf_field() ?>`.
  Webhooks and API-key endpoints use the `nocsrf` middleware and must authenticate themselves.
* Middleware: `auth`, `admin`, `guest`, `nocsrf`. Add more with `Middleware::register()`.
* All SQL uses prepared statements through `App\Core\DB`. Never interpolate user input.
* Money: DECIMAL columns, handle as strings/`bcadd`-style or round(…, 2); wallet changes happen inside `DB::transaction()`.
  Credit/debit paths must be idempotent for webhooks and double-submits (lock the row with `SELECT … FOR UPDATE` on MySQL).
* Times are stored in UTC (`DB::now()`); display with `dt()`.
* Secrets and provider keys come from `.env` via `Env::get()`; never hard-code. Admin-editable values (brand name,
  colours, prices, switches) live in `site_config` through `Settings::get/set` (key ≤100 chars, value ≤200 chars).
* Brand name, logo and colours are never hard-coded in views: use `setting('brand_name')` and the CSS variables
  (`--c-primary`, `--c-accent`, `--c-bg`, `--c-surface`, `--c-text`).
* Schema: MySQL syntax, `id INTEGER NOT NULL AUTO_INCREMENT PRIMARY KEY`, `CREATE TABLE IF NOT EXISTS`, indexes as
  separate `CREATE INDEX IF NOT EXISTS`... (SQLite-compatible subset: no ENUM, no ON UPDATE, no inline KEY).
  Booleans are `BOOLEAN`, money `DECIMAL(12,2)`, timestamps `DATETIME`.
* Legacy Flask password hashes (scrypt/pbkdf2) are verified by `PasswordHasher` and upgraded to bcrypt on login.

## Verifying a module

```powershell
$env:DATABASE_URL='sqlite:///storage/dev_<name>.sqlite'; C:\php\php.exe bin\migrate.php
C:\php\php.exe -l path\to\file.php
C:\php\php.exe tests\smoke.php
C:\php\php.exe tests\api_keys_test.php
```

The smoke test uses a uniquely named temporary SQLite database and checks
parameterless GET routes for server errors. It does not verify complete route
coverage, successful page rendering, POST flows, or external integrations.
Some older service tests, including `pmu_services_test.php` and
`storefront_services.php`, use `DATABASE_URL` directly and insert test records;
point them at a freshly migrated disposable database, never the development or
production database.
The polling endpoint returns HTTP 503 when neither `POLL_SECRET` nor
`ELSBEE_API_KEY` is configured; the smoke test uses a test-only polling secret.

The PHP storefront application page supports applications and shop branding;
shop-agent membership management is not yet available there. The admin order
health lookup shows stored statuses, not live provider checks. SMS broadcasts
target approved agents and subagents, and are queued for the order poller;
provider acceptance is not proof of delivery. Use `php tests\admin_tools.php`
to verify these routes and workflows against a temporary SQLite database.

Admins can view sample storefront home and tracking designs from Storefront
Applications. The preview does not create a shop or accept orders; live shop
checkout and tracking routes are not yet implemented. Provider wallet balances
are shown on the admin dashboard when the corresponding provider API credentials
and connection are working; an unavailable balance is not treated as zero.
