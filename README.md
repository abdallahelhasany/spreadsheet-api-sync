# Spreadsheet ↔ API Sync

Two-way sync between a spreadsheet (CSV offline, Google Sheets optional) and an
API resource, with per-record change detection, conflict surfacing and
resolution, deletion-safe semantics, and a full sync log.

Laravel 13 · PHP 8.3 · sqlite (demo) · Blade + hand-built CSS.

## What it does

- A **sync profile** maps spreadsheet columns to API fields and names a key
  column that matches records across the two sides.
- The profile remembers the **last synced state of every record** (a
  fingerprint per side plus the common snapshot). On each run the engine
  compares the current sheet and API against that state and detects: rows
  added, edited or deleted on either side.
- A record changed on **both** sides since the last sync is a **conflict**:
  nothing is overwritten. The conflict page shows both versions side by side
  (with the fields that differ highlighted) and resolves with *sheet wins*,
  *API wins*, or a **manual merge** written to both sides. While a conflict is
  open the record is frozen and later runs skip it instead of duplicating the
  conflict.
- **Deletions never resurrect**: a row deleted on one side is removed from the
  other on the next run. The only way a deleted record comes back is an
  explicit conflict resolution choosing the surviving side.
- Every run produces a **report**: created / updated / deleted per side,
  conflicts, skipped (with the sheet row numbers and the reason), and a full
  per-record log. Re-running an unchanged sync changes nothing — zeroes across
  the report.
- Rows that fail validation (empty key, missing required field, duplicate key)
  are **skipped and reported with their row number**; the rest of the sheet
  still syncs.
- Runs are **manual** (button or `php artisan sync:run {id}`) or **scheduled**
  (`schedule_interval_minutes` on the profile, picked up by `sync:run-due`,
  which is registered with the scheduler every minute).

## Adapters

Both sides sit behind small interfaces (`App\Services\Sheets\SheetAdapter`,
`App\Services\Apis\ApiAdapter`); the engine only talks to the interfaces.

| Driver | Class | Notes |
|---|---|---|
| `csv` | `CsvSheetAdapter` | Local CSV file; uploads stored under `storage/app/sheets`. Writes are atomic (temp file + rename). Row 1 is the header; log row numbers are real sheet row numbers. |
| `google` | `GoogleSheetsAdapter` | Same interface over the Sheets v4 REST API (read values, update row, append, delete dimension). |
| `fake` | `FakeApiAdapter` | In-database store per profile — the “other system” for the demo, editable from the profile page. |
| `http` | `HttpApiAdapter` | Real HTTP client: `GET {base}{path}` (array or `{"data": [...]}`), `POST`, `PUT {path}/{key}`, `DELETE {path}/{key}`, optional Bearer token. |

### Google Sheets setup

1. Create a Google Cloud project, enable the **Google Sheets API**.
2. Create OAuth credentials (or a service account + share the sheet with it)
   and get an access token with the
   `https://www.googleapis.com/auth/spreadsheets` scope.
3. On the profile, choose the `google` sheet driver and fill in the
   spreadsheet ID (from its URL), the tab name, and the token.
4. Row numbers map to real sheet rows: row 1 is the header, data starts at 2.

The app ships without any Google credentials; the CSV driver is fully offline.

### Trying the HTTP adapter offline

Every profile also serves a small real REST API over its fake store:

```
GET    /api/sandbox/{api_token}/records
POST   /api/sandbox/{api_token}/records
GET    /api/sandbox/{api_token}/records/{key}
PUT    /api/sandbox/{api_token}/records/{key}
DELETE /api/sandbox/{api_token}/records/{key}
```

The seeded profile “Products over HTTP (sandbox)” points its HTTP adapter at
this endpoint (base URL `APP_URL`, path `/api/sandbox/{token}/records`), so the
real HTTP round trip is exercised without any external service.

## Architecture

- `App\Services\Sync\SyncEngine` — the diff/apply algorithm (fingerprint
  comparison, conflict creation, deletion propagation, run report).
- `App\Services\Sync\ResolveConflict` — applies sheet/api/merge resolutions,
  including delete-vs-edit conflicts.
- `App\Services\Sync\CanonicalMapper` — sheet column ⇄ API field translation
  and per-row validation.
- `App\Services\Sync\AdapterFactory` — driver resolution.
- Form Requests validate profile creation and conflict resolution;
  `SyncProfilePolicy` scopes every page and action to the owner (admins see
  everything); state changes persist in one transaction per run.

## Setup

```bash
composer install
cp .env.example .env   # DB_CONNECTION=sqlite, DB_DATABASE=database/database.sqlite
touch database/database.sqlite
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Seeded logins (password `password`): `admin@sync.test` (admin),
`member@sync.test` (member). The seeded “Product catalogue” profile has already
run once, so both sides start in step; edit the CSV or the API records and run
again to watch detection, or edit both sides of the same row to get a conflict.

For scheduled syncs run `php artisan schedule:work` (or register
`* * * * * php artisan schedule:run` in cron).

## Tests

```bash
php artisan test
```

45 feature tests cover: creation both directions, edits each way, both-edited
conflicts (and identical edits not conflicting), every resolution mode,
edit-vs-delete conflicts, deletion without resurrection, idempotent re-runs,
mapping and row validation with row numbers, the sync log, the HTTP adapter
(via `Http::fake`), the sandbox API end to end, scheduling, and the policies.
