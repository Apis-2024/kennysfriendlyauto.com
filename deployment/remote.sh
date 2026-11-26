#!/usr/bin/env bash
set -Eeuo pipefail

fail() { printf 'REMOTE ERROR: %s\n' "$*" >&2; exit 1; }
log() { printf '\n[deploy] %s\n' "$*"; }
root() { sudo -n "$@"; }
DEPLOY_RUN_SEED="${DEPLOY_RUN_SEED:-false}"
INVENTORY_SWITCH_STARTED=false
DEPLOY_MAINTAINED=false
INVENTORY_RESULT_FILE=''
INVENTORY_PLAN_FILE=''
INVENTORY_TEMP_RESULT=''
INVENTORY_RECOVERY_ATTEMPTED=false
INVENTORY_SMOKE_VEHICLE=''
INVENTORY_SMOKE_IMAGE=''

preflight() {
# Strict inputs: the local wrapper validates these as well.
: "${DEPLOY_DOMAIN:?}"
: "${DEPLOY_GIT_URL:?}"
: "${DEPLOY_APP_DIR:?}"
: "${DEPLOY_DB_NAME:?}"
: "${DEPLOY_DB_USER:?}"
: "${DEPLOY_TARGET_SHA:?}"
: "${DEPLOY_MODE:?}"
: "${DEPLOY_PHP_VERSION:?}"
[[ "$DEPLOY_TARGET_SHA" =~ ^[0-9a-f]{40}$ ]] || fail 'Invalid commit hash'
[[ "$DEPLOY_DOMAIN" =~ ^[a-z0-9.-]+$ ]] || fail 'Invalid domain'
[[ "$DEPLOY_DB_NAME" =~ ^[a-z_][a-z0-9_]{0,62}$ ]] || fail 'Invalid DB name'
[[ "$DEPLOY_DB_USER" =~ ^[a-z_][a-z0-9_]{0,62}$ ]] || fail 'Invalid DB user'
[[ "$DEPLOY_MODE" == initial || "$DEPLOY_MODE" == release ]] || fail 'Unknown mode'
[[ "$DEPLOY_RUN_SEED" == true || "$DEPLOY_RUN_SEED" == false ]] || fail 'DEPLOY_RUN_SEED must be true or false'

if [[ "$DEPLOY_RUN_SEED" == true ]]; then
  [[ "${DEPLOY_INVENTORY_REMOTE_SOURCE:-}" =~ ^/tmp/autoshop-inventory-[A-Za-z0-9]+$ ]]     && [[ -d "$DEPLOY_INVENTORY_REMOTE_SOURCE" && ! -L "$DEPLOY_INVENTORY_REMOTE_SOURCE" ]] || fail 'Prepared inventory delivery is missing'
  [[ "${DEPLOY_SOURCE_FINGERPRINT:-}" =~ ^[a-f0-9]{64}$ ]] || fail 'Missing source fingerprint'
fi

# Non-root with passwordless sudo is mandatory for unattended package setup,
# while Git/Composer/NPM run as the unprivileged SSH account.
[[ "$(id -u)" -ne 0 ]] || fail 'Connect as a non-root sudo user, not root'
sudo -n true || fail 'The SSH user needs passwordless sudo (see README)'
command -v flock >/dev/null || fail 'flock not available'
SITE_ID="${DEPLOY_DOMAIN//[.-]/_}"
[[ "${#SITE_ID}" -lt 54 ]] || fail 'Domain too long for service names'
LOCK_FILE="/tmp/autoshop-deploy-${SITE_ID}.lock"
exec 9>"$LOCK_FILE"
flock -n 9 || fail 'Another deployment is currently running'

[[ "$DEPLOY_GIT_URL" =~ ^git@github\.com:[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+\.git$ ]] || fail 'Standard github.com SSH URL required'
[[ "${DEPLOY_GIT_SSH_KEY:-}" =~ ^/[A-Za-z0-9_./-]+$ ]] && [[ -r "$DEPLOY_GIT_SSH_KEY" ]] || fail 'Set DEPLOY_GIT_SSH_KEY to the dedicated server-side read-only deploy key'
export GIT_SSH_COMMAND="ssh -F /dev/null -i $DEPLOY_GIT_SSH_KEY -o BatchMode=yes -o StrictHostKeyChecking=yes -o IdentitiesOnly=yes -o ForwardAgent=no"
export COMPOSER_NO_INTERACTION=1
export GIT_TERMINAL_PROMPT=0
PHP="/usr/bin/php${DEPLOY_PHP_VERSION}"
PHP_FPM="php${DEPLOY_PHP_VERSION}-fpm"

[[ "$DEPLOY_APP_DIR" =~ ^/(var/www|srv/www)/[A-Za-z0-9_./-]+$ && "$DEPLOY_APP_DIR" != *..* ]] || fail 'Unsafe app directory'
[[ "$DEPLOY_PHP_VERSION" =~ ^8\.[345]$ ]] || fail 'Unsupported PHP version'
}

set_env() {
  local key="$1" value="$2" file="$3"
  [[ "$key" =~ ^[A-Z_]+$ ]] || fail 'Unsafe env key'
  [[ "$value" != *$'\n'* && "$value" != *$'\r'* && "$value" != *'|'* ]] || fail 'Unsafe env value'
  if grep -qE "^${key}=" "$file"; then
    sed -i "s|^${key}=.*|${key}=${value}|" "$file"
  else
    printf '%s=%s\n' "$key" "$value" >> "$file"
  fi
}

bootstrap() {
  log 'Checking Ubuntu release and installing OS packages'
  # shellcheck disable=SC1091
  . /etc/os-release
  [[ "$ID" == ubuntu && "$VERSION_ID" == 24.04 ]] || fail 'initial supports Ubuntu 24.04 LTS only'
  root env DEBIAN_FRONTEND=noninteractive apt-get update -y
  if [[ "$DEPLOY_OS_UPGRADE" == true ]]; then
    log 'Upgrading installed Ubuntu packages (no release upgrade/reboot)'
    root env DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a apt-get upgrade -y
  fi
  root env DEBIAN_FRONTEND=noninteractive apt-get install -y \
    ca-certificates curl gnupg git unzip zip acl openssl nginx postgresql postgresql-contrib \
    certbot python3-certbot-nginx python3 composer cron \
    "php${DEPLOY_PHP_VERSION}-cli" "php${DEPLOY_PHP_VERSION}-fpm" \
    "php${DEPLOY_PHP_VERSION}-pgsql" "php${DEPLOY_PHP_VERSION}-mbstring" \
    "php${DEPLOY_PHP_VERSION}-xml" "php${DEPLOY_PHP_VERSION}-curl" \
    "php${DEPLOY_PHP_VERSION}-zip" "php${DEPLOY_PHP_VERSION}-bcmath" \
    "php${DEPLOY_PHP_VERSION}-intl" "php${DEPLOY_PHP_VERSION}-gd" \
    "php${DEPLOY_PHP_VERSION}-opcache" "php${DEPLOY_PHP_VERSION}-redis"

  if [[ "$DEPLOY_INSTALL_REDIS" == true ]]; then
    root env DEBIAN_FRONTEND=noninteractive apt-get install -y redis-server
    root systemctl enable --now redis-server
  fi

  if ! command -v node >/dev/null || [[ "$(node -p 'process.versions.node.split(".")[0]')" != "$DEPLOY_NODE_MAJOR" ]]; then
    log 'Installing Node.js 22 from signed NodeSource repository'
    curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key \
      | root gpg --dearmor --yes -o /usr/share/keyrings/nodesource.gpg
    root chmod 0644 /usr/share/keyrings/nodesource.gpg
    local arch
    arch="$(dpkg --print-architecture)"
    [[ "$arch" == amd64 || "$arch" == arm64 ]] || fail 'Node.js NodeSource repo requires amd64/arm64'
    printf 'Types: deb\nURIs: https://deb.nodesource.com/node_22.x\nSuites: nodistro\nComponents: main\nArchitectures: %s\nSigned-By: /usr/share/keyrings/nodesource.gpg\n' "$arch" \
      | root tee /etc/apt/sources.list.d/nodesource.sources >/dev/null
    root env DEBIAN_FRONTEND=noninteractive apt-get update -y
    root env DEBIAN_FRONTEND=noninteractive apt-get install -y nodejs
  fi
  [[ "$(node -p 'process.versions.node.split(".")[0]')" == 22 ]] || fail 'Node.js major 22 required'
  root systemctl enable --now nginx postgresql "$PHP_FPM" cron
}

clone_if_missing() {
  if [[ -e "$DEPLOY_APP_DIR" ]]; then
    [[ -d "$DEPLOY_APP_DIR/.git" ]] || fail "App path exists but is not a repository: $DEPLOY_APP_DIR"
  else
    log "Cloning repository to $DEPLOY_APP_DIR"
    root mkdir -p "$(dirname "$DEPLOY_APP_DIR")"
    # Only the site path is owned by the SSH user; never chown /var/www globally.
    root install -d -m 0755 -o "$(id -un)" -g www-data "$DEPLOY_APP_DIR"
    git clone --branch main --single-branch "$DEPLOY_GIT_URL" "$DEPLOY_APP_DIR"
  fi
}

configure_database_and_env() {
  local file="$DEPLOY_APP_DIR/.env"
  if [[ -f "$file" ]]; then
    log 'Existing application .env preserved'
    return
  fi
  [[ -f "$DEPLOY_APP_DIR/.env.example" ]] || fail 'Missing .env.example in repository'
  log 'Creating PostgreSQL role and database (credentials remain on VPS)'
  # Refuse to overwrite or seize existing PostgreSQL entities.
  if root -u postgres psql -tAc "SELECT 1 FROM pg_roles WHERE rolname='${DEPLOY_DB_USER}'" | grep -q 1; then
    fail "PostgreSQL role ${DEPLOY_DB_USER} already exists, but application .env is missing; inspect manually"
  fi
  if root -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='${DEPLOY_DB_NAME}'" | grep -q 1; then
    fail "PostgreSQL database ${DEPLOY_DB_NAME} already exists; inspect manually"
  fi
  local password
  password="$(openssl rand -hex 24)"
  printf 'CREATE ROLE "%s" LOGIN PASSWORD '\''%s'\'';\n' "$DEPLOY_DB_USER" "$password" \
    | root -u postgres psql -v ON_ERROR_STOP=1
  printf 'CREATE DATABASE "%s" OWNER "%s";\n' "$DEPLOY_DB_NAME" "$DEPLOY_DB_USER" \
    | root -u postgres psql -v ON_ERROR_STOP=1

  cp "$DEPLOY_APP_DIR/.env.example" "$file"
  chmod 0640 "$file"
  set_env APP_ENV production "$file"
  set_env APP_DEBUG false "$file"
  set_env APP_URL "http://${DEPLOY_DOMAIN}" "$file"
  set_env DB_CONNECTION pgsql "$file"
  set_env DB_HOST 127.0.0.1 "$file"
  set_env DB_PORT 5432 "$file"
  set_env DB_DATABASE "$DEPLOY_DB_NAME" "$file"
  set_env DB_USERNAME "$DEPLOY_DB_USER" "$file"
  set_env DB_PASSWORD "$password" "$file"
  # Do not alter APP_KEY later; it protects encrypted data and sessions.
}

configure_nginx() {
  local config="/etc/nginx/sites-available/${DEPLOY_DOMAIN}"
  if root test -e "$config" && ! root grep -q '# Managed by autoshop-deploy' "$config"; then
    fail "Nginx site exists but is unmanaged: $config"
  fi
  if root test -e "$config"; then
    log 'Updating Laravel compatibility locations while preserving existing TLS settings'
    root cp "$config" "$config.pre-laravel-routing"
    root python3 - "$config" <<'PYTHON'
import pathlib, re, sys
path = pathlib.Path(sys.argv[1])
text = path.read_text()
receipt_location = 'location = /capi.php {\n        client_max_body_size 4k;\n        try_files /__laravel_only__ /index.php?$query_string;\n    }'
if re.search(r'location\s*=\s*/capi\.php\s*\{', text):
    text = re.sub(r'location\s*=\s*/capi\.php\s*\{[^}]*\}', lambda _: receipt_location, text)
else:
    text = text.replace('    location / {', '    ' + receipt_location + '\n    location / {', 1)
text = re.sub(r'location = /robots\.txt \{[^}]*\}', 'location = /robots.txt { try_files $uri /index.php?$query_string; access_log off; log_not_found off; }', text)
# Restore the preserved production header fix when upgrading an older managed vhost.
# Keep existing (possibly larger) buffer values and all TLS directives intact.
def ensure_buffers(match):
    block = match.group(0)
    def size(value):
        parts = re.fullmatch(r'(\d+)([kKmM]?)', value)
        return int(parts[1]) * {'': 1, 'k': 1024, 'm': 1048576}[parts[2].lower()]
    def configured(directive, default):
        found = re.search(r'\b' + directive + r'\s+([^;]+);', block)
        return found[1].strip() if found else default
    def unit(value):
        return str(value // 1024) + 'k' if value % 1024 == 0 else str(value)
    header_size = max(16384, size(configured('fastcgi_buffer_size', '16k')))
    count, buffer_size = configured('fastcgi_buffers', '8 16k').split()
    buffer_size = max(16384, size(buffer_size))
    busy_size = max(32768, header_size, buffer_size, size(configured('fastcgi_busy_buffers_size', '32k')))
    count = max(8, int(count), busy_size // buffer_size + 2)
    for directive, value in [('fastcgi_buffer_size', unit(header_size)), ('fastcgi_buffers', str(count) + ' ' + unit(buffer_size)), ('fastcgi_busy_buffers_size', unit(busy_size))]:
        pattern = r'\b' + directive + r'\s+[^;]+;'
        if re.search(pattern, block):
            block = re.sub(pattern, lambda _: directive + ' ' + value + ';', block)
        else:
            block = block[:-1] + '        ' + directive + ' ' + value + ';\n    }'
    return block
text = re.sub(r'location\s+~\s+\^/index[^\{]+\{[^}]*\}', ensure_buffers, text)
if 'location ^~ /vehicles-source/' not in text:
    text = text.replace('    location / {', '    location ^~ /vehicles-source/ { return 404; }\n    location / {', 1)
path.write_text(text)
PYTHON
    if ! root nginx -t; then
      root cp "$config.pre-laravel-routing" "$config"
      fail 'Nginx validation failed; previous config restored'
    fi
    root systemctl reload nginx
    return
  fi
  log 'Configuring nginx + PHP-FPM'
  local names="$DEPLOY_DOMAIN"
  if [[ "$DEPLOY_ENABLE_WWW" == true ]]; then names+=" www.$DEPLOY_DOMAIN"; fi
  root tee "$config" >/dev/null <<NGINX
# Managed by autoshop-deploy. Manual modifications may be overwritten on initial.
server {
    listen 80;
    listen [::]:80;
    server_name $names;
    root $DEPLOY_APP_DIR/public;
    index index.php;
    charset utf-8;
    client_max_body_size 25M;

    location ^~ /vehicles-source/ { return 404; }
    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }
    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt { try_files \$uri /index.php?\$query_string; access_log off; log_not_found off; }
    location = /capi.php {
        client_max_body_size 4k;
        try_files /__laravel_only__ /index.php?\$query_string;
    }
    location ~ ^/index\\.php(/|\$) {
        fastcgi_pass unix:/run/php/php${DEPLOY_PHP_VERSION}-fpm.sock;
        fastcgi_buffer_size 16k;
        fastcgi_buffers 8 16k;
        fastcgi_busy_buffers_size 32k;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        internal;
    }
    location ~ \\.php\$ { return 404; }
    location ~ /\\.(?!well-known).* { deny all; }
}
NGINX
  root ln -sfn "$config" "/etc/nginx/sites-enabled/${DEPLOY_DOMAIN}"
  root nginx -t
  root systemctl reload nginx
}

set_permissions() {
  # The SSH deploy user owns code; FPM can write only runtime directories.
  local deploy_user
  deploy_user="$(id -un)"
  root chown "$deploy_user:www-data" "$DEPLOY_APP_DIR"
  mkdir -p "$DEPLOY_APP_DIR/storage" "$DEPLOY_APP_DIR/bootstrap/cache"
  root chgrp -R www-data "$DEPLOY_APP_DIR/storage" "$DEPLOY_APP_DIR/bootstrap/cache"
  root chmod -R g+rwX "$DEPLOY_APP_DIR/storage" "$DEPLOY_APP_DIR/bootstrap/cache"
  root find "$DEPLOY_APP_DIR/storage" "$DEPLOY_APP_DIR/bootstrap/cache" -type d -exec chmod g+s {} +
  root setfacl -R -m "u:www-data:rwX,u:$deploy_user:rwX" "$DEPLOY_APP_DIR/storage" "$DEPLOY_APP_DIR/bootstrap/cache"
  root setfacl -R -d -m "u:www-data:rwX,u:$deploy_user:rwX" "$DEPLOY_APP_DIR/storage" "$DEPLOY_APP_DIR/bootstrap/cache"
  if [[ -f "$DEPLOY_APP_DIR/.env" ]]; then
    root chown "$(id -un):www-data" "$DEPLOY_APP_DIR/.env"
    chmod 0640 "$DEPLOY_APP_DIR/.env"
  fi
}

configure_background_services() {
  if [[ "$DEPLOY_QUEUE_WORKER" == true ]]; then
    log 'Configuring systemd queue worker'
    root tee "/etc/systemd/system/${SITE_ID}-queue.service" >/dev/null <<UNIT
[Unit]
Description=${DEPLOY_DOMAIN} Laravel queue worker
After=network.target postgresql.service

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=${DEPLOY_APP_DIR}
ExecStart=${PHP} artisan queue:work --sleep=3 --tries=3 --timeout=90
Restart=always
RestartSec=5
TimeoutStopSec=120

[Install]
WantedBy=multi-user.target
UNIT
    root systemctl daemon-reload
    root systemctl enable --now "${SITE_ID}-queue.service"
  fi
  if [[ "$DEPLOY_SCHEDULER" == true ]]; then
    log 'Configuring Laravel scheduler (every minute)'
    printf '* * * * * www-data cd %s && %s artisan schedule:run > /dev/null 2>&1\n' "$DEPLOY_APP_DIR" "$PHP" \
      | root tee "/etc/cron.d/${SITE_ID}-scheduler" >/dev/null
    root chmod 0644 "/etc/cron.d/${SITE_ID}-scheduler"
  fi
}

configure_tls() {
  if [[ "$DEPLOY_ENABLE_TLS" != true ]]; then
    log 'TLS disabled in deployment config'
    return
  fi
  log 'Requesting/updating Lets Encrypt certificate (DNS and ports 80/443 must be ready)'
  local args=(--nginx --non-interactive --agree-tos --redirect
              --email "$DEPLOY_CERTBOT_EMAIL" -d "$DEPLOY_DOMAIN")
  if [[ "$DEPLOY_ENABLE_WWW" == true ]]; then args+=(-d "www.$DEPLOY_DOMAIN"); fi
  root certbot "${args[@]}"
  root nginx -t
  root systemctl reload nginx
  # Update APP_URL only after certificate issuance succeeded.
  set_env APP_URL "https://${DEPLOY_DOMAIN}" "$DEPLOY_APP_DIR/.env"
  "$PHP" artisan config:cache
  "$PHP" artisan app:integrations:check
  if [[ "$DEPLOY_QUEUE_WORKER" == true ]]; then
    "$PHP" artisan queue:restart
    root systemctl restart "${SITE_ID}-queue.service"
  fi
}

ensure_remote_git_consistency() {
  [[ -d "$DEPLOY_APP_DIR/.git" ]] || fail "No app repository on server. Run './deploy initial' first"
  cd "$DEPLOY_APP_DIR"
  [[ -z "$(git status --porcelain --untracked-files=normal)" ]] \
    || fail 'Remote repository has uncommitted changes; deployment aborted'
  [[ "$(git branch --show-current)" == main ]] || fail 'Server must already be on main; no automatic branch switch is allowed'
  local current_url
  current_url="$(git remote get-url origin)"
  [[ "$current_url" == "$DEPLOY_GIT_URL" ]] || fail 'Remote repository origin differs from DEPLOY_GIT_URL'
  git fetch origin main
  local server_origin_sha local_sha
  server_origin_sha="$(git rev-parse refs/remotes/origin/main)"
  [[ "$server_origin_sha" == "$DEPLOY_TARGET_SHA" ]] \
    || fail "Remote origin/main changed since local preflight (remote $server_origin_sha; expected $DEPLOY_TARGET_SHA)"
  local_sha="$(git rev-parse HEAD)"
  REMOTE_NEEDS_PULL=false
  if [[ "$local_sha" != "$server_origin_sha" ]]; then
    git merge-base --is-ancestor "$local_sha" "$server_origin_sha" \
      || fail 'Server HEAD diverged from origin/main; refusing destructive reset'
    REMOTE_NEEDS_PULL=true
  else
    log 'Server main already at target commit'
  fi
}

seed_inventory() {
  INVENTORY_SWITCH_STARTED=true
  local plan_file result_file fingerprint actual_source
  mkdir -p storage/app/private
  plan_file="$(mktemp storage/app/private/inventory-plan.XXXXXXXX)"
  result_file="$(mktemp storage/app/private/inventory-result.XXXXXXXX)"
  INVENTORY_PLAN_FILE="$plan_file"
  INVENTORY_TEMP_RESULT="$result_file"
  chmod 600 "$plan_file" "$result_file"
  log 'Validating delivered inventory and reviewing the complete replacement plan'
  if ! "$PHP" artisan inventory:replace --source="$DEPLOY_INVENTORY_REMOTE_SOURCE" --dry-run --json > "$plan_file"; then
    cat "$plan_file"
    fail 'Replacement preflight failed; old inventory was preserved'
  fi
  cat "$plan_file"
  actual_source="$("$PHP" -r '$r=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); echo $r["source_fingerprint"];' "$plan_file")"
  [[ "$actual_source" == "$DEPLOY_SOURCE_FINGERPRINT" ]] || fail 'Delivered source checksum differs from local validation; no replacement attempted'
  fingerprint="$("$PHP" -r '$r=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); echo $r["plan_fingerprint"];' "$plan_file")"
  [[ "$fingerprint" =~ ^[a-f0-9]{64}$ ]] || fail 'Invalid replacement plan fingerprint'
  log 'Backing up and replacing inventory using the exact verified plan'
  if ! "$PHP" artisan inventory:replace --source="$DEPLOY_INVENTORY_REMOTE_SOURCE" --allow-production --confirm-plan="$fingerprint" --json > "$result_file"; then
    cat "$result_file"
    fail 'Inventory replacement failed; inspect the recovery snapshot and JSON report'
  fi
  cat "$result_file"
  INVENTORY_RESULT_FILE="$result_file"
  INVENTORY_SMOKE_VEHICLE="$("$PHP" -r '$r=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); echo $r["smoke"]["vehicle"]??"";' "$result_file")"
  INVENTORY_SMOKE_IMAGE="$("$PHP" -r '$r=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); echo $r["smoke"]["image"]??"";' "$result_file")"
  [[ "$INVENTORY_SMOKE_VEHICLE" =~ ^/inventory/[a-z0-9-]+$ ]] || fail 'Missing vehicle smoke URL'
  [[ "$INVENTORY_SMOKE_IMAGE" =~ ^/storage/vehicles/inventory-releases/[a-z0-9/-]+/large/[0-9]+\.webp$ ]] || fail 'Missing image smoke URL'
  "$PHP" artisan inventory:storage-check
  # Reports are shown to the operator; snapshots remain in the private backup store.
  rm -f -- "$plan_file"
}

recover_inventory_after_smoke_failure() {
  local backup recovery_plan fingerprint
  [[ "$INVENTORY_RECOVERY_ATTEMPTED" == false ]] || return 0
  INVENTORY_RECOVERY_ATTEMPTED=true
  [[ -n "$INVENTORY_RESULT_FILE" && -f "$INVENTORY_RESULT_FILE" ]] || return 0
  backup="$("$PHP" -r '$r=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); if (($r["result"]??"") === "SUCCESS") echo $r["backup"]??"";' "$INVENTORY_RESULT_FILE")"
  [[ -n "$backup" ]] || return 0
  log 'Inventory smoke failed; restoring the consistent previous catalogue and media snapshot'
  recovery_plan="$(mktemp storage/app/private/inventory-recovery.XXXXXXXX)"
  chmod 600 "$recovery_plan"
  if "$PHP" artisan inventory:restore --backup="$backup" --dry-run > "$recovery_plan"; then
    fingerprint="$("$PHP" -r '$r=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); echo $r["plan_fingerprint"]??"";' "$recovery_plan")"
    if [[ "$fingerprint" =~ ^[a-f0-9]{64}$ ]]; then
      "$PHP" artisan inventory:restore --backup="$backup" --allow-production --confirm-plan="$fingerprint" || {
        printf 'Automatic inventory recovery failed; use the private snapshot reported above.\n' >&2
      }
    else
      printf 'Automatic recovery returned an invalid plan; use the private snapshot reported above.\n' >&2
    fi
  else
    cat "$recovery_plan"
    printf 'Automatic recovery preflight failed; use the private snapshot reported above.\n' >&2
  fi
  rm -f -- "$recovery_plan"
}

health_failed() {
  if [[ "$DEPLOY_RUN_SEED" == true ]]; then
    recover_inventory_after_smoke_failure || true
    "$PHP" artisan up || true
    DEPLOY_MAINTAINED=false
    fail 'Health check failed. Inventory recovery was attempted when a replacement snapshot was available; inspect the report above.'
  fi
  "$PHP" artisan down --retry=60 || true
  fail 'Health check failed; maintenance requested. Inspect nginx, PHP-FPM and Laravel logs.'
}

finish_deploy() {
  local status=$?
  if [[ "$status" -ne 0 && -n "$INVENTORY_RESULT_FILE" ]]; then
    recover_inventory_after_smoke_failure || true
    "$PHP" artisan up || true
    DEPLOY_MAINTAINED=false
  elif [[ "$status" -ne 0 && "$INVENTORY_SWITCH_STARTED" == true && "$DEPLOY_MAINTAINED" == true ]]; then
    "$PHP" artisan up || true
  fi
  [[ -z "$INVENTORY_PLAN_FILE" ]] || rm -f -- "$INVENTORY_PLAN_FILE"
  [[ -z "$INVENTORY_TEMP_RESULT" ]] || rm -f -- "$INVENTORY_TEMP_RESULT"
  return "$status"
}

release() {
  log "Deploying ${DEPLOY_TARGET_SHA}"
  cd "$DEPLOY_APP_DIR"
  # Fail early if composer / node / environment is missing; no guessing and no
  # destructive overwrites of the production .env.
  local composer_binary
  composer_binary="$(type -P composer)" || fail 'Composer not installed; run initial'
  command -v npm >/dev/null || fail 'NPM not installed; run initial'
  [[ -x "$PHP" ]] || fail 'Configured PHP runtime is missing'
  [[ "$(node -p 'process.versions.node.split(".")[0]')" == 22 ]] || fail 'Node 22 required (at least 22.12 for Vite 8)'
  node -e 'if (Number(process.versions.node.split(".")[1]) < 12) process.exit(1)' || fail 'Node 22.12 or newer required'
  [[ -f "$DEPLOY_APP_DIR/.env" ]] || fail 'Production .env missing; run initial or restore it'

  ensure_remote_git_consistency
  mkdir -p storage/app
  PREVIOUS_SHA="$(git rev-parse HEAD)"
  if [[ "$REMOTE_NEEDS_PULL" == true || ! -f storage/app/deploy-previous-sha ]]; then
    printf '%s\n' "$PREVIOUS_SHA" > storage/app/deploy-previous-sha
  fi
  local maintained=false
  if [[ -f vendor/autoload.php ]]; then
    log 'Enabling maintenance mode for in-place update'
    "$PHP" artisan down --retry=60
    maintained=true
    DEPLOY_MAINTAINED=true
  fi
  if [[ "$REMOTE_NEEDS_PULL" == true ]]; then
    log 'Running git pull --ff-only origin main'
    git pull --ff-only origin main
  fi
  [[ "$(git rev-parse HEAD)" == "$DEPLOY_TARGET_SHA" ]] || fail 'Unexpected server HEAD after pull'
  mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
  set_permissions
  log 'Installing PHP dependencies'
  "$PHP" "$composer_binary" install --no-dev --prefer-dist --no-interaction --optimize-autoloader
  "$PHP" "$composer_binary" check-platform-reqs --no-dev
  if [[ -f package.json ]]; then
    [[ -f package-lock.json ]] || fail 'package-lock.json required for reproducible frontend builds'
    log 'Installing Node dependencies and building frontend'
    npm ci --no-audit --no-fund
    npm run build
  fi
  # Only set APP_KEY when it is empty (first provisioning). Never rotate it on updates.
  if ! grep -Eq '^APP_KEY=base64:[A-Za-z0-9+/=]+' .env; then
    if grep -qE '^APP_KEY=[^[:space:]]+' .env; then
      log 'APP_KEY nonstandard but nonempty; preserving it'
    else
      log 'Generating initial Laravel APP_KEY'
      "$PHP" artisan key:generate --force
    fi
  fi
  log 'Checking integration config without network requests'
  "$PHP" artisan config:clear
  "$PHP" artisan app:integrations:check
  log 'Running production migrations'
  "$PHP" artisan migrate --force
  log 'Preparing and checking storage without replacing existing uploads'
  "$PHP" artisan inventory:storage-check --repair
  if [[ "$DEPLOY_RUN_SEED" == true ]]; then
    seed_inventory
  fi
  set_permissions
  log 'Optimizing application'
  "$PHP" artisan optimize:clear
  "$PHP" artisan optimize
  "$PHP" artisan app:integrations:check
  configure_nginx
  root systemctl reload "$PHP_FPM"
  if [[ "$DEPLOY_QUEUE_WORKER" == true ]] && root systemctl is-active --quiet "${SITE_ID}-queue.service"; then
    "$PHP" artisan queue:restart
    root systemctl restart "${SITE_ID}-queue.service"
  fi
  if [[ "$maintained" == true ]]; then
    "$PHP" artisan up
    DEPLOY_MAINTAINED=false
    INVENTORY_SWITCH_STARTED=false
  fi
  log 'Deployed successfully'
}

main() {
  preflight
  trap finish_deploy EXIT
  trap 'printf "REMOTE ERROR: deployment failed; inspect maintenance mode and storage/app/deploy-previous-sha before recovery. No blanket database rollback was attempted; inspect inventory recovery results above.\n" >&2' ERR
if [[ "$DEPLOY_MODE" == initial ]]; then
  bootstrap
  clone_if_missing
  configure_database_and_env
  set_permissions
  configure_nginx
  release
  configure_background_services
  configure_tls
else
  release
fi
# Validate framework health and the dynamic homepage against the actual local vhost.
health_paths=(/up / /inventory)
if [[ "$DEPLOY_RUN_SEED" == true ]]; then
  health_paths+=("$INVENTORY_SMOKE_VEHICLE" "$INVENTORY_SMOKE_IMAGE")
fi
for health_path in "${health_paths[@]}"; do
  if [[ "$DEPLOY_ENABLE_TLS" == true ]]; then
    curl --fail --silent --show-error --max-time 20 --output /dev/null \
      --resolve "${DEPLOY_DOMAIN}:443:127.0.0.1" "https://${DEPLOY_DOMAIN}${health_path}" \
      || health_failed
  else
    curl --fail --silent --show-error --max-time 20 --output /dev/null \
      --header "Host: ${DEPLOY_DOMAIN}" "http://127.0.0.1${health_path}" \
      || health_failed
  fi
done
[[ -z "$INVENTORY_RESULT_FILE" ]] || rm -f -- "$INVENTORY_RESULT_FILE"
log "Done: ${DEPLOY_DOMAIN} @ ${DEPLOY_TARGET_SHA}"

}

if [[ "${BASH_SOURCE[0]:-}" == "$0" || -z "${BASH_SOURCE[0]:-}" ]]; then
  main "$@"
fi
