#!/bin/sh
# تشغيل النظام على الخادم. المفاتيح تُشتق من كلمة مرور القاعدة السرية إن لم تُحدَّد.
set -e
# مفاتيح النسخة التجريبية تختلف عن مفاتيح الموقع
salt=""; [ "$ERP_STAGING" != "true" ] || salt="staging:"
derive() { printf '%s' "$1:$salt$DB_PASSWORD" | openssl dgst -sha256 -binary | openssl base64 -A; }
[ -n "$DB_PASSWORD" ] || { echo "DB_PASSWORD is missing"; exit 1; }
export APP_KEY="${APP_KEY:-base64:$(derive erp-app-key)}"
if [ -z "$SETUP_KEY" ]; then
    export SETUP_KEY="$(derive erp-setup-key | tr -dc 'a-zA-Z0-9' | cut -c1-10)"
    echo "Setup key (first run only): $SETUP_KEY"
fi
# النسخة التجريبية لها قاعدة مستقلة تُنشأ أول مرة
[ "$ERP_STAGING" != "true" ] || php -r '$n = getenv("DB_DATABASE"); preg_match("/^[a-z_]{3,40}$/", $n) || exit(1); (new PDO("mysql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")))->exec("CREATE DATABASE IF NOT EXISTS `$n` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");'
[ -z "$ERP_FILES_PATH" ] || mkdir -p "$ERP_FILES_PATH"
# فشل النسخة لا يوقف الموقع، ويظهر في السجل
php artisan erp:before-update || echo "WARNING: copy before update failed"
php artisan erp:migrate
php artisan config:cache
php artisan view:cache
# النسخ الليلي وما يُجدول بعده
[ "$ERP_STAGING" = "true" ] || php artisan schedule:work >/dev/null 2>&1 &
exec frankenphp php-server --listen ":${PORT:-8080}" --root public/
