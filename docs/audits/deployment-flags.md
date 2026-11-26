# Deployment flags and interactive administration

Inventory behavior updated 2026-11-07: `--seed` now performs the guarded complete prepared-catalogue replacement. See [replacement, backup and recovery](../imports/selective-wheels-inventory-replacement.md). Admin behavior below is unchanged.

No production command, deployment, commit, push or branch change was performed for this implementation. The existing `main` checkout is retained. Verification uses isolated temporary repositories, mocked SSH/services/package tools and a local SQLite test database.

## Command contract

```bash
./deploy --help
./deploy check
./deploy
./deploy --seed
./deploy --admin
./deploy --seed --admin
./deploy initial --seed --admin
```

`release` remains an explicit alias for an ordinary update. `initial`, `--initial` and `init` retain provisioning behavior and accept either flag. Flags can appear before or after the mode. Duplicate flags, multiple modes, unknown arguments, and `check` combined with either flag fail before SSH. `--admin` fails before any deployment when stdin or stdout is not a terminal.

Ordinary deployment runs migrations and safe storage checks, but **does not run any seeder or create any account**. Existing clean-tree, `main`, origin SHA, fast-forward-only, strict known-host and non-root deployment checks remain active. The production `.env` is preserved.

## Sequence and failure behavior

1. Local configuration, clean `main`, fetch and exact origin SHA checks.
2. With `--seed`, validate local prepared records/WebP and deliver allowlisted files to a private remote staging directory. Non-interactive SSH then sends the existing remote shell source on stdin.
3. Remote lock, runtime/configuration checks, fast-forward update, maintenance, dependencies and build.
4. Production migrations.
5. `php artisan inventory:storage-check --repair` creates a missing correct storage link and copies only missing referenced files; conflicts or missing images fail with diagnostics.
6. With `--seed` only: compare delivered/local source fingerprints, run `inventory:replace --dry-run --json`, then `inventory:replace --allow-production --confirm-plan=<verified-plan> --json` and the storage checker. The replacement service performs backup and transaction checks.
7. Runtime permissions, optimization, integration configuration validation, nginx/PHP-FPM/queue refresh, maintenance release.
8. Initial provisioning completes background services and HTTPS configuration before health checks.
9. `/up`, dynamic `/` and `/inventory` checks must succeed. A seeded release also checks one vehicle detail URL and its actual WebP URL.
10. With `--admin` only: a **separate** `ssh -tt` session executes `php artisan app:create-admin-user` in the deployed directory.

The standalone `inventory:seed-production` command remains an additive taxonomy allowlist. Deployment with `--seed` uses the explicit replacement service, never `db:seed`/`DatabaseSeeder`, legacy rebuild/clean paths or the client-preview seeder. Plain deployment does not import inventory.

Dependency, migration, storage or seed failures propagate a nonzero exit and prevent account creation. The final stage is printed; the remote failure message identifies maintenance/manual recovery and the saved previous SHA. No blanket database rollback or destructive Git reset occurs. A failure after successful inventory replacement attempts catalogue-only snapshot recovery and releases maintenance; a pre-commit failure rolls back the inventory transaction. A normal unseeded release retains its existing failed-health maintenance behavior. Admin cancellation/failure returns nonzero with an explicit partial-success message: the deployed, healthy release remains active and no deployment rollback occurs.

## Password and Filament behavior

The existing `app:create-admin-user` command now creates accounts only. It prompts for name, email, hidden password and hidden confirmation. It has no `--password`, name or email options and refuses `--no-interaction`. Hidden input explicitly disables Symfony's visible fallback. Passwords therefore never enter the deploy command, environment, shell history, SSH arguments or deployment shell source.

Identity validation precedes password entry. Email is trimmed and lowercased; a case-insensitive existing-email check refuses duplicates without requesting a password or modifying the account. Password validation uses Laravel `Password::defaults()` and `confirmed`, and hashing uses Laravel `Hash`. Database failures are reported without exception text or query bindings. Concurrent unique-key conflicts also fail without an update.

`User` now implements Filament's existing `FilamentUser` contract. Previously its `canAccessPanel()` method alone was ignored by Filament's production authentication middleware, resulting in 403 despite a valid password. The existing policy allows authenticated users into the panel; this repository has no separate role column or registration flow. No roles/schema or existing account passwords are changed by this patch.

Storage/cache ACLs explicitly grant both the deploy user and `www-data` access, including defaults for future files. This allows subsequent deployments to access files created by PHP-FPM without relying on the deploy user's group membership. Code and `.env` permissions remain separate; no `chmod 777` is used.

## Validation

- `bash -n deploy deployment/remote.sh`: PASS.
- `PATH=/tmp/sw-php/bin:$PATH python3 -m unittest discover -s tests/Deployment -v`: PASS, 15 tests including updates/no-op, initial/repeated initial, seed order, migration/storage/seed/health failure propagation, all mode/flag combinations, invalid arguments, runtime ACL permissions, real local PTY handling, separate `-tt` admin SSH, failed deployment blocking admin, and partial admin failure. The two real Artisan PTY tests prove echo is disabled before both password entries, the captured terminal output contains no password, and cancellation creates no account in isolated SQLite.
- `tests/Feature/CreateAdminUserCommandTest.php`: PASS, 4 tests / 46 assertions for password confirmation/policy, duplicate preservation, hashing/authentication, production Filament access, and forbidden non-interactive/password-option use. Run with the prepared PHP 8.5 runtime, not a production server.
- Laravel Pint: changed PHP files formatted.
- Production SSH/TTY execution and real account creation: not run. Automated orchestration uses mock SSH and never connects to a server.

## Operator runbook after release approval

Review and publish the intended commit through the owner's normal workflow; the deploy preflight requires a clean `main` exactly synchronized with `origin/main`. Verify backups of database, storage and production configuration, approved seed sources, runtime versions, and integration configuration before a release. The commands below are instructions only, not authorization to execute production changes:

```bash
./deploy check
./deploy --seed --admin
```

Use `./deploy` for a routine update that needs neither seeds nor an account. Use `./deploy --seed` or `./deploy --admin` when only that optional operation is required. Use `initial` only for a new server, not an ordinary update. An existing administrator email is refused; resetting its password is a separate explicit operation.

If only admin creation was cancelled after a successful release, reconnect using the configured verified SSH identity and run `/usr/bin/php<configured-version> artisan app:create-admin-user` from the deployed application directory with an allocated TTY. Do not add a password argument or pipe a password into SSH. Re-running `./deploy --admin` also follows the full safe deployment and health sequence before the prompt.


### Fresh-server integration configuration

A truly new `.env` starts with documented placeholders. `app:integrations:check` deliberately stops before migrations/seeding/admin if `USEBASIN_FORM_ENDPOINT` is missing, or if enabled Meta credentials are invalid. Initial provisioning does not fabricate provider credentials or copy a local secret file. After this first configuration stop, the operator must configure the real endpoint and intended integration flags in the newly created server `.env` through the normal secure process, then rerun `./deploy initial --seed --admin`. The existing `.env`, PostgreSQL entities, APP_KEY and TLS configuration are preserved on this resume. This prerequisite also applies to routine releases; the combined command is supported, but it cannot bypass a missing provider configuration.
