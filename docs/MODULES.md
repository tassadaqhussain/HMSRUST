# Module Catalog & Dependency Map (45 Modules)

| # | Module | Phase | Primary Owner | Direct Dependencies |
|---|---|---|---|---|
| 00 | Platform Super Admin & Tenancy | Phase 1 | Laravel + super-admin | Core DB, Auth, Audit |
| 01 | Hospital Administration | Phase 1 | Laravel + hospital-web | 00 (Tenancy), Auth/RBAC |
| 02 | Patient Registration & MPI | Phase 2 | Laravel + hospital-web | 01 (Sequences, Branches) |
| 03 | Appointment Management | Phase 2 | Laravel + rust-scheduler | 01, 02, 11 |
| 04 | Reception & Queue Management | Phase 2 | Laravel + Reverb | 01, 02, 03 |
| 05 | Outpatient Department (OPD) | Phase 2 | Laravel | 02, 04, 06, 11 |
| 06 | Electronic Medical Records (EMR/EHR) | Phase 2 | Laravel | 02, Audit |
| 07 | Inpatient Department (IPD) | Phase 3 | Laravel | 02, 06, 08, 09 |
| 08 | Admission, Discharge & Transfer (ADT) | Phase 3 | Laravel | 02, 07, 09 |
| 09 | Ward & Bed Management | Phase 3 | Laravel | 01 (Branches/Depts) |
| 10 | Emergency Department | Phase 3 | Laravel + Reverb | 02, 06, 08, 09 |
| 11 | Doctor & Consultant Management | Phase 2 | Laravel | 01 (Depts, Specialties) |
| 12 | Nursing Management | Phase 3 | Laravel | 07, 09, 13 |
| 13 | Prescription Management | Phase 4 | Laravel | 05, 06, 07 |
| 14 | Pharmacy Management | Phase 4 | Laravel | 13, 21, 24 |
| 15 | Laboratory Information System (LIS) | Phase 4 | Laravel + rust-device-gateway | 02, 05, 07, 21 |
| 16 | Radiology Management | Phase 4 | Laravel | 02, 05, 07, 21, 40 |
| 17 | Operation Theatre Management | Phase 3 | Laravel + rust-scheduler | 02, 07, 11, 21 |
| 18 | ICU Management | Phase 3 | Laravel + rust-device-gateway | 07, 09, 12, 31 |
| 19 | Maternity & Newborn Management | Phase 3 | Laravel | 02, 07, 09 |
| 20 | Blood Bank Management | Phase 4 | Laravel | 02, 07, 15 |
| 21 | Billing & Invoicing | Phase 5 | Laravel | 01 (Service Catalog), 02 |
| 22 | Insurance & Claims | Phase 5 | Laravel | 02, 21, 40 |
| 23 | Accounting & Finance | Phase 5 | Laravel | 01 (Cost Centers), 21, 22, 25, 27 |
| 24 | Inventory & Stock Management | Phase 6 | Laravel | 01 |
| 25 | Procurement Management | Phase 6 | Laravel | 23, 24 |
| 26 | Human Resource Management | Phase 6 | Laravel | 01 (Departments) |
| 27 | Payroll Management | Phase 6 | Laravel | 23, 26, 28 |
| 28 | Staff Attendance & Duty Rosters | Phase 6 | Laravel + rust-scheduler | 01, 26 |
| 29 | Asset & Equipment Management | Phase 6 | Laravel | 01, 24 |
| 30 | Ambulance Management | Phase 6 | Laravel | 01, 10, 21 |
| 31 | Medical Device Integration | Phase 4 | rust-device-gateway + Laravel | 02, 09, 18 |
| 32 | Patient Portal | Phase 7 | Laravel + patient-portal | 02, 03, 06, 13, 15, 21 |
| 33 | Patient Mobile App | Phase 7 | Expo + Laravel API | 32 |
| 34 | Doctor Portal & Mobile App | Phase 7 | Expo + Laravel API | 03, 04, 05, 06, 07, 11 |
| 35 | Telemedicine | Phase 7 | Laravel + Video Adapter | 03, 05, 21, 32 |
| 36 | Notification & Communication Center | Phase 7 | Laravel + Provider Adapters | 00, 01 |
| 37 | Document Management | Phase 7 | Laravel + MinIO/S3 | 00, 02, 06 |
| 38 | Quality Management & Incidents | Phase 8 | Laravel | 01, 07, 12 |
| 39 | Reports & Business Intelligence | Phase 8 | rust-analytics + rust-data-processor + Laravel | All transactional modules |
| 40 | Interoperability & Integrations | Phase 8 | rust-fhir-engine + Laravel | 02, 06, 15, 16, 22 |
| 41 | Housekeeping & Facilities | Phase 6 | Laravel | 01, 09 |
| 42 | Dietary & Nutrition Management | Phase 6 | Laravel | 02, 07, 09 |
| 43 | Patient Feedback & CRM | Phase 8 | Laravel | 02, 05, 07, 36 |
| 44 | Audit & Compliance | Phase 1 | Laravel | Core Platform |
| 45 | Workflow & Configuration Engine | Phase 8 | Laravel | 00, 01, 44 |
