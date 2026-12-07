<?php

use App\Http\Controllers\SystemHealthController;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\IdempotencyMiddleware;
use App\Http\Middleware\ResolveTenantFromToken;
use App\Modules\Access\Http\Controllers\AuthController;
use App\Modules\Access\Http\Controllers\RoleController;
use App\Modules\Access\Http\Controllers\UserManagementController;
use App\Modules\Accounting\Http\Controllers\AccountingController;
use App\Modules\Appointments\Http\Controllers\AppointmentController;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Billing\Http\Controllers\BillingController;
use App\Modules\BloodBank\Http\Controllers\BloodBankController;
use App\Modules\Clinical\Http\Controllers\OpdEncounterController;
use App\Modules\Clinical\Http\Controllers\PatientEmrController;
use App\Modules\Devices\Http\Controllers\DeviceGatewayController;
use App\Modules\Doctors\Http\Controllers\DoctorController;
use App\Modules\Emergency\Http\Controllers\EmergencyController;
use App\Modules\HospitalAdmin\Http\Controllers\BranchController;
use App\Modules\HospitalAdmin\Http\Controllers\DepartmentController;
use App\Modules\HospitalAdmin\Http\Controllers\HolidayController;
use App\Modules\HospitalAdmin\Http\Controllers\HospitalDashboardController;
use App\Modules\HospitalAdmin\Http\Controllers\HospitalPolicyController;
use App\Modules\HospitalAdmin\Http\Controllers\HospitalProfileController;
use App\Modules\HospitalAdmin\Http\Controllers\NumberingSequenceController;
use App\Modules\HospitalAdmin\Http\Controllers\OperatingHourController;
use App\Modules\HospitalAdmin\Http\Controllers\ServiceCatalogController;
use App\Modules\HospitalAdmin\Http\Controllers\SpecialtyController;
use App\Modules\HospitalAdmin\Http\Controllers\TenantSupportController;
use App\Modules\Icu\Http\Controllers\IcuController;
use App\Modules\Inpatient\Http\Controllers\AdmissionController;
use App\Modules\Inpatient\Http\Controllers\WardBedController;
use App\Modules\Insurance\Http\Controllers\InsuranceController;
use App\Modules\Laboratory\Http\Controllers\LaboratoryController;
use App\Modules\Maternity\Http\Controllers\MaternityController;
use App\Modules\Nursing\Http\Controllers\NursingController;
use App\Modules\OperationTheatre\Http\Controllers\OperationTheatreController;
use App\Modules\Patients\Http\Controllers\PatientController;
use App\Modules\Pharmacy\Http\Controllers\PharmacyController;
use App\Modules\Platform\Http\Controllers\AnnouncementController;
use App\Modules\Platform\Http\Controllers\FeatureFlagController;
use App\Modules\Platform\Http\Controllers\PlatformDashboardController;
use App\Modules\Platform\Http\Controllers\PlatformSettingsController;
use App\Modules\Platform\Http\Controllers\PlatformSupportTicketController;
use App\Modules\Platform\Http\Controllers\ProviderConfigController;
use App\Modules\Platform\Http\Controllers\SubscriptionPlanController;
use App\Modules\Platform\Http\Controllers\TenantController;
use App\Modules\Radiology\Http\Controllers\RadiologyController;
use App\Modules\Reception\Http\Controllers\QueueController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(ResolveTenantFromToken::class)->group(function () {
    Route::get('health', [SystemHealthController::class, 'health']);
    Route::get('ready', [SystemHealthController::class, 'ready']);
    Route::get('openapi.json', [SystemHealthController::class, 'openapi']);

    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('auth/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:login');
    Route::post('auth/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'throttle:api', IdempotencyMiddleware::class])->group(function () {
        // Auth & Session Management
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/mfa/setup', [AuthController::class, 'mfaSetup']);
        Route::post('auth/mfa/confirm', [AuthController::class, 'mfaConfirm']);
        Route::post('auth/mfa/disable', [AuthController::class, 'mfaDisable']);
        Route::get('auth/sessions', [AuthController::class, 'sessions']);
        Route::delete('auth/sessions/{id}', [AuthController::class, 'revokeSession']);

        // Hospital Administration (Module 01) & Access Control
        Route::get('hospital/dashboard', [HospitalDashboardController::class, 'show']);
        Route::get('hospital/profile', [HospitalProfileController::class, 'show']);
        Route::patch('hospital/profile', [HospitalProfileController::class, 'update']);

        Route::apiResource('branches', BranchController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::apiResource('departments', DepartmentController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::apiResource('specialties', SpecialtyController::class)->only(['index', 'store', 'update']);

        Route::get('operating-hours', [OperatingHourController::class, 'index']);
        Route::put('operating-hours', [OperatingHourController::class, 'upsert']);

        Route::apiResource('holidays', HolidayController::class)->only(['index', 'store', 'destroy']);
        Route::apiResource('service-catalog', ServiceCatalogController::class)->only(['index', 'store', 'update']);

        Route::apiResource('policies', HospitalPolicyController::class)->only(['index', 'store', 'update']);
        Route::post('policies/{hospitalPolicy}/approve', [HospitalPolicyController::class, 'approve']);

        Route::get('numbering-sequences', [NumberingSequenceController::class, 'index']);
        Route::post('numbering-sequences', [NumberingSequenceController::class, 'store']);
        Route::post('numbering-sequences/{numberingSequence}/next', [NumberingSequenceController::class, 'next']);

        Route::get('announcements', [TenantSupportController::class, 'announcements']);
        Route::get('support-tickets', [TenantSupportController::class, 'tickets']);
        Route::post('support-tickets', [TenantSupportController::class, 'createTicket']);

        Route::get('users', [UserManagementController::class, 'index']);
        Route::post('users', [UserManagementController::class, 'store']);
        Route::patch('users/{user}', [UserManagementController::class, 'update']);
        Route::post('users/{user}/roles', [UserManagementController::class, 'assignRoles']);
        Route::post('users/{user}/revoke-sessions', [UserManagementController::class, 'revokeSessions']);

        Route::get('roles', [RoleController::class, 'index']);
        Route::post('roles', [RoleController::class, 'store']);
        Route::patch('roles/{role}', [RoleController::class, 'update']);
        Route::get('permissions', [RoleController::class, 'permissions']);

        // Audit & Compliance (Module 44)
        Route::get('audit-logs', [AuditLogController::class, 'index']);
        Route::get('audit-logs/verify', [AuditLogController::class, 'verify']);

        // Module 02 — Patient Registration & MPI
        Route::post('patients/check-duplicates', [PatientController::class, 'checkDuplicates']);
        Route::post('patients/merge', [PatientController::class, 'merge']);
        Route::get('patients', [PatientController::class, 'index']);
        Route::post('patients', [PatientController::class, 'store']);
        Route::get('patients/{patient}', [PatientController::class, 'show']);
        Route::patch('patients/{patient}', [PatientController::class, 'update']);
        Route::post('patients/{patient}/contacts', [PatientController::class, 'storeContact']);
        Route::delete('patients/{patient}/contacts/{contact}', [PatientController::class, 'deleteContact']);
        Route::post('patients/{patient}/insurances', [PatientController::class, 'storeInsurance']);
        Route::post('patients/{patient}/consents', [PatientController::class, 'storeConsent']);
        Route::get('patients/{patient}/access-logs', [PatientController::class, 'accessLogs']);
        Route::get('patients/{patient}/timeline', [PatientController::class, 'timeline']);

        // Module 11 — Doctor & Consultant Management
        Route::get('doctors', [DoctorController::class, 'index']);
        Route::post('doctors', [DoctorController::class, 'store']);
        Route::patch('doctors/{doctor}', [DoctorController::class, 'update']);
        Route::get('doctors/{doctor}/schedules', [DoctorController::class, 'schedules']);
        Route::put('doctors/{doctor}/schedules', [DoctorController::class, 'upsertSchedules']);
        Route::post('doctors/{doctor}/leaves', [DoctorController::class, 'storeLeave']);
        Route::get('doctors/{doctor}/availability', [DoctorController::class, 'availability']);

        // Module 03 — Appointment Management
        Route::get('waitlists', [AppointmentController::class, 'waitlists']);
        Route::post('waitlists', [AppointmentController::class, 'storeWaitlist']);
        Route::get('appointments', [AppointmentController::class, 'index']);
        Route::post('appointments', [AppointmentController::class, 'store']);
        Route::patch('appointments/{appointment}', [AppointmentController::class, 'update']);
        Route::post('appointments/{appointment}/confirm', [AppointmentController::class, 'confirm']);
        Route::post('appointments/{appointment}/cancel', [AppointmentController::class, 'cancel']);
        Route::post('appointments/{appointment}/check-in', [AppointmentController::class, 'checkIn']);

        // Module 04 — Reception & Queue Management
        Route::get('queue', [QueueController::class, 'index']);
        Route::get('queue/display', [QueueController::class, 'display']);
        Route::post('queue/check-in', [QueueController::class, 'checkIn']);
        Route::post('queue/{queueEntry}/call', [QueueController::class, 'call']);
        Route::post('queue/{queueEntry}/start', [QueueController::class, 'start']);
        Route::post('queue/{queueEntry}/transfer', [QueueController::class, 'transfer']);
        Route::post('queue/{queueEntry}/complete', [QueueController::class, 'complete']);

        // Modules 05 & 06 — OPD & EMR/EHR
        Route::get('opd/dashboard', [OpdEncounterController::class, 'dashboard']);
        Route::get('encounters', [OpdEncounterController::class, 'index']);
        Route::post('encounters', [OpdEncounterController::class, 'store']);
        Route::get('encounters/{encounter}', [OpdEncounterController::class, 'show']);
        Route::patch('encounters/{encounter}', [OpdEncounterController::class, 'update']);
        Route::post('encounters/{encounter}/sign', [OpdEncounterController::class, 'sign']);
        Route::post('encounters/{encounter}/notes', [OpdEncounterController::class, 'storeNote']);
        Route::post('clinical-notes/{clinicalNote}/sign', [OpdEncounterController::class, 'signNote']);
        Route::post('clinical-notes/{clinicalNote}/amend', [OpdEncounterController::class, 'amendNote']);
        Route::post('encounters/{encounter}/orders', [OpdEncounterController::class, 'storeOrder']);

        Route::get('patients/{patient}/emr-summary', [PatientEmrController::class, 'summary']);
        Route::post('patients/{patient}/vitals', [PatientEmrController::class, 'storeVital']);
        Route::post('patients/{patient}/allergies', [PatientEmrController::class, 'storeAllergy']);
        Route::post('patients/{patient}/problems', [PatientEmrController::class, 'storeProblem']);
        Route::post('patients/{patient}/medical-history', [PatientEmrController::class, 'storeHistory']);

        // Module 09 — Ward & Bed Management
        Route::get('wards/board', [WardBedController::class, 'board']);
        Route::get('wards', [WardBedController::class, 'index']);
        Route::post('wards', [WardBedController::class, 'store']);
        Route::post('wards/{ward}/rooms', [WardBedController::class, 'storeRoom']);
        Route::post('rooms/{room}/beds', [WardBedController::class, 'storeBed']);
        Route::patch('beds/{bed}/status', [WardBedController::class, 'updateBedStatus']);

        // Modules 07 & 08 — Inpatient Department (IPD) & ADT Workflow
        Route::get('admissions', [AdmissionController::class, 'index']);
        Route::post('admissions', [AdmissionController::class, 'store']);
        Route::get('admissions/{admission}', [AdmissionController::class, 'show']);
        Route::post('admissions/{admission}/approve', [AdmissionController::class, 'approve']);
        Route::post('admissions/{admission}/admit', [AdmissionController::class, 'admit']);
        Route::post('admissions/{admission}/transfer', [AdmissionController::class, 'transfer']);
        Route::post('admissions/{admission}/request-discharge', [AdmissionController::class, 'requestDischarge']);
        Route::post('admissions/{admission}/clear-discharge', [AdmissionController::class, 'clearDischarge']);
        Route::post('admissions/{admission}/discharge', [AdmissionController::class, 'discharge']);
        Route::post('admissions/{admission}/notes', [AdmissionController::class, 'storeNote']);
        Route::post('ipd-notes/{ipdProgressNote}/sign', [AdmissionController::class, 'signNote']);
        Route::post('ipd-notes/{ipdProgressNote}/amend', [AdmissionController::class, 'amendNote']);

        // Module 12 — Nursing Management (MAR & Care Plans / Handover / I&O)
        Route::get('admissions/{admission}/mar', [NursingController::class, 'marIndex']);
        Route::post('admissions/{admission}/mar', [NursingController::class, 'marStore']);
        Route::post('mar/{medicationAdministration}/record', [NursingController::class, 'marRecord']);
        Route::get('admissions/{admission}/nursing-care', [NursingController::class, 'careIndex']);
        Route::post('admissions/{admission}/nursing-care', [NursingController::class, 'careStore']);
        Route::post('nursing-care/{nursingCareEntry}/acknowledge', [NursingController::class, 'acknowledgeHandover']);

        // Module 10 — Emergency Department
        Route::get('emergency/visits', [EmergencyController::class, 'index']);
        Route::post('emergency/visits', [EmergencyController::class, 'store']);
        Route::patch('emergency/visits/{emergencyVisit}', [EmergencyController::class, 'update']);
        Route::post('emergency/visits/{emergencyVisit}/admit-to-ipd', [EmergencyController::class, 'admitToIpd']);

        // Module 17 — Operation Theatre Management
        Route::get('ot/theatres', [OperationTheatreController::class, 'theatres']);
        Route::post('ot/theatres', [OperationTheatreController::class, 'storeTheatre']);
        Route::patch('ot/theatres/{operationTheatre}', [OperationTheatreController::class, 'updateTheatre']);
        Route::get('ot/surgeries', [OperationTheatreController::class, 'surgeries']);
        Route::post('ot/surgeries', [OperationTheatreController::class, 'storeSurgery']);
        Route::post('ot/surgeries/{surgery}/checklist', [OperationTheatreController::class, 'updateChecklist']);
        Route::post('ot/surgeries/{surgery}/status', [OperationTheatreController::class, 'updateSurgeryStatus']);

        // Module 18 — ICU Management
        Route::get('icu/overview', [IcuController::class, 'overview']);
        Route::post('icu/device-bindings', [IcuController::class, 'bindDevice']);
        Route::post('icu/device-bindings/{icuDeviceBinding}/unbind', [IcuController::class, 'unbindDevice']);
        Route::post('icu/observations', [IcuController::class, 'storeObservation']);
        Route::post('icu/observations/{icuObservation}/acknowledge', [IcuController::class, 'acknowledgeObservation']);

        // Module 19 — Maternity & Newborn Management
        Route::get('maternity/records', [MaternityController::class, 'index']);
        Route::post('maternity/records', [MaternityController::class, 'store']);
        Route::patch('maternity/records/{maternityRecord}', [MaternityController::class, 'update']);
        Route::post('maternity/records/{maternityRecord}/deliveries', [MaternityController::class, 'recordDelivery']);

        // Modules 13 & 14 — Prescriptions & Pharmacy (FEFO Dispensing)
        Route::get('pharmacy/medications', [PharmacyController::class, 'medications']);
        Route::post('pharmacy/medications', [PharmacyController::class, 'storeMedication']);
        Route::post('pharmacy/medications/{medication}/batches', [PharmacyController::class, 'receiveBatch']);
        Route::get('prescriptions', [PharmacyController::class, 'prescriptions']);
        Route::post('prescriptions', [PharmacyController::class, 'storePrescription']);
        Route::post('prescriptions/{prescription}/sign', [PharmacyController::class, 'signPrescription']);
        Route::post('prescriptions/{prescription}/dispense', [PharmacyController::class, 'dispense']);

        // Module 15 — Laboratory Information System (LIS)
        Route::get('lab/tests', [LaboratoryController::class, 'tests']);
        Route::post('lab/tests', [LaboratoryController::class, 'storeTest']);
        Route::get('lab/orders', [LaboratoryController::class, 'orders']);
        Route::post('lab/orders', [LaboratoryController::class, 'storeOrder']);
        Route::post('lab/orders/{labOrder}/collect-sample', [LaboratoryController::class, 'collectSample']);
        Route::post('lab/orders/{labOrder}/enter-result', [LaboratoryController::class, 'enterResult']);
        Route::post('lab/orders/{labOrder}/verify', [LaboratoryController::class, 'verifyResult']);
        Route::post('lab/orders/{labOrder}/acknowledge-critical', [LaboratoryController::class, 'acknowledgeCritical']);

        // Module 16 — Radiology Management (RIS)
        Route::get('radiology/orders', [RadiologyController::class, 'index']);
        Route::post('radiology/orders', [RadiologyController::class, 'store']);
        Route::post('radiology/orders/{radiologyOrder}/report', [RadiologyController::class, 'report']);

        // Module 20 — Blood Bank Management
        Route::get('blood-bank/inventory', [BloodBankController::class, 'inventory']);
        Route::post('blood-bank/units', [BloodBankController::class, 'storeUnit']);
        Route::post('blood-bank/transfusions', [BloodBankController::class, 'requestTransfusion']);
        Route::post('blood-bank/transfusions/{bloodTransfusion}/update', [BloodBankController::class, 'updateTransfusion']);

        // Module 31 — Medical Device Gateway Integration
        Route::get('devices', [DeviceGatewayController::class, 'index']);
        Route::post('devices', [DeviceGatewayController::class, 'store']);
        Route::post('devices/{medicalDevice}/ingest', [DeviceGatewayController::class, 'ingestHeartbeat']);

        // Module 21 — Billing & Cashier Management
        Route::get('billing/invoices', [BillingController::class, 'index']);
        Route::post('billing/invoices', [BillingController::class, 'store']);
        Route::post('billing/invoices/{invoice}/payments', [BillingController::class, 'collectPayment']);
        Route::post('billing/invoices/{invoice}/refunds', [BillingController::class, 'refundPayment']);

        // Module 22 — Insurance & Claims Management
        Route::get('insurance/payers', [InsuranceController::class, 'payers']);
        Route::post('insurance/payers', [InsuranceController::class, 'storePayer']);
        Route::get('insurance/claims', [InsuranceController::class, 'claims']);
        Route::post('insurance/claims', [InsuranceController::class, 'storeClaim']);
        Route::post('insurance/claims/{insuranceClaim}/adjudicate', [InsuranceController::class, 'adjudicate']);

        // Module 23 — Double-Entry Accounting & General Ledger
        Route::get('accounting/accounts', [AccountingController::class, 'accounts']);
        Route::post('accounting/accounts', [AccountingController::class, 'storeAccount']);
        Route::get('accounting/journals', [AccountingController::class, 'journals']);
        Route::post('accounting/journals', [AccountingController::class, 'postManualJournal']);
        Route::get('accounting/reports', [AccountingController::class, 'reports']);

        // Platform Super Admin Control Plane (Module 00)
        Route::prefix('platform')->middleware(EnsurePlatformAdmin::class)->group(function () {
            Route::get('dashboard', [PlatformDashboardController::class, 'show']);

            Route::get('tenants', [TenantController::class, 'index']);
            Route::post('tenants', [TenantController::class, 'store']);
            Route::get('tenants/{tenant}', [TenantController::class, 'show']);
            Route::patch('tenants/{tenant}', [TenantController::class, 'update']);
            Route::post('tenants/{tenant}/approve', [TenantController::class, 'approve']);
            Route::post('tenants/{tenant}/suspend', [TenantController::class, 'suspend']);
            Route::post('tenants/{tenant}/reactivate', [TenantController::class, 'reactivate']);
            Route::put('tenants/{tenant}/modules', [TenantController::class, 'updateModules']);

            Route::get('plans', [SubscriptionPlanController::class, 'index']);
            Route::post('plans', [SubscriptionPlanController::class, 'store']);
            Route::patch('plans/{subscriptionPlan}', [SubscriptionPlanController::class, 'update']);

            Route::get('feature-flags', [FeatureFlagController::class, 'index']);
            Route::post('feature-flags', [FeatureFlagController::class, 'store']);
            Route::patch('feature-flags/{featureFlag}', [FeatureFlagController::class, 'update']);

            Route::get('announcements', [AnnouncementController::class, 'index']);
            Route::post('announcements', [AnnouncementController::class, 'store']);
            Route::patch('announcements/{announcement}', [AnnouncementController::class, 'update']);
            Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy']);

            Route::get('support-tickets', [PlatformSupportTicketController::class, 'index']);
            Route::patch('support-tickets/{supportTicket}', [PlatformSupportTicketController::class, 'update']);
            Route::post('support-tickets/{supportTicket}/comments', [PlatformSupportTicketController::class, 'addComment']);

            Route::get('providers', [ProviderConfigController::class, 'index']);
            Route::post('providers', [ProviderConfigController::class, 'store']);
            Route::patch('providers/{providerConfig}', [ProviderConfigController::class, 'update']);
            Route::delete('providers/{providerConfig}', [ProviderConfigController::class, 'destroy']);

            Route::get('settings/maintenance', [PlatformSettingsController::class, 'getMaintenance']);
            Route::patch('settings/maintenance', [PlatformSettingsController::class, 'setMaintenance']);

            Route::get('audit-logs', [AuditLogController::class, 'index']);
            Route::get('audit-logs/verify', [AuditLogController::class, 'verify']);
        });
    });
});
