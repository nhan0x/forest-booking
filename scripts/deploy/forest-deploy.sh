#!/usr/bin/env bash
# Forced command for the CI deploy key (installed as /usr/local/bin/forest-deploy).
# The key in ~forest/.ssh/authorized_keys can only run this, and this only accepts "staging" or "production".
set -euo pipefail
case "${SSH_ORIGINAL_COMMAND:-}" in
  production) APP=/var/www/forest-booking ;;
  staging)    APP=/var/www/forest-booking-staging ;;
  *) echo "Chỉ chấp nhận: staging | production" >&2; exit 2 ;;
esac
exec flock -n "/tmp/forest-deploy-${SSH_ORIGINAL_COMMAND}.lock" "$APP/scripts/deploy/update.sh"
