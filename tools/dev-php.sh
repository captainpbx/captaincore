#!/bin/bash
# Dev helper: appliance PHP 8.4 with extensions from the ISO rootfs (this host only).
# On an installed ISO, /usr/bin/php is already the appliance binary - use that.
set -euo pipefail
ROOTFS="${CAPTAINPBX_ROOTFS:-/usr/src/captainpbx-build/rootfs}"
PHP="${ROOTFS}/usr/bin/php8.4"
EXT="${ROOTFS}/usr/lib/php/20240924"
if [[ ! -x "$PHP" ]]; then
  if [[ -x /usr/bin/php ]]; then
    exec /usr/bin/php "$@"
  fi
  echo "No PHP at $PHP and no /usr/bin/php" >&2
  exit 1
fi
exec "$PHP" \
  -d "extension_dir=${EXT}" \
  -d extension=phar \
  -d extension=mbstring \
  -d extension=ctype \
  -d extension=iconv \
  -d extension=intl \
  -d extension=tokenizer \
  -d extension=curl \
  -d extension=xml \
  -d extension=dom \
  -d extension=simplexml \
  -d extension=xmlwriter \
  -d extension=fileinfo \
  -d extension=zip \
  -d extension=mysqlnd \
  -d extension=pdo \
  -d extension=sqlite3 \
  -d extension=pdo_sqlite \
  -d extension=pdo_mysql \
  "$@"
