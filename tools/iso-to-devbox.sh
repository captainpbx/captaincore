#!/usr/bin/env bash
# Convert an installed CaptainPBX ISO appliance into a git development box.
#
# After first-boot (`/etc/captainpbx/.stack-installed`), copy this file onto the VM
# and run it as root. It clones the product repos to /usr/src and points
# PHP-FPM, Nginx, Captain, and the job/event units at those trees.
#
#   scp tools/iso-to-devbox.sh root@<vm>:/tmp/
#   ssh root@<vm> bash /tmp/iso-to-devbox.sh
#
# Then SSH as `captain` (not root) and work in:
#   /usr/src/captaincore
#   /usr/src/captainpbx-modules
#   /usr/src/captainpbx-iso   (only with --with-iso)
#
# Revert to the baked /opt/captainpbx runtime:
#   bash /tmp/iso-to-devbox.sh --revert
#
set -euo pipefail

SRC_ROOT=/usr/src
CAPTAINCORE_DIR="$SRC_ROOT/captaincore"
MODULES_DIR="$SRC_ROOT/captainpbx-modules"
ISO_DIR="$SRC_ROOT/captainpbx-iso"
BAKE=/opt/captainpbx
ENVF=/etc/captainpbx/captain.env
MARKER=/etc/captainpbx/.dev-box
BACKUP=/var/lib/captainpbx/iso-to-devbox
FPM_POOL=/etc/php/8.4/fpm/pool.d/captain.conf
NGINX_SITE=/etc/nginx/sites-available/captainpbx
APP_USER=captain

CAPTAINCORE_HTTPS="${CAPTAIN_GIT_CAPTAINCORE_HTTPS:-https://github.com/captainpbx/captaincore.git}"
CAPTAINCORE_SSH="${CAPTAIN_GIT_CAPTAINCORE_SSH:-git@github.com:captainpbx/captaincore.git}"
MODULES_HTTPS="${CAPTAIN_GIT_MODULES_HTTPS:-https://github.com/captainpbx/captainpbx-modules.git}"
MODULES_SSH="${CAPTAIN_GIT_MODULES_SSH:-git@github.com:captainpbx/captainpbx-modules.git}"
ISO_HTTPS="${CAPTAIN_GIT_ISO_HTTPS:-https://github.com/captainpbx/captainpbx-iso.git}"
ISO_SSH="${CAPTAIN_GIT_ISO_SSH:-git@github.com:captainpbx/captainpbx-iso.git}"

TRANSPORT=auto
SKIP_CLONE=0
SKIP_APT=0
CLONE_ISO=0
DO_REVERT=0

log() { echo "[iso-to-devbox] $*"; }
die() { echo "[iso-to-devbox] ERROR: $*" >&2; exit 1; }

usage() {
  cat <<'EOF'
Usage: iso-to-devbox.sh [options]

  --https       Clone with HTTPS (default if no SSH key is present)
  --ssh         Clone with git@github.com (needs a GitHub key on this box)
  --skip-clone  Re-point runtime at existing /usr/src trees
  --skip-apt    Do not apt-get
  --with-iso    Also clone captainpbx-iso (needs access to that repository)
  --no-iso      Do not clone captainpbx-iso (default)
  --revert      Restore baked /opt/captainpbx Nginx/PHP/systemd paths
  -h, --help    Show this help
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --https) TRANSPORT=https; shift ;;
    --ssh) TRANSPORT=ssh; shift ;;
    --skip-clone) SKIP_CLONE=1; shift ;;
    --skip-apt) SKIP_APT=1; shift ;;
    --with-iso) CLONE_ISO=1; shift ;;
    --no-iso) CLONE_ISO=0; shift ;;
    --revert) DO_REVERT=1; shift ;;
    -h|--help) usage; exit 0 ;;
    *) die "unknown option: $1" ;;
  esac
done

