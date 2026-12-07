# Permissions & Role-Based Access Control (RBAC)

## 1. 19 Seeded System Roles

| Scope | Roles |
|---|---|
| `platform` | `platform_admin` |
| `hospital` | `hospital_admin`, `hr_manager`, `accountant`, `inventory_manager`, `insurance_officer` |
| `branch` | `branch_admin`, `receptionist`, `pharmacist`, `lab_technician`, `radiologist`, `cashier`, `ambulance_coordinator` |
| `department` | `doctor`, `consultant`, `surgeon`, `nurse` |
| `patient` | `patient`, `authorized_caregiver` |

## 2. Granular Permission Naming (`<module>.<resource>.<action>`)

### Phase 1 Foundation Permissions
- `hospital.profile.view`, `hospital.profile.update`
- `hospital.branches.view`, `hospital.branches.manage`
- `hospital.departments.view`, `hospital.departments.manage`
- `hospital.specialties.view`, `hospital.specialties.manage`
- `hospital.hours.view`, `hospital.hours.manage`
- `hospital.holidays.view`, `hospital.holidays.manage`
- `hospital.services.view`, `hospital.services.manage`
- `hospital.policies.view`, `hospital.policies.manage`, `hospital.policies.approve`
- `hospital.sequences.view`, `hospital.sequences.manage`
- `access.users.view`, `access.users.manage`
- `access.roles.view`, `access.roles.manage`
- `audit.logs.view`, `audit.logs.verify`
- `support.tickets.view`, `support.tickets.manage`
- `platform.tenants.view`, `platform.tenants.manage`, `platform.plans.manage`, `platform.announcements.manage`, `platform.providers.manage`, `platform.settings.manage`, `platform.flags.manage`

### Phase 2 Patient Services & Clinical Permissions
- **Patients & MPI**: `patients.records.view`, `patients.records.create`, `patients.records.update`, `patients.records.merge`, `patients.consents.manage`, `patients.access_logs.view`
- **Doctor & Consultant Management**: `doctors.profiles.view`, `doctors.profiles.manage`, `doctors.schedules.manage`
- **Appointment Scheduling**: `appointments.view`, `appointments.create`, `appointments.manage`
- **Reception & Queue**: `reception.queue.view`, `reception.queue.manage`
- **Clinical OPD & EMR**: `clinical.encounters.view`, `clinical.encounters.manage`, `clinical.notes.sign`, `clinical.emr.view`, `clinical.emr.manage`

### Phase 3 Inpatient & Acute Care Permissions
- **Ward & Bed Management**: `wards.view`, `wards.manage`, `wards.beds.status`
- **Inpatient Department & ADT**: `ipd.admissions.view`, `ipd.admissions.manage`, `ipd.notes.manage`, `ipd.notes.sign`
- **Nursing & MAR**: `nursing.mar.view`, `nursing.mar.administer`, `nursing.care.manage`
- **Emergency Department**: `emergency.visits.view`, `emergency.visits.triage`, `emergency.visits.disposition`
- **Operation Theatre**: `ot.theatres.manage`, `ot.surgeries.view`, `ot.surgeries.schedule`, `ot.surgeries.perform`
- **Intensive Care (ICU)**: `icu.view`, `icu.devices.manage`, `icu.observations.manage`
- **Maternity & Newborn**: `maternity.records.view`, `maternity.records.manage`

### Phase 4 Diagnostics, Pharmacy, Blood Bank & Devices Permissions
- **Prescriptions**: `prescriptions.view`, `prescriptions.create`, `prescriptions.sign`
- **Pharmacy & Formulary**: `pharmacy.inventory.view`, `pharmacy.inventory.manage`, `pharmacy.dispense`
- **Laboratory (LIS)**: `lab.orders.view`, `lab.orders.manage`, `lab.results.enter`, `lab.results.verify`
- **Radiology (RIS)**: `radiology.orders.view`, `radiology.orders.manage`, `radiology.reports.sign`
- **Blood Bank**: `bloodbank.inventory.view`, `bloodbank.inventory.manage`, `bloodbank.transfusion.manage`
- **Medical Device Gateway**: `devices.view`, `devices.manage`

## 3. Clinical Safety & Multi-Branch Authorization Rules

- **Platform Admin Separation**: `platform_admin` deliberately receives zero tenant clinical, pharmacy, laboratory, radiology, blood bank, or device permissions.
- **Clinical Sign-Off & Verification Boundaries**: `clinical.notes.sign`, `ipd.notes.sign`, `prescriptions.sign`, and `lab.results.verify` are restricted to physicians (`doctor`, `consultant`, `surgeon`); `lab_technician` can enter results (`lab.results.enter`) but cannot self-verify. `radiology.reports.sign` is granted to `radiologist` and `hospital_admin`.
- **Front-Desk PHI Boundary**: `receptionist` receives read-only census views (`wards.view`, `ipd.admissions.view`, `emergency.visits.view`) alongside MPI/appointment/queue permissions and is denied all clinical, pharmacy, lab, radiology, blood bank, and device mutations.
- **Branch-Scoped Role Grants (`User::hasPermission`)**: `user_roles.branch_id = null` grants permission across all branches in the tenant (required for tenant-wide actions). Non-null `branch_id` grants strictly apply only when that matching `$branchId` is checked, rejecting both tenant-wide actions and foreign branches.
