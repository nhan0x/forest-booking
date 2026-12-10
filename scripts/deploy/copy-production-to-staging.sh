#!/usr/bin/env bash
# Make staging an exact copy of production's data: the whole database (accounts, KOC, bookings, videos, payments, …)
# and the uploaded files in storage/app. Production is only read. Staging's current data is backed up first, then replaced.
# Staging keeps its own .env (APP_KEY, APP_URL, database login), so it stays a separate site.
#
# Run as root on the VPS:
#   bash /var/www/forest-booking-staging/scripts/deploy/copy-production-to-staging.sh
# Add --yes to skip the confirmation question.
set -euo pipefail

PROD_APP=${PROD_APP:-/var/www/forest-booking}
STAGING_APP=${STAGING_APP:-/var/www/forest-booking-staging}
BACKUP_DIR=${BACKUP_DIR:-/var/backups/forest-booking}
STAMP=$(date +%F-%H%M%S)

fail() { echo "Lỗi: $*" >&2; exit 1; }

# Reads KEY=value from an app's .env, without surrounding quotes.
env_value() {
    grep -E "^$2=" "$1/.env" | tail -n1 | cut -d= -f2- | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"
}

as_app_user() {
    local app=$1
    shift
    (cd "$app" && sudo -u "$(stat -c %U "$app/artisan")" -H "$@")
}

[ "$(id -u)" -eq 0 ] || fail "chạy bằng root (sudo bash $0)."
[ -f "$PROD_APP/.env" ] || fail "không thấy $PROD_APP/.env."
[ -f "$STAGING_APP/.env" ] || fail "không thấy $STAGING_APP/.env."

PROD_DB=$(env_value "$PROD_APP" DB_DATABASE)
STAGING_DB=$(env_value "$STAGING_APP" DB_DATABASE)
[ -n "$PROD_DB" ] && [ -n "$STAGING_DB" ] || fail "không đọc được DB_DATABASE trong .env."
[ "$PROD_DB" != "$STAGING_DB" ] || fail "staging và production đang dùng chung database '$PROD_DB', không chép."
for db in "$PROD_DB" "$STAGING_DB"; do
    [ "$(mariadb -N -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '$db'")" = 1 ] \
        || fail "không thấy database '$db' trên MariaDB của máy này."
done

echo "Chép dữ liệu production → staging"
echo "  Database : $PROD_DB → $STAGING_DB"
echo "  File     : $PROD_APP/storage/app → $STAGING_APP/storage/app"
echo "  Toàn bộ dữ liệu hiện có của staging sẽ bị thay (có sao lưu trước vào $BACKUP_DIR)."
if [ "${1:-}" != "--yes" ]; then
    read -r -p "Gõ CHEP để tiếp tục: " answer
    [ "$answer" = "CHEP" ] || fail "đã huỷ, chưa thay đổi gì."
fi

install -d -m 700 "$BACKUP_DIR"
STAGING_DB_BACKUP="$BACKUP_DIR/staging-db-before-copy-$STAMP.sql.gz"
STAGING_FILES_BACKUP="$BACKUP_DIR/staging-files-before-copy-$STAMP.tar.gz"
PROD_DUMP="$BACKUP_DIR/production-db-for-staging-$STAMP.sql.gz"

echo "1/6 Sao lưu staging…"
mariadb-dump --single-transaction --quick --routines --triggers "$STAGING_DB" | gzip > "$STAGING_DB_BACKUP"
tar -czf "$STAGING_FILES_BACKUP" -C "$STAGING_APP" storage/app

echo "2/6 Xuất database production (chỉ đọc)…"
mariadb-dump --single-transaction --quick --routines --triggers "$PROD_DB" | gzip > "$PROD_DUMP"

echo "3/6 Tạm dừng staging…"
as_app_user "$STAGING_APP" php artisan down --retry=15 || true
finish() {
    local code=$?
    as_app_user "$STAGING_APP" php artisan up >/dev/null 2>&1 || true
    if [ "$code" -ne 0 ]; then
        echo "Có lỗi giữa chừng. Đưa staging về như trước bằng:" >&2
        echo "  gunzip -c $STAGING_DB_BACKUP | mariadb $STAGING_DB && tar -xzf $STAGING_FILES_BACKUP -C $STAGING_APP" >&2
    fi
}
trap finish EXIT

echo "4/6 Thay database staging bằng bản production…"
{
    echo 'SET FOREIGN_KEY_CHECKS=0;'
    mariadb -N -e "SELECT CONCAT('DROP ', IF(table_type = 'VIEW', 'VIEW', 'TABLE'), ' IF EXISTS \`', table_name, '\`;') FROM information_schema.tables WHERE table_schema = '$STAGING_DB'"
} | mariadb "$STAGING_DB"
gunzip -c "$PROD_DUMP" | mariadb "$STAGING_DB"
# Logins and cached numbers belong to the production site, not data: everyone signs in to staging again.
mariadb "$STAGING_DB" -e 'TRUNCATE TABLE sessions; TRUNCATE TABLE cache; TRUNCATE TABLE cache_locks;'

echo "5/6 Chép file đã tải lên…"
if command -v rsync >/dev/null 2>&1; then
    rsync -a --delete "$PROD_APP/storage/app/" "$STAGING_APP/storage/app/"
else
    rm -rf "${STAGING_APP:?}/storage/app"
    cp -a "$PROD_APP/storage/app" "$STAGING_APP/storage/app"
fi

echo "6/6 Làm mới staging…"
as_app_user "$STAGING_APP" php artisan migrate --force
as_app_user "$STAGING_APP" php artisan cache:clear --quiet
as_app_user "$STAGING_APP" php artisan optimize --quiet
as_app_user "$STAGING_APP" php artisan filament:optimize --quiet

echo
echo "Đối chiếu (hai cột phải giống nhau):"
printf '%-18s %22s %22s\n' "Bảng" "production" "staging"
for table in users creators bookings videos payments payment_requests products audit_logs; do
    prod=$(mariadb -N "$PROD_DB" -e "SELECT COUNT(*) FROM \`$table\`" 2>/dev/null || echo '-')
    staging=$(mariadb -N "$STAGING_DB" -e "SELECT COUNT(*) FROM \`$table\`" 2>/dev/null || echo '-')
    printf '%-18s %22s %22s\n' "$table" "$prod dòng" "$staging dòng"
done
prod_accounts=$(mariadb -N "$PROD_DB" -e "SELECT MD5(GROUP_CONCAT(CONCAT_WS('|', id, email, role, password, is_active) ORDER BY id)) FROM users")
staging_accounts=$(mariadb -N "$STAGING_DB" -e "SELECT MD5(GROUP_CONCAT(CONCAT_WS('|', id, email, role, password, is_active) ORDER BY id)) FROM users")
[ "$prod_accounts" = "$staging_accounts" ] && echo "Tài khoản (email, vai trò, mật khẩu): giống production." || fail "tài khoản staging chưa khớp production."
echo
echo "Xong. Bản sao lưu staging cũ: $STAGING_DB_BACKUP và $STAGING_FILES_BACKUP"
