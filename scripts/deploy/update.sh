#!/usr/bin/env bash
# Pull the latest code of the checked-out branch and refresh caches. Works for any copy of the app
# (production: /var/www/forest-booking on main, staging: /var/www/forest-booking-staging on staging).
# Run as the "forest" user, by hand or through scripts/deploy/forest-deploy.sh from CI.
set -euo pipefail
APP=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
cd "$APP"
BEFORE=$(git rev-parse --short HEAD)
php artisan down --retry=15 || true
trap 'php artisan up' EXIT
git fetch --quiet origin
git merge --ff-only --quiet "origin/$(git rev-parse --abbrev-ref HEAD)"
composer install --no-dev --optimize-autoloader --no-interaction --quiet
php artisan migrate --force
php artisan filament:assets --quiet
php artisan optimize --quiet
php artisan filament:optimize --quiet
echo "Đã cập nhật $APP: $BEFORE → $(git log -1 --format='%h %s')"
