# Deployment readiness — 2026-10-27

**No production deployment, push, commit or branch switch was performed.** Changes remain on `dev`. Ordinary update command is `./deploy`; do not repeat `./deploy initial`.

## Verified by read-only access

- `./deploy check`: configuration and strict-host-key SSH passed; Ubuntu 24.04.
- Production `/var/www/selectivewheelspa.com`: branch `main`, clean tree, SHA `7cb7b77`.
- Server’s existing read-only GitHub key can read `origin/main`, same SHA.
- Actual `php` version: **8.3.6**, despite the supplied platform description mentioning 8.5. No runtime upgrade attempted. The current composer constraint permits 8.3; local regression uses isolated PHP 8.5.4.
- Existing migrations, including `lead_submissions`, are applied. This change adds **no migration**.
- `app:integrations:check` on existing production code passed without external calls or credential output. This does not verify live Basin/Meta delivery.
- `public/storage` is a symlink; `selectivewheelspa_com-queue.service` is active (actual mail delivery is not thereby confirmed).
- No site backup directory was found at `/var/backups/selectivewheelspa.com` or `storage/app/backups`. Backups may exist elsewhere/provider-side, but no recoverable backup was verified.
- Public site renders over HTTPS. It still shows financing and a former Binghamton address because these local changes are not deployed.

## Configuration correction required before rollout

Production publicly exposes the old address while the public page copy says Windber. `.env.example` now uses the existing approved-project defaults: 318 Spruce St, Windber, PA 15963, PA map coordinates. `app:integrations:check` now rejects retired identity terms in public name/tagline/address/city, with field names only in errors. This universal validation uses the site-specific retired-term list in `config/site.php`.

An authorized operator must review and correct **only** public SITE identity variables on production, then clear config cache and rerun checks. Do not replace the `.env` file or alter APP_KEY, database, Basin, Meta, mail credentials or uploads. Review SITE_NAME/SHORT_NAME/TAGLINE/ADDRESS/CITY/STATE/ZIP/MAPS_EMBED_URL and domain/logo consistency. The default Windber coordinates are 40.2153872,-78.8078518. New preflight intentionally blocks rollout while a retired identity is still configured.

## Local config safety

`.env.deploy` was tracked. It has been removed from the Git index without deleting the local file and is now ignored. `.env.deploy.example` remains tracked. A focused scan of both available file revisions (`9638a8e`, `7cb7b77`) found no non-placeholder password/token/secret/APP_KEY assignments or private-key material. This is not a proof that every possible historical secret pattern is absent. No credentials were printed and no history rewrite or rotation was needed based on that scan.

## Existing module retained

Reviewed `deploy` and `deployment/remote.sh`. They require clean synchronized main, exact SHA, strict SSH host checks, matching server remote/main, platform/config checks, safe migrations, preserved `.env`/storage/TLS, previous SHA, build/cache/queue restart and HTTP `/up` plus `/` health checks. In-place deployment is not atomic and has no automatic DB rollback. Failure leaves maintenance mode for manual recovery.

Isolated deployment tests pass for updated/no-op releases, SSH/Git/integration/migration/npm/health failures, missing environment/wrong branch, existing TLS routing and previous-SHA preservation. No production files or services are changed by these tests. A real VM failure/restore rehearsal is separate acceptance work.

## Required handoff sequence

1. Review diff and approve presentation profiles/policies; provide an authorized real listing if production inventory is required.
2. Verify recoverable database, uploads, `.env`, previous code and build backups and a restore plan.
3. Correct public SITE configuration without replacing credentials. Confirm configured PHP/FPM version and queue worker runtime match the deployed dependency requirements.
4. After separately authorized commit/review/integration/push, use a clean `main` synchronized with `origin/main`. Do not deploy this dirty `dev` checkout.
5. Re-run backend/frontend/deployment checks and `./deploy check`.
6. Only after explicit deployment permission:

```bash
./deploy
```

7. Verify HTTPS, required pages, finance 410, navigation, policies, live authorized listing/gallery/modal, validation/success/error, Basin inbox, email queue, consent/Meta Test Events, admin and uploaded files. Never run preview seeding on production or use broad inventory rebuilds for one listing.

No rollback command is prescribed blindly: compare migration compatibility, restore reviewed code/build and necessary data, rebuild config/caches/restart worker, verify health, then take the site out of maintenance. The previous-SHA file alone is not a backup.
