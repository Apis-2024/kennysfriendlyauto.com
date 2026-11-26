# Selective Wheels prepared inventory import

For the current 25-vehicle complete replacement and `./deploy --seed`, use [inventory replacement and recovery](selective-wheels-inventory-replacement.md). The workflows below are retained additive/CSV tools; they are not required after replacement.

For name-based synchronization of existing records with VIN replacement from CSV `Original Vin`, see [`--sync-csv-fields --match-by-name`](selective-wheels-name-csv-sync.md).

To update existing production vehicles by CSV `Original Vin`, use [`--sync-csv-fields`](selective-wheels-vin-csv-sync.md). The default draft importer below deliberately skips existing VINs and does not synchronize them.

For CSV price/stock synchronization and automatic publication by vehicle name, see [CSV sync server handoff](selective-wheels-csv-sync.md). That opt-in mode uses the dealer's later name-matching and Our VIN instructions; the draft-only behavior documented below still applies when `--csv` is omitted.

## Audit and mapping (before implementation)

The current schema, models, public controllers, Filament form, existing importers and seeders were inspected. No migration is required. Existing importers expect different source formats and may rebuild inventory or convert images; this importer is independent of those destructive flows. No Vehicle factory exists.

| Source | Laravel | Transformation |
|---|---|---|
| year | year | required integer, 1900 through next year |
| make / model | vehicle_make_id / vehicle_model_id | case-insensitive name lookup, scoped model; slug fallback; create if absent |
| title; trim | name; features | title (or year/make/model/trim); trim retained as labeled specification |
| vin | vin | trim, uppercase, 17 VIN characters excluding I/O/Q; identity lookup |
| stock | stock_number | nullable string; conflicts reject vehicle |
| price_usd | price / price_on_request | USD decimal; absent/zero => null / true; auction sale_amount_usd is never retail price |
| mileage_mi | mileage | nonnegative integer miles |
| body_type / body_style | body_type | existing lowercase filter keys; unknown codes retained in features, null filter |
| transmission | transmission | automatic/manual/cvt; unverified numeric codes retained in features |
| transmission_details | features | original specification |
| drivetrain | drivetrain | fwd/rwd/awd/4wd; unverified numeric codes retained in features |
| fuel_type | fuel_type | existing filter keys; unknown stays null |
| engine, exterior_color, interior_color | same fields | nullable strings |
| description or sections | description | cleaned English paragraphs, escaped then existing HTML sanitizer |
| installed_equipment, factory_options | features | flat label objects with group prefix; exact deduplication within group |
| sections.equipment and factual sections | description | retain equipment, flaws, modifications, service and ownership attribution |
| manifest.photos + site_photos | main_image / images | source identity exclusions; ordered WebP variants copied to public disk |
| auction_status and seller data | none | never used as publication status or dealership identity |
| videos, sections.videos | none | ignored completely |

Priority: record.json fields are authoritative. info.txt is an exported human-readable duplicate with source contacts, auction status and videos; it is intentionally not a fallback. Missing retail prices must be reviewed. manifest.json is authoritative for prepared file paths and source mapping; site_photos determines publication order when present. All site_exclusions categories, and mileage category in photos, exclude original source identities. Conflicting mappings fail closed. All three variants must exist and be actual WebP images. Production rejects a missing/invalid variant during preflight; the legacy local service skips incomplete photos with warnings. No remaining photos rejects a vehicle.

New records are draft, inactive, not featured, unpublished. Existing normalized VINs are always skipped, including manually edited vehicles. There is no update flag. Numeric source enum codes have no dictionary in the prepared data: they are not guessed; raw values are retained as labeled specifications and reported for review. No financing, warranty or condition promises are generated.

## Usage

The command prints a preliminary human-readable report, then a final report after writes, and returns nonzero on any error. `--report=/new/path.json` saves the JSON report without overwriting an existing file. Command preflight errors block the entire import before writes. Runtime failures are isolated per vehicle; other validated vehicles may complete. The underlying local/testing service retains its legacy per-vehicle partial-import behavior. `photos` counts accepted gallery images (each has three files), not video or excluded images. `valid` counts validated new records; existing VINs increment `skipped` before reading image data. Dry-run performs database reads but no writes or file copies.

