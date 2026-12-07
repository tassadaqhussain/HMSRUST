# Module Progress Tracker

Status legend: `Not started` | `In progress` | `Implemented` | `Testing` | `Blocked` | `Accepted`

## Current Phase: Phase 4 — Diagnostics, Pharmacy & Blood Bank (Completed)

| Area / Module | Status | Notes / Verification |
|---|---|---|
| Documentation & ADRs (`docs/*`, `AGENTS.md`) | Accepted | All 19 documentation files, `AGENTS.md`, `.cursor/rules/hms-standards.mdc`, and `README.md` maintained across Phases 1–4 (`PROGRESS.md`, `IMPLEMENTATION_PLAN.md`, `PERMISSIONS.md`, `API.md`, `ERD.md`, `DATABASE.md`, `WORKFLOWS.md`) |
| Monorepo, Infra & CI/CD | Implemented | `docker-compose.yml`, Nginx, Prometheus/Grafana, backup/restore scripts, GitHub Actions CI configured; Docker daemon not running on host so container build/up unverified locally |
| Rust Service Scaffolds (`services/rust-*`) | Blocked (host toolchain) | Cargo workspace + 5 Axum `/health` & `/ready` services scaffolded; `cargo check`/`cargo test` blocked because `cargo`/`rustc` and Docker daemon are not installed/running on host |
| Shared Packages (`packages/*`) | Accepted | `design-tokens` (4/4 Vitest), `ui` (4/4 Vitest + semantic Phase 4 `statusToneFromValue`), `shared-types`, `event-contracts` (v1 Phase 1–4 payloads), `validation`, `api-client` (Phase 1–4 clients) — all pass `tsc --noEmit` |
| Module 00 — Platform Super Admin & Tenancy | Accepted | Migrations, FORCE RLS, `TenantContext`, onboarding/approve/suspend/reactivate, module licensing, plans, feature flags, announcements, support tickets, encrypted provider configs, maintenance mode, and `apps/super-admin` verified via PHPUnit + Vitest + Playwright E2E |
| Module 01 — Hospital Administration | Accepted | Hospital profile/branding, branches, departments, specialties, operating hours, holidays, exact-decimal service catalog, policies, atomic `SELECT FOR UPDATE` + `pg_advisory_xact_lock` `NumberingSequenceService`, and `apps/hospital-web` verified via PHPUnit + Vitest + Playwright E2E |
| Module 44 — Audit & Compliance | Accepted | Append-only `audit_logs`, `patient_access_logs`, and `bed_transfers` with PostgreSQL `UPDATE`/`DELETE` rejection triggers, SHA-256 hash chaining, chain verification endpoint, and UI verified via PHPUnit + Playwright E2E |
| Auth, MFA, Sessions & 19-Role RBAC | Accepted | Sanctum token tenancy, TOTP MFA, brute-force lockout, session management, 19 seeded roles, strict branch-scoped grant isolation (`User::hasPermission`), and role-specific dashboards verified via PHPUnit + Playwright E2E |
| Module 02 — Patient Registration & MPI | Accepted | UUIDv7 MPI, atomic MRN/code sequences, multi-step registration wizard, duplicate detection, controlled duplicate merge (extended for Phase 3 inpatient links), barcode & QR ID card, and `PatientWorkspacePage` verified via PHPUnit + Vitest + Playwright E2E |
| Module 11 — Doctor & Consultant Management | Accepted | Doctor credential profiles, exact-decimal fees, recurring weekly schedules, leaves, real-time availability slots, and `DoctorsPage` verified via PHPUnit + Playwright E2E |
| Module 03 — Appointment Management | Accepted | Conflict-free slot booking (`pg_advisory_xact_lock`, partial unique index, check constraints), confirmation/cancellation, waiting lists, check-in transition, and `AppointmentsPage` verified via PHPUnit + Playwright E2E |
| Module 04 — Reception & Queue Management | Accepted | Walk-in check-in token issuance, priority queue progression, sanitized non-PHI display (`/queue/display`), and `ReceptionQueuePage` verified via PHPUnit + Playwright E2E |
| Module 05 — Outpatient Department (OPD) | Accepted | Outpatient encounters, waiting queue consult workflow, vitals/orders, encounter sign/close, and `OpdWorkspacePage` verified via PHPUnit + Playwright E2E |
| Module 06 — Electronic Medical Records (EMR/EHR) | Accepted | Allergies with active alerts, vital signs, ICD-10 problem list, medical history, chronological timeline (OPD + IPD + ED + OT), immutable signed `clinical_notes` + versioned amendments verified via PHPUnit + Vitest + Playwright E2E |
| Module 09 — Ward & Bed Management | Accepted | Wards, rooms (`NUMERIC(14,2)` tariffs), bed inventory, visual Ward → Room → Bed occupancy board (`WardBedBoardPage`), cleaning turnover workflow, and occupied-bed guard (`409`) verified via PHPUnit + Vitest + Playwright E2E |
| Modules 07 & 08 — Inpatient Department (IPD) & ADT | Accepted | Full ADT state machine (`requested -> approved -> admitted -> transferred -> discharge_requested -> cleared -> discharged|against_medical_advice`), atomic `pg_advisory_xact_lock` bed collision & duplicate active patient indexes, append-only `bed_transfers`, immutable signed `ipd_progress_notes` + `ipd.notes.sign` guard + versioned amendments (`InpatientAdtPage`) verified via PHPUnit + Playwright E2E |
| Module 12 — Nursing Management | Accepted | Inpatient MAR scheduling & administration (`administered|held|refused|omitted` with mandatory hold reason validation), Fluid Intake/Output tracking, and nurse Shift Handover acknowledgment verified via PHPUnit + Playwright E2E |
| Module 10 — Emergency Department | Accepted | Acuity-sorted (ESI 1–5) ED triage arrivals, bay tracking, disposition transitions, and atomic 1-click ED-to-IPD inpatient admission conversion (`EmergencyPage`) verified via PHPUnit + Playwright E2E |
| Module 17 — Operation Theatre Management | Accepted | Theatre suite status cards, conflict-locked surgical scheduling (`pg_advisory_xact_lock` on theatre & lead surgeon), WHO Surgical Safety Checklist (`Sign-In`, `Time-Out`, `Sign-Out`) gating + operative notes enforcement (`OperationTheatrePage`) verified via PHPUnit + Playwright E2E |
| Module 18 — ICU Management | Accepted | Patient-device provenance (`icu_device_bindings` partial unique index preventing active duplicate `device_code`), heartbeat/connectivity freshness (`online|stale|offline`), critical observation flowsheet, and clinician alert acknowledgment (`IcuWorkspacePage`) verified via PHPUnit + Vitest + Playwright E2E |
| Module 19 — Maternity & Newborn Management | Accepted | Antenatal/labor caseload, delivery recording, APGAR `0..10` & birth-weight validation, and automated newborn MPI `Patient` registration (`MaternityPage`) verified via PHPUnit + Playwright E2E |
| Modules 13 & 14 — Prescriptions & Pharmacy (FEFO) | Accepted | Allergy-checked prescribing, clinician Rx sign-off, atomic `pg_advisory_xact_lock` FEFO batch deduction skipping expired lots, exact `bcmath`/`NUMERIC(14,2)` pricing, append-only `pharmacy_dispenses` trigger, and `PharmacyPage` verified via PHPUnit + Vitest + Playwright E2E |
| Module 15 — Laboratory Information System (LIS) | Accepted | Test catalog, specimen barcoding, structured result entry, abnormal/critical value flagging, immutable verified `lab_orders` PostgreSQL trigger (allowing critical acknowledgment), clinician verification boundary (`lab.results.verify`), and `LaboratoryPage` verified via PHPUnit + Vitest + Playwright E2E |
| Module 16 — Radiology Management (RIS) | Accepted | Modality worklist (`xray|ct|mri|ultrasound|mammography|fluoroscopy`), DICOM Study Instance UID generation, immutable verified radiologist reports, and `RadiologyPage` verified via PHPUnit + Playwright E2E |
| Module 20 — Blood Bank Management | Accepted | Screened blood unit inventory (`available|reserved|cross_matched|transfused|quarantined|discarded`), mandatory compatible cross-match gating before infusion start, adverse reaction unit quarantine, and `BloodBankPage` verified via PHPUnit + Playwright E2E |
| Module 31 — Medical Device Gateway Integration | Accepted | Device registry (`hl7_mllp`, `astm`, `fhir_r4`, `dicom`, `serial_bridge`), connectivity tracking, authenticated heartbeat/observation ingestion log, and `DevicesGatewayPage` verified via PHPUnit + Playwright E2E (Rust daemon compilation remains host-blocked) |
| Modules 21–30, 32–43, 45 (Phases 5–8) | Not started | Next: Phase 5 — Finance (Billing, Insurance Claims & Double-Entry Accounting) |

