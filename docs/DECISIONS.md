# Architecture Decision Records (ADRs)

## ADR-001: Laravel 13 Modular Monolith + Rust Specialized Services
- **Decision**: Keep all transactional clinical, financial, and admin business logic in Laravel 13 (`apps/backend/app/Modules/*`), while delegating high-concurrency device ingestion, HL7/FHIR validation, optimization, analytics, and bulk data jobs to 5 Rust services (`services/rust-*`).
- **Rationale**: Avoids distributed monolith complexity and split-brain transactions while achieving memory/CPU efficiency where needed.

## ADR-002: PostgreSQL 18 UUIDv7 + Row-Level Security
- **Decision**: Use UUIDv7 primary keys, exact `NUMERIC(14,2)` monetary columns, non-superuser DB role (`hms_app`), and `FORCE ROW LEVEL SECURITY` on tenant-scoped tables.
- **Rationale**: Prevents B-tree index fragmentation, eliminates floating-point financial rounding errors, and enforces tenant isolation even below the ORM layer.

## ADR-003: WCAG 2.2 AA Secondary Text Token Adjustment on `#F6F8FB`
- **Decision**: Preserve exact Section 5 token `#64748B` for secondary text on `#FFFFFF` surfaces (4.76:1 contrast), and enforce `#475569` (`secondary` token, 7.10:1 contrast) when secondary text sits directly on `#F6F8FB` canvas backgrounds.
- **Rationale**: Mathematical luminance verification shows `#64748B` on `#F6F8FB` is 4.45:1 (just under WCAG AA 4.5:1 for normal text).

## ADR-004: Tamper-Evident Append-Only Audit Logs
- **Decision**: Protect `audit_logs` with a PostgreSQL `BEFORE UPDATE OR DELETE` trigger and SHA-256 hash chaining (`previous_hash`, `entry_hash`).
- **Rationale**: Satisfies healthcare audit integrity requirements.

## ADR-005: Separate `hospital-web` and `super-admin` Frontends Sharing `@hms/ui`
- **Decision**: Deploy Platform Super Admin (`apps/super-admin`) and Hospital Staff (`apps/hospital-web`) as distinct SPAs with independent navigation and auth boundaries while sharing `@hms/ui`, `@hms/design-tokens`, `@hms/api-client`, `@hms/validation`, and `@hms/shared-types`.
- **Rationale**: Reduces privilege boundary exposure and keeps UI consistent.

## ADR-006: Platform Admin PHI Separation
- **Decision**: Platform admins cannot invoke tenant operational/clinical routes and have no unrestricted clinical access; emergency support access uses explicit time-bounded `break_glass_grants` with full audit logging.
- **Rationale**: Protects patient privacy in multi-tenant SaaS operations.
