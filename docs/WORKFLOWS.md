# Core Business Workflows & State Machines

## 1. Tenant Lifecycle State Machine (Phase 1)

```text
pending ---> trial -----> active <----> suspended
   |                         |              |
   +-------> active ---------+------> archived
```

- `pending -> active` or `pending -> trial`: Executed only by `platform_admin` via `/platform/tenants/{id}/approve`.
- `active|trial -> suspended`: Requires explicit reason; immediately blocks tenant logins and API calls.
- `suspended -> active`: Executed by `platform_admin` via `/platform/tenants/{id}/reactivate`.

## 2. Hospital Policy Lifecycle (Phase 1)

`draft -> active -> superseded | archived`

- Approving a policy records `approved_by` and `approved_at` and writes a tamper-evident audit entry.

## 3. Support Ticket Workflow (Phase 1)

`open -> in_progress <-> waiting_customer -> resolved -> closed`

## 4. Implemented Clinical & Acute Care State Machines (Phases 2–3)

- **ADT Lifecycle**: `requested -> approved -> admitted <-> transferred -> discharge_requested -> cleared -> discharged` (plus emergency `against_medical_advice` release and `cleaning` bed turnover). Enforced atomically via `pg_advisory_xact_lock` + `SELECT ... FOR UPDATE` + partial unique active bed/patient indexes.
- **Signed Clinical & IPD Notes**: `draft -> signed` (immutable at PostgreSQL trigger level; only versioned `amendment` child revisions referencing `parent_note_id` allowed).
- **WHO Surgical Safety Checklist (OT)**: `scheduled -> pre_op_ready (Sign-In) -> in_progress (Sign-In + Time-Out required, or emergency override with reason) -> recovery -> completed (Sign-Out + operative notes required, theatre transitions to cleaning)`.

## 5. Planned Financial Lifecycle (Phase 5)

- **Invoices**: `draft -> issued -> partially_paid -> paid` (or `voided` / `credit_note` reversal).
