# Database Architecture & Standards

## 1. Engine & Conventions

- **Database**: PostgreSQL 18
- **Primary Keys**: `uuid` generated as **UUIDv7** (`HasVersion7Uuids` in Laravel) for time-ordered B-tree locality.
- **Operational Codes**: Separate `varchar` columns with composite `UNIQUE (tenant_id, code)` constraints and atomic sequence generation (`SELECT ... FOR UPDATE`).
- **Timestamps**: All timestamps stored as `timestamp with time zone` (`timestamptz`) in UTC.
- **Monetary Columns**: `NUMERIC(14, 2)` (or `NUMERIC(12, 2)` for plan prices) with `CHECK (>= 0)` where negative amounts are invalid. Never use `float`/`double`.
- **Deletion Policy**: Historical, audit, financial, and clinical records never use cascading deletes (`RESTRICT` / `NO ACTION` foreign keys). Operational deactivation uses explicit status/boolean flags (`is_active`, `status = 'archived'`).

## 2. Multi-Tenant Row-Level Security (RLS)

Every tenant-scoped table enables and forces PostgreSQL Row-Level Security:

```sql
ALTER TABLE branches ENABLE ROW LEVEL SECURITY;
ALTER TABLE branches FORCE ROW LEVEL SECURITY;

CREATE POLICY branches_tenant_isolation ON branches
  USING (
    current_setting('app.is_platform_admin', true) = 'true'
    OR tenant_id::text = NULLIF(current_setting('app.current_tenant_id', true), '')
  )
  WITH CHECK (
    current_setting('app.is_platform_admin', true) = 'true'
    OR tenant_id::text = NULLIF(current_setting('app.current_tenant_id', true), '')
  );
```

Application connections run as the non-superuser role `hms_app` so `FORCE ROW LEVEL SECURITY` cannot be bypassed.

## 3. Tamper-Evident Audit Log Immutability

`audit_logs` enforces append-only semantics at the database level via a PostgreSQL `BEFORE UPDATE OR DELETE` trigger (`prevent_audit_log_mutation()`) that raises an exception on any modification attempt, combined with SHA-256 hash chaining (`previous_hash` + canonical row payload -> `entry_hash`).

## 4. Phase 1 Table Dictionary

### Platform & Tenancy
- `subscription_plans` — Commercial tiers, pricing (`NUMERIC(12,2)`), quotas, included modules.
- `tenants` — Hospital organizations, status (`pending|trial|active|suspended|archived`), branding JSONB, settings JSONB, encrypted dedicated DB config.
- `subscriptions` — Active/historical subscription contracts per tenant (RLS enabled).
- `tenant_module_licenses` — Per-tenant enabled/disabled modules (RLS enabled).
- `feature_flags` — Global & per-tenant feature rollouts.
- `system_announcements` — Platform-wide or tenant-targeted announcements.
- `support_tickets` & `support_ticket_comments` — Tenant-to-platform support workflow.
- `provider_configs` — Adapter-based Email, SMS, Payment, Storage, Push configs with Laravel-encrypted `credentials_encrypted`.
- `platform_settings` — Key-value platform configuration (e.g., maintenance mode).

### Authentication & RBAC
- `users` — Platform admins (`tenant_id IS NULL`) and tenant users (`UNIQUE (tenant_id, email)` plus unique partial index on `email WHERE tenant_id IS NULL`), MFA secret/recovery encrypted columns, lockout counters.
- `personal_access_tokens` — Sanctum tokens (`uuid` `tokenable_id`).
- `user_sessions` — Active device/IP session tracking and revocation.
- `roles`, `permissions`, `role_permissions`, `user_roles` — 19 seeded roles across `platform`, `hospital`, `branch`, and `department` scopes.
- `break_glass_grants` — Audited time-limited emergency access grants.

### Module 01 — Hospital Administration (RLS Enabled)
- `branches` — Hospital campuses/clinics (`main|satellite|clinic|diagnostic`).
- `departments` — Branch-scoped departments with cost center codes & department heads.
- `specialties` — Clinical specialties catalog.
- `operating_hours` — Branch/department weekly schedules (`day_of_week 0..6`).
- `holidays` — Branch or hospital-wide holidays.
- `service_catalog_items` — Billable services with exact `NUMERIC(14,2)` pricing & tax rates.
- `hospital_policies` — Versioned hospital operational/clinical policies with approval metadata.
- `numbering_sequences` — Collision-safe prefix/padding/reset configuration.