[[ "$(id -u)" -eq 0 ]] || die "run as root on the installed ISO (then develop as user ${APP_USER})"
[[ -d "$BAKE" && -f "$ENVF" ]] || die "this does not look like an CaptainPBX appliance (missing $BAKE or $ENVF)"
id "$APP_USER" >/dev/null 2>&1 || die "OS user $APP_USER is missing"

set_kv() {
  local file="$1" key="$2" val="$3"
  mkdir -p "$(dirname "$file")"
  touch "$file"
  if grep -q "^${key}=" "$file" 2>/dev/null; then
    sed -i "s|^${key}=.*|${key}=${val}|" "$file"
  else
    printf '%s=%s\n' "$key" "$val" >> "$file"
  fi
}

has_ssh_key() {
  [[ -f /root/.ssh/id_ed25519 || -f /root/.ssh/id_rsa || -f /root/.ssh/id_ecdsa ]] \
    || [[ -f /opt/captainpbx/.ssh/id_ed25519 || -f /opt/captainpbx/.ssh/id_rsa ]]
}

pick_url() {
  local https="$1" ssh="$2"
  if [[ "$TRANSPORT" == "https" ]]; then
    printf '%s\n' "$https"
    return
  fi
  if [[ "$TRANSPORT" == "ssh" ]]; then
    printf '%s\n' "$ssh"
    return
  fi
  if has_ssh_key; then
    printf '%s\n' "$ssh"
  else
    printf '%s\n' "$https"
  fi
}

clone_or_update() {
  local dest="$1" url="$2"
  if [[ -d "$dest/.git" ]]; then
    log "updating $dest"
    git -C "$dest" remote set-url origin "$url" || true
    git -C "$dest" fetch --all --prune || log "git fetch failed for $dest (continuing)"
    return
  fi
  if [[ -e "$dest" && ! -d "$dest/.git" ]]; then
    die "$dest exists and is not a git clone; move it aside"
  fi
  log "cloning $url → $dest"
  git clone "$url" "$dest"
}

backup_file() {
  local src="$1" name="$2"
  [[ -f "$src" ]] || return 0
  mkdir -p "$BACKUP"
  if [[ ! -f "$BACKUP/$name" ]]; then
    cp -a "$src" "$BACKUP/$name"
  fi
}

restore_file() {
  local dest="$1" name="$2"
  [[ -f "$BACKUP/$name" ]] || return 0
  cp -a "$BACKUP/$name" "$dest"
}

write_dropin() {
  local unit="$1" body="$2"
  local dir="/etc/systemd/system/${unit}.d"
  mkdir -p "$dir"
  printf '%s\n' "$body" > "$dir/dev.conf"
}

remove_dropin() {
  local unit="$1"
  rm -f "/etc/systemd/system/${unit}.d/dev.conf"
  rmdir "/etc/systemd/system/${unit}.d" 2>/dev/null || true
}

restart_stack() {
  systemctl daemon-reload
  systemctl restart php8.4-fpm nginx captain-jobs captain-events 2>/dev/null \
    || systemctl restart php8.4-fpm nginx || true
}

revert() {
  [[ -d "$BACKUP" ]] || die "no backup at $BACKUP — nothing to revert"
  log "restoring baked appliance paths"
  restore_file "$FPM_POOL" fpm-captain.conf
  restore_file "$NGINX_SITE" nginx-captain
  restore_file "$ENVF" captain.env
  if [[ -f "$BACKUP/opt-captain.env" ]]; then
    cp -a "$BACKUP/opt-captain.env" "$BAKE/.env"
  fi
  remove_dropin captain-jobs.service
  remove_dropin captain-events.service
  if [[ -x "$BAKE/bin/captain" ]]; then
    ln -sfn "$BAKE/bin/captain" /usr/local/bin/captain
    ln -sfn "$BAKE/bin/captain" /usr/local/bin/captain
  fi
  rm -f "$MARKER" /etc/profile.d/captain-devbox.sh
  restart_stack
  log "reverted. Runtime is /opt/captainpbx again. Git trees in $SRC_ROOT were left in place."
  exit 0
}

