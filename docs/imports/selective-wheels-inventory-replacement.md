# AUTOSHOP-SELECTIVE-IMPORT-006 — inventory replacement

Implemented on the existing `main` branch. No commit, push, remote deployment or production import was performed.

## Audited paths and decisions

| Existing entry point | Decision |
| --- | --- |
| `deploy`, `deployment/remote.sh`, `.env.deploy.example` | Preserve clean-main/fast-forward checks, non-root SSH account, infrastructure, migrations, build, admin TTY and normal release flow. `--seed` now selects the explicit replacement command. |
| `ProductionSeeder`, `inventory:seed-production` | Remain an additive taxonomy allowlist. Ordinary seed commands cannot delete inventory. |
| `SelectiveWheelsVehiclesSeeder`, `inventory:import-selective` | Retain the additive draft workflow and existing CSV tools for historical compatibility. The seeder points operators to the replacement command for production. Replacement never invokes CSV synchronization. |
| `inventory:rebuild`, `VehicleImportService::rebuildDatabase`, `app:vehicles:import-real-inventory --clean` | Disable unsafe legacy full deletion paths. They could remove taxonomy/media without preserving lead history. There is one full replacement implementation. Non-clean legacy imports and image preparation remain available. |
| `inventory:prepare-images`, `VehicleImageProcessor`, `app:vehicles:process-images` | These convert source images and use older source/stock conventions. Do not use them for prepared WebP; copying verified bytes avoids reconversion. |
| `Vehicle`, `VehicleImage`, Filament uploads, `VehicleStorageService` | Reuse the local public disk, `main_image`, gallery rows and `large` → `medium`/`thumb` accessors. Paths remain `/storage/vehicles/...`. |
| Inventory, home featured vehicles, details/gallery | Remain database-driven. Home already falls back to recent available vehicles when none are featured. Details receive the VIN prop as required by the existing import contracts. No frontend redesign. |
| Migrations / relationships | `vehicle_images.vehicle_id` cascades; `leads.vehicle_id` uses SET NULL. Makes/models are restricted parents. Lead submissions reference leads. No migrations are necessary. |

## Source validation

The supplied source contains **25 vehicles, 2,104 gallery images, 6,312 WebP variants**. All records and variants passed local validation and were imported into an isolated PostgreSQL 18 database. The full dataset size is approximately 710 MiB.

Source fingerprint:

```text
c6747f2bd33ecdc6161e90f983a749459f40613533762fb4591b3035b32ad3e0
```

This is a source fingerprint, **not** a production plan approval token. The plan token also binds the current target catalogue/taxonomy and must come from a dry-run on that database.

`PreparedInventoryReader` reads every vehicle directory and blocks the whole operation if any entry is invalid. It checks required JSON/TXT files, required identity/price/year/make/model fields, VIN and stock uniqueness, alias conflicts, publication conflicts, manifest identity/order, exact variant filename sets, WebP headers and decoding, safe paths and SHA-256 hashes. JPEG/video/temp files are not imported. Manifest `sha256` values refer to original JPEGs; the importer computes its own hashes for the supplied WebP bytes.

All 25 original `model` values contain a trailing page-action artifact `Save`. The reader strips this exact suffix and reports 25 warnings; original inputs are not edited. `Truck`, `SUV/Crossover`, transmissions and unambiguous drivetrain values are normalized. Ambiguous `4WD/AWD` remains distinguishable and is not guessed to be AWD or 4WD. Original specification text is retained in features. Missing optional fuel/trim fields are not inferred.

Structured values in `record.json` take precedence; `info.txt` supplies missing specifications and title status. Identity VIN disagreement blocks import. `description.txt` supplies the detailed description; supplemental JSON sections/features are retained. The cleaner removes auction promotions, former seller contact details and financing ads while keeping damage, known flaws, loan/title restrictions, emissions limitations, modifications, equipment and service history. Long text is escaped and formatted for the existing sanitized details view. Editorial accuracy of the source descriptions still deserves human review.

## Commands

Validate input without connecting to any database:

```bash
php artisan inventory:replace --source=public/import-vehicles --dry-run --source-only --json
```

Read-only target preflight (works in production without write authorization):

```bash
php artisan inventory:replace --source=public/import-vehicles --dry-run --json
```

Review `errors`, `warnings`, existing/incoming counts and `plan_fingerprint`. Actual production replacement, run as the deployment/service account:

```bash
php artisan inventory:replace \
  --source=public/import-vehicles \
  --allow-production \
  --confirm-plan=PASTE_EXACT_TARGET_DRY_RUN_PLAN_FINGERPRINT \
  --json
```

