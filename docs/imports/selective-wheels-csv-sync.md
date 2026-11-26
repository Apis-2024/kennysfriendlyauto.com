# Selective Wheels CSV synchronization

**For AUTOSHOP-SELECTIVE-IMPORT-004 and existing production inventory, use [the `--sync-csv-fields` VIN-only runbook](selective-wheels-vin-csv-sync.md).** That mode uses `Original Vin`, never changes VIN and never creates records. The name-matching mode described below is the earlier opt-in behavior without `--sync-csv-fields`.

## Server handoff

Prepared on 2026-11-06 for `/var/www/selectivewheelspa.com`. No production write, deployment, push, commit or branch change was performed.

The existing `inventory:import-selective` command and importer now support `--csv`. Without that option, the existing draft-only import and skip-existing-VIN behavior remain unchanged. No database migration or frontend build is required.

The dealer's later instruction supersedes the original VIN-matching specification:

- Match CSV `Name` to the existing database vehicle name or prepared `record.json` title. Case, punctuation and word order are normalized. All words, the year and trim must agree; similar models from different years are conflicts. Ambiguous names are rejected.
- Use `Our VIN` when populated, otherwise `Original Vin`, normalized with uppercase and trim. VIN differences are reported. Existing VIN changes are allowed only for the unique name match, with the previous value in the recovery plan. The selected VIN must be valid and must not belong to another vehicle.
- Take price exclusively from `final price`, as an exact positive decimal string. Ignore `Orig Price`, `Final` and the prepared retail price in this mode.
- Take stock from `stock`, preserving its prefix and leading zeros. Reject duplicate names, selected VINs and stock numbers across the full CSV, including when selecting one vehicle. Check stock uniqueness against the database case-insensitively.

Existing records update only `vin`, `price`, `price_on_request=false`, `stock_number`, `status=available`, `is_active=true` and the publication timestamp when missing/future. Existing names, slugs, descriptions, specifications, features, featured flags and images are preserved. Only draft/available records qualify; sold, archived, pending, deleted and unknown statuses are protected.

New records use the same prepared-record importer, photo exclusions, WebP variants, transaction and staging/promotion logic. They publish immediately without being featured. Existing galleries are verified without rewriting them. Missing or invalid images block the corresponding vehicle. Files outside the selected CSV remain untouched. Video is never imported.

## Input document

Local input: `database/imports/selective-vehicles.csv`, copied unchanged from `Heritage Motors (Cars and Bids) - Heritage Vehicles(2).csv`. It is deliberately excluded from Git and resides outside `public/`, because the source includes internal notes and source prices. **Transfer this file separately to the same server path**; it will not arrive through Git. Do not upload it into the web root.

The file has 25 vehicle rows, followed by empty/decorative rows. Only rows with values in the five mapped columns count as vehicle rows. A partly populated mapped row is validated and cannot disappear silently. UTF-8/BOM, CRLF, quoted commas and quoted multiline fields are supported; invalid quoting, row widths, missing/duplicate required headers and empty inventory are rejected before writes.

## Run on the server

Run from `/var/www/selectivewheelspa.com`, using the normal deployment user and production environment. Keep the existing production database identity configuration and environment intact.

First create a private report directory and run the complete read-only preflight:

```bash
mkdir -p storage/app/private/selective-import-reports
php artisan inventory:import-selective \
  --csv=database/imports/selective-vehicles.csv \
  --dry-run \
  --report=storage/app/private/selective-import-reports/csv-preflight.json
```

Report paths must be new. Choose a fresh filename on subsequent runs. The command prints each proposed change with old/new values and explains every conflict. Dry-run does not write inventory, dictionaries or image files; `--report` writes only the requested report.

**Any preflight conflict blocks the entire selected batch**, preserving the existing production fail-closed policy. Resolve all conflicts before a full import. To process a reviewed, unambiguous subset, select one CSV row with `--vehicle=<selected CSV VIN>` and run its dry-run first. `--vehicle` is only a row selector in CSV mode; matching still uses the name. It also accepts that row's `Original Vin` when `Our VIN` differs. Duplicate CSV identities are checked before filtering.