### Audit, Outbox & Idempotency
- `audit_logs` — Hash-chained immutable security & domain audit trail.
- `outbox_events` — Transactional outbox for RabbitMQ publishing.
- `idempotency_keys` — Request deduplication records.

## 5. Phase 3 Inpatient & Acute Care Table Dictionary (All `FORCE ROW LEVEL SECURITY` Enabled)

- **Ward, Bed & ADT (`2026_01_03_000001`)**:
  - `wards` — Ward definitions (`general|semi_private|private|icu|nicu|maternity|emergency|isolation`) with `UNIQUE(tenant_id, code)`.
  - `rooms` — Room inventory with exact `NUMERIC(14,2) CHECK (daily_rate >= 0)` daily tariff rates.
  - `beds` — Bed status tracking (`available|reserved|occupied|cleaning|maintenance|out_of_service`), oxygen/monitor flags, and `current_admission_id`.
  - `admissions` — ADT lifecycle state (`requested|approved|admitted|transferred|discharge_requested|cleared|discharged|against_medical_advice|cancelled`) protected by partial unique indexes `admissions_active_bed_unique` and `admissions_active_patient_unique`.
  - `bed_transfers` — Append-only movement audit table protected by `prevent_bed_transfer_mutation()` PostgreSQL trigger (`BEFORE UPDATE OR DELETE`).
  - `ipd_progress_notes` — Versioned inpatient notes protected by `prevent_signed_ipd_note_mutation()` PostgreSQL trigger once signed.
- **Nursing & Emergency (`2026_01_03_000002`)**:
  - `medication_administrations` — Inpatient MAR doses (`scheduled|administered|held|refused|omitted`).
  - `nursing_care_entries` — Care plans, intake/output fluid balance (`intake_ml`, `output_ml`), and nurse shift handovers with `acknowledged_at`.
  - `emergency_visits` — ED triage cases (`acuity_level CHECK BETWEEN 1 AND 5`) and `linked_admission_id`.
- **OT, ICU & Maternity (`2026_01_03_000003`)**:
  - `operation_theatres` & `surgeries` — Surgical cases (`CHECK (scheduled_end > scheduled_start)`) and JSONB WHO Surgical Safety Checklist state.
  - `icu_device_bindings` & `icu_observations` — Active unique bedside device bindings (`icu_active_device_unique` partial index where `unbound_at IS NULL`) and telemetry alerts with clinician acknowledgment fields.
  - `maternity_records` & `newborn_records` — Antenatal/delivery episodes, APGAR `0..10` constraints, and linked `baby_patient_id`.

## 6. Phase 4 Diagnostics, Pharmacy, Blood Bank & Device Tables (All `FORCE ROW LEVEL SECURITY` Enabled)

- **Prescriptions & Pharmacy (`2026_01_04_000001`)**:
  - `medications` & `medication_batches` — Formulary catalog (`NUMERIC(14,2)` unit price, `CHECK >= 0`) and lot/expiry batches (`quantity_available CHECK >= 0`) allocated via FEFO under `pg_advisory_xact_lock`.
  - `prescriptions` & `prescription_items` — Allergy-acknowledged orders with clinician sign-off (`draft|signed|partially_dispensed|dispensed|cancelled`).
  - `pharmacy_dispenses` — Append-only dispense ledger protected by `prevent_pharmacy_dispense_mutation()` PostgreSQL trigger (`BEFORE UPDATE OR DELETE`).
- **Laboratory & Radiology (`2026_01_04_000002`)**:
  - `lab_tests` & `lab_orders` — Specimen-barcoded LIS orders protected by `prevent_verified_lab_order_mutation()` trigger blocking `DELETE` and result/flag/status mutation once `verified` (while permitting `critical_acknowledged_at` recording).
  - `radiology_orders` — Modality worklist, DICOM Study Instance UID, and immutable verified radiologist reports.
- **Blood Bank & Medical Devices (`2026_01_04_000003`)**:
  - `blood_units` & `blood_transfusions` — Screened blood unit stock, compatible cross-match gating, and reaction quarantine.
  - `medical_devices` & `device_ingestions` — Registered biomedical device registry and validated protocol ingestion log.