Without `--confirm-plan`, an interactive invocation requires typing `REPLACE SELECTIVE WHEELS`. Noninteractive writes require the exact reviewed fingerprint. There is no `--force` bypass. `--report=/new/private/file.json` reserves a new report before any replacement; it never overwrites a file. Any validation/error returns a nonzero status. An unchanged catalogue returns `UNCHANGED` without new rows, media or backups. `--repeat` explicitly requests another replacement while still requiring all guards and approval.

All new rows have `available`, `is_active=true`, `price_on_request=false`, a publication timestamp and `is_featured=false`.

## Deployment

After reviewing, committing and pushing the intended code changes through the existing Git process:

```bash
./deploy --seed
./deploy --initial --seed
./deploy --seed --admin
```

The current worktree deliberately retains the user's existing input replacements; deployment's normal clean-worktree/origin checks still apply. New prepared input directories are ignored by Git. Already-tracked old input deletions remain existing worktree changes for the owner to review; no files were staged or discarded.

`DEPLOY_INVENTORY_SOURCE` optionally overrides the local default `public/import-vehicles`. Local PHP with dependencies and GD/WebP, SSH, GNU tar/find are required. No extra remote rsync installation is necessary, including on a first deployment.

The same `deploy` script validates the local source, creates a unique private remote `/tmp/autoshop-inventory-*` directory and streams an allowlisted tar archive over strict-host-key SSH. Only record/manifest JSON, info/description TXT and variant WebP files travel. Originals, videos, `.DS_Store`, temporary files and local deployment secrets do not. Full source hashes are compared after delivery; interrupted transfers cannot touch live inventory. Normal exit/failure removes the temporary upload. A retry uses a new namespace and verifies all bytes again.

The server performs normal infrastructure/code/dependency/migration/storage steps first, then validates the delivered source and confirms the exact server plan. `--initial --seed` therefore migrates before import. `--admin` still starts in a separate interactive SSH session after health checks. Plain `./deploy` never invokes an inventory importer or replacement.

Post-import checks include the storage checker, local-vhost HTTP requests for `/up`, home, Inventory, a newly imported vehicle detail URL and its actual WebP URL. If a post-replacement step fails, deployment attempts catalogue-only recovery from that operation's snapshot and runs `artisan up`; it still exits unsuccessfully and prints recovery results. If recovery itself is blocked, it reports that explicitly for manual attention. No blanket production database rollback is used.

## Atomicity, backup and recovery

1. Preflight checks source, target identity, schema/FKs, storage symlink, writable local disk and PostgreSQL backup executables. Production must match `config/selective_import.php`, including database, role, host and port. Unknown vehicle foreign keys block replacement.
2. New media is copied, checksummed and renamed to a unique immutable `vehicles/inventory-releases/<UUID>` namespace before any database row references it. Old URLs/files continue to work. No cross-filesystem move or shared-directory overwrite is needed.
3. A PostgreSQL REPEATABLE READ transaction takes SHARE ROW EXCLUSIVE locks on catalogue, taxonomy and leads, while allowing public reads. Source and plan are checked again. `pg_export_snapshot()` supplies the same pre-replacement snapshot to `pg_dump --format=custom`; `pg_restore --list` checks the archive. Connected DB configuration is used without putting passwords in argv/output.
4. A private backup contains `database.dump` (PostgreSQL), `restore.json` and checksummed copies of every currently referenced vehicle image and supported variants, including legacy `public/images` references. Existing legacy/shared media directories are also left in place. Missing/remote historical media blocks backup and deletion rather than silently losing it.
5. Before deletion, every linked lead receives the complete former vehicle attributes in `payload.inventory_history`, plus missing identity summary fields. The FK is detached; messages, IDs, customer data, lead submissions, users and audit/system tables remain intact. Only vehicle/gallery rows are replaced; taxonomy is reused or added.
6. Publication, mapped attributes, counts, gallery order, main photo, all three variant hashes and public symlink resolution are checked before COMMIT. Failure rolls back rows and lead payloads and removes unreferenced staged/new files. An ambiguous lost COMMIT response preserves possibly live media and the recovery snapshot.
7. Keep the newest three complete snapshots, including failed-attempt snapshots, with sortable microsecond IDs. Successful cleanup protects live releases and every retained snapshot's releases. It only prunes the replacement-owned namespace; legacy/shared uploads are not broadly deleted. The service itself needs no maintenance mode; deployment retains its existing maintenance window for the in-place code update and releases it on inventory-switch failure.

