# Enterprise HMS — Engineering & Architecture Standards (`AGENTS.md`)

This repository implements an enterprise multi-tenant Hospital Management System (HMS) built as a Laravel 13 modular monolith + Rust specialized services + React 19 / TypeScript strict monorepo.

## 1. Core Architectural Rules

1. **Authoritative Store**: Laravel 13 + PostgreSQL 18 is the authoritative owner of all transactional business, clinical, and financial data.
2. **Rust Service Boundaries**: Rust services (`services/rust-*`) handle high-concurrency ingestion, HL7/FHIR validation, scheduling optimization, analytics, and bulk import/export. Rust services MUST NEVER directly write to Laravel-owned clinical or financial tables; they communicate via authenticated internal APIs and versioned RabbitMQ event contracts (`packages/event-contracts`).
3. **Strict Multi-Tenancy**:
   - Every tenant-owned record carries `tenant_id` (UUIDv7).
   - Never trust a client-supplied `tenant_id` without platform authorization. Tenant context is resolved strictly from the authenticated user's session/token.
   - PostgreSQL Row-Level Security (`FORCE ROW LEVEL SECURITY`) is enforced as a defense-in-depth layer alongside Eloquent tenant scoping.
   - Platform Super Admins (`user_type = 'platform_admin'`) do not get unrestricted clinical patient record access; exceptional support access must be explicit, time-limited, and audited.
4. **Module Structure (`apps/backend/app/Modules/<ModuleName>/`)**:
   - Each module keeps self-contained `Models/`, `Services/`, `Http/Controllers/`, `Http/Requests/`, `Http/Resources/`, `Policies/`, `DTOs/`, `Events/`, `Listeners/`, `Routes/`, and `Database/`.
5. **No Overengineering / No Fabricated Data**:
   - Never hardcode hospital IDs, role IDs, or email recipients.
   - Never fabricate metrics, clinical rules, diagnoses, medication dosages, or reference ranges.
   - Never commit secrets or use real PHI in development or automated tests.

## 2. Database & Financial Integrity

- Primary keys use **UUIDv7**; human-readable operational codes (e.g., patient codes, invoice numbers, branch codes) use separate unique columns generated via atomic `SELECT ... FOR UPDATE` sequences.
- Monetary values use exact decimal types (`NUMERIC(14, 2)` in PostgreSQL, string decimal representations in JSON APIs, `bcmath` arithmetic in PHP). Never use IEEE floats for money.
- Clinical and financial histories must NOT be indiscriminately soft-deleted or cascade-deleted. Use explicit lifecycle states, immutability triggers (`audit_logs`), signed record amendments, and controlled reversals.
- All timestamps are stored in UTC (`timestamptz`) and formatted in the tenant/branch timezone on presentation.

## 3. Security & Clinical Safety

- Backend authorization policies (`Gate` / `Policy` + module licensing middleware) enforce every endpoint; frontend permission hiding is UX only.
- Audit logs use append-only hash chaining (`previous_hash`, `entry_hash`) protected by PostgreSQL triggers rejecting `UPDATE` and `DELETE`.
- Signed clinical notes cannot be silently overwritten; corrections require explicit versioned amendments.
- Never log PHI, MFA secrets, passwords, or provider credentials in application logs or error responses.

## 4. UI/UX Design System

- **Palette**: Light clinical slate (`#F6F8FB` background, `#FFFFFF` surface, `#2563EB` primary, `#0F172A` primary text, `#475569` / `#64748B` secondary text, `#E2E8F0` borders).
- **Forbidden**: Purple/pink gradients, glassmorphism, oversized radii/headings, decorative emojis, random illustrations, heavy shadows, empty filler KPI cards, or color-only status badges.
- **Accessibility**: Target WCAG 2.2 AA (`>= 4.5:1` normal text, `>= 3:1` UI components), visible focus indicators, keyboard navigation, and `prefers-reduced-motion` support.
- **Data Tables & Forms**: Reuse `@hms/ui` (`DataTable`, `AppShell`, `PageHeader`, `StatusBadge`, `FormField`, `Drawer`, `ConfirmDialog`).

## 5. Module Completion Criteria

A module is only marked `Accepted` in `docs/PROGRESS.md` when it has: database migrations, models/policies/services/controllers, OpenAPI docs, responsive frontend pages wired to real APIs, loading/empty/error states, backend + frontend + E2E tests passing, and updated documentation.
