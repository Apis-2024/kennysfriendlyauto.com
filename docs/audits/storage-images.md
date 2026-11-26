# Storage, images and production seeding

Audit date: 2026-10-28. Repository inspection and isolated tests only; no production database or files changed.

## Actual source paths

| Path | Repository state | Use |
| --- | --- | --- |
| `public/vehicles` | Absent | Supported legacy recovery source when an exact referenced file exists on a deployment. |
| `public/vehicles-source` | 13 directories, 26 text files, no image files | Historical metadata; cannot rebuild images from this directory. |
| `public/images/vehicles` | 13 directories, 5,601 prepared WebP files | Existing large/medium/thumb public assets. `images/vehicles/...` database paths retain their supported `/images/vehicles/...` URLs. |
| `storage/app/public/vehicles` | Absent in this checkout | Upload destination for `vehicles/...` paths, published through `/storage/vehicles/...`. |
| `database/imports/real-vehicles` | 74 files, including 66 images | Historical import material; excluded from automatic deployment. |

The source Ford dataset identifies an unrelated private seller in California. Repository presence does not establish Selective Wheels ownership, image rights or current availability. Automatic production seeding creates **zero vehicle listings**. An approved inventory manifest is required before adding real stock. The existing `inventory:seed-client-preview` remains restricted to isolated local/testing SQLite databases and is suitable for browser acceptance of dynamic inventory and galleries.

## Supported commands

```bash
php artisan inventory:storage-check
php artisan inventory:storage-check --repair
php artisan inventory:seed-production --force
```

`inventory:storage-check` reads every `vehicles.main_image` and related `vehicle_images.path`, including inactive records. Blank paths use the shared placeholder and are counted separately. Nonempty missing main or gallery references fail with the vehicle ID, field and path; fallback rendering cannot conceal a failed deployment check. Remote image URLs are not accepted by this local-file acceptance check; move approved assets into the supported local image storage before deploying such records.

`--repair` creates a missing `storage/app/public` and a missing `public/storage` link. A correct existing link is left unchanged. A wrong link, real file or real directory at `public/storage` fails with instructions to resolve the conflict manually, preserving its contents. The target must exist before creating a link, and the deployment account must be able to read and write it.

For missing `vehicles/...` records only, recovery checks the **same relative path** under `public/vehicles/...` and `public/images/vehicles/...`. The first readable exact match is copied into an exclusively created temporary file beside the destination, then published using an atomic hard link that fails if the destination exists. Existing files and concurrent uploads are never overwritten, and partially copied bytes are never published. Cleanup removes only this command's own temporary file. Path traversal and symlinks escaping the expected roots are rejected. Copying uses PHP filesystem primitives without rsync or another optional utility. Files are created with `0664`, directories with `0775` subject to the existing deployment ACL/umask; no `0777` permissions are used.

Prepared `images/...` records already resolve under the public root. They are verified in place and do not cause a duplicate copy of thousands of existing variants. Storage-relative paths are checked through the link to the same physical destination used by their `/storage/...` URL. Existing image model URL generation, variant fallback and image ordering remain unchanged.

The remote deployment permissions stage assigns runtime directories to the deployment user / `www-data` group with inherited group access and ACLs. This supplies PHP-FPM access to subsequently created directories and files. The command checks current process access; production HTTP health/image acceptance must additionally verify the actual web-server account and Nginx configuration.

## Seed allowlist and exclusions

`inventory:seed-production --force` validates/repairs storage, executes `ProductionSeeder` inside a database transaction, and verifies storage again before committing. The explicit allowlist is `VehicleMakeSeeder` and `VehicleModelSeeder`. Both use `firstOrCreate`, keyed by unique make slug and `(vehicle_make_id, model slug)`. Existing names, descriptions, logos, active flags, sort order and timestamps are preserved. Matching models uses make slug so an administrator's edited make display name does not create another taxonomy branch. Existing users, passwords, leads, vehicles, stock numbers, VINs and gallery records are never updated or deleted. The command reports that no listing was created.

The ordinary `DatabaseSeeder` resets an example administrator password and calls demo inventory; `VehicleSeeder` supplies fabricated vehicles. Both now explicitly refuse production, including execution with Laravel's `--force`. They are never called by the production command.

`VehicleImportService::rebuildDatabase()` deletes inventory/taxonomy, and its `prepareImages()` replaces an entire prepared image directory. `app:vehicles:import-real-inventory` uses update-or-create, replaces gallery entries, and offers destructive `--clean`. These remain separate manually selected tools and are excluded from deployment and the production seed allowlist.

Repeating `--seed` adds only missing taxonomy; deployment failures return nonzero and do not advance to admin creation. Database changes roll back on a seed failure. Successfully recovered image files are intentionally preserved for an idempotent retry; files and prior database records are never restored destructively.

## Verification

`tests/Feature/ProductionSeedStorageTest.php` covers missing/correct/wrong/conflicting links, physical storage URL mapping, main/gallery recovery from both historical sources, public image publication, repeated seeds preserving uploads and administrator fields/passwords, missing-image failure, forbidden production demo seeders, traversal and symlink escape rejection, and transactional failure. Browser HTTP image and dynamic listing acceptance is recorded in the final client acceptance report separately from filesystem tests.

Executed locally with PHP 8.5.4: **12 tests passed, 67 assertions**, including an upload completing during recovery. Laravel Pint passed for the changed storage, command, seeder and test files. No live inventory import or production command was executed.


### Local integrated acceptance

Using the isolated `/tmp/sw-acceptance-20261028/database.sqlite` dataset and the normal repository storage root, `inventory:storage-check --repair` created the previously absent local `public/storage` link to `storage/app/public`. It verified four recorded references (main plus three gallery records), all mapped to existing prepared public WebP files. Two successive `inventory:seed-production --force` calls succeeded while preserving the vehicle/gallery and synthetic test leads. No production database was accessed. Actual browser image loading reported all three unique photographs complete with nonzero natural width at every required viewport. Those images use `/images/vehicles/...`, so no unsupported claim is made that this acceptance dataset exercises an uploaded `/storage/vehicles/...` record; that storage mapping and recovery are covered by isolated filesystem/database tests.
