# System Architecture

## 1. Architectural Pattern

The Enterprise Hospital Management System (HMS) uses a **Laravel 13 Modular Monolith** as the authoritative transactional system of record, paired with **five independently deployable Rust specialized services** for high-concurrency, compute-intensive, and protocol-heavy workloads, and **React 19 + TypeScript** single-page applications (plus Phase 7 React Native/Expo mobile apps).

```text
+-----------------------------------------------------------------------------+
|                              Clients & Gateways                             |
|  hospital-web (React 19) | super-admin (React 19) | patient-portal | mobile |
+------------------------------------+----------------------------------------+
                                     | HTTPS / WebSockets (Reverb)
+------------------------------------v----------------------------------------+
|                          Nginx Reverse Proxy & WAF                          |
+--------------------+------------------------------------+-------------------+
                     | /api/v1                            | /ws
+--------------------v--------------------+   +-----------v-------------------+
|    Laravel 13 Modular Monolith          |   |   Laravel Reverb (WebSocket)  |
|  - Auth (Sanctum, MFA, RBAC, Sessions)  |   +-------------------------------+
|  - Tenancy & PG RLS Context             |
|  - Platform Super Admin                 |
|  - Clinical, Financial & Ops Modules    |
|  - Transactional Outbox + Horizon       |
+----+--------------------------+---------+
     |                          | RabbitMQ (Versioned Event Contracts v1)
     v                          v
+----+---------------+    +-----+---------------------------------------------+
|  PostgreSQL 18     |    |               Rust Specialized Services           |
|  - UUIDv7 PKs      |    |  - rust-device-gateway (HL7/device ingestion)     |
|  - FORCE RLS       |    |  - rust-fhir-engine (FHIR R4 / HL7 v2 validation) |
|  - Hash Audit Log  |    |  - rust-scheduler (OR / roster optimization)      |
+--------------------+    |  - rust-analytics (high-volume BI aggregations)   |
                          |  - rust-data-processor (bulk import/export/PDF)   |
                          +---------------------------------------------------+
```

## 2. Service Boundaries

| Responsibility | Owner | Rationale |
|---|---|---|
| Patient MPI, Encounters, EMR, Orders, Billing, Ledger, RBAC | **Laravel 13** | Strong ACID transactions, domain policies, audit logging, single source of truth |
| Medical device protocol parsing & buffering | **rust-device-gateway** | High-concurrency TCP/serial/MLLP streams without blocking PHP workers |
| HL7 v2 / FHIR R4 schema validation & transformation | **rust-fhir-engine** | Memory-safe, high-throughput structural validation |
| Staff roster & surgical/appointment slot optimization | **rust-scheduler** | CPU-bound constraint solving |
| High-volume clinical/financial aggregations | **rust-analytics** | Streaming aggregations over read replicas / warehouse views |
| Large CSV/Excel/PDF exports & bulk imports | **rust-data-processor** | Streaming memory efficiency |

**Hard Boundary Rule**: Rust services NEVER execute `INSERT`, `UPDATE`, or `DELETE` against Laravel-owned clinical or financial tables directly. They submit validated payloads to authenticated Laravel internal APIs or publish versioned events to RabbitMQ consumed idempotently by Laravel Horizon workers.

## 3. Multi-Tenancy Model

Hierarchy: `Platform -> Hospital Organization (Tenant) -> Branches -> Departments / Wards / Rooms / Beds / Staff`.

Isolation layers:
1. **Authentication-derived Tenant Context**: `ResolveTenantMiddleware` derives `tenant_id` exclusively from the authenticated `User` record. Client-supplied `X-Tenant-Id` headers are ignored/rejected for tenant users.
2. **Eloquent Global Scope (`BelongsToTenant`)**: Automatically scopes queries and sets `tenant_id` on creation.
3. **PostgreSQL Row-Level Security (`FORCE ROW LEVEL SECURITY`)**: `PostgresRlsManager` sets `app.current_tenant_id` and `app.is_platform_admin` via `SET LOCAL` inside database transactions so even raw SQL queries cannot leak cross-tenant rows.
4. **Redis Cache & Horizon Isolation**: Cache keys are prefixed with `hms:t:{tenant_id}:`.
5. **Object Storage & Search Isolation**: MinIO/S3 keys are prefixed with `tenants/{tenant_id}/`.

## 4. Transactional Outbox & Idempotency

- Mutations that emit domain events persist an `outbox_events` row in the **same PostgreSQL transaction** as the domain write.
- Horizon workers publish pending outbox events to RabbitMQ with `contract_version`, `event_id` (UUIDv7), and `correlation_id`, moving permanently failing messages to Dead-Letter Queues (DLQ) after exponential backoff retries.
- Mutating HTTP endpoints support `Idempotency-Key` headers stored per `(tenant_id, user_id, key, method, path)`.
