#!/usr/bin/env bash
# On the online server only, in the portal folder, as the user who owns it: takes the newest code from GitHub and
# makes it live. A dated copy of the database is made first (rule: a backup before every migration).
# Usage: bash tools/server-update.sh
set -euo pipefail
cd "$(dirname "$0")/.."

env_value() { grep -E "^$1=" .env | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB_NAME="$(env_value DB_DATABASE)"
mkdir -p ../backups
STAMP="$(date +%Y%m%d-%H%M%S)"

echo "1/6 Copy of the database to ../backups/$DB_NAME-$STAMP.sql.gz"
# The database password is read from ~/.my.cnf (see docs/subeb/GOING_ONLINE.md), never from the command line.
mysqldump --single-transaction --routines --triggers "$DB_NAME" | gzip > "../backups/$DB_NAME-$STAMP.sql.gz"
test -s "../backups/$DB_NAME-$STAMP.sql.gz"

echo "2/6 Maintenance page on"
php artisan down --retry=30 || true
trap 'php artisan up' EXIT

echo "3/6 New code from GitHub"
git pull --ff-only

echo "4/6 Libraries"
composer install --no-dev --optimize-autoloader --no-interaction

echo "5/6 Folders and database changes"
mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
php artisan migrate --force

echo "6/6 Caches"
php artisan config:cache
php artisan view:cache
echo "Done. The portal is live again."