if [[ "$DO_REVERT" -eq 1 ]]; then
  revert
fi

if [[ "$SKIP_APT" -ne 1 ]]; then
  if command -v apt-get >/dev/null 2>&1; then
    log "ensuring git, unzip, composer tools"
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -qq || log "apt-get update failed (offline?). Continuing."
    apt-get install -y -qq git unzip ca-certificates curl php-cli php-xml php-mbstring php-zip php-curl \
      2>/dev/null || log "apt-get install skipped or partial"
  fi
fi

command -v git >/dev/null 2>&1 || die "git is not installed"

mkdir -p "$SRC_ROOT" "$BACKUP"

if [[ "$SKIP_CLONE" -ne 1 ]]; then
  captaincore_url="$(pick_url "$CAPTAINCORE_HTTPS" "$CAPTAINCORE_SSH")"
  modules_url="$(pick_url "$MODULES_HTTPS" "$MODULES_SSH")"
  log "using remotes: $captaincore_url"
  clone_or_update "$CAPTAINCORE_DIR" "$captaincore_url"
  clone_or_update "$MODULES_DIR" "$modules_url"
  if [[ "$CLONE_ISO" -eq 1 ]]; then
    clone_or_update "$ISO_DIR" "$(pick_url "$ISO_HTTPS" "$ISO_SSH")"
  fi
fi

[[ -f "$CAPTAINCORE_DIR/bin/captain.php" ]] || die "Captain Core clone missing $CAPTAINCORE_DIR/bin/captain.php"
[[ -d "$MODULES_DIR/auth" ]] || die "modules clone missing $MODULES_DIR/auth"

git config --global --add safe.directory "$CAPTAINCORE_DIR" 2>/dev/null || true
git config --global --add safe.directory "$MODULES_DIR" 2>/dev/null || true
[[ -d "$ISO_DIR/.git" ]] && git config --global --add safe.directory "$ISO_DIR" 2>/dev/null || true

if [[ ! -f "$CAPTAINCORE_DIR/vendor/autoload.php" ]]; then
  if [[ -d "$BAKE/vendor" ]]; then
    log "seeding vendor/ from baked appliance"
    mkdir -p "$CAPTAINCORE_DIR/vendor"
    rsync -a "$BAKE/vendor/" "$CAPTAINCORE_DIR/vendor/"
  fi
fi

if command -v composer >/dev/null 2>&1; then
  COMPOSER=composer
elif [[ -x /usr/local/bin/composer ]]; then
  COMPOSER=/usr/local/bin/composer
else
  log "installing composer.phar"
  php -r 'copy("https://getcomposer.org/installer", "/tmp/composer-setup.php");' \
    || die "could not download composer (set network or copy vendor/ from $BAKE)"
  php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
  rm -f /tmp/composer-setup.php
  COMPOSER=/usr/local/bin/composer
fi

log "composer install (as $APP_USER)"
chown -R "$APP_USER:$APP_USER" "$CAPTAINCORE_DIR" "$MODULES_DIR"
[[ -d "$ISO_DIR" ]] && chown -R "$APP_USER:$APP_USER" "$ISO_DIR" || true
sudo -u "$APP_USER" "$COMPOSER" install --working-dir="$CAPTAINCORE_DIR" --no-interaction --no-scripts \
  || sudo -u "$APP_USER" "$COMPOSER" dump-autoload --working-dir="$CAPTAINCORE_DIR" --no-interaction \
  || log "composer failed; using seeded vendor if present"
[[ -f "$CAPTAINCORE_DIR/vendor/autoload.php" ]] || die "no vendor/autoload.php — composer install is required"

