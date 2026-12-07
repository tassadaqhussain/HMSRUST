# Disaster Recovery & Backup Policy

## 1. Objectives

- **RPO (Recovery Point Objective)**: <= 5 minutes (PostgreSQL WAL archiving + MinIO/S3 replication).
- **RTO (Recovery Time Objective)**: <= 30 minutes for production database & stateless container failover.

## 2. Automated Backups (`scripts/backup-db.sh`)

- Uses `pg_dump --format=custom --no-owner --no-privileges` for atomic point-in-time consistent snapshots.
- Supports GPG AES-256 symmetric/asymmetric encryption prior to off-site S3/MinIO upload.
- Every backup run records checksums and sizes; restore drills use `scripts/restore-db.sh` into an isolated verification database before certifying backups.

## 3. Migration Safety

- Never execute destructive column drops or data truncations in production without a pre-migration verified backup and an explicit rollback script.
