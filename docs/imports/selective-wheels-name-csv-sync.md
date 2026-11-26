# AUTOSHOP-SELECTIVE-IMPORT-005 — name matching and VIN replacement

This extends the existing CSV synchronization engine. Supply **both** `--sync-csv-fields` and `--match-by-name` to update existing vehicles by name and replace their VIN with CSV `Original Vin`. Without `--match-by-name`, the existing VIN-only mode remains unchanged. `Our VIN` is never a write source in the new mode.

## Server dry-run

From `/var/www/selectivewheelspa.com`, using the normal deployment user and existing production environment:

```bash
php artisan inventory:import-selective \
  --csv=database/imports/selective-vehicles.csv \
  --sync-csv-fields \
  --match-by-name \
  --dry-run
```

The CSV is a private input document excluded from Git, outside the web root; transfer it separately if needed. This mode does not need prepared image directories. Dry-run does not write the database, images, report files or recovery plans, including when `--report` is supplied.

Every selected database vehicle is shown, including unmatched and ambiguous records. The report includes database/CSV names, the matching basis, previous/target VIN, price, stock and publication values, and UPDATE / UNCHANGED / NOT MATCHED / AMBIGUOUS / CONFLICT. Ambiguous records list database IDs and CSV candidate names, target VINs and stock IDs. Unmatched CSV rows are listed separately. `Matched by VIN` is always zero; VIN is used only to validate a target or select a CSV row, never to find its database counterpart.

The summary distinguishes CSV rows, database vehicles, confirmed name matches, ambiguous matches, unmatched database vehicles, VIN conflicts, planned updates, actual updates, already-correct records, activations and failures. A valid read-only plan returns exit code 0 with DRY_RUN, rather than applied SUCCESS.

## Exact matching rules

1. Compare complete normalized title token sets, preserving the year and every trim/performance token. Case, whitespace and separators are normalized. Word order can differ. There is no fuzzy automatic assignment.
2. Explicit spelling aliases include Ford F-150/F150 (also F250–F550), Chevy/Chevrolet, Mercedes-Benz/Mercedes-AMG brand spelling, 4x4/4WD/four-wheel-drive, AWD/all-wheel-drive, Crew Cab/CrewCab, Super Crew/SuperCrew, Double Cab/DoubleCab, Offroad/Off-Road and R/T/RT. Raptor and Raptor R remain different, as do different years, models and drive types.
3. The title must contain exactly one year, matching `vehicles.year`. Related make/model names must agree with the title. Stored `Trim:` features must also agree. Existing catalogue aliases Dodge + model Ram → Ram, and model G Wagen/G Wagon/G Class → specifically titled G63 are handled without changing those fields.
4. Both sides must be unique: one CSV title cannot select two database records, and one database record cannot select two CSV rows. Even identically named cars with different colors remain ambiguous; they require explicit human review, not a guessed choice.
5. Available comparison columns are checked: Exterior Color/Color/exterior_color, Mileage/mileage_mi (miles), Body Type/Body Style/body_type, Engine and Drivetrain/Drive. Underscore forms are supported. Missing or explicitly unknown values are not fabricated. Contradictions block the batch. Explicit drive/body/engine evidence in the title is also checked against available database fields.

The same full title with contradictory database year, make, model, trim or comparison data is a conflict, not an automatic update. Approximate/year/trim substitutions are not performed. Identical normalized titles with multiple candidates are reported for manual mapping review; no mapping override is implied by `--vehicle`.

## Authorized write

After reviewing the server dry-run:

```bash
php artisan inventory:import-selective \
  --csv=database/imports/selective-vehicles.csv \
  --sync-csv-fields \
  --match-by-name \
  --allow-production
```

The existing production PostgreSQL database/role/address/port checks remain mandatory. The command previews the plan again and requires confirmation. `--allow-production` alone does not confirm. The existing explicit `--yes` remains available for separately authorized noninteractive execution. This work did not run the command against production.

For strict continuity between separate invocations, copy the **Plan fingerprint** from dry-run and add `--expect-plan=<64-character fingerprint>` to the write command. It hashes current database records and make/model identities, matching decisions and the CSV content. Changes invalidate the fingerprint before confirmation or writes. A newly assigned publication time is excluded from the hash so elapsed time alone does not invalidate it. A completed write changes the fingerprint; run a fresh dry-run before another guarded execution.

Regardless of that optional cross-run guard, the write command performs its own dry-run, saves the confirmed recovery plan, revalidates the approved changes after confirmation, and checks complete record/identity snapshots again inside transactions. Thus a stale confirmation plan cannot be silently applied. For a reviewed subset, `--vehicle=<CSV Original Vin>` selects that target CSV row; the database match is still made by name, not by that VIN. Duplicate CSV identities are checked across the full input before filtering.

## Writes and conflict policy