## Verified Test Runs (2026-12-07)

- **Backend (`apps/backend`)**: `phpunit --testdox` against PostgreSQL 18 (`hms_test`, non-superuser `hms_app` with `FORCE ROW LEVEL SECURITY`) — **40 passed, 0 failed (458 assertions)**.
- **Shared Packages & Frontend Unit Tests**: `pnpm --filter "@hms/*" typecheck`, `pnpm --filter "@hms/*" test`, `pnpm --filter "@hms/*" build` — **16/16 Vitest tests passed** (`design-tokens`: 4, `ui`: 4, `super-admin`: 1, `hospital-web`: 7 across `LoginPage.test.tsx`, `Phase2Components.test.tsx`, `Phase3Components.test.tsx`, `Phase4Components.test.tsx`), **0 TypeScript errors across 8 projects**, **clean Vite production builds** for `hospital-web` and `super-admin`.
- **Playwright E2E & Responsive Visual Audit (`phase1.spec.ts`..`phase4.spec.ts`)**: **5/5 end-to-end journeys passed** against live Laravel (`18000`), `hospital-web` (`15173`), and `super-admin` (`15174`) across `1440x900`, `768x1024`, and `390x844` viewports with **0 console errors**, **0 page errors**, and **0 horizontal overflow**; all 6 Phase 4 screenshots visually inspected.

## Known Environment Notes / Blockers

- **Rust Toolchain & Docker**: `cargo`/`rustc` are not installed on the macOS host and Docker Desktop daemon is not running; Rust services (`services/rust-*`) remain scaffolded but could not be compiled or tested locally.
- **PHP Redis Extension**: Host PHP 8.4 lacks the `phpredis` PECL extension (and `predis/predis` is not installed yet), so the Platform Dashboard readiness probe reports Redis as `degraded` when running CLI `artisan serve` on host; PostgreSQL 18 is `healthy`.
- **Laravel Passport / Horizon / Reverb**: Phases 1–4 use Sanctum + Database/Sync drivers; Passport OAuth 2.0, Reverb WebSockets, and Horizon queue monitoring remain to be enabled when Redis/containerized infra is active.

## Next Implementation Task

- **Phase 5 — Finance**: Billing & Cashier Management (Module 21), Insurance & Claims Management (Module 22), and Double-Entry Accounting & General Ledger (Module 23).
