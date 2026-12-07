# API Specification (`/api/v1`)

## 1. Conventions

- **Base Path**: `/api/v1`
- **Auth**: Laravel Sanctum Bearer tokens (`Authorization: Bearer <token>`)
- **Correlation**: Every request receives/echoes `X-Correlation-Id` (UUIDv7 generated if omitted).
- **Branch Context**: Tenant requests may send `X-Branch-Id`; backend validates the branch belongs to the authenticated user's tenant and authorized scope.
- **Idempotency**: Mutating endpoints accept `Idempotency-Key` header; replays within 24h return the exact stored status and payload.
- **Response Envelopes**:
  - Single / Action: `{ "data": ..., "meta": { "correlation_id": "..." } }`
  - Paginated List: `{ "data": [...], "meta": { "current_page": 1, "per_page": 25, "total": 100, "last_page": 4, "correlation_id": "..." } }`
  - Error: `{ "error": { "code": "VALIDATION_ERROR", "message": "...", "details": {...} }, "meta": { "correlation_id": "..." } }`
- **OpenAPI Spec**: Live JSON at `GET /api/v1/openapi.json` and interactive docs summary at `GET /api/v1/docs`.

## 2. Phase 1 Endpoints Summary

- **Health**: `GET /health`, `GET /ready`
- **Auth & Sessions**: `POST /auth/login`, `POST /auth/mfa/verify`, `POST /auth/logout`, `GET /auth/me`, `POST /auth/password/forgot`, `POST /auth/password/reset`, `GET /auth/sessions`, `DELETE /auth/sessions/{id}`, `POST /auth/mfa/enroll`, `POST /auth/mfa/confirm`, `POST /auth/mfa/disable`
- **Platform Super Admin (`/platform/*`)**:
  - `GET /platform/dashboard`, `GET /platform/health`
  - `GET/POST /platform/tenants`, `GET/PATCH /platform/tenants/{tenant}`, `POST /platform/tenants/{tenant}/approve`, `POST /platform/tenants/{tenant}/suspend`, `POST /platform/tenants/{tenant}/reactivate`
  - `GET/PUT /platform/tenants/{tenant}/modules`, `GET/PUT /platform/tenants/{tenant}/subscription`
  - `GET/POST/PATCH /platform/plans`, `GET/POST/PATCH /platform/feature-flags`
  - `GET/POST/PATCH/DELETE /platform/announcements`
  - `GET/POST/PATCH /platform/support-tickets`, `POST /platform/support-tickets/{ticket}/comments`
  - `GET/POST/PATCH/DELETE /platform/providers`
  - `GET/PATCH /platform/settings/maintenance`
  - `GET /platform/audit-logs`, `GET /platform/audit-logs/verify`
- **Hospital Admin & Access Control (`/admin/*`)**:
  - `GET /admin/dashboard`
  - `GET/PATCH /admin/hospital/profile`
  - `GET/POST/PATCH/DELETE /admin/branches`
  - `GET/POST/PATCH/DELETE /admin/departments`
  - `GET/POST/PATCH/DELETE /admin/specialties`
  - `GET/PUT /admin/operating-hours`
  - `GET/POST/PATCH/DELETE /admin/holidays`
  - `GET/POST/PATCH/DELETE /admin/service-catalog`, `GET /admin/service-catalog/export`
  - `GET/POST/PATCH /admin/policies`
  - `GET/POST/PATCH /admin/numbering-sequences`, `POST /admin/numbering-sequences/{sequence}/next`
  - `GET/POST/PATCH /admin/users`, `POST /admin/users/{user}/roles`, `POST /admin/users/{user}/revoke-sessions`
  - `GET/POST/PATCH /admin/roles`, `GET /admin/permissions`
  - `GET /admin/audit-logs`, `GET /admin/audit-logs/verify`
  - `GET/POST /admin/support-tickets`, `GET /admin/announcements`

## 3. Phase 2 Endpoints Summary (Patient Services & Clinical OPD/EMR)

- **Module 02 — Patient Registration & MPI**:
  - `GET/POST /patients`, `GET/PATCH /patients/{patient}`
  - `POST /patients/check-duplicates`, `POST /patients/merge`
  - `POST /patients/{patient}/contacts`, `POST /patients/{patient}/insurances`, `POST /patients/{patient}/consents`
  - `GET /patients/{patient}/access-logs`, `GET /patients/{patient}/timeline`
- **Module 11 — Doctor & Consultant Management**:
  - `GET/POST /doctors`, `PATCH /doctors/{doctor}`
  - `GET/PUT /doctors/{doctor}/schedules`, `POST /doctors/{doctor}/leaves`, `GET /doctors/{doctor}/availability`
