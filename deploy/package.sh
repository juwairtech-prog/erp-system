#!/bin/sh
# يبني حزمة كاملة جاهزة للرفع: الكود والمكتبات والتصميم والمثبّت. الاستخدام: sh deploy/package.sh /path/erp-system.zip
set -eu
OUT="${1:?Usage: sh deploy/package.sh /path/erp-system.zip}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
[ -d "$ROOT/public/css" ] && [ -d "$ROOT/public/fonts" ] || { echo "Run npm run build first"; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
APP="$WORK/erp-system"; mkdir "$APP"
# ما في المستودع فقط، فلا يدخل ملف .env ولا بيانات محلية
git -C "$ROOT" archive HEAD | tar -x -C "$APP"
cp -r "$ROOT/public/css" "$ROOT/public/fonts" "$APP/public/"
mkdir -p "$APP/bootstrap/cache" "$APP/storage/import" "$APP/storage/app" "$APP/storage/logs" "$APP/storage/framework/cache/data" "$APP/storage/framework/sessions" "$APP/storage/framework/views"
for d in storage/import storage/app storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache; do [ -n "$(ls -A "$APP/$d")" ] || : > "$APP/$d/.gitkeep"; done
[ -z "${COMPOSER_FILE:-}" ] || { cp "$COMPOSER_FILE" "$APP/composer.build.json"; cp "${COMPOSER_FILE%.json}.lock" "$APP/composer.build.lock"; export COMPOSER=composer.build.json; }
(cd "$APP" && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet)
rm -f "$APP"/composer.build.* "$APP"/bootstrap/cache/*.php
CODE="$(openssl rand -hex 5)"
VERSION="$(php -r 'require $argv[1]; echo App\Modules\Platform\Support\Changelog::current();' "$APP/app/Modules/Platform/Support/Changelog.php")"
cp "$APP/deploy/shared/root.htaccess" "$APP/.htaccess"
sed "s/__INSTALL_CODE__/$CODE/" "$APP/deploy/shared/install.php" > "$APP/public/install.php"
sed "s/__INSTALL_CODE__/$CODE/; s/__VERSION__/$VERSION/" "$APP/deploy/shared/INSTALL.html" > "$APP/INSTALL.html"
rm -f "$OUT"; (cd "$APP" && zip -qr9 "$OUT" .)
echo "$OUT version $VERSION, $(du -h "$OUT" | cut -f1)"
