#!/usr/bin/env bash
# Nightly backup of the database and uploaded files, kept 14 days. Installed as root cron (see guide).
set -euo pipefail
DIR=/var/backups/forest-booking
STAMP=$(date +%F-%H%M)
mkdir -p "$DIR"
chmod 700 "$DIR"
mariadb-dump --single-transaction --quick forest_booking | gzip > "$DIR/db-$STAMP.sql.gz"
tar -czf "$DIR/files-$STAMP.tar.gz" -C /var/www/forest-booking storage/app
find "$DIR" -type f -mtime +14 -delete
echo "$(date '+%F %T') backup ok: $(du -sh "$DIR" | cut -f1)" >> /var/log/forest-backup.log
