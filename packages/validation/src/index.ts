import { z } from 'zod';

const decimalMoneyRegex = /^\d+(\.\d{1,2})?$/;
const hexColorRegex = /^#[0-9A-Fa-f]{6}$/;

export const hospitalLoginSchema = z.object({
  tenant_code: z.string().trim().min(2, 'Enter hospital code').max(64),
  email: z.string().email('Enter a valid email address'),
  password: z.string().min(1, 'Password is required'),
  otp: z.string().trim().regex(/^\d{6}$/, 'OTP must be 6 digits').optional().or(z.literal('')),
});

export const platformLoginSchema = z.object({
  email: z.string().email('Enter a valid email address'),
  password: z.string().min(1, 'Password is required'),
  otp: z.string().trim().regex(/^\d{6}$/, 'OTP must be 6 digits').optional().or(z.literal('')),
});

export const tenantOnboardSchema = z.object({
  code: z.string().trim().min(2).max(20).regex(/^[A-Z0-9_-]+$/, 'Uppercase alphanumeric, - or _ only'),
  name: z.string().trim().min(2).max(160),
  legal_name: z.string().trim().max(200).optional().or(z.literal('')),
  contact_email: z.string().email(),
  contact_phone: z.string().trim().max(40).optional().or(z.literal('')),
  timezone: z.string().min(2).default('UTC'),
  currency: z.string().length(3).default('USD'),
  subscription_plan_id: z.string().uuid().optional().or(z.literal('')),
  admin_name: z.string().trim().min(2).max(150),
  admin_email: z.string().email(),
  admin_password: z.string().min(12, 'Minimum 12 characters'),
});

export const hospitalProfileSchema = z.object({
  name: z.string().trim().min(2).max(160),
  legal_name: z.string().trim().max(200).optional().or(z.literal('')),
  contact_email: z.string().email().optional().or(z.literal('')),
  contact_phone: z.string().trim().max(40).optional().or(z.literal('')),
  timezone: z.string().min(2).max(64),
  currency: z.string().length(3),
  locale: z.string().min(2).max(10),
  primary_color: z.string().regex(hexColorRegex, 'Use 6-digit hex color like #2563EB'),
  hospital_short_name: z.string().trim().max(40).optional().or(z.literal('')),
});

export const branchSchema = z.object({
  code: z.string().trim().min(2).max(20).regex(/^[A-Z0-9_-]+$/, 'Uppercase alphanumeric, - or _ only'),
  name: z.string().trim().min(2).max(150),
  branch_type: z.enum(['main', 'satellite', 'clinic', 'diagnostic']),
  phone: z.string().trim().max(40).optional().or(z.literal('')),
  email: z.string().email().optional().or(z.literal('')),
  timezone: z.string().min(2).max(64),
  is_active: z.boolean().default(true),
});

export const departmentSchema = z.object({
  branch_id: z.string().uuid('Select a branch'),
  code: z.string().trim().min(2).max(24).regex(/^[A-Z0-9_-]+$/, 'Uppercase alphanumeric, - or _ only'),
  name: z.string().trim().min(2).max(140),
  category: z.string().trim().min(2).max(60),
  cost_center_code: z.string().trim().max(32).optional().or(z.literal('')),
  phone_extension: z.string().trim().max(20).optional().or(z.literal('')),
  is_active: z.boolean().default(true),
});

export const specialtySchema = z.object({
  code: z.string().trim().min(2).max(24).regex(/^[A-Z0-9_-]+$/),
  name: z.string().trim().min(2).max(120),
  description: z.string().trim().max(500).optional().or(z.literal('')),
  is_active: z.boolean().default(true),
});

export const holidaySchema = z.object({
  branch_id: z.string().uuid().optional().or(z.literal('')),
  name: z.string().trim().min(2).max(140),
  holiday_date: z.string().regex(/^\d{4}-\d{2}-\d{2}$/, 'Use YYYY-MM-DD date'),
  is_recurring: z.boolean().default(false),
  description: z.string().trim().max(500).optional().or(z.literal('')),
});

export const serviceCatalogSchema = z.object({
  department_id: z.string().uuid().optional().or(z.literal('')),
  code: z.string().trim().min(2).max(32).regex(/^[A-Z0-9_-]+$/),
  name: z.string().trim().min(2).max(160),
  category: z.enum(['consultation', 'procedure', 'laboratory', 'radiology', 'room', 'pharmacy', 'package', 'other']),
  unit_price: z.string().regex(decimalMoneyRegex, 'Enter a valid decimal amount (e.g. 125.00)'),
  tax_rate: z.string().regex(decimalMoneyRegex, 'Enter a valid decimal percentage (e.g. 5.00)'),
  currency: z.string().length(3).default('USD'),
  is_taxable: z.boolean().default(false),
  is_active: z.boolean().default(true),
});

export const hospitalPolicySchema = z.object({
  code: z.string().trim().min(2).max(32).regex(/^[A-Z0-9_-]+$/),
  title: z.string().trim().min(3).max(180),
  category: z.string().trim().min(2).max(60),
  content: z.string().trim().min(10, 'Policy content must be at least 10 characters'),
  effective_from: z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional().or(z.literal('')),
});