PostgreSQL backup clients must be compatible with the server version and available to the deployment account. Full dumps can include private customer data, so backups live under `storage/app/private/inventory-backups` with directory mode 0700 and files 0600, outside Git/public URLs. Account for the new media plus up to three backup copies and a database dump when provisioning free space. Very large catalogues or backups extend the write lock/maintenance period. SIGKILL/power loss can leave a recoverable unused namespace; a subsequent successful replacement prunes owned orphans.

Catalogue-only manual recovery, from the app directory, as the deployment account:

```bash
php artisan inventory:restore --backup=/absolute/path/from/import-report --dry-run
php artisan inventory:restore \
  --backup=/absolute/path/from/import-report \
  --allow-production \
  --confirm-plan=PASTE_RECOVERY_DRY_RUN_FINGERPRINT
```

Recovery validates backup media hashes and taxonomy identities, stages media in another immutable namespace, creates a backup of the current catalogue, and restores old vehicle/gallery rows atomically. It reattaches eligible historical lead links while preserving current payload edits, messages and leads created after import. Newer vehicle inquiries are retained with vehicle history. A stale plan or changed shared taxonomy blocks recovery. Do not restore the entire PostgreSQL dump over live data as a routine inventory rollback; the dump is a disaster-recovery artifact, while `inventory:restore` deliberately preserves independent/new customer data.

## Verification

- PHP unit/feature suite: **216 tests, 2,402 assertions, no failures; 4 skipped** (three pre-existing opt-in tests and the separate PostgreSQL integration). Includes 14 dedicated replacement tests covering mapping, publication, home/Inventory/details, photo variants/order, CLI/report guards, stale plans/source, invalid input/FKs, missing symlink, backup failure, injected halfway rollback, lead preservation, recovery/tampering and bounded retention.
- Separate real-data PostgreSQL 18 integration: **passed**, ordinary role `inventory_runner` with NOSUPERUSER/NOCREATEDB/NOCREATEROLE, isolated `selective_inventory_test` on localhost:55439. Imported the real 25/2,104 catalogue, verified dump checksum, idempotency, injected mid-import rollback, storage checker, snapshot recovery and historical lead reattachment. No production connection was used.
- Deployment suite: **23 tests passed**, including allowlisted delivery, failed/partial transfer, checksum/preflight/import failures, normal deploy with no import, initial/seed/admin ordering, HTTP smoke recovery and maintenance release even when recovery fails.
- `bash -n deploy deployment/remote.sh`: passed.
- Laravel Pint: changed PHP files formatted and checked.
- `npm run build`: passed. Two existing warnings reference absent background assets `/images/sections/msm-cta-road-800.webp` and `/images/sections/msm-cta-road.webp`; these unrelated assets were not changed.
- No migration or dependency/lockfile changes. Production `/admin`, email delivery and Nginx remain to be checked during the explicitly authorized deployment.

Reproduce the opt-in PostgreSQL test only on a **new disposable** database named `selective_inventory_test` at localhost:55439, with compatible `pg_dump`/`pg_restore` in PATH:

```bash
INVENTORY_PG_TEST_DATABASE=selective_inventory_test \
INVENTORY_PG_TEST_USER=inventory_runner \
php vendor/bin/phpunit --filter=VehicleInventoryPostgresTest
```

Default PHPUnit runs skip this opt-in test and use isolated SQLite. In this workstation the missing SQLite PHP extension was extracted into `/tmp` solely for verification, without installing it into the system or changing repository dependencies. Test runs supplied a nonsecret test APP_KEY and `APP_URL=https://selectivewheelspa.com`.

## Changed files

- `.gitignore`, `.env.deploy.example`, `deploy`, `deployment/remote.sh`
- `app/Console/Commands/ReplaceVehicleInventory.php`
- `app/Console/Commands/RestoreVehicleInventory.php`
- `app/Console/Commands/RebuildVehicleInventoryCommand.php`
- `app/Console/Commands/ImportRealVehicleInventoryCommand.php`
- `app/Services/VehicleInventoryReplacementService.php`
- `app/Services/Inventory/PreparedInventoryReader.php`
- `app/Services/Inventory/InventorySnapshot.php`
- `app/Services/VehicleImportService.php`
- `app/Support/PreparedVehicleDescription.php`
- `app/Http/Controllers/VehicleController.php`
- `database/seeders/SelectiveWheelsVehiclesSeeder.php`
- `tests/Feature/VehicleInventoryReplacementTest.php`
- `tests/Feature/VehicleInventoryPostgresTest.php`
- `tests/Deployment/test_deploy.py`
- `docs/audits/deployment-flags.md`, `docs/imports/selective-wheels.md`
- This document.
