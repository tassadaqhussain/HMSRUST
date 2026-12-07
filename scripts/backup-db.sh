#!/usr/bin/env bash
set -euo pipefail

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-5432}"
DB_NAME="${DB_DATABASE:-hms_dev}"
DB_USER="${DB_USERNAME:-eapple}"
BACKUP_DIR="${BACKUP_DIR:-./backups}"
TIMESTAMP="$(date -u +%Y%m%dT%H%M%SZ)"
OUT_FILE="${BACKUP_DIR}/${DB_NAME}_${TIMESTAMP}.dump"

mkdir -p "${BACKUP_DIR}"
pg_dump --host="${DB_HOST}" --port="${DB_PORT}" --username="${DB_USER}" \
  --format=custom --no-owner --no-privileges --file="${OUT_FILE}" "${DB_NAME}"

if [[ -n "${BACKUP_GPG_PASSPHRASE:-}" ]]; then
  gpg --batch --yes --passphrase "${BACKUP_GPG_PASSPHRASE}" --symmetric --cipher-algo AES256 "${OUT_FILE}"
  rm -f "${OUT_FILE}"
  shasum -a 256 "${OUT_FILE}.gpg" > "${OUT_FILE}.gpg.sha256"
  echo "Encrypted backup created: ${OUT_FILE}.gpg"
else
  shasum -a 256 "${OUT_FILE}" > "${OUT_FILE}.sha256"
  echo "Backup created: ${OUT_FILE}"
fi
