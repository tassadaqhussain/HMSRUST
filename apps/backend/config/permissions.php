<?php

/*
| Permission catalog (<module>.<resource>.<action>).
| default_roles maps system role code => permission codes granted by default.
| Platform admins deliberately receive zero hospital.* or clinical/patient permissions.
*/
$hospital = [
    'hospital.profile.view', 'hospital.profile.update',
    'hospital.branches.view', 'hospital.branches.manage',
    'hospital.departments.view', 'hospital.departments.manage',
    'hospital.specialties.view', 'hospital.specialties.manage',
    'hospital.hours.view', 'hospital.hours.manage',
    'hospital.holidays.view', 'hospital.holidays.manage',
    'hospital.services.view', 'hospital.services.manage',
    'hospital.policies.view', 'hospital.policies.manage', 'hospital.policies.approve',
    'hospital.sequences.view', 'hospital.sequences.manage',
];
$access = ['access.users.view', 'access.users.manage', 'access.roles.view', 'access.roles.manage'];
$audit = ['audit.logs.view', 'audit.logs.verify'];
$support = ['support.tickets.view', 'support.tickets.manage'];
$platform = [
    'platform.tenants.view', 'platform.tenants.manage',
    'platform.plans.manage', 'platform.announcements.manage',
    'platform.providers.manage', 'platform.settings.manage', 'platform.flags.manage',
];

$patients = [
    'patients.records.view', 'patients.records.create', 'patients.records.update',
    'patients.records.merge', 'patients.consents.manage', 'patients.access_logs.view',
];
$doctors = ['doctors.profiles.view', 'doctors.profiles.manage', 'doctors.schedules.manage'];
$appointments = ['appointments.view', 'appointments.create', 'appointments.manage'];
$reception = ['reception.queue.view', 'reception.queue.manage'];
$clinical = [
    'clinical.encounters.view', 'clinical.encounters.manage',
    'clinical.notes.sign', 'clinical.emr.view', 'clinical.emr.manage',
];

$wards = ['wards.view', 'wards.manage', 'wards.beds.status'];
$ipd = ['ipd.admissions.view', 'ipd.admissions.manage', 'ipd.notes.manage', 'ipd.notes.sign'];
$nursing = ['nursing.mar.view', 'nursing.mar.administer', 'nursing.care.manage'];
$emergency = ['emergency.visits.view', 'emergency.visits.triage', 'emergency.visits.disposition'];
$ot = ['ot.theatres.manage', 'ot.surgeries.view', 'ot.surgeries.schedule', 'ot.surgeries.perform'];
$icu = ['icu.view', 'icu.devices.manage', 'icu.observations.manage'];
$maternity = ['maternity.records.view', 'maternity.records.manage'];

$prescriptions = ['prescriptions.view', 'prescriptions.create', 'prescriptions.sign'];
$pharmacy = ['pharmacy.inventory.view', 'pharmacy.inventory.manage', 'pharmacy.dispense'];
$lab = ['lab.orders.view', 'lab.orders.manage', 'lab.results.enter', 'lab.results.verify'];
$radiology = ['radiology.orders.view', 'radiology.orders.manage', 'radiology.reports.sign'];
$bloodbank = ['bloodbank.inventory.view', 'bloodbank.inventory.manage', 'bloodbank.transfusion.manage'];
$devices = ['devices.view', 'devices.manage'];

$billing = ['billing.invoices.view', 'billing.invoices.manage', 'billing.payments.collect', 'billing.payments.refund'];
$insurance = ['insurance.payers.view', 'insurance.payers.manage', 'insurance.claims.view', 'insurance.claims.manage', 'insurance.claims.adjudicate'];
$accounting = ['accounting.coa.view', 'accounting.coa.manage', 'accounting.journals.view', 'accounting.journals.post', 'accounting.reports.view'];

$basicView = ['hospital.profile.view', 'hospital.branches.view', 'hospital.departments.view', 'hospital.specialties.view'];
$clinicianBase = array_merge(
    $basicView,
    [
        'patients.records.view', 'patients.records.create', 'patients.records.update',
        'patients.consents.manage', 'patients.access_logs.view',
        'doctors.profiles.view', 'doctors.schedules.manage',
        'appointments.view', 'appointments.create', 'appointments.manage',
        'reception.queue.view', 'reception.queue.manage',
        'wards.view', 'wards.beds.status',
        'nursing.mar.view', 'nursing.care.manage',
        'ot.surgeries.view', 'ot.surgeries.schedule', 'ot.surgeries.perform',
        'pharmacy.inventory.view',
        'lab.orders.view', 'lab.orders.manage', 'lab.results.verify',
        'bloodbank.inventory.view', 'bloodbank.transfusion.manage',
        'devices.view',
    ],
    $clinical,
    $ipd,
    $emergency,
    $icu,
    $maternity,
    $prescriptions,
    $radiology
);