For a separate, explicitly local SQLite sandbox (do not point these commands at production):

```bash
touch /tmp/selective-wheels-import.sqlite
APP_ENV=local DB_URL= DB_CONNECTION=sqlite DB_DATABASE=/tmp/selective-wheels-import.sqlite php artisan migrate --force
APP_ENV=local DB_URL= DB_CONNECTION=sqlite DB_DATABASE=/tmp/selective-wheels-import.sqlite php artisan inventory:import-selective --dry-run
APP_ENV=local DB_URL= DB_CONNECTION=sqlite DB_DATABASE=/tmp/selective-wheels-import.sqlite php artisan inventory:import-selective
```

Append `--vin=7SAYGDEF4RF154358` to select one VIN or `--source=/absolute/prepared/directory` to override the source. Seeder alternative: `php artisan db:seed --class=SelectiveWheelsVehiclesSeeder` with the same local SQLite environment. The Seeder is deliberately absent from DatabaseSeeder. Production seeding remains forbidden even with `db:seed --force`. Authorized production import uses only the protected command described below; there is no publishing flag.

Publication is an independent, manual admin action: review price, specifications, description and photos, then set Available and Active. Featured remains a manual setting. The public storage symlink must already be configured (`php artisan storage:link` on the intended local installation). No source image is changed. There is no transcoding, image processing, video download or video copy.

## Verification on 2026-11-06

Real source validation and import ran against SQLite `:memory:` with a separate temporary public disk, then both were discarded. The working application database was never used for writes. See `selective-wheels-verification.json` for the complete per-directory warning list and actual counters.

- Discovered and validated: 21 vehicles, no duplicate source VINs.
- First import: 21 draft vehicles, 8 makes, 16 models, 1,917 gallery images.
- Checked existence of all 5,751 copied variant files and main-image accessor resolution.
- Second import: 21 skipped VINs, zero created, zero extra photos, no errors.
- 91 warnings: 63 unverified source enum values, 21 missing retail prices, 7 site photo references absent from the prepared manifest. Missing source photos: Ford Raptor 2019 `065.jpg`; Corvette 2020 `039.jpg`; Silverado 2021 `033.jpg`; CT4-V 2022 `123.jpg`; Escalade-V 2024 `027.jpg`, `028.jpg`; Ranger 2024 `050.jpg`. These references are skipped, never guessed by output number.
- Raw enum codes remain in `features`; body/transmission/drivetrain filters for these numeric source values remain null pending a verified dictionary. Fuel remains null when not provided. This is a data-review limitation, not a claim that those fields were decoded.
- Full PHPUnit suite: 127 passed, 1,634 assertions, including 13 new import tests. Coverage includes malformed input, partial failures, rollback after file copy, exclusions with renumbered photos, all variants, no video copies, preservation of admin changes and unrelated vehicles, production write refusal, and Inertia Inventory/Details responses after explicit test-only publication.
- Pint passed on changed PHP files. No frontend build required: no frontend source changed.
- HTTP tests verify Inertia payloads and model URLs; no browser visual review or real web-server HTTP fetch was performed.

## Files

- `app/Services/SelectiveWheelsVehicleImporter.php`: validation, mapping, reports, transaction and isolated file cleanup.
- `app/Support/ImportedVehicleDescription.php`: deterministic sentence cleanup and safe HTML formatting through existing sanitizer.
- `app/Console/Commands/ImportSelectiveWheelsVehicles.php`: dry-run, source and VIN selection, JSON console report.
- `database/seeders/SelectiveWheelsVehiclesSeeder.php`: thin command entry, not globally registered.
- `app/Models/Vehicle.php`, `app/Models/VehicleImage.php`: URL generation explicitly uses the same public disk as existence checks, including custom disk URLs when the default disk is private.
- `tests/Feature/SelectiveWheelsImportTest.php`: isolated database and filesystem integration tests.
- This mapping/usage report and `selective-wheels-verification.json`.


## AUTOSHOP-SELECTIVE-IMPORT-002 — controlled production PostgreSQL import

Implemented locally on 2026-11-06. No production connection, deployment, environment change, commit or push was performed for this task.

### Original restriction and new authorization