if [[ ! -f "$CAPTAINCORE_DIR/frontend/dist/index.html" && -f "$BAKE/frontend/dist/index.html" ]]; then
  log "copying baked frontend dist (run: cd /usr/src/captaincore/frontend && npm install && npx vite build)"
  mkdir -p "$CAPTAINCORE_DIR/frontend/dist"
  rsync -a "$BAKE/frontend/dist/" "$CAPTAINCORE_DIR/frontend/dist/"
  chown -R "$APP_USER:$APP_USER" "$CAPTAINCORE_DIR/frontend/dist"
fi

if [[ -f "$CAPTAINCORE_DIR/frontend/public/brand/logo.svg" ]]; then
  mkdir -p "$CAPTAINCORE_DIR/frontend/dist/brand"
  cp -a "$CAPTAINCORE_DIR/frontend/public/brand/logo.svg" "$CAPTAINCORE_DIR/frontend/dist/brand/logo.svg"
  chown -R "$APP_USER:$APP_USER" "$CAPTAINCORE_DIR/frontend/dist/brand"
elif [[ -f "$CAPTAINCORE_DIR/frontend/theme/brand/logo.svg" ]]; then
  mkdir -p "$CAPTAINCORE_DIR/frontend/dist/brand"
  cp -a "$CAPTAINCORE_DIR/frontend/theme/brand/logo.svg" "$CAPTAINCORE_DIR/frontend/dist/brand/logo.svg"
  chown -R "$APP_USER:$APP_USER" "$CAPTAINCORE_DIR/frontend/dist/brand"
fi

if [[ ! -d "$CAPTAINCORE_DIR/jobs-worker/node_modules/bullmq" && -d "$BAKE/jobs-worker/node_modules" ]]; then
  log "copying baked jobs-worker node_modules"
  mkdir -p "$CAPTAINCORE_DIR/jobs-worker/node_modules"
  rsync -a "$BAKE/jobs-worker/node_modules/" "$CAPTAINCORE_DIR/jobs-worker/node_modules/"
  chown -R "$APP_USER:$APP_USER" "$CAPTAINCORE_DIR/jobs-worker/node_modules"
fi

mkdir -p "$CAPTAINCORE_DIR/var/cache" "$CAPTAINCORE_DIR/var/log"
chown -R "$APP_USER:$APP_USER" "$CAPTAINCORE_DIR/var"

backup_file "$FPM_POOL" fpm-captain.conf
backup_file "$NGINX_SITE" nginx-captain
backup_file "$ENVF" captain.env
[[ -f "$BAKE/.env" ]] && backup_file "$BAKE/.env" opt-captain.env

log "pointing PHP-FPM, Nginx, and systemd at $SRC_ROOT"
if [[ -f "$FPM_POOL" ]]; then
  sed -i "s|^chdir = .*|chdir = ${CAPTAINCORE_DIR}|" "$FPM_POOL"
  sed -i "s|^env\[CAPTAIN_MODULES_DIR\] = .*|env[CAPTAIN_MODULES_DIR] = ${MODULES_DIR}|" "$FPM_POOL"
  sed -i "s|^env\[CAPTAINCORE_ROOT\] = .*|env[CAPTAINCORE_ROOT] = ${CAPTAINCORE_DIR}|" "$FPM_POOL"
  sed -i "s|^env\[APP_ENV\] = .*|env[APP_ENV] = dev|" "$FPM_POOL"
  if grep -q '^php_admin_value\[open_basedir\]' "$FPM_POOL"; then
    # Parent of the git trees must be allowed: PHP DirectoryIterator stats ".."
    sed -i "s|^php_admin_value\[open_basedir\] = .*|php_admin_value[open_basedir] = ${SRC_ROOT}:${CAPTAINCORE_DIR}:${MODULES_DIR}:${BAKE}:/var/lib/captainpbx:/var/spool/asterisk:/var/log/captainpbx:/run/captainpbx:/tmp:/dev:/proc|" "$FPM_POOL"
  fi
fi