Only `vin`, `price`, `stock_number`, `price_on_request=false`, `is_active=true`, `status=available`, first `published_at`, and Laravel's normal changed-row `updated_at` can change. Existing publication timestamps are preserved. `id`, slug, name, make/model, specifications, equipment/features, mileage, colors, descriptions, featured flag, main image, gallery rows and files stay unchanged. No missing vehicle is created; nothing is deleted or recreated.

Target VIN must be a valid normalized 17-character VIN and unique in CSV and the database. Ownership by another database ID is a conflict even if that other record is also being processed. VIN/stock swaps are not attempted. Stock strings retain their prefix and leading zeros; normalized case-insensitive uniqueness is checked. Prices use only `final price` as an exact positive decimal, without float calculations. Sold, archived, deleted, pending and unknown statuses block automatic reactivation.

**Any ambiguity, VIN/stock conflict, identifying-attribute contradiction or other blocking validation error prevents all writes in the selected batch.** Unmatched database/CSV records are shown and preserved; unlike the VIN-only mode, they do not block other uniquely confirmed name matches. If there are no confirmed matches, the result is FAILED. A completed batch with unmatched rows is PARTIAL, with explicit counts, rather than claiming full catalogue synchronization. With no blocking errors, PARTIAL can return exit code 0 because the confirmed subset was processed.

Each update uses the existing PostgreSQL table lock and transaction, rechecks title uniqueness, attributes, VIN/stock ownership and protected status, and verifies saved values and protected columns before commit. A failure after an executed SQL update rolls that record back. Earlier committed records can yield PARTIAL on a runtime failure; reconcile only the affected IDs.

Before any write, previous VIN/price/stock/publication values and database IDs are saved to a private recovery plan. Default plan/result files use unique names in `storage/app/private/selective-import-reports/`; paths are printed. `--report=<new writable JSON path>` chooses an explicit result path and `<path>.plan.json` for recovery. Existing files are not overwritten. Both source names, reasons and a record version hash are retained for review.

## Dependent records and existing URLs

Schema/code inspection found the live VIN column on `vehicles`; image and lead relations use `vehicle_id`, not a VIN foreign key. Inquiry lead JSON contains historical VIN/stock/URL snapshots from submission time. Those snapshots remain historical; their live `vehicle` relationship continues to resolve the same ID and its new VIN. New inquiries read the current vehicle VIN. Trade-in VINs describe customer vehicles and are unrelated. No dependent live VIN-keyed table requires rewriting.

The public route binds `vehicle:slug`. Existing slugs can contain the old VIN from their original generation, but are not regenerated on updates. Keeping them preserves working URLs and gallery paths; no redirect is needed. Tests verify the original URL after VIN replacement and preserve historical lead payloads.

## Local source-data review and verification

The supplied input has **25 CSV vehicles**. A read-only comparison of the **21 prepared local records**, applying the importer's existing normalization of unsupported enum codes to unavailable values, finds **5 exact confirmed titles**, 16 unmatched prepared records and no attribute contradictions among those five. This is a source-data review, not a query or update of the production database.

| CSV Stock | Confirmed title | Source VIN | Target Original Vin | Price USD |
|---|---|---|---|---:|
| HM00421 | 2025 Ram 1500 RHO Crew Cab 4x4 | 1C6SRFUP4SN713392 | 1C6SRFUP4SN713392 | 55,499 |
| HM00422 | 2024 Ford Ranger Raptor | 1FTER4LR9RLE42011 | 1FTER4LR9RLE42011 | 40,499 |
| HM00424 | 2024 Ford F-150 Raptor R | 1FTFW1RJ3RFA86232 | 1FTFW1RJ9RFB38480 | 79,999 |
| HM00425 | 2021 Chevrolet Silverado 1500 RST Black Widow 4x4 | 1GCUYEET4MZ128348 | 1GCUYEET4MZ128348 | 32,499 |
| HM00432 | 2021 Mercedes-AMG G63 | W1NYC7HJ9MX381515 | W1NYC7HJ9MX381515 | 98,999 |

The other CSV/prepared names often represent different years, models or trims; replacing VINs does not make those names equivalent. The server dry-run is authoritative for actual database names, attributes, protected statuses and VIN/stock ownership. Do not assume all 21 records will match.

- Full PHPUnit suite on isolated in-memory SQLite: **198 passed, 3 PostgreSQL-only tests skipped; 2,254 assertions**.
- All importer/CSV suites on disposable PostgreSQL 17: **77 passed, no skips; 626 assertions**. This includes name-mode SQL rollback, production identity/confirmation refusal and acceptance, recovery, original URL/lead/image preservation, ambiguity, target VIN/stock uniqueness, optional comparison fields, fingerprint staleness and idempotent replay.
- Pint on changed/new PHP files and `git diff --check`: passed. No frontend files changed; a frontend build was unnecessary.
- No production database changes, deployment, push, commit or branch change was performed.
