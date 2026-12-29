#!/bin/sh
# نسخة احتياطية، ثم تحديث، ثم فحص. وإن لم يعمل الإصدار الجديد عاد الكود والبيانات كما كانا.
set -u
cd "$(dirname "$0")" || exit 1
VERSION="${1:-}"
STEP=check
status() { printf '{"state":"%s","version":"%s","step":"%s","at":"%s"}\n' "$1" "$VERSION" "$STEP" "$(date '+%Y-%m-%d %H:%M')" > updates/status.part && chmod 644 updates/status.part && mv updates/status.part updates/status.json; }
stop() { echo "$(date) stopped at $STEP: $1"; status stopped; exit 1; }
printf '%s' "$VERSION" | grep -Eq '^[0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4}$' || { VERSION=invalid; stop "bad version"; }
status running
. ./.env
WAIT="${ERP_WAIT:-240}"
db() { docker compose exec -T -e MYSQL_PWD="$DB_PASSWORD" db "$@"; }
databases() { db mysql -uroot -N -e "SELECT schema_name FROM information_schema.schemata WHERE schema_name = 'erp' OR schema_name LIKE 'erp\\_%'"; }
healthy() {
    want="$1"; n=0
    while [ "$n" -lt "$WAIT" ]; do
        got=$(curl -fsS -m 5 "http://127.0.0.1:${ERP_PORT:-8080}/version.json" 2>/dev/null | sed -n 's/.*"version":"\([0-9.]*\)".*/\1/p')
        if [ -n "$got" ] && { [ -z "$want" ] || [ "$got" = "$want" ]; } && curl -fsS -m 10 -o /dev/null "http://127.0.0.1:${ERP_PORT:-8080}/login" 2>/dev/null; then return 0; fi
        sleep 3; n=$((n + 3))
    done
    return 1
}

STEP=download
git fetch --tags --quiet origin || stop "git fetch failed"
git rev-parse -q --verify "refs/tags/v$VERSION" >/dev/null || stop "release v$VERSION not found"
[ -z "$(git status --porcelain --untracked-files=no)" ] || stop "local changes in the code"
OLD=$(git rev-parse HEAD)

STEP=build
docker tag erp-app:current erp-app:previous || stop "no current image"
git checkout --quiet "v$VERSION" || stop "checkout failed"
if ! docker compose build app; then git checkout --quiet "$OLD"; docker tag erp-app:previous erp-app:current; stop "build failed"; fi

# يتوقف النظام قبل النسخ، فلا يُسجل شيء بعد النسخة ثم يضيع عند الرجوع
STEP=backup
docker compose stop app
FILE="backups/before-$VERSION-$(date +%Y%m%d-%H%M%S).sql"
umask 077
# shellcheck disable=SC2046
if ! db mysqldump -uroot --single-transaction --routines --no-tablespaces --databases $(databases) > "$FILE" || ! tail -c 200 "$FILE" | grep -q 'Dump completed'; then
    git checkout --quiet "$OLD"; docker tag erp-app:previous erp-app:current; docker compose up -d --no-build app
    stop "backup failed"
fi

STEP=start
docker compose up -d --no-build app
if healthy "$VERSION"; then
    gzip -f "$FILE"
    # تبقى آخر خمس نسخ
    ls -1t backups/before-*.sql.gz | tail -n +6 | while read -r f; do rm -f "$f"; done
    echo "$(date) updated to $VERSION"; status done; exit 0
fi

STEP=rollback
echo "$(date) version $VERSION did not start, going back"
docker compose logs --tail 40 app
docker compose stop app
git checkout --quiet "$OLD"
docker tag erp-app:previous erp-app:current
for d in $(databases); do db mysql -uroot -e "DROP DATABASE \`$d\`"; done
db mysql -uroot < "$FILE" || { STEP=restore-data; status failed; echo "RESTORE FAILED. The copy is safe in $FILE"; exit 1; }
docker compose up -d --no-build app
if healthy ""; then STEP=start; status rolled_back; else status failed; fi
gzip -f "$FILE"
exit 1