if [[ -f "$NGINX_SITE" ]]; then
  sed -i "s|root /opt/captainpbx/frontend/dist;|root ${CAPTAINCORE_DIR}/frontend/dist;|" "$NGINX_SITE"
  sed -i "s|fastcgi_param SCRIPT_FILENAME /opt/captainpbx/app/public/index.php;|fastcgi_param SCRIPT_FILENAME ${CAPTAINCORE_DIR}/app/public/index.php;|" "$NGINX_SITE"
  sed -i "s|fastcgi_param DOCUMENT_ROOT /opt/captainpbx/app/public;|fastcgi_param DOCUMENT_ROOT ${CAPTAINCORE_DIR}/app/public;|" "$NGINX_SITE"
fi

set_kv "$ENVF" CAPTAIN_MODULES_DIR "$MODULES_DIR"
set_kv "$ENVF" CAPTAINCORE_ROOT "$CAPTAINCORE_DIR"
set_kv "$ENVF" CAPTAIN_WEBROOT "$CAPTAINCORE_DIR/frontend/dist"
set_kv "$ENVF" APP_ENV dev
set_kv "$ENVF" APP_DEBUG 1
cp -a "$ENVF" "$CAPTAINCORE_DIR/.env"
chown "$APP_USER:$APP_USER" "$CAPTAINCORE_DIR/.env"
chmod 0640 "$CAPTAINCORE_DIR/.env" "$ENVF"
chown root:"$APP_USER" "$ENVF"

write_dropin captain-jobs.service "$(cat <<EOF
[Service]
WorkingDirectory=${CAPTAINCORE_DIR}/jobs-worker
Environment=CAPTAIN_BIN=${CAPTAINCORE_DIR}/bin/captain
Environment=CAPTAIN_MODULES_DIR=${MODULES_DIR}
Environment=CAPTAINCORE_ROOT=${CAPTAINCORE_DIR}
ExecStart=
ExecStart=/usr/bin/node ${CAPTAINCORE_DIR}/jobs-worker/worker.js
EOF
)"

write_dropin captain-events.service "$(cat <<EOF
[Service]
WorkingDirectory=${CAPTAINCORE_DIR}
ProtectSystem=no
ProtectHome=no
ExecStart=
ExecStart=${CAPTAINCORE_DIR}/bin/captain events ingest
ReadWritePaths=/var/lib/captainpbx /var/log/captainpbx /opt/captainpbx/var ${CAPTAINCORE_DIR}/var
EOF
)"

ln -sfn "$CAPTAINCORE_DIR/bin/captain" /usr/local/bin/captain
ln -sfn "$CAPTAINCORE_DIR/bin/captain" /usr/local/bin/captain

cat > /etc/profile.d/captain-devbox.sh <<EOF
# CaptainPBX ISO → git development box
export CAPTAINCORE_ROOT=${CAPTAINCORE_DIR}
export CAPTAIN_MODULES_DIR=${MODULES_DIR}
export CAPTAIN_WEBROOT=${CAPTAINCORE_DIR}/frontend/dist
EOF
chmod 0644 /etc/profile.d/captain-devbox.sh

if [[ -f "$CAPTAINCORE_DIR/tools/iso-to-devbox.sh" ]]; then
  install -m 0755 "$CAPTAINCORE_DIR/tools/iso-to-devbox.sh" /usr/local/sbin/captain-iso-to-devbox
else
  install -m 0755 "$0" /usr/local/sbin/captain-iso-to-devbox
fi

printf 'converted %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > "$MARKER"

nginx -t
php-fpm8.4 -t
restart_stack

log "done. Baked runtime remains at $BAKE."
log "Work as user ${APP_USER}:"
log "  sudo -u ${APP_USER} -i"
log "  cd ${CAPTAINCORE_DIR}"
log "  php bin/captain"
log "Frontend rebuild: cd ${CAPTAINCORE_DIR}/frontend && npm install && npx vite build && sudo systemctl reload nginx"
log "Revert: sudo /usr/local/sbin/captain-iso-to-devbox --revert"