The original `SelectiveWheelsVehicleImporter::run` permitted writes only in `local/testing` on SQLite. Removing that check alone would have made the seeder and unconfirmed commands unsafe. The existing importer now supports local/testing SQLite and PostgreSQL; production writes require an explicit authorization passed by the command after preflight and confirmation.

Production execution requires **all** of:

1. `--allow-production` for any database/image write. `--yes` without this flag fails, including outside production. Dry-run needs neither flag.
2. A successful read-only preflight of the selected catalogue, including JSON/VINs/source duplicate VINs, stock conflicts, required fields, numeric bounds compatible with PostgreSQL, make/model slug conflicts, photo mapping/exclusions, actual WebP variants and writable/searchable destination ancestors.
3. Verification of the **live connected** PostgreSQL database name, role, server address and port, as well as the resolved connection host/port. `config/selective_import.php` pins the independent expected identity: database and role `selective_wheels`, loopback address, port 5432. These values were confirmed from this project's existing deployment configuration, not from a production connection. Connection credentials and DB_URL are never printed. SQLite, another database/role/host/port, staging and unsupported environments cannot bypass this guard.
4. Interactive confirmation (default **No**), or explicit `--yes`. `--no-interaction` alone cannot confirm. The complete preflight report and verified database/role are shown before the question.
5. A second complete preflight after confirmation. Any production preflight error stops all writes. Do not change APP_ENV/DB_CONNECTION to bypass a failure; review deployment identity if infrastructure has legitimately changed.

Only existing Eloquent/Query Builder/transactions/filesystem APIs are used. No migration, DDL, privilege change, truncation, deletion of existing vehicles or vehicle `updateOrCreate` was introduced. Make/model dictionaries use lookup/firstOrCreate and never overwrite existing values. A conflicting slug is rejected rather than silently attaching to a differently named dictionary entry.

### Operator commands after an approved deployment

Run as the established application/deployment account from `/var/www/selectivewheelspa.com`, with the application's normal PostgreSQL configuration and cached config. Verify backups, source data, target identity and existing public/storage symlink before starting. This document does not authorize deployment or production execution.

Read-only preflight:

```bash
php artisan inventory:import-selective --dry-run
```

The single normal production import command:

```bash
php artisan inventory:import-selective --allow-production
```

It prints preflight, asks for confirmation, rechecks, then imports. For an explicitly authorized automated run only:

```bash
php artisan inventory:import-selective --allow-production --yes
```

Optional selection and report (use a **new**, private report filename in an existing writable directory):

```bash
php artisan inventory:import-selective --allow-production \
  --vehicle=1FTFW1RG0RFA12345 \
  --report=/tmp/selective-import-reviewed-run.json
```

`--vin` remains a compatibility alias for `--vehicle`; conflicting aliases fail. `--source` remains available. `--report` never overwrites existing files. A report-write failure returns nonzero even if some vehicles were already committed: inspect the console result and database before retrying. No report file is written unless explicitly requested. Identity/access failures are displayed on the console and fail before import.

The seeder remains available in local/testing, absent from DatabaseSeeder. Production `db:seed --class=SelectiveWheelsVehiclesSeeder --force` remains explicitly forbidden; it cannot inherit the command's production authorization.

### Existing records, files and failure recovery

VIN comparison trims/uppercases existing values. Existing VINs are reported with a reason and skipped before parsing image data; prices, descriptions, statuses, main images and galleries remain untouched. PostgreSQL writes take a per-vehicle transactional `SHARE ROW EXCLUSIVE` lock on vehicles and recheck normalized VIN while holding it. This serializes import/vehicle writers, including another importer; public reads remain available. A five-second lock timeout returns a per-vehicle failure instead of waiting indefinitely. Large galleries can temporarily delay other inventory writes, so schedule imports away from admin inventory editing.

Each new vehicle has its own transaction and random namespace:

```text
vehicles/selective-import/<normalized VIN>/<UUID>.staging/
vehicles/selective-import/<normalized VIN>/<UUID>/
```

The existing photo ordering/exclusions and all thumb/medium/large variants are preserved. Prepared WebP files stream into staging; an atomic rename on the same local public disk promotes the complete directory before commit. Rows reference the final large path; the existing model URL logic resolves all variants through the public disk. No video file is opened, copied or converted. Source files are never removed or modified. Remote public disks are refused because this workflow requires local atomic promotion.

