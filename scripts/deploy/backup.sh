#!/usr/bin/env bash
# Nightly backup of the database and uploaded files, kept 14 days. Installed as root cron (see guide).
# Transfer screenshots (payment-proofs) are left out on purpose: the app deletes them 30 days after upload.
set -euo pipefail
DIR=/var/backups/forest-booking
STAMP=$(date +%F-%H%M)
mkdir -p "$DIR"
chmod 700 "$DIR"
mariadb-dump --single-transaction --quick forest_booking | gzip > "$DIR/db-$STAMP.sql.gz"
tar -czf "$DIR/files-$STAMP.tar.gz" -C /var/www/forest-booking \
    --exclude=storage/app/private/payment-proofs \
    --exclude=storage/app/private/livewire-tmp \
    storage/app
find "$DIR" -type f -mtime +14 -delete
echo "$(date '+%F %T') backup ok: $(du -sh "$DIR" | cut -f1)" >> /var/log/forest-backup.log
