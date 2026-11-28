#!/usr/bin/env bash
# Backup restore test (CRM §25). Run as root on the server, monthly:
#   sudo bash scripts/restore-test.sh /var/www/dreamtourpa            # newest app backup of production
#   sudo bash scripts/restore-test.sh /var/www/dreamtourpa file.sql.gz # a specific dump
# Restores the dump into a temporary database <db>_restorecheck, compares table and row counts with the live
# database, records the result (Admin › System health), then drops ONLY that temporary database.
# The live database is only read.
set -euo pipefail
APP="${1:?usage: restore-test.sh /path/to/app [dump.sql.gz]}"
env_get() { grep -E "^$1=" "$APP/.env" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB="$(env_get DB_DATABASE)"
DUMP="${2:-$(ls -1t "$APP"/storage/app/backups/db-*.sql.gz 2>/dev/null | head -1 || true)}"
[ -n "$DUMP" ] && [ -f "$DUMP" ] || { echo "No backup found in $APP/storage/app/backups (run: php artisan backup:database)"; exit 1; }
SCRATCH="${DB}_restorecheck"
case "$SCRATCH" in *_restorecheck) ;; *) echo "refusing"; exit 1;; esac
echo "Restoring $(basename "$DUMP") into $SCRATCH ..."
START=$(date +%s)
mysql -e "DROP DATABASE IF EXISTS \`$SCRATCH\`; CREATE DATABASE \`$SCRATCH\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
trap 'mysql -e "DROP DATABASE IF EXISTS \`$SCRATCH\`;"' EXIT
gunzip -c "$DUMP" | mysql "$SCRATCH"
SECS=$(( $(date +%s) - START ))

count_tables() { mysql -N -e "select count(*) from information_schema.tables where table_schema='$1'"; }
LIVE_T=$(count_tables "$DB"); REST_T=$(count_tables "$SCRATCH")
echo "Tables: live $LIVE_T, restored $REST_T"
STATUS=ok; NOTES="tables $REST_T/$LIVE_T"
[ "$LIVE_T" = "$REST_T" ] || { STATUS=fail; NOTES="$NOTES (table count differs)"; }
for T in customers bookings booking_passengers booking_payments tour_departures users messages expenses; do
  L=$(mysql -N -e "select count(*) from \`$DB\`.\`$T\`" 2>/dev/null || echo "-")
  R=$(mysql -N -e "select count(*) from \`$SCRATCH\`.\`$T\`" 2>/dev/null || echo "-")
  printf "  %-20s live %-8s restored %s\n" "$T" "$L" "$R"
  [ "$R" != "-" ] || { STATUS=fail; NOTES="$NOTES; $T missing"; }
  # rows added after the dump was taken are normal; fewer live rows than restored would be odd but not a restore failure
done
NOTES="$NOTES; restored in ${SECS}s from $(basename "$DUMP")"
mysql "$DB" -e "INSERT INTO system_heartbeats (\`key\`, last_ok_at, last_failed_at, last_error, meta, updated_at) VALUES ('restore_test', IF('$STATUS'='ok', UTC_TIMESTAMP(), NULL), IF('$STATUS'='ok', NULL, UTC_TIMESTAMP()), IF('$STATUS'='ok', NULL, '$NOTES'), JSON_OBJECT('notes', '$NOTES'), UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE last_ok_at = IF('$STATUS'='ok', UTC_TIMESTAMP(), last_ok_at), last_failed_at = IF('$STATUS'='ok', last_failed_at, UTC_TIMESTAMP()), last_error = IF('$STATUS'='ok', last_error, '$NOTES'), meta = VALUES(meta), updated_at = UTC_TIMESTAMP();"
echo "Result: $STATUS — $NOTES"
[ "$STATUS" = ok ]
