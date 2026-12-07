# Entity-Relationship Diagrams (ERD)

## 1. Phase 1 Core Tenancy, Auth, Hospital Admin & Audit ERD

```mermaid
erDiagram
    subscription_plans ||--o{ tenants : "assigns"
    tenants ||--o{ subscriptions : "holds"
    tenants ||--o{ tenant_module_licenses : "activates"
    tenants ||--o{ users : "employs"
    tenants ||--o{ branches : "operates"
    tenants ||--o{ specialties : "defines"
    tenants ||--o{ service_catalog_items : "prices"
    tenants ||--o{ hospital_policies : "publishes"
    tenants ||--o{ numbering_sequences : "configures"
    tenants ||--o{ support_tickets : "submits"
    tenants ||--o{ audit_logs : "records"

    branches ||--o{ departments : "contains"
    branches ||--o{ operating_hours : "schedules"
    branches ||--o{ holidays : "observes"
    branches ||--o{ numbering_sequences : "scopes"

    departments ||--o{ service_catalog_items : "owns"
    departments ||--o{ operating_hours : "overrides"

    users ||--o{ user_sessions : "authenticates"
    users ||--o{ user_roles : "assigned"
    roles ||--o{ user_roles : "granted"
    roles ||--o{ role_permissions : "includes"
    permissions ||--o{ role_permissions : "maps"
    support_tickets ||--o{ support_ticket_comments : "threads"
```

## 2. Phase 2 Patient Services, Scheduling, OPD & EMR ERD

```mermaid
erDiagram
    tenants ||--o{ patients : "owns MPI"
    tenants ||--o{ doctors : "rosters"
    branches ||--o{ doctors : "primary branch"
    departments ||--o{ doctors : "assigns"
    specialties ||--o{ doctors : "specializes"

    patients ||--o{ patient_emergency_contacts : "lists"
    patients ||--o{ patient_insurances : "holds"
    patients ||--o{ patient_consents : "grants"
    patients ||--o{ patient_access_logs : "audits PHI access (append-only)"

    doctors ||--o{ doctor_schedules : "configures"
    doctors ||--o{ doctor_leaves : "blocks"

    patients ||--o{ appointments : "books"
    doctors ||--o{ appointments : "consults"
    patients ||--o{ appointment_waitlists : "waits"
    appointments ||--o| queue_entries : "checks in"
    patients ||--o{ queue_entries : "queues"

    patients ||--o{ encounters : "attends"
    doctors ||--o{ encounters : "conducts"
    queue_entries ||--o| encounters : "starts"
    encounters ||--o{ clinical_notes : "documents (immutable once signed)"
    clinical_notes ||--o{ clinical_notes : "parent_note_id amendments"
    encounters ||--o{ encounter_orders : "orders"
    patients ||--o{ vital_signs : "records"
    patients ||--o{ patient_allergies : "flags"
    patients ||--o{ patient_problems : "tracks ICD-10"
    patients ||--o{ patient_medical_histories : "summarizes"
```

> [!IMPORTANT]
> All Phase 2 tables enforce `FORCE ROW LEVEL SECURITY` on `tenant_id`. Additionally, `patient_access_logs` rejects `UPDATE` and `DELETE` via trigger, and signed `clinical_notes` reject `UPDATE`/`DELETE` via `prevent_signed_clinical_note_mutation()` PostgreSQL trigger (corrections create versioned amendment rows).

## 3. Phase 3 Inpatient, Nursing, Emergency, OT, ICU & Maternity ERD

```mermaid
erDiagram
    wards ||--o{ rooms : "contains"
    rooms ||--o{ beds : "contains"
    patients ||--o{ admissions : "admitted"
    doctors ||--o{ admissions : "attends"
    beds ||--o| admissions : "occupies"
    admissions ||--o{ bed_transfers : "logs movement (append-only)"
    admissions ||--o{ ipd_progress_notes : "documents (signed immutable)"
    admissions ||--o{ medication_administrations : "schedules MAR"
    admissions ||--o{ nursing_care_entries : "records I/O & handover"

    patients ||--o{ emergency_visits : "triaged"
    emergency_visits }o--o| admissions : "converts to IPD"

    operation_theatres ||--o{ surgeries : "hosts"
    patients ||--o{ surgeries : "undergoes"
    admissions ||--o{ icu_device_bindings : "binds monitor"
    icu_device_bindings ||--o{ icu_observations : "ingests"

    patients ||--o{ maternity_records : "mother"
    maternity_records ||--o{ newborn_records : "delivers"
    patients ||--o| newborn_records : "registers baby MPI"
```

## 4. Phase 4 Diagnostics, Pharmacy, Blood Bank & Device Gateway ERD

```mermaid
erDiagram
    medications ||--o{ medication_batches : "tracks FEFO lots"
    patients ||--o{ prescriptions : "receives"
    prescriptions ||--o{ prescription_items : "lines"
    prescription_items ||--o{ pharmacy_dispenses : "dispenses (append-only)"
    medication_batches ||--o{ pharmacy_dispenses : "deducts FEFO"

    lab_tests ||--o{ lab_orders : "orders"
    patients ||--o{ lab_orders : "tested (verified immutable)"
    patients ||--o{ radiology_orders : "imaged (DICOM UID)"

    blood_units ||--o{ blood_transfusions : "cross-matched & transfused"
    patients ||--o{ blood_transfusions : "receives"

    medical_devices ||--o{ device_ingestions : "ingests HL7/ASTM/FHIR"
```

## 5. Planned Financial Extension Overview (Phase 5)

```mermaid
erDiagram
    encounters ||--o{ invoices : "bills"
    invoices ||--o{ payments : "settles"
    invoices ||--o{ insurance_claims : "submits"
```
