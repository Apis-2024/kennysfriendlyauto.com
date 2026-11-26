# AUTOSHOP-SELECTIVE-IMPORT-004 — existing VIN synchronization

For the later name-based mode with VIN replacement, see [`--match-by-name` (AUTOSHOP-SELECTIVE-IMPORT-005)](selective-wheels-name-csv-sync.md). This document describes the unchanged behavior without that flag.

This is the mode for updating existing production inventory. It supersedes the earlier name-matching instructions **when `--sync-csv-fields` is supplied**. Matching uses normalized `Original Vin` only; `Our VIN` differences are diagnostic. Name differences do not prevent a unique VIN match, and names never provide a fallback. No vehicle is created, deleted, recreated or assigned another VIN.

## Server commands

Run from `/var/www/selectivewheelspa.com` with the normal deployment user and existing production environment. Input is `database/imports/selective-vehicles.csv`. This private input file is excluded from Git and must be transferred separately outside the web root.

First run the read-only check:

```bash
php artisan inventory:import-selective \
  --csv=database/imports/selective-vehicles.csv \
  --sync-csv-fields \
  --dry-run
```

Every selected row shows VIN, old/new price, stock and publication state, and `Action: UPDATE / UNCHANGED / CONFLICT / NOT FOUND`. `Updated` and `Activated` are actual writes, so remain zero in dry-run; `Planned` gives the intended counts. `Already up-to-date` counts existing rows whose target fields are already correct.

Dry-run makes no database or filesystem writes in this mode, including when `--report` is supplied. Inspect/capture console output through your terminal if needed. A valid plan returns exit code 0 with `Result: DRY_RUN`, rather than claiming applied SUCCESS. Invalid input, conflicts and missing VINs return nonzero and FAILED.

After reviewing a successful preflight, an authorized operator can run:

```bash
php artisan inventory:import-selective \
  --csv=database/imports/selective-vehicles.csv \
  --sync-csv-fields \
  --allow-production
```

The command prints the plan again and requires explicit confirmation. Strict actual PostgreSQL database/role/address/port verification remains unchanged. `--allow-production` alone does not confirm; noninteractive operation additionally requires the existing explicit `--yes` flag. Production seeding remains forbidden.

## Exactly what can change

- `price`: exact positive decimal from `final price`; currency/thousands separators removed without float arithmetic. `Orig Price`, `Final` and `record.json` prices are ignored.
- `stock_number`: string from `stock`, including prefix and leading zeros. CSV and database stock conflicts are checked case-insensitively after trimming.
- `price_on_request=false`: explicitly authorized by the dealer in the follow-up, because otherwise the public site hides the synchronized price.
- `is_active=true`, `status=available`, and `published_at` assigned when absent or future. An existing past publication timestamp is preserved.
- Laravel's normal `updated_at` timestamp when a record actually changes.

Sold, archived, deleted, pending and unknown statuses are blocking conflicts. `is_featured` is preserved. VIN, name, make/model, trim/features, mileage, descriptions, slug, gallery rows, main image and image files remain unchanged. The public Inventory and Vehicle Details controllers require both `is_active=true` and `status=available`; setting only `is_active` would be insufficient.

This mode needs only the CSV and existing database. It does not read `record.json`, inspect prepared directories, open/copy/reprocess images, or create makes/models. In particular, a missing prepared source directory does not block existing-record synchronization.

## Conflicts and recovery

The existing whole-batch preflight protection is retained: **any missing VIN or blocking conflict prevents all writes in the selected batch**. Missing entries are reported under `Not found`; ambiguous/duplicate VINs, bad prices, invalid/duplicate stock and protected statuses are reported under `Conflicts`. CSV duplicate VINs/stock numbers are checked across the full input before selecting rows.

For one reviewed match, add `--vehicle=<Original Vin>` to both the dry-run and subsequent authorized write. This flag selects an Original Vin row only; it does not accept `Our VIN` as a fallback in this mode. Do not silently edit VINs or match by title to resolve missing records.

After confirmation, before the first inventory write, the command saves a private recovery plan with vehicle IDs and previous values of every changed field. Default paths are unique files under `storage/app/private/selective-import-reports/`. The console prints plan/result paths. Alternatively supply `--report=<new writable JSON path>` for the write run; the plan is saved at `<path>.plan.json`. Existing report files are never overwritten.

After confirmation the importer revalidates and compares the approved plan. Each record is updated in a transaction, under the existing PostgreSQL table lock with a five-second timeout. Normalized VIN uniqueness, stock ownership, status and the complete record snapshot are rechecked. The write result is checked against the target values and original VIN before commit. Cancelled or altered saves roll back and cannot be reported as SUCCESS. Repeating a completed sync reports UNCHANGED without rewriting rows, timestamps or images.

A runtime failure rolls back the affected record; earlier committed records can yield PARTIAL. Preserve both JSON reports and reconcile only the reported IDs/fields. `Updated` counts committed changes, `Already up-to-date` counts verified no-ops, `Activated` counts committed publication changes, and `Failed` counts runtime failures. An existing record is never counted as synchronized merely because it exists.

## Input compatibility note

The attached CSV contains 25 vehicle rows. The local prepared catalogue contains 21 distinct VINs, of which only **4** occur in CSV `Original Vin`. This is a source-file comparison, not a query of the production database. A prior production report of “21 existing / SUCCESS” does not establish that all 25 CSV rows match those records.

The server dry-run is authoritative for actual existing matches. Missing VINs must be reported; this mode must not substitute the earlier 5 name matches or replace VINs with `Our VIN`.

## Verification

All tests use isolated databases. No production write, push or deployment was performed.

- New existing-VIN suite: **16 tests passed on SQLite, 135 assertions**. Tests cover allowed-field-only updates, public Inventory/details, preserved VIN/images/featured state, idempotent timestamps, no dry-run report writes, stock/VIN conflicts, no name/Our VIN fallback, protected statuses, malformed CSV, recovery before writes, stale-plan refusal, rollback, cancelled/altered saves and production protection.
- Complete PHP suite on in-memory SQLite: **178 passed, 3 PostgreSQL-only tests skipped; 2,111 assertions**.
- All importer/CSV suites on disposable PostgreSQL 17: **57 passed, no skips; 475 assertions**, including the new mode's confirmation/decline/noninteractive/explicit-yes flow, wrong database refusal and transaction behavior.
- Real CSV dry-run against a separate empty disposable SQLite database: **25 rows, 0 matched, 25 NOT FOUND, FAILED**, correctly avoiding a false SUCCESS. Database-file and input-CSV hashes stayed unchanged; no JSON report or recovery-plan file was created even with `--report` supplied. This deliberately empty test database is not the server inventory.
- Pint for the changed PHP files and `git diff --check`: passed. No frontend files changed; no frontend build was needed.