export const numberingSequenceSchema = z.object({
  entity_type: z.string().trim().min(2).max(40),
  prefix: z.string().trim().min(1).max(16),
  suffix: z.string().trim().max(16).optional().or(z.literal('')),
  padding_length: z.coerce.number().int().min(3).max(12),
  reset_policy: z.enum(['never', 'yearly', 'monthly']),
});

export const staffUserCreateSchema = z.object({
  name: z.string().trim().min(2).max(150),
  email: z.string().email(),
  password: z.string().min(12, 'Minimum 12 characters'),
  role_ids: z.array(z.string().uuid()).min(1, 'Select at least one role'),
});

export const subscriptionPlanSchema = z.object({
  code: z.string().trim().min(2).max(40).regex(/^[a-z0-9_-]+$/),
  name: z.string().trim().min(2).max(120),
  description: z.string().trim().max(500).optional().or(z.literal('')),
  monthly_price: z.string().regex(decimalMoneyRegex, 'Invalid decimal price'),
  annual_price: z.string().regex(decimalMoneyRegex, 'Invalid decimal price'),
  currency: z.string().length(3).default('USD'),
  max_branches: z.coerce.number().int().min(1),
  max_users: z.coerce.number().int().min(1),
  storage_quota_mb: z.coerce.number().int().min(100),
});

export const announcementSchema = z.object({
  title: z.string().trim().min(3).max(180),
  body: z.string().trim().min(5).max(2000),
  severity: z.enum(['info', 'warning', 'critical']),
  is_active: z.boolean().default(true),
});

export const supportTicketCreateSchema = z.object({
  subject: z.string().trim().min(4).max(180),
  description: z.string().trim().min(10).max(4000),
  category: z.string().trim().min(2).max(60),
  priority: z.enum(['low', 'medium', 'high', 'urgent']),
});

export const providerConfigSchema = z.object({
  category: z.enum(['payment', 'email', 'sms', 'storage', 'push']),
  driver: z.string().trim().min(2).max(40),
  name: z.string().trim().min(2).max(120),
  secret: z.string().trim().optional().or(z.literal('')),
  is_active: z.boolean().default(true),
  is_default: z.boolean().default(false),
});

export const patientRegistrationSchema = z.object({
  home_branch_id: z.string().uuid().optional().or(z.literal('')),
  first_name: z.string().trim().min(1, 'First name is required').max(100),
  middle_name: z.string().trim().max(100).optional().or(z.literal('')),
  last_name: z.string().trim().min(1, 'Last name is required').max(100),
  date_of_birth: z.string().regex(/^\d{4}-\d{2}-\d{2}$/, 'Use YYYY-MM-DD date'),
  sex: z.enum(['male', 'female', 'intersex', 'unknown']),
  blood_group: z.enum(['', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'unknown']).optional(),
  phone: z.string().trim().min(5, 'Phone number is required').max(40),
  email: z.string().email().optional().or(z.literal('')),
  national_id_number: z.string().trim().max(64).optional().or(z.literal('')),
  emergency_contact_name: z.string().trim().max(150).optional().or(z.literal('')),
  emergency_contact_relationship: z.string().trim().max(60).optional().or(z.literal('')),
  emergency_contact_phone: z.string().trim().max(40).optional().or(z.literal('')),
  insurance_payer: z.string().trim().max(160).optional().or(z.literal('')),
  insurance_policy: z.string().trim().max(80).optional().or(z.literal('')),
  treatment_consent_granted: z.boolean().default(true),
});

export const doctorSchema = z.object({
  primary_branch_id: z.string().uuid('Select branch'),
  department_id: z.string().uuid().optional().or(z.literal('')),
  specialty_id: z.string().uuid().optional().or(z.literal('')),
  full_name: z.string().trim().min(2).max(160),
  license_number: z.string().trim().min(2).max(80),
  consultation_fee: z.string().regex(decimalMoneyRegex, 'Invalid decimal fee'),
  follow_up_fee: z.string().regex(decimalMoneyRegex, 'Invalid decimal fee'),
  currency: z.string().length(3).default('USD'),
  default_slot_minutes: z.coerce.number().int().min(5).max(180).default(20),
});

export const allergySchema = z.object({
  allergen: z.string().trim().min(2).max(160),
  category: z.enum(['medication', 'food', 'environmental', 'other']),
  reaction: z.string().trim().max(255).optional().or(z.literal('')),
  severity: z.enum(['mild', 'moderate', 'severe', 'life_threatening']),
});

export const problemSchema = z.object({
  coding_system: z.string().trim().max(32).optional().or(z.literal('')),
  code: z.string().trim().max(32).optional().or(z.literal('')),
  description: z.string().trim().min(3).max(300),
  diagnosis_type: z.enum(['primary', 'secondary', 'chronic', 'working']),
});