For example, this selects the exact 2024 Raptor R name match despite the different prepared VIN:

```bash
php artisan inventory:import-selective \
  --csv=database/imports/selective-vehicles.csv \
  --vehicle=1FTFW1RJ9RFB38480 \
  --dry-run
```

After a successful reviewed server dry-run, the operator may run the same selected row with `--allow-production` in place of `--dry-run`, then confirm the preview. This does not process the other CSV rows.

After reviewing a successful server preflight, the authorized operator can execute:

```bash
php artisan inventory:import-selective \
  --csv=database/imports/selective-vehicles.csv \
  --allow-production \
  --report=storage/app/private/selective-import-reports/csv-apply.json
```

The command previews the changes again and asks for explicit confirmation. `--allow-production` alone does not confirm. Noninteractive writes additionally require the existing `--yes` option. Without `--allow-production`, production writes are refused. Strict actual PostgreSQL database/user/address/port verification and production seeder refusal remain in effect.

Before the first inventory write, the command saves `<report>.plan.json` with existing vehicle IDs and the previous values of every changed field. It revalidates after confirmation and refuses changes to the approved plan. Transactions recheck uniqueness, protected statuses and existing-record snapshots while holding the existing PostgreSQL table lock. Runtime failures can yield PARTIAL after earlier transactions committed; preserve the report and reconcile only affected vehicles. Do not delete inventory or run broad rollback/rebuild commands.

With no explicit report path, CSV writes create unique plan/result files under `storage/app/private/selective-import-reports/`. Repeated successful CSV import is a no-op for unchanged vehicles and galleries, including timestamps. Counters for synchronized price/stock count successfully processed rows, including already-correct rows; `updated` counts actual field changes.

## Local source preflight

The attached CSV was checked against the **local prepared catalogue and an empty disposable database**, rather than the server inventory. Server database matches may change this result.

```text
Selective Wheels CSV Inventory Sync

CSV rows:             25
Matched vehicles:     5
Created:              0
Updated:              0
Activated:            0
Skipped:              20
Conflicts:            20

Prices synchronized:  0
Stock IDs assigned:   0
Images verified:      409

Result: FAILED (preflight conflicts; no inventory writes)
```

Five rows are valid proposed creations with 409 complete gallery images. The remaining 20 CSV names have no exact local prepared match. See [selective-wheels-csv-source-review.md](selective-wheels-csv-source-review.md) for the row-by-row data review. In particular, the 2024 Raptor R source VIN differs from the CSV VIN; matching is by name and its new VIN will come from the CSV as instructed. The only populated `Our VIN` belongs to the 2018 Ford F-150 row, which has no local prepared name match.

Do not treat this report as confirmation that 25 vehicles are ready to publish on the server. Run the server preflight to check existing names, stock/VIN conflicts, protected statuses and galleries against actual data.

Private local JSON reports are saved under `storage/app/private/selective-import-reports/`:

- `autoshop-selective-import-003-source-dry-run.json`: full CSV, FAILED because of the 20 unresolved local names; no writes.
- `autoshop-selective-import-003-raptor-r-dry-run.json`: selected Raptor R, SUCCESS; 1 valid proposed creation, 61 gallery images verified, 24 rows filtered, no writes.

## Verification

- Full PHPUnit suite on isolated in-memory SQLite: **162 passed, 3 PostgreSQL-only tests skipped; 1,976 assertions**.
- Import/CSV suites on disposable PostgreSQL 17: **41 passed, no skips; 330 assertions**. Production-mode confirmation, declined/noninteractive refusal, explicit `--yes`, real database identity checks, table locking, published CSV replay, protected statuses and unchanged galleries were tested against that disposable database.
- Pint on all five changed/new PHP files: passed. `git diff --check`: passed.
- Real-input dry-runs above used a separate empty SQLite file under `/tmp`, with no inventory or image writes. The missing local SQLite extension was loaded from an extracted temporary package for these checks; no system extension or project dependency was installed or changed.
- Public Inventory and Vehicle Details visibility/gallery were checked by HTTP feature tests. No frontend files changed, so no frontend build was needed. Production readiness and server database contents remain for the operator's server dry-run.
