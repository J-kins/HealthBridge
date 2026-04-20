#!/usr/bin/env bash
# Load .env from repo root if present, then apply demo seed SQL.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
ENV_FILE="$ROOT/.env"
if [[ -f "$ENV_FILE" ]]; then
  set -a
  # shellcheck disable=SC1090
  source "$ENV_FILE"
  set +a
fi
HOST="${DB_HOST:-127.0.0.1}"
PORT="${DB_PORT:-3306}"
USER="${DB_USER:-root}"
PASS="${DB_PASS:-}"
DB="${DB_NAME:-healthbridge}"

SQL_FILE="$ROOT/database/seeders/dev_patient_search_demo.sql"
if [[ ! -f "$SQL_FILE" ]]; then
  echo "Missing $SQL_FILE" >&2
  exit 1
fi

if [[ -n "$PASS" ]]; then
  mysql -h"$HOST" -P"$PORT" -u"$USER" -p"$PASS" "$DB" <"$SQL_FILE"
else
  mysql -h"$HOST" -P"$PORT" -u"$USER" "$DB" <"$SQL_FILE"
fi

echo "Demo seed applied to database $DB on $HOST:$PORT"
