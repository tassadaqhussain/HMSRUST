# Enterprise Hospital Management System (HMS)

Production-grade, multi-tenant Hospital Management System built as a **Laravel 13 modular monolith** backed by **PostgreSQL 18** (with Row-Level Security), **Redis**, **RabbitMQ**, **Rust specialized services**, and **React 19 + TypeScript** applications.

## Repository Layout

```text
├── apps/
│   ├── backend/           # Laravel 13 modular monolith API (/api/v1)
│   ├── hospital-web/      # Hospital staff & administrator web portal (port 5173)
│   ├── super-admin/       # Platform Super Admin control plane (port 5174)
│   ├── patient-portal/    # Phase 7: Patient web portal
│   ├── patient-mobile/    # Phase 7: Patient Expo mobile app
│   └── doctor-mobile/     # Phase 7: Doctor Expo mobile app
├── services/              # Rust stable specialized services (Axum/Tokio/SQLx)
│   ├── rust-device-gateway/
│   ├── rust-fhir-engine/
│   ├── rust-scheduler/
│   ├── rust-analytics/
│   └── rust-data-processor/
├── packages/              # Shared TypeScript packages
│   ├── design-tokens/     # Centralized tokens, tenant overrides, WCAG contrast utils
│   ├── shared-types/      # Domain & API TypeScript interfaces
│   ├── event-contracts/   # Versioned RabbitMQ / Outbox schemas (v1)
│   ├── validation/        # Shared Zod schemas
│   ├── api-client/        # Typed HTTP client with Correlation ID & Idempotency
│   └── ui/                # Clinical enterprise UI library (Radix, Tailwind, TanStack)
├── infrastructure/        # Dockerfiles, Nginx, Prometheus, Grafana, rollout docs
├── tests/                 # Playwright E2E, integration, security & performance suites
├── scripts/               # Encrypted pg_dump backup & restore utilities
└── docs/                  # Complete architecture, ERD, security, UI & progress docs
```

## Quick Start (Local Host with PostgreSQL 18 & Redis)

```bash
# 1. Install Node workspace dependencies
pnpm install

# 2. Install PHP dependencies & migrate/seed PostgreSQL
cd apps/backend
composer install
php artisan migrate:fresh --seed
cd ../..

# 3. Run backend tests (Pest) & frontend tests (Vitest)
pnpm backend:test
pnpm test

# 4. Start backend + frontend apps in separate terminals
pnpm backend:serve
pnpm dev:hospital
pnpm dev:super-admin
```

## Docker Compose Stack

```bash
docker compose up -d
```

See [docs/PROGRESS.md](docs/PROGRESS.md) for current phase status and [docs/IMPLEMENTATION_PLAN.md](docs/IMPLEMENTATION_PLAN.md) for the full 9-phase roadmap.
