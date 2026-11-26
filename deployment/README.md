# AutoShop deployment module — reference implementation v1

A root-level `./deploy` wrapper for **single-repository Laravel + Vite** apps on a **dedicated Ubuntu 24.04 LTS VPS**. Works with a normal Nginx / PHP 8.3–8.5-FPM / PostgreSQL / Node 22 stack. The module is a starting point to adapt to each repository's actual jobs, assets, data directories and health route, not a tested production rollout for arbitrary VPS images.

## Files to add to the repository

- `deploy` — executable local entrypoint
- `deployment/remote.sh` — remote provisioning and release logic
- `.env.deploy.example` — non-secret example; commit this file
- `.env.deploy` — local machine-specific config; **never commit**
- Add `.env.deploy` to the **existing** `.gitignore` file; do not replace that file.

```bash
cp .env.deploy.example .env.deploy
chmod 600 .env.deploy
# Edit .env.deploy and populate server/domain/repo details
printf '\n.env.deploy\n' >> .gitignore  # only if not already present
chmod +x deploy
# Commit/push module and its .gitignore change to main before attempting deploy
./deploy check
./deploy initial
# For subsequent releases:
./deploy
```

`./deploy --initial` and `./deploy init` also work. `./deploy --help` shows all commands.

## Mandatory one-time prerequisites

1. Ubuntu **24.04 LTS** VPS with a reachable **non-root user** whose `sudo -n true` works (passwordless sudo). Initial VPS user creation and SSH public-key enrollment remain manual/bootstrap-provider steps. Use a dedicated deployer account, not the application `www-data` account.
2. SSH key on the local workstation (`DEPLOY_SSH_KEY`), access to the server on port `DEPLOY_SSH_PORT`. SSH host fingerprints must be independently verified and enrolled in `known_hosts` before deployment. Both SSH hops use `StrictHostKeyChecking=yes`; unknown or changed hosts fail closed.
3. If repository is private: configure a **separate read-only GitHub Deploy Key** on the server's deployer user and set `DEPLOY_GIT_SSH_KEY` to its absolute path, and verify `git ls-remote git@github.com:OWNER/REPO.git HEAD`. Use the standard `github.com` host without SSH aliases or agent forwarding. The scripts ignore SSH config aliases with `-F /dev/null`. The workstation's SSH key authenticates to the VPS; it does **not** automatically authenticate the VPS to GitHub.
4. Domain **A/AAAA DNS records** point to the server and inbound TCP **80/443** are allowed by cloud firewall/OS. For `DEPLOY_ENABLE_WWW=true`, `www` DNS must also resolve correctly. Certbot cannot issue a certificate otherwise.
5. Repo has `composer.json`, `artisan`, `.env.example` and (if `package.json` exists) a committed `package-lock.json`. For other stacks (monorepos, containers, MySQL, frontends in subdirs, different PHP/Node or custom release directory) adapt this module before use.
6. Create and test a **database/file backup** before updates with potentially destructive migrations. This initial version does not perform point-in-time backups, automatic rollback, or zero-downtime atomic releases.

## Commands and behavior

- `./deploy check`: local configuration validation + read-only SSH test; no installation.
- `./deploy`: refuse a dirty local working tree, `git fetch`, require the current branch to be `main`, fast-forward pull only when needed, refuse ahead/diverged `main`. Connect through the configured SSH key, verify the exact SHA of `origin/main` on the VPS, refuse server-side dirty/diverged worktrees, use maintenance mode if the old app is installed, pull fast-forward only, `composer install --no-dev`, `npm ci && npm run build`, `php artisan migrate --force`, create storage link, optimize, reload PHP-FPM, restart queues and check HTTP(S).
- `./deploy initial`: same local Git preflight. Then **on a new Ubuntu 24.04 server** update/upgrade Ubuntu packages (configurable), install Nginx, PostgreSQL, the selected PHP extensions, Composer, Certbot, Node 22 from NodeSource signed repo, optional Redis, cron; clone repo as deploy user, create unique PostgreSQL role/database/password and remote Laravel `.env`, Nginx vhost, permissions, release, systemd queue service, Laravel scheduler, Let's Encrypt TLS and health check.

The server `APP_KEY` and DB password are created only during initial setup and stay in `/var/www/<domain>/.env`. Later deploys **never replace the remote `.env`**. SMTP/Resend/API keys and business-specific settings must be configured on the server separately. Secure file ownership and web process permissions are configured for writable Laravel directories.

