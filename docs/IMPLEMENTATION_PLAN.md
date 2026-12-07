# Implementation Plan (9 Phases)

| Phase | Scope | Modules Covered | Status |
|---|---|---|---|
| **Phase 1 — Foundation** | Monorepo, infra, design system, auth/MFA/RBAC, multi-tenancy + PG RLS, Super Admin, Hospital Admin, Audit | 00, 01, 44 | **Accepted** |
| **Phase 2 — Patient Services** | MPI, duplicate detection/merge, appointments, reception queues, doctors, OPD, core EMR | 02, 03, 04, 05, 06, 11 | **Accepted** |
| **Phase 3 — Inpatient & Clinical Ops** | IPD, ADT state machine, ward/bed visual board, nursing MAR, emergency, OT, ICU, maternity | 07, 08, 09, 10, 12, 17, 18, 19 | **Accepted** |
| **Phase 4 — Diagnostics & Pharmacy** | Prescriptions, FEFO pharmacy, LIS, radiology/PACS, blood bank, Rust device gateway | 13, 14, 15, 16, 20, 31 | **Accepted** |
| **Phase 5 — Finance** | Billing/cashier, insurance claims, double-entry accounting & GL | 21, 22, 23 | Not started |
| **Phase 6 — Hospital Operations** | Inventory, procurement, HR, payroll, attendance/Rust rosters, assets, ambulance, housekeeping, dietary | 24–30, 41, 42 | Not started |
| **Phase 7 — Digital Health** | Patient portal, patient/doctor Expo apps, telemedicine, notifications, documents | 32–37 | Not started |
| **Phase 8 — Enterprise Features** | Reports/BI (Rust), quality/incidents, HL7/FHIR R4 (Rust), CRM, workflow engine | 38, 39, 40, 43, 45 | Not started |
| **Phase 9 — Production Readiness** | Full regression, load testing, security pen-test, accessibility & DR drills | All | Not started |
