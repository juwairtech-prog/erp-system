#!/bin/sh
# ينتظر طلب التحديث من شاشة «الإصدار والتحديثات» ثم ينفذه.
cd "$(dirname "$0")" || exit 1
while :; do
    if [ -f updates/request ]; then
        version=$(head -c 20 updates/request | tr -d '\r\n')
        sh ./update.sh "$version" >> backups/update.log 2>&1
        rm -f updates/request
    fi
    [ "${1:-}" = once ] && exit 0
    sleep 10
done
