# Deployment & Operations Guide

## 1. Environments

- **Local Native**: PostgreSQL 18 (`localhost:5432`), Redis (`localhost:6379`), Laravel (`php artisan serve`), Vite (`hospital-web` :5173, `super-admin` :5174).
- **Docker Compose**: Full stack (`postgres`, `redis`, `rabbitmq`, `minio`, `mailpit`, `backend`, `queue-worker`, `scheduler`, `reverb`, `nginx`, `hospital-web`, `super-admin`, `prometheus`, `grafana`, plus `rust` profile services).
- **Staging / Production**: Multi-replica Laravel PHP-FPM + Horizon workers + Reverb + Rust services behind Nginx/Load Balancer with TLS termination, external managed PostgreSQL with PITR, and S3 object storage.

## 2. Health & Readiness Probes

- `GET /api/v1/health` — Liveness probe (`200 OK`, app version + timestamp).
- `GET /api/v1/ready` — Readiness probe verifying PostgreSQL connectivity (`SELECT 1`) and Redis `PING`; returns `503` if dependencies are unreachable.
- Rust services expose `/health` and `/ready` on ports `9101`–`9105`.

See [infrastructure/deployment/ROLLOUT_AND_ROLLBACK.md](../infrastructure/deployment/ROLLOUT_AND_ROLLBACK.md) for zero-downtime deployment and migration rollback steps.