**Failure behavior:** `set -Eeuo pipefail` stops on command errors. Concurrent releases for the same site are blocked by `flock`. A failed update **after maintenance mode is enabled leaves the site in maintenance mode** so partial code is not silently served. Investigate logs, repair/redeploy, then `php artisan up` only after verifying the application. Laravel migrations are not automatically rolled back.

## Limitations and hardening before production

- Only Ubuntu 24.04, PHP 8.3–8.5 (available OS packages), Node 22.12+, traditional Laravel repo root and system-managed services are supported. No Docker, no source build on CI, no multiserver orchestration.
- `DEPLOY_OS_UPGRADE=true` can upgrade existing Ubuntu packages during `initial`; a kernel update may require a separate reboot. It does not perform `do-release-upgrade` or reboot automatically.
- Does not install/create the initial sudo/SSH login, change firewall rules, reboot the host, set up monitoring, configure private GitHub key, add DNS or provision application secrets beyond database credentials and APP_KEY.
- Password-based SSH and root SSH are intentionally unsupported. Do **not** store VPS/root/sudo passwords in `.env.deploy` or Git; use SSH public-key auth or a hardware-backed key instead.
- Passwordless sudo grants high privilege. Restrict access to the deploy user and review the architecture before production; for a mature setup prefer an initial one-time root bootstrap then limited scoped systemd/sudo permissions for routine deploys.
- The initial PostgreSQL setup refuses to reuse an existing DB role or database when there is no application `.env` (a deliberate anti-overwrite safeguard). Partial initialization may require manual reconciliation; do not drop an existing database just to retry.
- Before production, adapt response health checks (HTTP 200 etc.), backups/restore, workers, Redis/session/queue driver and SMTP settings to the exact project. A running `health` route that verifies DB/cache is preferable.
- Since this deploys **in place**, it temporarily puts an installed app into maintenance mode. For higher availability, migrate later to `/releases/<SHA>` + shared `.env`/storage and an atomic `current` symlink switch with reversible code rollback.

## Integration and routing preflight (October 2026)

- Preserve the remote `.env`. Configure `USEBASIN_FORM_ENDPOINT`, `META_PIXEL_ENABLED`, `META_PIXEL_ID`,
  `META_CAPI_ENABLED`, `META_CAPI_ACCESS_TOKEN`, and `META_CAPI_API_VERSION` there without printing their values.
- Leave `META_CAPI_TEST_EVENT_CODE` empty in production. Tests use HTTP mocks; live diagnostics require an approved staging dataset.
- Release clears the old config cache, checks integrations before migrations, then optimizes and checks again.
  TLS setup regenerates config cache and repeats the check. Composer runs under the configured PHP binary and checks platform requirements.
- PHP 8.3 remains the default. Select `DEPLOY_PHP_VERSION=8.5` for a matching production runtime;
  its packages must already be available from a trusted configured apt repository. This module does not add a PHP PPA automatically.
- Nginx routes `/capi.php` to Laravel with a 4 KiB limit; other PHP paths stay blocked.
  `/robots.txt` reaches Laravel when no static file exists. Updates patch managed locations while preserving Certbot TLS configuration.
- Both `/up` and `/` are health checked. In-place deployment saves the previous SHA in `storage/app/deploy-previous-sha`.
  Back up the database, storage, `.env`, previous code and build artifacts before rollout. The SHA file is a recovery reference, not a complete backup.
- Recovery is manual: assess migrations and failed steps, restore compatible code/build and data from reviewed backups as needed,
  rebuild caches and restart workers; only then take the app out of maintenance. Never blindly roll back data or reset a production repository.

The isolated test suite checks orchestration and failures, not a real Ubuntu provisioning or production rollout.
See [deployment audit](../docs/audits/deployment.md) for the precise limits and remaining infrastructure checks.


## Optional audited seed and admin flags

`./deploy --seed`, `./deploy --admin`, `./deploy --seed --admin`, and `./deploy initial --seed --admin` are supported. Ordinary deploy does neither optional operation. Seeds add missing taxonomy only; no example users/leads/vehicles are imported. Admin creation runs in a separate interactive SSH TTY after health checks, uses hidden password confirmation, and refuses existing emails. See [flag/security/failure runbook](../docs/audits/deployment-flags.md) and [storage/seed allowlist](../docs/audits/storage-images.md), including the integration-configuration prerequisite for a fresh server.
