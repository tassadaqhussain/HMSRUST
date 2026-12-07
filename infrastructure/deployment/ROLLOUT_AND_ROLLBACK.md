# Rollout & Rollback Procedure

## Zero-Downtime Deployment Sequence
1. Run `scripts/backup-db.sh` and verify checksum.
2. Put platform in maintenance window only if running breaking schema changes.
3. Run additive migrations (`php artisan migrate --force`).
4. Roll out new backend & Horizon worker containers (`STOPSIGNAL SIGTERM` graceful drain).
5. Roll out updated frontend static bundles and Rust services.
6. Verify `/api/v1/health` and `/api/v1/ready`.

## Rollback Procedure
1. Revert traffic / container image tags to previous immutable SHA.
2. Roll back additive migration batch only when safe (`php artisan migrate:rollback --step=1 --force`) or restore verified backup via `scripts/restore-db.sh`.
3. Flush stale Redis route/config caches and verify `/api/v1/ready`.
