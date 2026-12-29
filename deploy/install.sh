#!/bin/sh
# تركيب النظام على خادم Linux فيه Docker وgit. يُشغّل مرة واحدة من داخل المستودع: sudo sh deploy/install.sh https://erp.company.com
set -eu
cd "$(dirname "$0")"
URL="${1:?Usage: sh deploy/install.sh https://erp.company.com}"
command -v docker >/dev/null && docker compose version >/dev/null || { echo "Install Docker first: https://docs.docker.com/engine/install/"; exit 1; }
if [ ! -f .env ]; then
    rand() { openssl rand -hex "$1"; }
    umask 077
    printf 'APP_URL=%s\nDB_PASSWORD=%s\nSETUP_KEY=%s\nERP_PORT=8080\n' "$URL" "$(rand 24)" "$(rand 6)" > .env
fi
mkdir -p updates backups
chmod 700 backups
docker compose up -d --build
# برنامج التحديث يعمل على الخادم نفسه، لأن النظام داخل الحاوية لا يستطيع إعادة بناء نفسه
if command -v systemctl >/dev/null; then
    printf '[Unit]\nDescription=ERP updater\nAfter=docker.service\n\n[Service]\nExecStart=/bin/sh %s/updater.sh\nRestart=always\n\n[Install]\nWantedBy=multi-user.target\n' "$(pwd)" > /etc/systemd/system/erp-updater.service
    systemctl daemon-reload
    systemctl enable --now erp-updater
else
    echo "No systemd: keep 'sh $(pwd)/updater.sh' running yourself."
fi
echo "Ready on port 8080. Setup key: $(grep SETUP_KEY .env | cut -d= -f2)"
echo "Keep a copy of $(pwd)/.env somewhere safe. Without it, saved chats and integration passwords cannot be opened."