Ordinary exceptions roll back the current vehicle, its image rows and any dictionaries created in that transaction. Cleanup targets only the current UUID staging/final namespace, after checking for database references. It never deletes an older import or admin upload. If commit acknowledgement/database access is uncertain, files are preserved for manual reconciliation; cleanup failures are reported rather than concealed. A filesystem and a database do not form one atomic transaction: SIGKILL/power loss can leave an unreferenced UUID directory. No broad automatic cleanup is run.

For **PARTIAL/FAILED** or an interrupted process:

1. Save the console/JSON report. Identify failed VINs and exact UUID paths; do not delete or reset the successful imports.
2. Verify database state for each VIN and image path. After uncertain commit, restore connectivity first; never assume rollback from a network error.
3. Existing committed VINs are safe to leave and will be skipped. If files are complete but a VIN exists, retain its referenced directory. For stale `.staging`/orphan UUID directories, confirm there is no active importer and no vehicle/image reference before manually removing only that exact directory. Never remove the VIN parent, shared storage, source images or another UUID namespace.
4. Correct input/permissions, repeat `--dry-run`, then rerun the protected command (optionally for one `--vehicle`). Existing vehicles remain unchanged; missing VINs are imported as new inactive drafts. Automatic retry cannot repair an already existing vehicle's missing images; reconcile those manually through the established admin/storage workflow.

New records remain `status=draft`, `is_active=false`, `is_featured=false`, `published_at=null`. Publication and pricing remain a separate admin decision.

### Report semantics

Discovered counts directories in the source; `filtered` in JSON counts directories omitted by the VIN selector. `valid`/`photos` count validated new vehicles/gallery entries, not already existing VINs. `images_copied` counts actual committed **variant files** (three per gallery image), zero on dry-run. `images_excluded` counts distinct original image identities named by exclusion rules per validated record, even when already omitted from the prepared publication manifest. `skipped_existing`, `skipped_invalid`, `failed`, `skipped_records`, `warnings` and `errors` distinguish pre-existing data, bad input and runtime failures. Result is SUCCESS with no errors, PARTIAL with errors and some created records, otherwise FAILED. A refusal/preflight failure returns nonzero; an all-existing catalogue is a successful no-op.

Existing source policy is unchanged: record.json is machine authority, manifest.json supplies image mappings, info.txt is a human-readable reference export and is **not** parsed as a fallback. Unknown enum codes, missing retail prices and site_photos references absent from manifest remain visible warnings under the established source contract. Missing actual required variant files are blocking in production. Review warnings in admin before publication; no prices/specifications are invented.

### Verification

- Full PHP suite, SQLite: **144 passed, 3 skipped, 1,838 assertions**. The three skips are production-PostgreSQL-only scenarios, executed separately below.
- Import suite on a fresh disposable PostgreSQL **16.15** at local loopback port 55439: **23 passed, 184 assertions**, including confirmation/decline/noninteractive refusal, verified/wrong database, production seeder refusal, idempotent production import, immutable existing attributes/gallery, missing variants, rollback/staging cleanup, no DDL, paths, no video copies, dry-run/report/permission checks. No production database was used. Only the tests override the expected identity to the disposable database; the shipped config remains pinned to deployment identity.
- Pint on the changed PHP files: **PASS**. `git diff --check`: **PASS**.
- Real catalogue command dry-run on that empty disposable local PostgreSQL: **21 discovered, 21 valid, 0 created, 0 skipped existing, 0 invalid, 0 failed, 1,917 gallery photos checked, 0 variant files copied, 227 excluded identities, SUCCESS**. **91 warnings**, matching the previous source-data limitations. JSON evidence was saved to `/tmp/sw-import-real-dry-run-final.json`; console to `/tmp/sw-import-real-dry-run-final.txt`. No image files were copied during this check.
- No frontend code changed; no frontend build was necessary for this PHP-only change. No live production import, production readiness probe or deployment was performed.

Changed files: `app/Services/SelectiveWheelsVehicleImporter.php`, `app/Console/Commands/ImportSelectiveWheelsVehicles.php`, `database/seeders/SelectiveWheelsVehiclesSeeder.php`, `config/selective_import.php`, `tests/Feature/SelectiveWheelsImportTest.php`, and this document.