export const vitalSignsSchema = z.object({
  temperature_c: z.string().trim().optional().or(z.literal('')),
  systolic_bp: z.string().trim().optional().or(z.literal('')),
  diastolic_bp: z.string().trim().optional().or(z.literal('')),
  heart_rate_bpm: z.string().trim().optional().or(z.literal('')),
  spo2_percent: z.string().trim().optional().or(z.literal('')),
  weight_kg: z.string().trim().optional().or(z.literal('')),
  pain_score: z.string().trim().optional().or(z.literal('')),
  notes: z.string().trim().max(500).optional().or(z.literal('')),
});

export const wardSchema = z.object({
  branch_id: z.string().uuid('Select branch'),
  code: z.string().trim().min(2).max(32).regex(/^[A-Z0-9_-]+$/),
  name: z.string().trim().min(2).max(140),
  ward_type: z.enum(['general', 'semi_private', 'private', 'icu', 'nicu', 'maternity', 'emergency', 'isolation']),
  floor: z.string().trim().max(40).optional().or(z.literal('')),
});

export const roomSchema = z.object({
  room_number: z.string().trim().min(1).max(32),
  room_type: z.enum(['standard', 'private', 'isolation', 'icu_bay', 'delivery_suite']),
  daily_rate: z.string().regex(decimalMoneyRegex, 'Enter valid decimal rate (e.g. 320.00)'),
});

export const admissionRequestSchema = z.object({
  branch_id: z.string().uuid(),
  patient_id: z.string().uuid(),
  attending_doctor_id: z.string().uuid(),
  admission_type: z.enum(['elective', 'emergency', 'maternity', 'transfer_in', 'icu_direct']),
  admission_reason: z.string().trim().min(3).max(2000),
  provisional_diagnosis: z.string().trim().max(1000).optional().or(z.literal('')),
});

export const emergencyTriageSchema = z.object({
  branch_id: z.string().uuid(),
  patient_id: z.string().uuid(),
  arrival_mode: z.enum(['walk_in', 'ambulance', 'police', 'referral', 'air_transport']),
  acuity_level: z.coerce.number().int().min(1).max(5),
  chief_complaint: z.string().trim().min(3).max(2000),
  bay_label: z.string().trim().max(40).optional().or(z.literal('')),
});

export const medicationSchema = z.object({
  code: z.string().trim().min(2).max(40).regex(/^[A-Z0-9_-]+$/, 'Uppercase alphanumeric, - or _ only'),
  generic_name: z.string().trim().min(2).max(160),
  brand_name: z.string().trim().max(160).optional().or(z.literal('')),
  dosage_form: z.enum(['tablet', 'capsule', 'syrup', 'injection', 'inhaler', 'ointment', 'drops', 'iv_fluid']),
  strength: z.string().trim().min(1).max(60),
  unit_price: z.string().regex(decimalMoneyRegex, 'Enter a valid decimal amount (e.g. 2.50)'),
  currency: z.string().length(3).default('USD'),
  is_controlled_substance: z.boolean().default(false),
  reorder_level: z.coerce.number().int().min(0).default(20),
});

export const labOrderSchema = z.object({
  branch_id: z.string().uuid(),
  patient_id: z.string().uuid(),
  ordered_by_doctor_id: z.string().uuid(),
  lab_test_id: z.string().uuid(),
  priority: z.enum(['routine', 'urgent', 'stat']),
});

export const radiologyOrderSchema = z.object({
  branch_id: z.string().uuid(),
  patient_id: z.string().uuid(),
  ordered_by_doctor_id: z.string().uuid(),
  modality: z.enum(['xray', 'ct', 'mri', 'ultrasound', 'mammography', 'fluoroscopy']),
  study_name: z.string().trim().min(3).max(180),
  clinical_indication: z.string().trim().min(3).max(1000),
  priority: z.enum(['routine', 'urgent', 'stat']),
});

export const bloodUnitSchema = z.object({
  branch_id: z.string().uuid(),
  unit_number: z.string().trim().min(3).max(40),
  blood_group: z.enum(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']),
  component_type: z.enum(['whole_blood', 'prbc', 'ffp', 'platelets', 'cryoprecipitate']),
  volume_ml: z.coerce.number().int().min(50).max(600),
  expires_at: z.string().min(8),
});

export const medicalDeviceSchema = z.object({
  branch_id: z.string().uuid(),
  device_code: z.string().trim().min(2).max(64).regex(/^[A-Z0-9_-]+$/, 'Uppercase alphanumeric, - or _ only'),
  name: z.string().trim().min(2).max(140),
  category: z.enum(['patient_monitor', 'lab_analyzer', 'ventilator', 'imaging_modality', 'infusion_pump']),
  protocol: z.enum(['hl7_mllp', 'fhir_r4', 'astm', 'dicom', 'serial_bridge']),
  manufacturer: z.string().trim().max(80).optional().or(z.literal('')),
  model: z.string().trim().max(80).optional().or(z.literal('')),
  endpoint_host: z.string().trim().max(160).optional().or(z.literal('')),
});
