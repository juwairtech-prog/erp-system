#!/bin/sh
# تشغيل النظام على الخادم. المفاتيح تُشتق من كلمة مرور القاعدة السرية إن لم تُحدَّد.
set -e
derive() { printf '%s' "$1:$DB_PASSWORD" | openssl dgst -sha256 -binary | openssl base64 -A; }
[ -n "$DB_PASSWORD" ] || { echo "DB_PASSWORD is missing"; exit 1; }
export APP_KEY="${APP_KEY:-base64:$(derive erp-app-key)}"
if [ -z "$SETUP_KEY" ]; then
    export SETUP_KEY="$(derive erp-setup-key | tr -dc 'a-zA-Z0-9' | cut -c1-10)"
    echo "Setup key (first run only): $SETUP_KEY"
fi
php artisan migrate --force
php artisan config:cache
php artisan view:cache
exec frankenphp php-server --listen ":${PORT:-8080}" --root public/