- **Module 03 — Appointment Management**:
  - `GET/POST /waitlists`
  - `GET/POST /appointments`, `PATCH /appointments/{appointment}`
  - `POST /appointments/{appointment}/confirm`, `POST /appointments/{appointment}/cancel`, `POST /appointments/{appointment}/check-in`
- **Module 04 — Reception & Queue Management**:
  - `GET /queue`, `GET /queue/display` (sanitized non-PHI waiting board)
  - `POST /queue/check-in`, `POST /queue/{queueEntry}/call`, `POST /queue/{queueEntry}/start`, `POST /queue/{queueEntry}/transfer`, `POST /queue/{queueEntry}/complete`
- **Modules 05 & 06 — OPD & EMR/EHR**:
  - `GET /opd/dashboard`
  - `GET/POST /encounters`, `GET/PATCH /encounters/{encounter}`, `POST /encounters/{encounter}/sign`
  - `POST /encounters/{encounter}/notes`, `POST /clinical-notes/{clinicalNote}/sign`, `POST /clinical-notes/{clinicalNote}/amend`, `POST /encounters/{encounter}/orders`
  - `GET /patients/{patient}/emr-summary`, `POST /patients/{patient}/vitals`, `POST /patients/{patient}/allergies`, `POST /patients/{patient}/problems`, `POST /patients/{patient}/medical-history`

## 4. Phase 3 Endpoints Summary (Inpatient, Emergency, OT, ICU & Maternity)

- **Module 09 — Ward & Bed Management**:
  - `GET /wards/board`, `GET/POST /wards`, `POST /wards/{ward}/rooms`, `POST /rooms/{room}/beds`, `PATCH /beds/{bed}/status`
- **Modules 07 & 08 — Inpatient Department (IPD) & ADT**:
  - `GET/POST /admissions`, `GET /admissions/{admission}`
  - `POST /admissions/{admission}/approve`, `POST /admissions/{admission}/admit`, `POST /admissions/{admission}/transfer`, `POST /admissions/{admission}/request-discharge`, `POST /admissions/{admission}/clear-discharge`, `POST /admissions/{admission}/discharge`
  - `POST /admissions/{admission}/notes`, `POST /ipd-notes/{ipdProgressNote}/sign`, `POST /ipd-notes/{ipdProgressNote}/amend`
- **Module 12 — Nursing MAR, Care Plans & Shift Handover**:
  - `GET/POST /admissions/{admission}/mar`, `POST /mar/{medicationAdministration}/record`
  - `GET/POST /admissions/{admission}/nursing-care`, `POST /nursing-care/{nursingCareEntry}/acknowledge`
- **Module 10 — Emergency Department**:
  - `GET/POST /emergency/visits`, `PATCH /emergency/visits/{emergencyVisit}`, `POST /emergency/visits/{emergencyVisit}/admit-to-ipd`
- **Module 17 — Operation Theatre**:
  - `GET/POST /ot/theatres`, `PATCH /ot/theatres/{operationTheatre}`
  - `GET/POST /ot/surgeries`, `POST /ot/surgeries/{surgery}/checklist`, `POST /ot/surgeries/{surgery}/status`
- **Module 18 — ICU Management**:
  - `GET /icu/overview`, `POST /icu/device-bindings`, `POST /icu/device-bindings/{icuDeviceBinding}/unbind`
  - `POST /icu/observations`, `POST /icu/observations/{icuObservation}/acknowledge`
- **Module 19 — Maternity & Newborn**:
  - `GET/POST /maternity/records`, `PATCH /maternity/records/{maternityRecord}`, `POST /maternity/records/{maternityRecord}/deliveries`

## 5. Phase 4 Endpoints Summary (Diagnostics, Pharmacy, Blood Bank & Devices)

- **Modules 13 & 14 — Prescriptions & FEFO Pharmacy**:
  - `GET/POST /pharmacy/medications`, `POST /pharmacy/medications/{medication}/batches`
  - `GET/POST /prescriptions`, `POST /prescriptions/{prescription}/sign`, `POST /prescriptions/{prescription}/dispense`
- **Module 15 — Laboratory Information System (LIS)**:
  - `GET/POST /lab/tests`
  - `GET/POST /lab/orders`, `POST /lab/orders/{labOrder}/collect-sample`, `POST /lab/orders/{labOrder}/enter-result`, `POST /lab/orders/{labOrder}/verify`, `POST /lab/orders/{labOrder}/acknowledge-critical`
- **Module 16 — Radiology Management (RIS)**:
  - `GET/POST /radiology/orders`, `POST /radiology/orders/{radiologyOrder}/report`
- **Module 20 — Blood Bank Management**:
  - `GET /blood-bank/inventory`, `POST /blood-bank/units`
  - `POST /blood-bank/transfusions`, `POST /blood-bank/transfusions/{bloodTransfusion}/update`
- **Module 31 — Medical Device Gateway**:
  - `GET/POST /devices`, `POST /devices/{medicalDevice}/ingest`
