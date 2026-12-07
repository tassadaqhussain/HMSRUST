#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 1 ]]; then
  echo "Usage: $0 <backup.dump|backup.dump.gpg> [target_database]" >&2
  exit 1
fi

BACKUP_FILE="$1"
TARGET_DB="${2:-${DB_DATABASE:-hms_restore_verify}}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-5432}"
DB_USER="${DB_USERNAME:-eapple}"

WORK_FILE="${BACKUP_FILE}"
if [[ "${BACKUP_FILE}" == *.gpg ]]; then
  : "${BACKUP_GPG_PASSPHRASE:?BACKUP_GPG_PASSPHRASE is required for encrypted backups}"
  WORK_FILE="${BACKUP_FILE%.gpg}.tmp.dump"
  gpg --batch --yes --passphrase "${BACKUP_GPG_PASSPHRASE}" --decrypt --output "${WORK_FILE}" "${BACKUP_FILE}"
fi

psql --host="${DB_HOST}" --port="${DB_PORT}" --username="${DB_USER}" -d postgres -tc "SELECT 1 FROM pg_database WHERE datname = '${TARGET_DB}'" | grep -q 1 || \
  createdb --host="${DB_HOST}" --port="${DB_PORT}" --username="${DB_USER}" "${TARGET_DB}"

pg_restore --host="${DB_HOST}" --port="${DB_PORT}" --username="${DB_USER}" \
  --clean --if-exists --no-owner --no-privileges --dbname="${TARGET_DB}" "${WORK_FILE}"

if [[ "${BACKUP_FILE}" == *.gpg ]]; then
  rm -f "${WORK_FILE}"
fi

echo "Verified restore completed into database: ${TARGET_DB}"
