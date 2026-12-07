<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\BloodBank\Models\BloodUnit;
use App\Modules\Clinical\Models\ClinicalNote;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterOrder;
use App\Modules\Clinical\Models\PatientAllergy;
use App\Modules\Clinical\Models\PatientMedicalHistory;
use App\Modules\Clinical\Models\PatientProblem;
use App\Modules\Clinical\Models\VitalSign;
use App\Modules\Devices\Models\DeviceIngestion;
use App\Modules\Devices\Models\MedicalDevice;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\Emergency\Models\EmergencyVisit;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\Icu\Models\IcuDeviceBinding;
use App\Modules\Icu\Models\IcuObservation;
use App\Modules\Inpatient\Models\Admission;
use App\Modules\Inpatient\Models\Bed;
use App\Modules\Inpatient\Models\BedTransfer;
use App\Modules\Inpatient\Models\IpdProgressNote;
use App\Modules\Inpatient\Models\Room;
use App\Modules\Inpatient\Models\Ward;
use App\Modules\Insurance\Models\InsuranceClaim;
use App\Modules\Insurance\Models\InsurancePayer;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabTest;
use App\Modules\Maternity\Models\MaternityRecord;
use App\Modules\Nursing\Models\MedicationAdministration;
use App\Modules\Nursing\Models\NursingCareEntry;
use App\Modules\OperationTheatre\Models\OperationTheatre;
use App\Modules\OperationTheatre\Models\Surgery;
use App\Modules\Patients\Models\Patient;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationBatch;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use App\Modules\Radiology\Models\RadiologyOrder;
use App\Modules\Patients\Models\PatientConsent;
use App\Modules\Patients\Models\PatientEmergencyContact;
use App\Modules\Patients\Models\PatientInsurance;
use App\Modules\Reception\Models\QueueEntry;
use App\Modules\HospitalAdmin\Models\Department;
use App\Modules\HospitalAdmin\Models\Holiday;
use App\Modules\HospitalAdmin\Models\HospitalPolicy;
use App\Modules\HospitalAdmin\Models\NumberingSequence;
use App\Modules\HospitalAdmin\Models\OperatingHour;
use App\Modules\HospitalAdmin\Models\ServiceCatalogItem;
use App\Modules\HospitalAdmin\Models\Specialty;
use App\Modules\Platform\Models\FeatureFlag;
use App\Modules\Platform\Models\ProviderConfig;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Models\SupportTicket;
use App\Modules\Platform\Models\SystemAnnouncement;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\TenantModuleLicense;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RbacSeeder::class);

        $ctx = app(TenantContext::class);
        $audit = app(AuditService::class);

        $ctx->run(null, function () use ($ctx, $audit) {
            // 1. Subscription Plans
            $starter = SubscriptionPlan::updateOrCreate(['code' => 'clinic_starter'], [
                'name' => 'Clinic Starter',
                'description' => 'Single-branch outpatient clinics with core registration, scheduling, and billing.',
                'monthly_price' => '299.00',
                'annual_price' => '2990.00',
                'currency' => 'USD',
                'max_branches' => 1,
                'max_users' => 25,
                'storage_quota_mb' => 25000,
                'included_modules' => ['hospital_admin', 'patients', 'appointments', 'opd', 'billing', 'audit'],
                'is_active' => true,
            ]);

            $pro = SubscriptionPlan::updateOrCreate(['code' => 'hospital_professional'], [
                'name' => 'Hospital Professional',
                'description' => 'Multi-branch hospitals with IPD, diagnostics, pharmacy, and full financial suite.',
                'monthly_price' => '899.00',
                'annual_price' => '8990.00',
                'currency' => 'USD',
                'max_branches' => 5,
                'max_users' => 250,
                'storage_quota_mb' => 250000,
                'included_modules' => ['hospital_admin', 'patients', 'appointments', 'opd', 'ipd', 'pharmacy', 'laboratory', 'billing', 'audit'],
                'is_active' => true,
            ]);

            $enterprise = SubscriptionPlan::updateOrCreate(['code' => 'enterprise_network'], [
                'name' => 'Enterprise Hospital Network',
                'description' => 'Unlimited branches, HL7/FHIR interoperability, medical device gateway, and BI analytics.',
                'monthly_price' => '2499.00',
                'annual_price' => '24990.00',
                'currency' => 'USD',
                'max_branches' => 50,
                'max_users' => 5000,
                'storage_quota_mb' => 2000000,
                'included_modules' => ['hospital_admin', 'patients', 'appointments', 'opd', 'ipd', 'icu', 'pharmacy', 'laboratory', 'radiology', 'billing', 'accounting', 'interoperability', 'audit'],
                'is_active' => true,
            ]);

            // 2. Platform Super Admin
            $platformAdmin = User::withoutGlobalScopes()->whereNull('tenant_id')->where('email', 'platform.admin@hms-platform.test')->first();
            if (! $platformAdmin) {
                $platformAdmin = new User();
                $platformAdmin->forceFill([
                    'tenant_id' => null,
                    'user_type' => 'platform_admin',
                    'name' => 'Elena Vance',
                    'email' => 'platform.admin@hms-platform.test',
                    'password' => 'PlatformAdmin#2026!',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ])->save();
            }
            $platformRole = Role::withoutGlobalScopes()->whereNull('tenant_id')->where('code', 'platform_admin')->firstOrFail();
            DB::table('user_roles')->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'tenant_id' => null,
                'user_id' => $platformAdmin->id,
                'role_id' => $platformRole->id,
                'branch_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 3. Tenants
            $meridian = Tenant::where('code', 'MGH')->first();
            if (! $meridian) {
                $meridian = new Tenant();
                $meridian->forceFill([
                    'code' => 'MGH',
                    'name' => 'Meridian General Hospital',
                    'legal_name' => 'Meridian Healthcare System Inc.',
                    'contact_email' => 'operations@meridian.test',
                    'contact_phone' => '+1-555-0140',
                    'status' => 'active',
                    'subscription_plan_id' => $enterprise->id,
                    'timezone' => 'America/New_York',
                    'currency' => 'USD',
                    'locale' => 'en',
                    'branding' => ['primary' => '#2563EB', 'primaryHover' => '#1D4ED8', 'primaryLight' => '#EFF6FF', 'hospitalShortName' => 'Meridian General'],
                    'settings' => ['require_mfa_for_clinicians' => true],
                ])->save();
            }

            $harborview = Tenant::where('code', 'HCC')->first();
            if (! $harborview) {
                $harborview = new Tenant();
                $harborview->forceFill([
                    'code' => 'HCC',
                    'name' => 'Harborview Clinical Center',
                    'legal_name' => 'Harborview Medical Partners LLC',
                    'contact_email' => 'admin@harborview.test',
                    'contact_phone' => '+1-555-0192',
                    'status' => 'active',
                    'subscription_plan_id' => $pro->id,
                    'timezone' => 'America/Chicago',
                    'currency' => 'USD',
                    'locale' => 'en',
                    'branding' => ['primary' => '#0369A1', 'hospitalShortName' => 'Harborview'],
                    'settings' => [],
                ])->save();
            }

            $northstar = Tenant::where('code', 'NMP')->first();
            if (! $northstar) {
                $northstar = new Tenant();
                $northstar->forceFill([
                    'code' => 'NMP',
                    'name' => 'Northstar Medical Pavilion',
                    'legal_name' => 'Northstar Health Group',
                    'contact_email' => 'intake@northstar.test',
                    'contact_phone' => '+1-555-0177',
                    'status' => 'pending',
                    'subscription_plan_id' => $starter->id,
                    'timezone' => 'America/Los_Angeles',
                    'currency' => 'USD',
                    'locale' => 'en',
                    'branding' => ['primary' => '#2563EB', 'hospitalShortName' => 'Northstar'],
                    'settings' => [],
                ])->save();
            }

            // 4. Platform Feature Flags, Announcements, Providers & Settings
            FeatureFlag::updateOrCreate(['key' => 'fhir.r4.sync'], [
                'name' => 'FHIR R4 Real-time Sync',
                'description' => 'Enables outbound FHIR R4 resource validation via rust-fhir-engine.',
                'is_global_enabled' => true,
            ]);
            FeatureFlag::updateOrCreate(['key' => 'ai.ambient.drafts'], [
                'name' => 'Clinician Note Dictation Drafts',
                'description' => 'Experimental structured dictation helper (requires clinician sign-off).',
                'is_global_enabled' => false,
            ]);

            if (SystemAnnouncement::count() === 0) {
                SystemAnnouncement::create([
                    'title' => 'PostgreSQL 18 Partition Maintenance Window',
                    'body' => 'Routine read-replica verification scheduled Sunday 02:00–02:30 UTC. Zero clinical downtime expected.',
                    'severity' => 'info',
                    'is_active' => true,
                    'created_by' => $platformAdmin->id,
                ]);
            }

            if (ProviderConfig::count() === 0) {
                ProviderConfig::create([
                    'category' => 'email',
                    'driver' => 'smtp',
                    'name' => 'Primary Clinical Mail Relay (Mailpit Dev)',
                    'credentials_encrypted' => json_encode(['api_key' => 'dev-smtp-relay-secret-1025']),
                    'masked_hint' => '••••1025',
                    'settings' => ['host' => '127.0.0.1', 'port' => 1025],
                    'is_active' => true,
                    'is_default' => true,
                ]);
                ProviderConfig::create([
                    'category' => 'storage',
                    'driver' => 's3',
                    'name' => 'MinIO Encrypted Document Vault',
                    'credentials_encrypted' => json_encode(['api_key' => 'hms_minio_dev_secret']),
                    'masked_hint' => '••••cret',
                    'settings' => ['endpoint' => 'http://127.0.0.1:9000', 'bucket' => 'hms-documents'],
                    'is_active' => true,
                    'is_default' => true,
                ]);
            }

            DB::table('platform_settings')->updateOrInsert(
                ['key' => 'maintenance_mode'],
                ['value' => json_encode(['enabled' => false, 'message' => '']), 'created_at' => now(), 'updated_at' => now()]
            );

            $audit->record('platform.seed_completed', 'platform', null, ['tenants' => 3]);

            // 5. Seed Meridian General Hospital (MGH)
            $ctx->run($meridian->id, function () use ($meridian, $enterprise, $audit) {
                foreach ($enterprise->included_modules as $mod) {
                    TenantModuleLicense::updateOrCreate(
                        ['tenant_id' => $meridian->id, 'module_code' => $mod],
                        ['is_enabled' => true, 'enabled_at' => now()]
                    );
                }

                $main = Branch::firstOrCreate(['code' => 'MAIN'], [
                    'name' => 'Meridian Main Medical Center',
                    'branch_type' => 'main',
                    'phone' => '+1-555-0141',
                    'email' => 'main@meridian.test',
                    'timezone' => 'America/New_York',
                    'address' => ['line1' => '450 Clinical Plaza', 'city' => 'Boston', 'state' => 'MA'],
                    'is_active' => true,
                ]);

                $east = Branch::firstOrCreate(['code' => 'EAST'], [
                    'name' => 'Eastside Outpatient Pavilion',
                    'branch_type' => 'clinic',
                    'phone' => '+1-555-0148',
                    'email' => 'east@meridian.test',
                    'timezone' => 'America/New_York',
                    'address' => ['line1' => '120 Harbor St', 'city' => 'Boston', 'state' => 'MA'],
                    'is_active' => true,
                ]);

                $cardio = Department::firstOrCreate(['branch_id' => $main->id, 'code' => 'CARD'], [
                    'name' => 'Cardiology & Vascular Care',
                    'category' => 'clinical',
                    'cost_center_code' => 'CC-110',
                    'phone_extension' => '4100',
                    'is_active' => true,
                ]);
                $ed = Department::firstOrCreate(['branch_id' => $main->id, 'code' => 'EMER'], [
                    'name' => 'Emergency & Trauma Center',
                    'category' => 'emergency',
                    'cost_center_code' => 'CC-101',
                    'phone_extension' => '9110',
                    'is_active' => true,
                ]);
                $lab = Department::firstOrCreate(['branch_id' => $main->id, 'code' => 'LABM'], [
                    'name' => 'Central Clinical Laboratory',
                    'category' => 'diagnostics',
                    'cost_center_code' => 'CC-205',
                    'phone_extension' => '4220',
                    'is_active' => true,
                ]);
                Department::firstOrCreate(['branch_id' => $east->id, 'code' => 'FAMP'], [
                    'name' => 'Family & Preventive Medicine',
                    'category' => 'outpatient',
                    'cost_center_code' => 'CC-310',
                    'phone_extension' => '5100',
                    'is_active' => true,
                ]);

                foreach ([
                    ['CARD', 'Cardiology', 'Adult cardiovascular diagnostics and care'],
                    ['INTM', 'Internal Medicine', 'General adult medicine and chronic disease'],
                    ['EMED', 'Emergency Medicine', 'Acute trauma and resuscitation'],
                    ['PEDS', 'Pediatrics', 'Infant, child, and adolescent care'],
                    ['RADI', 'Diagnostic Radiology', 'CT, MRI, X-Ray, and Ultrasound'],
                ] as [$code, $name, $desc]) {
                    Specialty::firstOrCreate(['code' => $code], ['name' => $name, 'description' => $desc, 'is_active' => true]);
                }

                if (OperatingHour::where('branch_id', $main->id)->count() === 0) {
                    for ($d = 0; $d <= 6; $d++) {
                        OperatingHour::create([
                            'branch_id' => $main->id,
                            'day_of_week' => $d,
                            'opens_at' => $d === 0 ? null : '07:00',
                            'closes_at' => $d === 0 ? null : '20:00',
                            'is_closed' => $d === 0,
                        ]);
                    }
                }

                Holiday::firstOrCreate(['name' => 'Independence Day Observed', 'holiday_date' => '2026-07-04'], [
                    'branch_id' => $main->id,
                    'is_recurring' => true,
                    'description' => 'Outpatient clinics closed; Emergency Department remains 24/7.',
                ]);

                foreach ([
                    ['CONS-GEN', 'General Outpatient Consultation', 'consultation', '120.00', '0.00', false, $cardio->id],
                    ['CONS-SPEC', 'Cardiology Specialist Consultation', 'consultation', '225.00', '0.00', false, $cardio->id],
                    ['LAB-CBC', 'Complete Blood Count (CBC)', 'laboratory', '45.00', '0.00', false, $lab->id],
                    ['LAB-CMP', 'Comprehensive Metabolic Panel', 'laboratory', '68.50', '0.00', false, $lab->id],
                    ['PROC-ECG', '12-Lead Electrocardiogram', 'procedure', '95.00', '5.00', true, $cardio->id],
                    ['EMER-TRI', 'Emergency Triage & Stabilization', 'procedure', '350.00', '0.00', false, $ed->id],
                ] as [$code, $name, $cat, $price, $tax, $taxable, $deptId]) {
                    ServiceCatalogItem::firstOrCreate(['code' => $code], [
                        'department_id' => $deptId,
                        'name' => $name,
                        'category' => $cat,
                        'unit_price' => $price,
                        'tax_rate' => $tax,
                        'currency' => 'USD',
                        'is_taxable' => $taxable,
                        'is_active' => true,
                    ]);
                }

                HospitalPolicy::firstOrCreate(['code' => 'POL-SEC-01', 'version' => 1], [
                    'title' => 'Clinical Record Access & Break-Glass Policy',
                    'category' => 'security',
                    'content' => 'All clinical record views outside assigned care teams require documented emergency break-glass justification.',
                    'status' => 'active',
                    'effective_from' => '2026-01-01',
                    'approved_at' => now(),
                ]);
                HospitalPolicy::firstOrCreate(['code' => 'POL-ID-02', 'version' => 1], [
                    'title' => 'Two-Identifier Patient Verification Standard',
                    'category' => 'clinical_safety',
                    'content' => 'Staff must verify patient full legal name and date of birth prior to specimen collection or medication administration.',
                    'status' => 'draft',
                ]);

                foreach ([
                    ['patient', 'MGH-PT-', 1042, 6, 'never'],
                    ['mrn', 'MRN-', 1042, 7, 'never'],
                    ['invoice', 'MGH-INV-', 410, 6, 'yearly'],
                    ['receipt', 'MGH-RCP-', 210, 6, 'yearly'],
                    ['insurance_claim', 'MGH-CLM-', 80, 6, 'yearly'],
                    ['journal_entry', 'MGH-JE-', 100, 6, 'yearly'],
                    ['encounter', 'MGH-ENC-', 2210, 7, 'yearly'],
                    ['lab_order', 'MGH-LAB-', 890, 6, 'monthly'],
                    ['admission', 'MGH-ADM-', 502, 6, 'yearly'],
                    ['emergency_visit', 'MGH-ED-', 101, 6, 'yearly'],
                    ['surgery', 'MGH-OT-', 41, 6, 'yearly'],
                    ['maternity', 'MGH-MAT-', 15, 6, 'yearly'],
                    ['prescription', 'MGH-RX-', 120, 6, 'yearly'],
                    ['dispense', 'MGH-DSP-', 210, 6, 'yearly'],
                    ['radiology_order', 'MGH-RAD-', 310, 6, 'yearly'],
                    ['transfusion', 'MGH-BT-', 50, 6, 'yearly'],
                ] as [$entity, $prefix, $val, $pad, $reset]) {
                    NumberingSequence::firstOrCreate(['entity_type' => $entity, 'branch_id' => null], [
                        'prefix' => $prefix,
                        'current_value' => $val,
                        'padding_length' => $pad,
                        'reset_policy' => $reset,
                    ]);
                }

                // Staff users for Meridian
                $this->seedStaff($meridian->id, 'Dr. Sarah Jenkins', 'admin@meridian.test', 'HospitalAdmin#2026!', 'hospital_admin');
                $this->seedStaff($meridian->id, 'Marcus Chen', 'branch.east@meridian.test', 'BranchAdmin#2026!', 'branch_admin', $east->id);
                $docUser = $this->seedStaffAndReturn($meridian->id, 'Dr. Amir Patel', 'doctor@meridian.test', 'Clinician#2026!', 'doctor');
                $nurseUser = $this->seedStaffAndReturn($meridian->id, 'Nurse Hannah Lin', 'nurse@meridian.test', 'Nursing#2026!', 'nurse');
                $this->seedStaff($meridian->id, 'Claire Bennett', 'reception@meridian.test', 'Reception#2026!', 'receptionist');
                $this->seedStaff($meridian->id, 'David Kim, PharmD', 'pharmacist@meridian.test', 'Pharma#2026!', 'pharmacist');
                $this->seedStaff($meridian->id, 'Priya Nair, MLS', 'lab@meridian.test', 'LabTech#2026!', 'lab_technician');
                $this->seedStaff($meridian->id, 'Dr. Marcus Vance, MD', 'radiology@meridian.test', 'Imaging#2026!', 'radiologist');
                $cashierUser = $this->seedStaffAndReturn($meridian->id, 'Elena Morales', 'cashier@meridian.test', 'Cashier#2026!', 'cashier');
                $this->seedStaff($meridian->id, 'Marcus Sterling', 'insurance@meridian.test', 'Claims#2026!', 'insurance_officer');
                $accountantUser = $this->seedStaffAndReturn($meridian->id, 'Victor Chen, CPA', 'accountant@meridian.test', 'Ledger#2026!', 'accountant');

                // Phase 2 Synthetic Doctors, Patients, Appointments, Queue, and OPD/EMR
                $specCard = Specialty::where('code', 'CARD')->first();
                $specIntm = Specialty::where('code', 'INTM')->first();
                $specPeds = Specialty::where('code', 'PEDS')->first();
                $specEmed = Specialty::where('code', 'EMED')->first();

                $drPatel = Doctor::firstOrCreate(['doctor_code' => 'MGH-DR-001'], [
                    'user_id' => $docUser->id,
                    'primary_branch_id' => $main->id,
                    'department_id' => $cardio->id,
                    'specialty_id' => $specCard?->id,
                    'title' => 'Dr.',
                    'full_name' => 'Dr. Amir Patel, MD',
                    'license_number' => 'MA-MED-88421',
                    'license_authority' => 'Massachusetts Board of Registration in Medicine',
                    'credential_status' => 'verified',
                    'qualifications' => ['MD', 'FACC'],
                    'consultation_fee' => '225.00',
                    'follow_up_fee' => '125.00',
                    'currency' => 'USD',
                    'default_slot_minutes' => 20,
                    'is_active' => true,
                ]);
                $drAlvarez = Doctor::firstOrCreate(['doctor_code' => 'MGH-DR-002'], [
                    'primary_branch_id' => $main->id,
                    'department_id' => $ed->id,
                    'specialty_id' => $specEmed?->id,
                    'title' => 'Dr.',
                    'full_name' => 'Dr. Sofia Alvarez, MD',
                    'license_number' => 'MA-MED-90114',
                    'license_authority' => 'Massachusetts Board of Registration in Medicine',
                    'credential_status' => 'verified',
                    'qualifications' => ['MD', 'FACEP'],
                    'consultation_fee' => '260.00',
                    'follow_up_fee' => '140.00',
                    'currency' => 'USD',
                    'default_slot_minutes' => 20,
                    'is_active' => true,
                ]);
                $drOkafor = Doctor::firstOrCreate(['doctor_code' => 'MGH-DR-003'], [
                    'primary_branch_id' => $east->id,
                    'specialty_id' => $specIntm?->id,
                    'title' => 'Dr.',
                    'full_name' => 'Dr. Chidi Okafor, MD',
                    'license_number' => 'MA-MED-77310',
                    'license_authority' => 'Massachusetts Board of Registration in Medicine',
                    'credential_status' => 'verified',
                    'qualifications' => ['MD', 'FACP'],
                    'consultation_fee' => '150.00',
                    'follow_up_fee' => '95.00',
                    'currency' => 'USD',
                    'default_slot_minutes' => 20,
                    'is_active' => true,
                ]);
                Doctor::firstOrCreate(['doctor_code' => 'MGH-DR-004'], [
                    'primary_branch_id' => $east->id,
                    'specialty_id' => $specPeds?->id,
                    'title' => 'Dr.',
                    'full_name' => 'Dr. Mei-Ling Zhou, MD',
                    'license_number' => 'MA-MED-64219',
                    'license_authority' => 'Massachusetts Board of Registration in Medicine',
                    'credential_status' => 'verified',
                    'qualifications' => ['MD', 'FAAP'],
                    'consultation_fee' => '140.00',
                    'follow_up_fee' => '85.00',
                    'currency' => 'USD',
                    'default_slot_minutes' => 20,
                    'is_active' => true,
                ]);

                foreach ([$drPatel, $drAlvarez, $drOkafor] as $doc) {
                    if (DoctorSchedule::where('doctor_id', $doc->id)->count() === 0) {
                        foreach (range(0, 6) as $dow) {
                            if ($dow === 0) continue;
                            DoctorSchedule::create([
                                'doctor_id' => $doc->id,
                                'branch_id' => $doc->primary_branch_id,
                                'day_of_week' => $dow,
                                'start_time' => '08:00',
                                'end_time' => '16:00',
                                'slot_duration_minutes' => 20,
                                'is_active' => true,
                            ]);
                        }
                    }
                }

                $pt1 = Patient::firstOrCreate(['patient_code' => 'MGH-PT-001040'], [
                    'home_branch_id' => $main->id,
                    'mrn' => 'MRN-0001040',
                    'first_name' => 'Evelyn',
                    'last_name' => 'Hartford',
                    'date_of_birth' => '1978-04-12',
                    'sex' => 'female',
                    'blood_group' => 'O+',
                    'phone' => '+1-555-0211',
                    'email' => 'evelyn.hartford@synthetic.test',
                    'national_id_type' => 'SSN-Last4',
                    'national_id_number' => 'SYN-4412',
                    'address' => ['line1' => '84 Commonwealth Ave', 'city' => 'Boston', 'state' => 'MA'],
                    'status' => 'active',
                ]);
                $pt2 = Patient::firstOrCreate(['patient_code' => 'MGH-PT-001041'], [
                    'home_branch_id' => $main->id,
                    'mrn' => 'MRN-0001041',
                    'first_name' => 'Samuel',
                    'last_name' => 'Kowalski',
                    'date_of_birth' => '1964-11-03',
                    'sex' => 'male',
                    'blood_group' => 'A+',
                    'phone' => '+1-555-0212',
                    'email' => 'samuel.kowalski@synthetic.test',
                    'national_id_type' => 'DriverLicense',
                    'national_id_number' => 'SYN-9831',
                    'address' => ['line1' => '210 Boylston St', 'city' => 'Boston', 'state' => 'MA'],
                    'status' => 'active',
                ]);
                $pt3 = Patient::firstOrCreate(['patient_code' => 'MGH-PT-001042'], [
                    'home_branch_id' => $east->id,
                    'mrn' => 'MRN-0001042',
                    'first_name' => 'Nadia',
                    'last_name' => 'Al-Mansoor',
                    'date_of_birth' => '1991-08-22',
                    'sex' => 'female',
                    'blood_group' => 'B+',
                    'phone' => '+1-555-0213',
                    'email' => 'nadia.almansoor@synthetic.test',
                    'status' => 'active',
                ]);

                if (PatientEmergencyContact::where('patient_id', $pt1->id)->count() === 0) {
                    PatientEmergencyContact::create([
                        'patient_id' => $pt1->id,
                        'name' => 'Thomas Hartford',
                        'relationship' => 'Spouse',
                        'phone' => '+1-555-0299',
                        'is_primary' => true,
                    ]);
                    PatientInsurance::create([
                        'patient_id' => $pt1->id,
                        'payer_name' => 'BlueCross Regional Health (Synthetic)',
                        'plan_name' => 'PPO Gold',
                        'policy_number' => 'SYN-BC-77821',
                        'is_primary' => true,
                        'is_active' => true,
                    ]);
                    PatientConsent::create([
                        'patient_id' => $pt1->id,
                        'consent_type' => 'treatment',
                        'status' => 'granted',
                        'granted_at' => now('UTC')->subDays(30),
                        'recorded_by' => $docUser->id,
                    ]);
                    PatientAllergy::create([
                        'patient_id' => $pt1->id,
                        'allergen' => 'Penicillin',
                        'category' => 'medication',
                        'reaction' => 'Urticaria / hives',
                        'severity' => 'severe',
                        'status' => 'active',
                        'recorded_by' => $docUser->id,
                        'recorded_at' => now('UTC')->subDays(30),
                    ]);
                    PatientProblem::create([
                        'patient_id' => $pt1->id,
                        'coding_system' => 'ICD-10',
                        'code' => 'I10',
                        'description' => 'Essential (primary) hypertension',
                        'diagnosis_type' => 'chronic',
                        'clinical_status' => 'active',
                        'recorded_by' => $docUser->id,
                    ]);
                    PatientMedicalHistory::create([
                        'patient_id' => $pt1->id,
                        'history_type' => 'medication',
                        'title' => 'Lisinopril 10 mg daily (historical documentation)',
                        'status' => 'active',
                        'recorded_by' => $docUser->id,
                    ]);
                    VitalSign::create([
                        'patient_id' => $pt1->id,
                        'recorded_by' => $nurseUser->id,
                        'recorded_by_name' => $nurseUser->name,
                        'recorded_at' => now('UTC')->subHours(2),
                        'temperature_c' => '36.8',
                        'systolic_bp' => 134,
                        'diastolic_bp' => 84,
                        'heart_rate_bpm' => 74,
                        'respiratory_rate' => 16,
                        'spo2_percent' => '98.5',
                        'weight_kg' => '66.40',
                        'height_cm' => '166.0',
                        'pain_score' => 1,
                        'source' => 'manual',
                    ]);
                }

                $today = now('UTC')->toImmutable()->startOfDay();
                $apt1 = Appointment::firstOrCreate(['appointment_number' => 'APT-000101'], [
                    'branch_id' => $main->id,
                    'department_id' => $cardio->id,
                    'patient_id' => $pt1->id,
                    'doctor_id' => $drPatel->id,
                    'appointment_type' => 'follow_up',
                    'status' => 'in_progress',
                    'scheduled_start' => $today->addHours(9),
                    'scheduled_end' => $today->addHours(9)->addMinutes(20),
                    'duration_minutes' => 20,
                    'reason' => 'Hypertension blood pressure follow-up',
                    'booking_source' => 'desk',
                ]);
                $apt2 = Appointment::firstOrCreate(['appointment_number' => 'APT-000102'], [
                    'branch_id' => $main->id,
                    'department_id' => $cardio->id,
                    'patient_id' => $pt2->id,
                    'doctor_id' => $drPatel->id,
                    'appointment_type' => 'consultation',
                    'status' => 'checked_in',
                    'scheduled_start' => $today->addHours(10),
                    'scheduled_end' => $today->addHours(10)->addMinutes(20),
                    'duration_minutes' => 20,
                    'reason' => 'Exertional chest tightness evaluation',
                    'booking_source' => 'phone',
                    'checked_in_at' => now('UTC')->subMinutes(15),
                ]);
                Appointment::firstOrCreate(['appointment_number' => 'APT-000103'], [
                    'branch_id' => $east->id,
                    'patient_id' => $pt3->id,
                    'doctor_id' => $drOkafor->id,
                    'appointment_type' => 'consultation',
                    'status' => 'confirmed',
                    'scheduled_start' => $today->addHours(14),
                    'scheduled_end' => $today->addHours(14)->addMinutes(20),
                    'duration_minutes' => 20,
                    'reason' => 'Annual preventive wellness review',
                    'booking_source' => 'portal',
                    'confirmed_at' => now('UTC')->subDay(),
                ]);

                $q1 = QueueEntry::firstOrCreate([
                    'branch_id' => $main->id,
                    'queue_date' => now('UTC')->toDateString(),
                    'token_number' => 'MAIN-001',
                ], [
                    'department_id' => $cardio->id,
                    'doctor_id' => $drPatel->id,
                    'patient_id' => $pt2->id,
                    'appointment_id' => $apt2->id,
                    'priority' => 'priority',
                    'status' => 'waiting',
                    'checked_in_at' => now('UTC')->subMinutes(15),
                    'counter_or_room' => 'Cardiology Suite 2',
                ]);

                if (Encounter::where('encounter_number', 'MGH-ENC-0002210')->count() === 0) {
                    $enc1 = Encounter::create([
                        'branch_id' => $main->id,
                        'department_id' => $cardio->id,
                        'patient_id' => $pt1->id,
                        'doctor_id' => $drPatel->id,
                        'appointment_id' => $apt1->id,
                        'encounter_number' => 'MGH-ENC-0002210',
                        'encounter_type' => 'follow_up',
                        'status' => 'signed',
                        'chief_complaint' => 'Routine hypertension review',
                        'physical_exam' => 'Alert, heart sounds regular S1/S2, lungs clear bilaterally.',
                        'treatment_plan' => 'Continue home BP log and repeat BMP in 4 weeks.',
                        'started_at' => now('UTC')->subHours(2),
                        'completed_at' => now('UTC')->subHour(),
                        'signed_at' => now('UTC')->subHour(),
                        'signed_by' => $docUser->id,
                    ]);

                    $note1 = ClinicalNote::create([
                        'patient_id' => $pt1->id,
                        'encounter_id' => $enc1->id,
                        'note_type' => 'soap',
                        'version' => 1,
                        'subjective' => 'Patient reports stable home systolic readings 128-136 mmHg without dizziness.',
                        'objective' => 'BP 134/84, HR 74 bpm, SpO2 98.5%.',
                        'assessment' => 'Well-controlled essential hypertension.',
                        'plan' => 'Follow up in 3 months.',
                        'status' => 'signed',
                        'author_id' => $docUser->id,
                        'author_name' => $docUser->name,
                        'signed_at' => now('UTC')->subHour(),
                        'signed_by' => $docUser->id,
                    ]);

                    ClinicalNote::create([
                        'patient_id' => $pt1->id,
                        'encounter_id' => $enc1->id,
                        'parent_note_id' => $note1->id,
                        'note_type' => 'amendment',
                        'version' => 2,
                        'subjective' => $note1->subjective,
                        'objective' => $note1->objective,
                        'assessment' => $note1->assessment,
                        'plan' => 'Follow up in 3 months; added lipid panel screening order.',
                        'amendment_reason' => 'Clarified fasting lipid panel follow-up plan.',
                        'status' => 'signed',
                        'author_id' => $docUser->id,
                        'author_name' => $docUser->name,
                        'signed_at' => now('UTC')->subMinutes(45),
                        'signed_by' => $docUser->id,
                    ]);

                    EncounterOrder::create([
                        'patient_id' => $pt1->id,
                        'encounter_id' => $enc1->id,
                        'order_type' => 'laboratory',
                        'summary' => 'Comprehensive Metabolic Panel (CMP) & Lipid Panel',
                        'priority' => 'routine',
                        'status' => 'ordered',
                        'ordered_by' => $docUser->id,
                        'ordered_by_name' => $docUser->name,
                    ]);
                }

                // Phase 3: Wards, Rooms, Beds, ADT/IPD, Nursing, Emergency, OT, ICU, Maternity
                $wardGen = Ward::firstOrCreate(['code' => 'WARD-3A'], [
                    'branch_id' => $main->id,
                    'department_id' => $cardio->id,
                    'name' => '3A General Medical & Telemetry',
                    'ward_type' => 'general',
                    'floor' => '3rd Floor',
                    'nursing_station_phone' => '+1-555-3100',
                ]);
                $wardIcu = Ward::firstOrCreate(['code' => 'ICU-2'], [
                    'branch_id' => $main->id,
                    'department_id' => $cardio->id,
                    'name' => 'Cardiac & Medical ICU',
                    'ward_type' => 'icu',
                    'floor' => '2nd Floor',
                    'nursing_station_phone' => '+1-555-2200',
                ]);
                $wardMat = Ward::firstOrCreate(['code' => 'MAT-4'], [
                    'branch_id' => $main->id,
                    'name' => 'Obstetrics & Delivery Suite',
                    'ward_type' => 'maternity',
                    'floor' => '4th Floor',
                    'nursing_station_phone' => '+1-555-4100',
                ]);

                $room301 = Room::firstOrCreate(['ward_id' => $wardGen->id, 'room_number' => '301-A'], [
                    'room_type' => 'standard',
                    'daily_rate' => '320.00',
                    'currency' => 'USD',
                ]);
                $room302 = Room::firstOrCreate(['ward_id' => $wardGen->id, 'room_number' => '302-P'], [
                    'room_type' => 'private',
                    'daily_rate' => '480.00',
                    'currency' => 'USD',
                ]);
                $roomIcu = Room::firstOrCreate(['ward_id' => $wardIcu->id, 'room_number' => 'ICU-01'], [
                    'room_type' => 'icu_bay',
                    'daily_rate' => '950.00',
                    'currency' => 'USD',
                ]);
                $roomMat = Room::firstOrCreate(['ward_id' => $wardMat->id, 'room_number' => 'MAT-01'], [
                    'room_type' => 'delivery_suite',
                    'daily_rate' => '480.00',
                    'currency' => 'USD',
                ]);

                $bed301_1 = Bed::firstOrCreate(['ward_id' => $wardGen->id, 'bed_number' => '301-1'], [
                    'room_id' => $room301->id,
                    'bed_type' => 'electric',
                    'status' => 'available',
                    'has_oxygen' => true,
                    'has_monitor' => true,
                ]);
                Bed::firstOrCreate(['ward_id' => $wardGen->id, 'bed_number' => '301-2'], [
                    'room_id' => $room301->id,
                    'bed_type' => 'standard',
                    'status' => 'cleaning',
                    'has_oxygen' => true,
                    'has_monitor' => false,
                ]);
                Bed::firstOrCreate(['ward_id' => $wardGen->id, 'bed_number' => '302-1'], [
                    'room_id' => $room302->id,
                    'bed_type' => 'electric',
                    'status' => 'available',
                    'has_oxygen' => true,
                    'has_monitor' => false,
                ]);
                $bedIcu_1 = Bed::firstOrCreate(['ward_id' => $wardIcu->id, 'bed_number' => 'ICU-01-1'], [
                    'room_id' => $roomIcu->id,
                    'bed_type' => 'icu_ventilator',
                    'status' => 'available',
                    'has_oxygen' => true,
                    'has_monitor' => true,
                ]);
                Bed::firstOrCreate(['ward_id' => $wardIcu->id, 'bed_number' => 'ICU-01-2'], [
                    'room_id' => $roomIcu->id,
                    'bed_type' => 'icu_ventilator',
                    'status' => 'available',
                    'has_oxygen' => true,
                    'has_monitor' => true,
                ]);
                Bed::firstOrCreate(['ward_id' => $wardMat->id, 'bed_number' => 'MAT-01-1'], [
                    'room_id' => $roomMat->id,
                    'bed_type' => 'bassinet',
                    'status' => 'available',
                    'has_oxygen' => true,
                    'has_monitor' => true,
                ]);

                $nowUtc = now('UTC')->toImmutable();

                if (Admission::count() === 0) {
                    $adm1 = Admission::create([
                        'branch_id' => $main->id,
                        'department_id' => $cardio->id,
                        'patient_id' => $pt2->id,
                        'attending_doctor_id' => $drPatel->id,
                        'admission_number' => 'MGH-ADM-000501',
                        'admission_type' => 'elective',
                        'status' => 'admitted',
                        'current_ward_id' => $wardGen->id,
                        'current_bed_id' => $bed301_1->id,
                        'admission_reason' => 'Atrial fibrillation rate control and telemetry monitoring',
                        'provisional_diagnosis' => 'Paroxysmal atrial fibrillation (I48.0)',
                        'estimated_los_days' => 3,
                        'requested_at' => $nowUtc->subHours(10),
                        'approved_at' => $nowUtc->subHours(9),
                        'admitted_at' => $nowUtc->subHours(8),
                    ]);
                    $bed301_1->forceFill(['status' => 'occupied', 'current_admission_id' => $adm1->id])->save();

                    BedTransfer::create([
                        'admission_id' => $adm1->id,
                        'patient_id' => $pt2->id,
                        'to_bed_id' => $bed301_1->id,
                        'movement_type' => 'admit',
                        'reason' => 'Initial ward admission',
                        'transferred_by' => $nurseUser->id,
                        'transferred_by_name' => $nurseUser->name,
                        'transferred_at' => $nowUtc->subHours(8),
                    ]);

                    IpdProgressNote::create([
                        'admission_id' => $adm1->id,
                        'patient_id' => $pt2->id,
                        'note_type' => 'ward_round',
                        'version' => 1,
                        'clinical_findings' => 'Telemetry shows controlled ventricular response at 76 bpm; lungs clear.',
                        'care_plan' => 'Continue oral metoprolol succinate and morning BMP.',
                        'status' => 'signed',
                        'author_id' => $docUser->id,
                        'author_name' => $docUser->name,
                        'signed_at' => $nowUtc->subHours(4),
                        'signed_by' => $docUser->id,
                    ]);

                    MedicationAdministration::create([
                        'admission_id' => $adm1->id,
                        'patient_id' => $pt2->id,
                        'medication_name' => 'Metoprolol Succinate 50 mg',
                        'dose' => '50 mg',
                        'route' => 'oral',
                        'frequency' => 'Once daily',
                        'scheduled_for' => $nowUtc->addHours(2),
                        'status' => 'scheduled',
                        'ordered_by_name' => $docUser->name,
                    ]);

                    NursingCareEntry::create([
                        'admission_id' => $adm1->id,
                        'patient_id' => $pt2->id,
                        'entry_type' => 'shift_handover',
                        'shift' => 'morning',
                        'summary' => 'Hemodynamically stable; telemetry lead II intact.',
                        'details' => 'IV access 20G left forearm patent. Monitor scheduled morning labs.',
                        'outgoing_nurse_name' => 'Nurse Night Shift',
                        'incoming_nurse_name' => $nurseUser->name,
                        'recorded_by' => $nurseUser->id,
                        'recorded_by_name' => $nurseUser->name,
                        'recorded_at' => $nowUtc->subHours(2),
                    ]);

                    $admIcu = Admission::create([
                        'branch_id' => $main->id,
                        'department_id' => $cardio->id,
                        'patient_id' => $pt1->id,
                        'attending_doctor_id' => $drPatel->id,
                        'admission_number' => 'MGH-ADM-000502',
                        'admission_type' => 'icu_direct',
                        'status' => 'admitted',
                        'current_ward_id' => $wardIcu->id,
                        'current_bed_id' => $bedIcu_1->id,
                        'admission_reason' => 'Post-hypertensive crisis continuous arterial line observation',
                        'provisional_diagnosis' => 'Hypertensive urgency / close hemodynamic monitoring',
                        'estimated_los_days' => 2,
                        'requested_at' => $nowUtc->subHours(6),
                        'approved_at' => $nowUtc->subHours(6),
                        'admitted_at' => $nowUtc->subHours(5),
                    ]);
                    $bedIcu_1->forceFill(['status' => 'occupied', 'current_admission_id' => $admIcu->id])->save();

                    $binding = IcuDeviceBinding::create([
                        'admission_id' => $admIcu->id,
                        'patient_id' => $pt1->id,
                        'bed_id' => $bedIcu_1->id,
                        'device_code' => 'PHILIPS-MX800-01',
                        'device_type' => 'multipara_monitor',
                        'connectivity_status' => 'online',
                        'last_heartbeat_at' => $nowUtc->subMinutes(2),
                        'bound_at' => $nowUtc->subHours(5),
                        'bound_by_name' => $nurseUser->name,
                    ]);

                    IcuObservation::create([
                        'admission_id' => $admIcu->id,
                        'patient_id' => $pt1->id,
                        'device_binding_id' => $binding->id,
                        'device_code' => $binding->device_code,
                        'parameter_name' => 'Mean Arterial Pressure (MAP)',
                        'parameter_value' => '58',
                        'unit' => 'mmHg',
                        'is_critical' => true,
                        'measured_at' => $nowUtc->subMinutes(4),
                        'ingested_at' => $nowUtc->subMinutes(4),
                        'recorded_by_name' => 'Bedside Telemetry Gateway',
                    ]);
                }

                if (EmergencyVisit::count() === 0) {
                    EmergencyVisit::create([
                        'branch_id' => $main->id,
                        'patient_id' => $pt3->id,
                        'attending_doctor_id' => $drAlvarez->id,
                        'ed_number' => 'MGH-ED-000101',
                        'arrival_mode' => 'walk_in',
                        'acuity_level' => 3,
                        'chief_complaint' => 'Acute epigastric discomfort x 4 hours',
                        'triage_notes' => 'Vital signs stable on arrival; awaiting physician exam.',
                        'bay_label' => 'ED-Bay-04',
                        'status' => 'triaged',
                        'triaged_by_name' => $nurseUser->name,
                        'arrived_at' => $nowUtc->subMinutes(35),
                        'triaged_at' => $nowUtc->subMinutes(30),
                    ]);
                }

                $ot1 = OperationTheatre::firstOrCreate(['code' => 'OT-01'], [
                    'branch_id' => $main->id,
                    'department_id' => $cardio->id,
                    'name' => 'Main Cardiac & Hybrid Theatre 1',
                    'theatre_type' => 'cardiac',
                    'status' => 'available',
                ]);
                OperationTheatre::firstOrCreate(['code' => 'OT-02'], [
                    'branch_id' => $main->id,
                    'name' => 'General Surgical Suite 2',
                    'theatre_type' => 'major',
                    'status' => 'available',
                ]);

                if (Surgery::count() === 0) {
                    $surgStart = $nowUtc->addDay()->setTime(9, 0);
                    Surgery::create([
                        'branch_id' => $main->id,
                        'operation_theatre_id' => $ot1->id,
                        'patient_id' => $pt2->id,
                        'lead_surgeon_id' => $drPatel->id,
                        'anesthetist_id' => $drAlvarez->id,
                        'surgery_number' => 'MGH-OT-000041',
                        'procedure_name' => 'Electrophysiology Study & Catheter Ablation',
                        'pre_op_diagnosis' => 'Paroxysmal atrial fibrillation',
                        'anesthesia_type' => 'sedation',
                        'priority' => 'elective',
                        'status' => 'scheduled',
                        'scheduled_start' => $surgStart,
                        'scheduled_end' => $surgStart->addMinutes(90),
                        'who_checklist' => [
                            'sign_in_completed' => false,
                            'time_out_completed' => false,
                            'sign_out_completed' => false,
                        ],
                    ]);
                }

                if (MaternityRecord::count() === 0) {
                    MaternityRecord::create([
                        'branch_id' => $main->id,
                        'mother_patient_id' => $pt3->id,
                        'obstetrician_id' => $drOkafor->id,
                        'maternity_number' => 'MGH-MAT-000015',
                        'gravida' => 2,
                        'para' => 1,
                        'gestational_weeks' => 39,
                        'edd_date' => $nowUtc->addDays(7)->format('Y-m-d'),
                        'risk_level' => 'moderate',
                        'status' => 'in_labor',
                    ]);
                }

                // Phase 4: Pharmacy Formulary, FEFO Batches, Prescriptions, LIS, Radiology, Blood Bank, Medical Devices
                $medAmox = Medication::firstOrCreate(['code' => 'MED-AMOX-500'], [
                    'generic_name' => 'Amoxicillin',
                    'brand_name' => 'Amoxil',
                    'dosage_form' => 'capsule',
                    'strength' => '500 mg',
                    'unit_price' => '1.25',
                    'currency' => 'USD',
                    'reorder_level' => 30,
                ]);
                $medMeto = Medication::firstOrCreate(['code' => 'MED-METO-50'], [
                    'generic_name' => 'Metoprolol Succinate',
                    'brand_name' => 'Toprol XL',
                    'dosage_form' => 'tablet',
                    'strength' => '50 mg',
                    'unit_price' => '0.85',
                    'currency' => 'USD',
                    'reorder_level' => 50,
                ]);

                MedicationBatch::firstOrCreate(['branch_id' => $main->id, 'medication_id' => $medAmox->id, 'batch_number' => 'AMX-2026-EARLY'], [
                    'expiry_date' => $nowUtc->addDays(60)->format('Y-m-d'),
                    'quantity_received' => 40,
                    'quantity_available' => 40,
                    'unit_cost' => '0.60',
                    'received_at' => $nowUtc->subDays(10),
                ]);
                MedicationBatch::firstOrCreate(['branch_id' => $main->id, 'medication_id' => $medAmox->id, 'batch_number' => 'AMX-2027-LATE'], [
                    'expiry_date' => $nowUtc->addDays(300)->format('Y-m-d'),
                    'quantity_received' => 120,
                    'quantity_available' => 120,
                    'unit_cost' => '0.55',
                    'received_at' => $nowUtc->subDays(2),
                ]);
                MedicationBatch::firstOrCreate(['branch_id' => $main->id, 'medication_id' => $medMeto->id, 'batch_number' => 'MET-2027-01'], [
                    'expiry_date' => $nowUtc->addDays(240)->format('Y-m-d'),
                    'quantity_received' => 200,
                    'quantity_available' => 200,
                    'unit_cost' => '0.35',
                    'received_at' => $nowUtc->subDays(5),
                ]);

                if (Prescription::count() === 0) {
                    $rx1 = Prescription::create([
                        'branch_id' => $main->id,
                        'patient_id' => $pt2->id,
                        'prescriber_id' => $drPatel->id,
                        'prescription_number' => 'MGH-RX-000120',
                        'status' => 'signed',
                        'allergy_acknowledged' => true,
                        'clinical_notes' => 'Outpatient discharge maintenance therapy.',
                        'signed_at' => $nowUtc->subHours(1),
                        'signed_by' => $docUser->id,
                    ]);
                    PrescriptionItem::create([
                        'prescription_id' => $rx1->id,
                        'medication_id' => $medMeto->id,
                        'medication_name' => 'Metoprolol Succinate (50 mg)',
                        'dose' => '50 mg',
                        'route' => 'oral',
                        'frequency' => 'Once daily',
                        'duration_days' => 30,
                        'quantity_prescribed' => 30,
                    ]);
                }

                $testCbc = LabTest::firstOrCreate(['code' => 'LAB-CBC'], [
                    'name' => 'Complete Blood Count (CBC)',
                    'category' => 'hematology',
                    'specimen_type' => 'blood',
                    'unit' => '10^9/L',
                    'reference_range' => '4.0 - 11.0',
                    'price' => '45.00',
                    'turnaround_hours' => 2,
                ]);
                $testK = LabTest::firstOrCreate(['code' => 'LAB-K'], [
                    'name' => 'Serum Potassium (K+)',
                    'category' => 'biochemistry',
                    'specimen_type' => 'serum',
                    'unit' => 'mmol/L',
                    'reference_range' => '3.5 - 5.1',
                    'price' => '28.00',
                    'turnaround_hours' => 1,
                ]);

                if (LabOrder::count() === 0) {
                    LabOrder::create([
                        'branch_id' => $main->id,
                        'patient_id' => $pt2->id,
                        'ordered_by_doctor_id' => $drPatel->id,
                        'lab_test_id' => $testCbc->id,
                        'order_number' => 'MGH-LAB-000890',
                        'priority' => 'urgent',
                        'status' => 'sample_collected',
                        'specimen_barcode' => 'SMP-MGH-890',
                        'collected_at' => $nowUtc->subMinutes(25),
                        'collected_by_name' => $nurseUser->name,
                        'result_unit' => $testCbc->unit,
                        'reference_range' => $testCbc->reference_range,
                    ]);
                }

                if (RadiologyOrder::count() === 0) {
                    RadiologyOrder::create([
                        'branch_id' => $main->id,
                        'patient_id' => $pt1->id,
                        'ordered_by_doctor_id' => $drPatel->id,
                        'order_number' => 'MGH-RAD-000310',
                        'modality' => 'xray',
                        'study_name' => 'Chest Radiograph PA & Lateral',
                        'clinical_indication' => 'Evaluate cardiothoracic silhouette and pulmonary congestion.',
                        'priority' => 'routine',
                        'status' => 'ordered',
                    ]);
                }

                if (BloodUnit::count() === 0) {
                    BloodUnit::create([
                        'branch_id' => $main->id,
                        'unit_number' => 'MGH-UNIT-O-POS-01',
                        'blood_group' => 'O+',
                        'component_type' => 'prbc',
                        'volume_ml' => 350,
                        'collected_at' => $nowUtc->subDays(4),
                        'expires_at' => $nowUtc->addDays(31),
                        'status' => 'available',
                        'screening_passed' => true,
                    ]);
                    BloodUnit::create([
                        'branch_id' => $main->id,
                        'unit_number' => 'MGH-UNIT-O-NEG-02',
                        'blood_group' => 'O-',
                        'component_type' => 'prbc',
                        'volume_ml' => 340,
                        'collected_at' => $nowUtc->subDays(2),
                        'expires_at' => $nowUtc->addDays(33),
                        'status' => 'available',
                        'screening_passed' => true,
                    ]);
                }

                $dev1 = MedicalDevice::firstOrCreate(['device_code' => 'ROCHE-COBAS-6000'], [
                    'branch_id' => $main->id,
                    'name' => 'Roche Cobas 6000 Chemistry Analyzer',
                    'category' => 'lab_analyzer',
                    'protocol' => 'astm',
                    'manufacturer' => 'Roche Diagnostics',
                    'model' => 'Cobas 6000',
                    'endpoint_host' => '10.20.4.18:5000',
                    'connectivity_status' => 'online',
                    'last_heartbeat_at' => $nowUtc->subMinutes(1),
                ]);
                MedicalDevice::firstOrCreate(['device_code' => 'PHILIPS-MX800-01'], [
                    'branch_id' => $main->id,
                    'name' => 'Philips IntelliVue MX800 ICU Bed 1',
                    'category' => 'patient_monitor',
                    'protocol' => 'hl7_mllp',
                    'manufacturer' => 'Philips',
                    'model' => 'MX800',
                    'endpoint_host' => '10.20.8.11:2575',
                    'connectivity_status' => 'online',
                    'last_heartbeat_at' => $nowUtc->subMinutes(2),
                ]);
                if (DeviceIngestion::count() === 0) {
                    DeviceIngestion::create([
                        'medical_device_id' => $dev1->id,
                        'patient_id' => $pt2->id,
                        'protocol' => 'astm',
                        'message_type' => 'ORU^R01',
                        'payload_summary' => ['test' => 'LAB-K', 'status' => 'ready_for_lis_review'],
                        'validation_status' => 'accepted',
                        'received_at' => $nowUtc->subMinutes(12),
                    ]);
                }

                // Phase 5: Chart of Accounts, Billing Invoices, Insurance Payers & Claims
                GlAccount::firstOrCreate(['code' => '1000'], ['name' => 'Cash & Bank Clearing', 'account_type' => 'asset', 'normal_balance' => 'debit', 'is_system' => true]);
                $glAr = GlAccount::firstOrCreate(['code' => '1100'], ['name' => 'Patient & Insurance Accounts Receivable', 'account_type' => 'asset', 'normal_balance' => 'debit', 'is_system' => true]);
                GlAccount::firstOrCreate(['code' => '2100'], ['name' => 'Healthcare Tax Payable', 'account_type' => 'liability', 'normal_balance' => 'credit', 'is_system' => true]);
                GlAccount::firstOrCreate(['code' => '3000'], ['name' => 'Retained Operating Surplus', 'account_type' => 'equity', 'normal_balance' => 'credit', 'is_system' => true]);
                $glRev = GlAccount::firstOrCreate(['code' => '4000'], ['name' => 'Clinical & Diagnostic Revenue', 'account_type' => 'revenue', 'normal_balance' => 'credit', 'is_system' => true]);
                GlAccount::firstOrCreate(['code' => '5000'], ['name' => 'Medical Supplies & Pharmacy COGS', 'account_type' => 'expense', 'normal_balance' => 'debit', 'is_system' => true]);

                $payerBc = InsurancePayer::firstOrCreate(['code' => 'PAY-BCBS'], [
                    'name' => 'BlueCross Regional Health (Synthetic)',
                    'payer_type' => 'private',
                    'contact_email' => 'claims@bcbs-synthetic.test',
                    'contact_phone' => '+1-800-555-0190',
                    'default_coverage_percent' => '80.00',
                ]);
                InsurancePayer::firstOrCreate(['code' => 'PAY-MEDCARE'], [
                    'name' => 'National Health Coverage (Synthetic)',
                    'payer_type' => 'government',
                    'contact_email' => 'edi@nhc-synthetic.test',
                    'contact_phone' => '+1-800-555-0195',
                    'default_coverage_percent' => '90.00',
                ]);

                if (Invoice::count() === 0) {
                    $inv1 = Invoice::create([
                        'branch_id' => $main->id,
                        'patient_id' => $pt1->id,
                        'invoice_number' => 'MGH-INV-000410',
                        'status' => 'issued',
                        'currency' => 'USD',
                        'subtotal_amount' => '270.00',
                        'discount_amount' => '0.00',
                        'tax_amount' => '0.00',
                        'total_amount' => '270.00',
                        'paid_amount' => '0.00',
                        'balance_amount' => '270.00',
                        'issued_at' => $nowUtc->subHours(2),
                        'due_date' => $nowUtc->addDays(14)->toDateString(),
                        'notes' => 'Cardiology follow-up & CBC panel',
                        'created_by' => $cashierUser->id,
                    ]);
                    InvoiceItem::create([
                        'invoice_id' => $inv1->id,
                        'item_type' => 'consultation',
                        'description' => 'Cardiology Follow-Up Consultation (Dr. Amir Patel)',
                        'quantity' => '1.00',
                        'unit_price' => '225.00',
                        'tax_rate' => '0.00',
                        'tax_amount' => '0.00',
                        'line_total' => '225.00',
                    ]);
                    InvoiceItem::create([
                        'invoice_id' => $inv1->id,
                        'item_type' => 'laboratory',
                        'description' => 'Complete Blood Count (CBC)',
                        'quantity' => '1.00',
                        'unit_price' => '45.00',
                        'tax_rate' => '0.00',
                        'tax_amount' => '0.00',
                        'line_total' => '45.00',
                    ]);

                    $je1 = JournalEntry::create([
                        'branch_id' => $main->id,
                        'entry_number' => 'MGH-JE-000100',
                        'entry_date' => $nowUtc->toDateString(),
                        'source_type' => 'invoice_issued',
                        'source_id' => $inv1->id,
                        'description' => 'Issued patient invoice MGH-INV-000410',
                        'status' => 'posted',
                        'total_debit' => '270.00',
                        'total_credit' => '270.00',
                        'posted_by' => $accountantUser->id,
                        'posted_by_name' => $accountantUser->name,
                        'posted_at' => $nowUtc->subHours(2),
                    ]);
                    JournalLine::create(['journal_entry_id' => $je1->id, 'gl_account_id' => $glAr->id, 'debit_amount' => '270.00', 'credit_amount' => '0.00', 'memo' => 'AR MGH-INV-000410']);
                    JournalLine::create(['journal_entry_id' => $je1->id, 'gl_account_id' => $glRev->id, 'debit_amount' => '0.00', 'credit_amount' => '270.00', 'memo' => 'Clinical revenue MGH-INV-000410']);

                    InsuranceClaim::create([
                        'branch_id' => $main->id,
                        'invoice_id' => $inv1->id,
                        'patient_id' => $pt1->id,
                        'payer_id' => $payerBc->id,
                        'claim_number' => 'MGH-CLM-000080',
                        'policy_number' => 'SYN-BC-77821',
                        'status' => 'submitted',
                        'claimed_amount' => '200.00',
                        'submitted_at' => $nowUtc->subHour(),
                        'submitted_by' => $cashierUser->id,
                        'notes' => 'Primary PPO coverage claim',
                    ]);
                }

                if (SupportTicket::count() === 0) {
                    SupportTicket::create([
                        'ticket_number' => 'TKT-MGH101',
                        'subject' => 'HL7 MLLP Port Whitelist Request for ICU Telemetry',
                        'description' => 'Requesting dedicated VLAN route for rust-device-gateway MLLP port 2575 in Main Campus ICU.',
                        'category' => 'integrations',
                        'priority' => 'high',
                        'status' => 'open',
                    ]);
                }

                $audit->record('hospital.seed_completed', 'tenant', $meridian->id, ['branches' => 2]);
            });

            // 6. Seed Harborview Clinical Center (HCC) — second active tenant for cross-tenant testing
            $ctx->run($harborview->id, function () use ($harborview, $pro, $audit) {
                foreach ($pro->included_modules as $mod) {
                    TenantModuleLicense::updateOrCreate(
                        ['tenant_id' => $harborview->id, 'module_code' => $mod],
                        ['is_enabled' => true, 'enabled_at' => now()]
                    );
                }
                $hccMain = Branch::firstOrCreate(['code' => 'MAIN'], [
                    'name' => 'Harborview Waterfront Clinic',
                    'branch_type' => 'main',
                    'timezone' => 'America/Chicago',
                    'is_active' => true,
                ]);
                Department::firstOrCreate(['branch_id' => $hccMain->id, 'code' => 'GENM'], [
                    'name' => 'General Medicine',
                    'category' => 'outpatient',
                    'is_active' => true,
                ]);
                $this->seedStaff($harborview->id, 'Clara Morales', 'admin@harborview.test', 'HospitalAdmin#2026!', 'hospital_admin');
                Doctor::firstOrCreate(['doctor_code' => 'HCC-DR-001'], [
                    'primary_branch_id' => $hccMain->id,
                    'title' => 'Dr.',
                    'full_name' => 'Dr. Lucas Grant, MD',
                    'license_number' => 'IL-MED-44102',
                    'credential_status' => 'verified',
                    'consultation_fee' => '180.00',
                    'follow_up_fee' => '100.00',
                    'currency' => 'USD',
                    'is_active' => true,
                ]);
                Patient::firstOrCreate(['patient_code' => 'HCC-PT-000001'], [
                    'home_branch_id' => $hccMain->id,
                    'mrn' => 'HCC-MRN-0001',
                    'first_name' => 'Harbor',
                    'last_name' => 'Synthetic',
                    'date_of_birth' => '1985-06-15',
                    'sex' => 'male',
                    'phone' => '+1-555-0991',
                    'status' => 'active',
                ]);
                $hccWard = Ward::firstOrCreate(['code' => 'HCC-GEN1'], [
                    'branch_id' => $hccMain->id,
                    'name' => 'Harborview General Ward',
                    'ward_type' => 'general',
                ]);
                $hccRoom = Room::firstOrCreate(['ward_id' => $hccWard->id, 'room_number' => '101'], [
                    'room_type' => 'standard',
                    'daily_rate' => '280.00',
                    'currency' => 'USD',
                ]);
                Bed::firstOrCreate(['ward_id' => $hccWard->id, 'bed_number' => '101-A'], [
                    'room_id' => $hccRoom->id,
                    'bed_type' => 'standard',
                    'status' => 'available',
                ]);
                $audit->record('hospital.seed_completed', 'tenant', $harborview->id);
            });
        }, true);
    }

    private function seedStaff(string $tenantId, string $name, string $email, string $password, string $roleCode, ?string $branchId = null): void
    {
        $this->seedStaffAndReturn($tenantId, $name, $email, $password, $roleCode, $branchId);
    }

    private function seedStaffAndReturn(string $tenantId, string $name, string $email, string $password, string $roleCode, ?string $branchId = null): User
    {
        $user = User::where('email', strtolower($email))->first();
        if (! $user) {
            $user = new User();
            $user->forceFill([
                'tenant_id' => $tenantId,
                'user_type' => 'staff',
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'status' => 'active',
                'email_verified_at' => now(),
            ])->save();
        }
        $role = Role::withoutGlobalScopes()->whereNull('tenant_id')->where('code', $roleCode)->firstOrFail();
        DB::table('user_roles')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'branch_id' => $branchId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }
}