return [
    'roles' => [
        'platform_admin' => 'platform', 'hospital_admin' => 'hospital', 'hr_manager' => 'hospital',
        'accountant' => 'hospital', 'inventory_manager' => 'hospital', 'insurance_officer' => 'hospital',
        'branch_admin' => 'branch', 'receptionist' => 'branch', 'pharmacist' => 'branch',
        'lab_technician' => 'branch', 'radiologist' => 'branch', 'cashier' => 'branch',
        'ambulance_coordinator' => 'branch', 'doctor' => 'department', 'consultant' => 'department',
        'surgeon' => 'department', 'nurse' => 'department', 'patient' => 'patient',
        'authorized_caregiver' => 'patient',
    ],

    'catalog' => array_merge(
        $hospital, $access, $audit, $support, $platform,
        $patients, $doctors, $appointments, $reception, $clinical,
        $wards, $ipd, $nursing, $emergency, $ot, $icu, $maternity,
        $prescriptions, $pharmacy, $lab, $radiology, $bloodbank, $devices,
        $billing, $insurance, $accounting
    ),

    'default_roles' => [
        'platform_admin' => array_merge($platform, $support, ['audit.logs.view', 'audit.logs.verify']),
        'hospital_admin' => array_merge(
            $hospital,
            $access,
            $audit,
            $support,
            $patients,
            $doctors,
            $appointments,
            $reception,
            $wards,
            [
                'clinical.encounters.view', 'clinical.emr.view',
                'ot.theatres.manage', 'ipd.admissions.view', 'ipd.admissions.manage',
                'nursing.mar.view', 'emergency.visits.view',
                'ot.surgeries.view', 'ot.surgeries.schedule',
                'icu.view', 'maternity.records.view',
                'prescriptions.view', 'pharmacy.inventory.view', 'pharmacy.inventory.manage',
                'lab.orders.view', 'radiology.orders.view',
                'bloodbank.inventory.view', 'bloodbank.inventory.manage',
                'devices.view', 'devices.manage',
            ],
            $billing,
            $insurance,
            $accounting
        ),
        'branch_admin' => array_merge($basicView, $wards, [
            'hospital.hours.view', 'hospital.hours.manage', 'hospital.departments.manage',
            'access.users.view', 'support.tickets.view', 'support.tickets.manage',
            'patients.records.view', 'patients.records.create', 'patients.records.update',
            'doctors.profiles.view', 'doctors.profiles.manage', 'doctors.schedules.manage',
            'appointments.view', 'appointments.create', 'appointments.manage',
            'reception.queue.view', 'reception.queue.manage',
            'ot.theatres.manage', 'ipd.admissions.view', 'ipd.admissions.manage',
            'emergency.visits.view', 'ot.surgeries.view', 'ot.surgeries.schedule',
        ]),
        'hr_manager' => array_merge($basicView, ['access.users.view', 'access.users.manage', 'doctors.profiles.view', 'doctors.profiles.manage']),
        'accountant' => array_merge($basicView, ['patients.records.view', 'insurance.payers.view', 'insurance.claims.view'], $billing, $accounting),
        'inventory_manager' => array_merge($basicView, ['pharmacy.inventory.view', 'pharmacy.inventory.manage', 'devices.view', 'devices.manage']),
        'insurance_officer' => array_merge($basicView, ['patients.records.view', 'billing.invoices.view'], $insurance),
        'receptionist' => array_merge($basicView, [
            'patients.records.view', 'patients.records.create', 'patients.records.update',
            'patients.consents.manage',
            'doctors.profiles.view',
            'appointments.view', 'appointments.create', 'appointments.manage',
            'reception.queue.view', 'reception.queue.manage',
            'wards.view', 'ipd.admissions.view', 'emergency.visits.view',
        ]),
        'pharmacist' => array_merge($basicView, ['patients.records.view', 'nursing.mar.view', 'prescriptions.view'], $pharmacy),
        'lab_technician' => array_merge($basicView, ['patients.records.view', 'lab.orders.view', 'lab.orders.manage', 'lab.results.enter', 'devices.view'], $bloodbank),
        'radiologist' => array_merge($basicView, ['patients.records.view', 'devices.view'], $radiology),
        'cashier' => array_merge($basicView, ['patients.records.view', 'billing.invoices.view', 'billing.invoices.manage', 'billing.payments.collect']),
        'ambulance_coordinator' => array_merge($basicView, ['patients.records.view', 'emergency.visits.view', 'emergency.visits.triage']),
        'doctor' => $clinicianBase,
        'consultant' => $clinicianBase,
        'surgeon' => $clinicianBase,
        'nurse' => array_merge($basicView, [
            'patients.records.view', 'patients.records.update', 'patients.consents.manage',
            'doctors.profiles.view',
            'appointments.view',
            'reception.queue.view', 'reception.queue.manage',
            'clinical.encounters.view', 'clinical.encounters.manage',
            'clinical.emr.view', 'clinical.emr.manage',
            'wards.view', 'wards.beds.status',
            'ipd.admissions.view', 'ipd.admissions.manage', 'ipd.notes.manage',
            'nursing.mar.view', 'nursing.mar.administer', 'nursing.care.manage',
            'emergency.visits.view', 'emergency.visits.triage',
            'ot.surgeries.view', 'ot.surgeries.perform',
            'icu.view', 'icu.devices.manage', 'icu.observations.manage',
            'maternity.records.view', 'maternity.records.manage',
            'prescriptions.view', 'lab.orders.view', 'lab.orders.manage',
            'radiology.orders.view', 'bloodbank.inventory.view', 'bloodbank.transfusion.manage', 'devices.view',
        ]),
        'patient' => [],
        'authorized_caregiver' => [],
    ],
];
