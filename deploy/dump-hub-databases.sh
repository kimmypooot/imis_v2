#!/usr/bin/env bash
#
# Dumps each connected system's local database for import into production.
#
# Every table keeps its structure, but tables that only make sense on the
# machine they were made on are dumped EMPTY: sign-ins, cache, queued jobs,
# reset links, API tokens, and the IMIS single sign-out references. Dropping
# them outright would leave production without a `sessions` or `cache` table.
#
# Usage (Git Bash, from anywhere):
#   bash deploy/dump-hub-databases.sh [output-folder]
#
# Settings (environment variables):
#   MYSQLDUMP  path to mysqldump   (default C:/xampp/mysql/bin/mysqldump.exe)
#   DB_USER    local MySQL user     (default root)
#   DB_PASS    local MySQL password (default empty)
#   EMPTY_LOGS=1 also dump audit, sign-in, visit and email logs empty (default:
#                kept, since PROCTAD and ERIS logs include legacy history)
#
# Each file is one database; on the server, create the database
# (utf8mb4_unicode_ci) and import the file into it, then run
# `php artisan migrate --force` and `php artisan optimize:clear` in that app.
# Then link each system to the production IMIS ids: Admin → Hub Links Sync
# (or `php artisan imis:sync-hub-links --apply` in IMIS).

set -euo pipefail

OUT="${1:-./hub-dumps}"
MYSQLDUMP="${MYSQLDUMP:-C:/xampp/mysql/bin/mysqldump.exe}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-}"

mkdir -p "$OUT"

# Tables every Laravel app has that belong to the machine, not the data.
COMMON="sessions cache cache_locks jobs job_batches failed_jobs password_reset_tokens imis_sessions"

# History tables, emptied only with EMPTY_LOGS=1: sign-ins, page visits, emails sent.
LOGS_COMMON="audit_logs"

# database | table prefix | extra machine-only tables | extra log tables
SYSTEMS=(
  "proctad_db|proctad_|scanner_sessions|email_logs"
  "jportal||page_visits|"
  "csc_tims-db||scan_links|activity_logs email_logs site_visits site_visit_days"
  "csc_recruitment||personal_access_tokens anonymization_tokens|login_audits visitor_counts"
  "gad_corner|||"
  "ict_srts_v2|||"
  "ipcrs_v2|||"
  "psed_humans|||"
  "eris|||"
  "intern_v2|||"
  "rooms|||"
  "new_msdeserve|||"
  "psed|||"
  "etts||kiosk_pairing_codes|"
  "psed_app|||"
  "bmis|||"
)

auth=(-u "$DB_USER")
[ -n "$DB_PASS" ] && auth+=("-p$DB_PASS")
common_flags=(--single-transaction --routines --triggers --default-character-set=utf8mb4 --skip-dump-date)

for entry in "${SYSTEMS[@]}"; do
  IFS='|' read -r db prefix extra logs <<<"$entry"

  empty="$COMMON $extra"
  [ "${EMPTY_LOGS:-0}" = "1" ] && empty="$empty $LOGS_COMMON $logs"

  ignore=()
  listed=""
  for table in $empty; do
    ignore+=("--ignore-table=$db.$prefix$table")
    listed="$listed $prefix$table"
  done

  file="$OUT/$db.sql"
  echo "== $db -> $file"
  echo "   dumped empty:$listed"

  # 1) Every table's structure (no rows).
  "$MYSQLDUMP" "${auth[@]}" "${common_flags[@]}" --no-data "$db" >"$file"
  # 2) The rows of every table except the machine-only ones.
  "$MYSQLDUMP" "${auth[@]}" "${common_flags[@]}" --no-create-info --skip-triggers "${ignore[@]}" "$db" >>"$file"
done

echo
echo "Done: one file per database in $OUT."
