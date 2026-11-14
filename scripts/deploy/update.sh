#!/usr/bin/env bash
# Pull the latest code from GitHub and refresh caches. Run as the "forest" user: ./scripts/deploy/update.sh
set -euo pipefail
cd /var/www/forest-booking
php artisan down --retry=15 || true
trap 'php artisan up' EXIT
git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan filament:assets
php artisan optimize
php artisan filament:optimize
echo "Đã cập nhật: $(git log -1 --format='%h %s')"
