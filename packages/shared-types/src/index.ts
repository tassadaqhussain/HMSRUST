export type UUID = string;

export interface PaginationMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface ApiEnvelope<T> {
  data: T;
}

export interface PaginatedResponse<T> {
  data: T[];
  current_page?: number;
  per_page?: number;
  total?: number;
  last_page?: number;
  meta?: PaginationMeta;
}

export interface ApiErrorPayload {
  message?: string;
  errors?: Record<string, string[]>;
  error?: {
    code?: string;
    message?: string;
    details?: Record<string, string[]>;
  };
}

export type UserType = 'platform_admin' | 'staff' | 'patient' | 'caregiver';
export type UserStatus = 'active' | 'disabled' | 'locked';
export type TenantStatus = 'pending' | 'trial' | 'active' | 'suspended' | 'archived';

export interface RoleSummary {
  id: UUID;
  code: string;
  name: string;
  scope: 'platform' | 'hospital' | 'branch' | 'department' | 'patient';
  branch_id?: UUID | null;
}

export interface PermissionItem {
  id: UUID;
  code: string;
  module: string;
}

export interface AuthUser {
  id: UUID;
  tenant_id: UUID | null;
  email: string;
  name: string;
  user_type: UserType;
  status: UserStatus;
  mfa_enabled: boolean;
  roles: RoleSummary[];
  permissions: string[];
  branches: Branch[];
  tenant?: TenantSummary | null;
}

export interface LoginResponse {
  token: string;
  user: AuthUser;
}

export interface MfaEnrollment {
  secret: string;
  otpauth_uri: string;
}

export interface UserSession {
  id: UUID;
  device_name: string;
  ip_address: string | null;
  user_agent: string | null;
  last_active_at: string | null;
  expires_at: string | null;
  is_current: boolean;
  revoked_at: string | null;
}

export interface SubscriptionPlan {
  id: UUID;
  code: string;
  name: string;
  description: string | null;
  monthly_price: string;
  annual_price: string;
  currency: string;
  max_branches: number | null;
  max_users: number | null;
  storage_quota_mb: number | null;
  included_modules: string[];
  is_active: boolean;
}

export interface TenantBranding {
  primary?: string;
  primaryHover?: string;
  primaryLight?: string;
  hospitalShortName?: string;
}

export interface TenantSummary {
  id: UUID;
  code: string;
  name: string;
  legal_name: string | null;
  status: TenantStatus;
  timezone: string;
  currency: string;
  locale: string;
  contact_email: string | null;
  contact_phone: string | null;
  branding: TenantBranding | null;
  settings: Record<string, unknown> | null;
  trial_ends_at: string | null;
  suspended_at: string | null;
  suspension_reason: string | null;
  subscription_plan_id: UUID | null;
  plan?: SubscriptionPlan | null;
  plan_name?: string | null;
  branches_count?: number;
  users_count?: number;
  created_at: string;
}

export interface TenantModuleLicense {
  id: UUID;
  tenant_id: UUID;
  module_code: string;
  is_enabled: boolean;
  enabled_at: string | null;
  expires_at: string | null;
}

export interface FeatureFlag {
  id: UUID;
  key: string;
  name: string;
  description: string | null;
  is_global_enabled: boolean;
  tenant_overrides: Record<string, boolean> | null;
}

export interface SystemAnnouncement {
  id: UUID;
  title: string;
  body: string;
  severity: 'info' | 'warning' | 'critical';
  target_tenant_id: UUID | null;
  is_active: boolean;
  created_at: string;
}

export interface SupportTicketComment {
  id: UUID;
  ticket_id: UUID;
  author_id: UUID | null;
  author_name: string;
  body: string;
  is_internal: boolean;
  created_at: string;
}

export interface SupportTicket {
  id: UUID;
  ticket_number: string;
  tenant_id: UUID;
  tenant_name?: string;
  subject: string;
  description: string;
  category: string;
  priority: 'low' | 'medium' | 'high' | 'urgent';
  status: 'open' | 'in_progress' | 'waiting_customer' | 'resolved' | 'closed';
  resolved_at: string | null;
  created_at: string;
  comments?: SupportTicketComment[];
}

export interface ProviderConfig {
  id: UUID;
  tenant_id: UUID | null;
  category: 'payment' | 'email' | 'sms' | 'storage' | 'push';
  driver: string;
  name: string;
  has_credentials: boolean;
  masked_hint: string | null;
  settings: Record<string, unknown> | null;
  is_active: boolean;
  is_default: boolean;
  updated_at: string;
}

export interface Branch {
  id: UUID;
  code: string;
  name: string;
  branch_type: 'main' | 'satellite' | 'clinic' | 'diagnostic';
  phone: string | null;
  email: string | null;
  address: Record<string, string> | null;
  timezone: string | null;
  is_active: boolean;
}

export interface Department {
  id: UUID;
  tenant_id: UUID;
  branch_id: UUID;
  branch_name?: string;
  code: string;
  name: string;
  category: string;
  cost_center_code: string | null;
  phone_extension: string | null;
  is_active: boolean;
}

export interface Specialty {
  id: UUID;
  tenant_id: UUID;
  code: string;
  name: string;
  description: string | null;
  is_active: boolean;
}

export interface OperatingHour {
  id?: UUID;
  branch_id?: UUID;
  day_of_week: number;
  opens_at: string | null;
  closes_at: string | null;
  is_closed: boolean;
}

export interface Holiday {
  id: UUID;
  tenant_id: UUID;
  branch_id: UUID | null;
  branch_name?: string | null;
  name: string;
  holiday_date: string;
  is_recurring: boolean;
  description: string | null;
}

export interface ServiceCatalogItem {
  id: UUID;
  tenant_id: UUID;
  department_id: UUID | null;
  department_name?: string | null;
  code: string;
  name: string;
  category: 'consultation' | 'procedure' | 'laboratory' | 'radiology' | 'room' | 'pharmacy' | 'package' | 'other';
  unit_price: string;
  tax_rate: string;
  currency: string;
  is_taxable: boolean;
  is_active: boolean;
}

export interface HospitalPolicy {
  id: UUID;
  tenant_id: UUID;
  code: string;
  title: string;
  category: string;
  version: number;
  content: string;
  status: 'draft' | 'active' | 'superseded' | 'archived';
  effective_from: string | null;
  approved_by: UUID | null;
  approved_at: string | null;
  updated_at: string;
}

export interface NumberingSequence {
  id: UUID;
  tenant_id: UUID;
  branch_id: UUID | null;
  entity_type: string;
  prefix: string;
  suffix: string | null;
  current_value: number;
  padding_length: number;
  reset_policy: 'never' | 'yearly' | 'monthly';
  preview: string;
}

export interface StaffUser {
  id: UUID;
  tenant_id: UUID;
  email: string;
  name: string;
  user_type: UserType;
  status: UserStatus;
  mfa_enabled: boolean;
  roles: RoleSummary[];
  created_at?: string;
}

export interface RoleDetail {
  id: UUID;
  tenant_id: UUID | null;
  code: string;
  name: string;
  scope: 'platform' | 'hospital' | 'branch' | 'department' | 'patient';
  is_system: boolean;
  permissions: PermissionItem[];
}

export interface AuditLogEntry {
  seq: number;
  id: UUID;
  tenant_id?: UUID | null;
  actor_id: UUID | null;
  action: string;
  entity_type: string | null;
  entity_id: string | null;
  metadata: Record<string, unknown> | null;
  occurred_at: string;
  entry_hash: string;
}

export interface AuditVerifyResult {
  intact: boolean;
  first_broken_seq: number | null;
}

export interface HospitalDashboardMetrics {
  metrics: {
    active_branches: number;
    total_branches: number;
    active_departments: number;
    active_staff: number;
    active_services: number;
    enabled_modules_count: number;
  };
  branch_breakdown: Array<{
    id: UUID;
    code: string;
    name: string;
    branch_type: string;
    departments_count: number;
    is_active: boolean;
  }>;
  announcements: SystemAnnouncement[];
  recent_audit_logs: AuditLogEntry[];
}

export interface PlatformDashboardMetrics {
  metrics: {
    total_tenants: number;
    active_tenants: number;
    pending_tenants: number;
    trial_tenants: number;
    suspended_tenants: number;
    open_support_tickets: number;
    active_plans: number;
  };
  health: {
    database: 'healthy' | 'degraded';
    redis: 'healthy' | 'degraded';
    maintenance_mode: boolean;
  };
  recent_tenants: TenantSummary[];
  recent_audit_logs: AuditLogEntry[];
}

// ============================================================================
// Phase 2 — Patient Services (Modules 02, 03, 04, 05, 06, 11)
// ============================================================================

export interface PatientEmergencyContact {
  id: UUID;
  patient_id: UUID;
  name: string;
  relationship: string;
  phone: string;
  email: string | null;
  is_guardian: boolean;
  is_primary: boolean;
}

export interface PatientInsurance {
  id: UUID;
  patient_id: UUID;
  payer_name: string;
  plan_name: string | null;
  policy_number: string;
  group_number: string | null;
  member_id: string | null;
  valid_from: string | null;
  valid_until: string | null;
  is_primary: boolean;
  is_active: boolean;
}

export interface PatientConsent {
  id: UUID;
  patient_id: UUID;
  consent_type: 'treatment' | 'data_sharing' | 'telemedicine' | 'research' | 'portal_access';
  status: 'granted' | 'revoked' | 'expired';
  granted_at: string;
  revoked_at: string | null;
  notes: string | null;
}

export interface PatientAccessLog {
  id: UUID;
  patient_id: UUID;
  actor_id: UUID | null;
  actor_name: string;
  action: string;
  context: string | null;
  ip_address: string | null;
  accessed_at: string;
}

export interface PatientSummary {
  id: UUID;
  tenant_id: UUID;
  home_branch_id: UUID | null;
  home_branch_name?: string | null;
  patient_code: string;
  mrn: string;
  first_name: string;
  middle_name?: string | null;
  last_name: string;
  full_name: string;
  date_of_birth: string;
  age_years: number | null;
  sex: 'male' | 'female' | 'intersex' | 'unknown';
  blood_group: string | null;
  phone: string;
  secondary_phone?: string | null;
  email: string | null;
  national_id_type?: string | null;
  national_id_number?: string | null;
  address?: Record<string, string> | null;
  preferred_language: string;
  status: 'active' | 'inactive' | 'deceased' | 'merged';
  is_temporary: boolean;
  merged_into_patient_id?: UUID | null;
  created_at?: string;
}

export interface PatientAllergy {
  id: UUID;
  patient_id: UUID;
  allergen: string;
  category: 'medication' | 'food' | 'environmental' | 'other';
  reaction: string | null;
  severity: 'mild' | 'moderate' | 'severe' | 'life_threatening';
  status: 'active' | 'inactive' | 'resolved';
  recorded_at: string;
}

export interface PatientDetail extends PatientSummary {
  contacts: PatientEmergencyContact[];
  insurances: PatientInsurance[];
  consents: PatientConsent[];
  active_allergies: PatientAllergy[];
}

export interface DuplicateMatch {
  score: number;
  reasons: string[];
  patient: PatientSummary;
}

export interface TimelineItem {
  id: string;
  category: 'appointment' | 'encounter' | 'vitals' | 'diagnosis';
  title: string;
  summary: string;
  occurred_at: string;
}

export interface DoctorProfile {
  id: UUID;
  doctor_code: string;
  title: string;
  full_name: string;
  primary_branch_id: UUID;
  branch_name?: string | null;
  department_id: UUID | null;
  department_name?: string | null;
  specialty_id: UUID | null;
  specialty_name?: string | null;
  license_number: string;
  license_authority: string | null;
  credential_status: 'pending' | 'verified' | 'expired' | 'suspended';
  qualifications: string[];
  consultation_fee: string;
  follow_up_fee: string;
  currency: string;
  default_slot_minutes: number;
  is_active: boolean;
}

export interface DoctorSchedule {
  id?: UUID;
  doctor_id?: UUID;
  branch_id: UUID;
  day_of_week: number;
  start_time: string;
  end_time: string;
  slot_duration_minutes: number;
  is_active: boolean;
}

export interface DoctorLeave {
  id: UUID;
  doctor_id: UUID;
  starts_at: string;
  ends_at: string;
  reason: string | null;
  status: 'approved' | 'cancelled';
}

export interface AvailabilitySlot {
  start: string;
  end: string;
  available: boolean;
  reason?: 'booked' | 'on_leave';
}

export interface Appointment {
  id: UUID;
  appointment_number: string;
  branch_id: UUID;
  branch_name?: string | null;
  department_id: UUID | null;
  department_name?: string | null;
  patient_id: UUID;
  patient_code?: string | null;
  patient_name?: string | null;
  patient_phone?: string | null;
  doctor_id: UUID;
  doctor_name?: string | null;
  appointment_type: 'consultation' | 'follow_up' | 'procedure' | 'walk_in' | 'telemedicine';
  status: 'scheduled' | 'confirmed' | 'checked_in' | 'in_progress' | 'completed' | 'cancelled' | 'no_show' | 'rescheduled';
  scheduled_start: string;
  scheduled_end: string;
  duration_minutes: number;
  reason: string | null;
  booking_source: string;
  is_walk_in: boolean;
}

export interface AppointmentWaitlist {
  id: UUID;
  branch_id: UUID;
  patient_id: UUID;
  doctor_id: UUID | null;
  preferred_date: string;
  priority: 'normal' | 'priority' | 'urgent';
  status: 'waiting' | 'booked' | 'cancelled';
  notes: string | null;
  patient?: { id: UUID; patient_code: string; first_name: string; last_name: string; phone: string };
  doctor?: { id: UUID; full_name: string } | null;
}

export interface QueueEntry {
  id: UUID;
  token_number: string;
  queue_date: string;
  branch_id: UUID;
  branch_name?: string | null;
  department_id: UUID | null;
  department_name?: string | null;
  doctor_id: UUID | null;
  doctor_name?: string | null;
  patient_id: UUID;
  patient_code?: string | null;
  patient_name?: string | null;
  appointment_id: UUID | null;
  priority: 'normal' | 'priority' | 'urgent';
  status: 'waiting' | 'called' | 'in_consultation' | 'completed' | 'transferred' | 'no_show' | 'cancelled';
  counter_or_room: string | null;
  wait_minutes: number;
  checked_in_at: string;
  called_at: string | null;
}

export interface QueueDisplayItem {
  id: UUID;
  token_number: string;
  priority: 'normal' | 'priority' | 'urgent';
  status: string;
  counter_or_room: string | null;
  department_name: string | null;
  doctor_name: string | null;
}

export interface ClinicalNote {
  id: UUID;
  patient_id: UUID;
  encounter_id: UUID;
  parent_note_id: UUID | null;
  note_type: 'soap' | 'progress' | 'referral' | 'procedure' | 'amendment';
  version: number;
  subjective: string | null;
  objective: string | null;
  assessment: string | null;
  plan: string | null;
  amendment_reason: string | null;
  status: 'draft' | 'signed';
  author_id: UUID;
  author_name: string;
  signed_at: string | null;
}

export interface VitalSign {
  id: UUID;
  patient_id: UUID;
  encounter_id: UUID | null;
  recorded_by_name: string;
  recorded_at: string;
  temperature_c: string | null;
  systolic_bp: number | null;
  diastolic_bp: number | null;
  heart_rate_bpm: number | null;
  respiratory_rate: number | null;
  spo2_percent: string | null;
  weight_kg: string | null;
  height_cm: string | null;
  pain_score: number | null;
  source: 'manual' | 'device';
  notes: string | null;
}

export interface PatientProblem {
  id: UUID;
  patient_id: UUID;
  encounter_id: UUID | null;
  coding_system: string | null;
  code: string | null;
  description: string;
  diagnosis_type: 'primary' | 'secondary' | 'chronic' | 'working';
  clinical_status: 'active' | 'resolved' | 'ruled_out';
  onset_date: string | null;
}

export interface PatientMedicalHistory {
  id: UUID;
  patient_id: UUID;
  history_type: 'medication' | 'immunization' | 'surgical' | 'family' | 'social';
  title: string;
  details: string | null;
  event_date: string | null;
  status: 'active' | 'completed' | 'historical';
}

export interface EncounterOrder {
  id: UUID;
  patient_id: UUID;
  encounter_id: UUID;
  order_type: 'prescription' | 'laboratory' | 'radiology' | 'referral' | 'procedure';
  summary: string;
  instructions: string | null;
  priority: 'routine' | 'urgent' | 'stat';
  status: 'ordered' | 'completed' | 'cancelled';
  ordered_by_name: string;
  created_at: string;
}

export interface EncounterSummary {
  id: UUID;
  encounter_number: string;
  encounter_type: 'opd' | 'follow_up' | 'emergency' | 'telemedicine';
  status: 'in_progress' | 'completed' | 'signed' | 'cancelled';
  branch_id: UUID;
  branch_name?: string | null;
  patient_id: UUID;
  patient_code?: string | null;
  patient_name?: string | null;
  doctor_id: UUID;
  doctor_name?: string | null;
  chief_complaint: string | null;
  started_at: string;
  signed_at: string | null;
}

export interface EncounterDetail extends EncounterSummary {
  history_of_present_illness: string | null;
  physical_exam: string | null;
  treatment_plan: string | null;
  follow_up_date: string | null;
  notes: ClinicalNote[];
  vitals: VitalSign[];
  orders: EncounterOrder[];
  allergies: PatientAllergy[];
  problems: PatientProblem[];
}

export interface EmrSummary {
  allergies: PatientAllergy[];
  problems: PatientProblem[];
  histories: PatientMedicalHistory[];
  vitals: VitalSign[];
  notes: ClinicalNote[];
  encounters: Array<EncounterSummary & { doctor?: { id: UUID; full_name: string } | null }>;
  orders: EncounterOrder[];
}

export interface OpdDashboard {
  metrics: {
    waiting_patients: number;
    in_progress_encounters: number;
    unsigned_notes: number;
    completed_today: number;
  };
  waiting_queue: Array<{
    id: UUID;
    token_number: string;
    priority: 'normal' | 'priority' | 'urgent';
    status: string;
    patient_id: UUID;
    patient_code: string | null;
    patient_name: string | null;
    doctor_id: UUID | null;
    doctor_name: string | null;
    branch_id: UUID;
  }>;
  active_encounters: EncounterSummary[];
}

export type BedStatus = 'available' | 'reserved' | 'occupied' | 'cleaning' | 'maintenance' | 'out_of_service';

export interface WardBoardBed {
  id: UUID;
  ward_id: UUID;
  room_id: UUID;
  bed_number: string;
  bed_type: 'standard' | 'electric' | 'icu_ventilator' | 'pediatric' | 'bariatric' | 'bassinet';
  status: BedStatus;
  has_oxygen: boolean;
  has_monitor: boolean;
  current_admission_id: UUID | null;
  current_admission: {
    id: UUID;
    admission_number: string;
    status: string;
    patient_id: UUID;
    patient_code: string | null;
    patient_name: string;
    attending_doctor_name: string | null;
  } | null;
}

export interface WardBoardRoom {
  id: UUID;
  ward_id: UUID;
  room_number: string;
  room_type: string;
  daily_rate: string;
  currency: string;
  gender_restriction: string;
  is_active: boolean;
  beds: WardBoardBed[];
}

export interface WardBoardWard {
  id: UUID;
  tenant_id: UUID;
  branch_id: UUID;
  branch_name: string | null;
  department_id: UUID | null;
  department_name: string | null;
  code: string;
  name: string;
  ward_type: string;
  floor: string | null;
  nursing_station_phone: string | null;
  is_active: boolean;
  rooms: WardBoardRoom[];
}

export interface WardBoardResponse {
  metrics: {
    total_wards: number;
    total_beds: number;
    occupied_beds: number;
    available_beds: number;
    cleaning_beds: number;
    occupancy_rate: number;
  };
  wards: WardBoardWard[];
}

export interface AdmissionSummary {
  id: UUID;
  admission_number: string;
  admission_type: string;
  status: string;
  branch_id: UUID;
  branch_name?: string | null;
  patient_id: UUID;
  patient_code?: string | null;
  patient_name: string;
  attending_doctor_id: UUID;
  attending_doctor_name?: string | null;
  current_ward_id: UUID | null;
  current_ward_name?: string | null;
  current_bed_id: UUID | null;
  current_bed_number?: string | null;
  admission_reason: string;
  provisional_diagnosis?: string | null;
  requested_at: string;
  admitted_at?: string | null;
  discharged_at?: string | null;
}

export interface BedTransferEntry {
  id: UUID;
  movement_type: 'admit' | 'transfer' | 'discharge';
  from_bed_number: string | null;
  to_bed_number: string | null;
  reason: string | null;
  transferred_by_name: string;
  transferred_at: string;
}

export interface IpdProgressNote {
  id: UUID;
  admission_id: UUID;
  parent_note_id: UUID | null;
  note_type: string;
  version: number;
  clinical_findings: string | null;
  care_plan: string | null;
  amendment_reason: string | null;
  status: 'draft' | 'signed';
  author_name: string;
  signed_at: string | null;
}

export interface MedicationAdministrationItem {
  id: UUID;
  admission_id: UUID;
  medication_name: string;
  dose: string;
  route: string;
  frequency: string;
  scheduled_for: string;
  status: 'scheduled' | 'administered' | 'held' | 'refused' | 'omitted';
  administered_at: string | null;
  administered_by_name: string | null;
  hold_or_refusal_reason: string | null;
  notes: string | null;
  ordered_by_name: string;
}

export interface NursingCareItem {
  id: UUID;
  admission_id: UUID;
  entry_type: 'care_plan' | 'shift_handover' | 'intake_output' | 'nursing_assessment';
  shift: string | null;
  intake_ml: number | null;
  output_ml: number | null;
  fluid_type: string | null;
  summary: string;
  details: string | null;
  outgoing_nurse_name: string | null;
  incoming_nurse_name: string | null;
  acknowledged_at: string | null;
  acknowledged_by_name: string | null;
  recorded_by_name: string;
  recorded_at: string;
}

export interface AdmissionDetail extends AdmissionSummary {
  discharge_type?: string | null;
  discharge_summary?: string | null;
  discharge_instructions?: string | null;
  allergies: PatientAllergy[];
  transfers: BedTransferEntry[];
  notes: IpdProgressNote[];
  medication_administrations: MedicationAdministrationItem[];
  nursing_care_entries: NursingCareItem[];
}

export interface EmergencyVisit {
  id: UUID;
  ed_number: string;
  branch_id: UUID;
  branch_name: string | null;
  patient_id: UUID;
  patient_code: string | null;
  patient_name: string;
  attending_doctor_id: UUID | null;
  attending_doctor_name: string | null;
  linked_admission_id: UUID | null;
  arrival_mode: string;
  acuity_level: number;
  chief_complaint: string;
  triage_notes: string | null;
  bay_label: string | null;
  status: string;
  triaged_by_name: string;
  arrived_at: string;
  triaged_at: string;
}

export interface OperationTheatreItem {
  id: UUID;
  branch_id: UUID;
  code: string;
  name: string;
  theatre_type: string;
  status: 'available' | 'in_surgery' | 'cleaning' | 'maintenance';
  is_active: boolean;
}

export interface SurgeryItem {
  id: UUID;
  surgery_number: string;
  branch_id: UUID;
  operation_theatre_id: UUID;
  theatre_code: string | null;
  theatre_name: string | null;
  patient_id: UUID;
  patient_code: string | null;
  patient_name: string;
  admission_id: UUID | null;
  lead_surgeon_id: UUID;
  lead_surgeon_name: string | null;
  anesthetist_name: string | null;
  procedure_name: string;
  pre_op_diagnosis: string;
  post_op_diagnosis: string | null;
  anesthesia_type: string | null;
  priority: 'elective' | 'urgent' | 'emergency';
  status: 'scheduled' | 'pre_op_ready' | 'in_progress' | 'recovery' | 'completed' | 'cancelled';
  scheduled_start: string;
  scheduled_end: string;
  actual_start: string | null;
  actual_end: string | null;
  who_checklist: Record<string, boolean>;
  operative_notes: string | null;
}

export interface IcuOverview {
  metrics: {
    active_icu_patients: number;
    bound_devices: number;
    unacknowledged_critical_alerts: number;
  };
  admissions: Array<{
    id: UUID;
    admission_number: string;
    patient_id: UUID;
    patient_code: string | null;
    patient_name: string;
    attending_doctor_name: string | null;
    ward_name: string | null;
    bed_id: UUID | null;
    bed_number: string | null;
    provisional_diagnosis: string | null;
    admitted_at: string | null;
    devices: Array<{
      id: UUID;
      device_code: string;
      device_type: string;
      connectivity_status: 'online' | 'stale' | 'offline';
      last_heartbeat_at: string | null;
      bound_at: string | null;
    }>;
  }>;
  observations: Array<{
    id: UUID;
    admission_id: UUID;
    patient_id: UUID;
    patient_name: string;
    device_code: string | null;
    parameter_name: string;
    parameter_value: string;
    unit: string;
    is_critical: boolean;
    measured_at: string;
    ingested_at: string;
    recorded_by_name: string;
    acknowledged_at: string | null;
    acknowledged_by_name: string | null;
    acknowledgment_note: string | null;
  }>;
}

export interface MaternityCase {
  id: UUID;
  maternity_number: string;
  branch_id: UUID;
  branch_name: string | null;
  mother_patient_id: UUID;
  mother_patient_code: string | null;
  mother_name: string;
  obstetrician_id: UUID;
  obstetrician_name: string | null;
  gravida: number;
  para: number;
  lmp_date: string | null;
  edd_date: string | null;
  gestational_weeks: number | null;
  risk_level: 'low' | 'moderate' | 'high';
  status: string;
  delivery_mode: string;
  delivery_at: string | null;
  newborns: Array<{
    id: UUID;
    birth_order: number;
    sex: string;
    delivered_at: string;
    birth_weight_grams: number;
    apgar_1min: number | null;
    apgar_5min: number | null;
    nicu_admission_required: boolean;
    baby_patient_id: UUID | null;
    baby_patient_code: string | null;
    baby_mrn: string | null;
  }>;
}

export interface MedicationBatchItem {
  id: UUID;
  branch_id: UUID;
  batch_number: string;
  expiry_date: string;
  quantity_received: number;
  quantity_available: number;
  unit_cost: string;
  is_expired: boolean;
}

export interface MedicationItem {
  id: UUID;
  code: string;
  generic_name: string;
  brand_name: string | null;
  dosage_form: 'tablet' | 'capsule' | 'syrup' | 'injection' | 'inhaler' | 'ointment' | 'drops' | 'iv_fluid';
  strength: string;
  unit_price: string;
  currency: string;
  requires_prescription: boolean;
  is_controlled_substance: boolean;
  reorder_level: number;
  available_stock: number;
  low_stock: boolean;
  batches: MedicationBatchItem[];
}

export interface PrescriptionItemDetail {
  id: UUID;
  prescription_id: UUID;
  medication_id: UUID;
  medication_name: string;
  dose: string;
  route: string;
  frequency: string;
  duration_days: number;
  quantity_prescribed: number;
  quantity_dispensed: number;
  instructions: string | null;
}

export interface PharmacyDispenseItem {
  id: UUID;
  dispense_number: string;
  prescription_id: UUID;
  prescription_item_id: UUID;
  medication_batch_id: UUID;
  quantity_dispensed: number;
  unit_price: string;
  total_price: string;
  currency: string;
  dispensed_by_name: string;
  dispensed_at: string;
  notes: string | null;
}

export interface PrescriptionSummary {
  id: UUID;
  prescription_number: string;
  branch_id: UUID;
  branch_name: string | null;
  patient_id: UUID;
  patient_code: string | null;
  patient_name: string;
  prescriber_id: UUID;
  prescriber_name: string | null;
  status: 'draft' | 'signed' | 'partially_dispensed' | 'dispensed' | 'cancelled';
  allergy_acknowledged: boolean;
  clinical_notes: string | null;
  signed_at: string | null;
  items: PrescriptionItemDetail[];
  dispenses: PharmacyDispenseItem[];
  created_at: string | null;
}

export interface LabTestItem {
  id: UUID;
  code: string;
  name: string;
  category: 'hematology' | 'biochemistry' | 'microbiology' | 'immunology' | 'pathology' | 'urinalysis';
  specimen_type: 'blood' | 'serum' | 'urine' | 'swab' | 'tissue' | 'csf';
  unit: string | null;
  reference_range: string | null;
  price: string;
  currency: string;
  turnaround_hours: number;
  is_active: boolean;
}

export interface LabOrderItem {
  id: UUID;
  order_number: string;
  branch_id: UUID;
  branch_name: string | null;
  patient_id: UUID;
  patient_code: string | null;
  patient_name: string;
  doctor_name: string | null;
  lab_test_id: UUID;
  test_code: string | null;
  test_name: string | null;
  specimen_type: string | null;
  priority: 'routine' | 'urgent' | 'stat';
  status: 'ordered' | 'sample_collected' | 'result_entered' | 'verified' | 'cancelled';
  specimen_barcode: string | null;
  collected_at: string | null;
  result_value: string | null;
  result_unit: string | null;
  reference_range: string | null;
  abnormal_flag: 'normal' | 'low' | 'high' | 'critical' | null;
  result_notes: string | null;
  entered_by_name: string | null;
  verified_by_name: string | null;
  verified_at: string | null;
  critical_acknowledged_at: string | null;
  critical_acknowledged_by_name: string | null;
  created_at: string | null;
}

export interface RadiologyOrderItem {
  id: UUID;
  order_number: string;
  branch_id: UUID;
  branch_name: string | null;
  patient_id: UUID;
  patient_code: string | null;
  patient_name: string;
  doctor_name: string | null;
  modality: 'xray' | 'ct' | 'mri' | 'ultrasound' | 'mammography' | 'fluoroscopy';
  study_name: string;
  clinical_indication: string;
  priority: 'routine' | 'urgent' | 'stat';
  status: 'ordered' | 'scheduled' | 'in_progress' | 'reported' | 'verified' | 'cancelled';
  study_instance_uid: string | null;
  findings: string | null;
  impression: string | null;
  reported_by_name: string | null;
  verified_by_name: string | null;
  verified_at: string | null;
  created_at: string | null;
}

export interface BloodUnitItem {
  id: UUID;
  branch_id: UUID;
  branch?: { id: UUID; code: string; name: string } | null;
  unit_number: string;
  blood_group: 'A+' | 'A-' | 'B+' | 'B-' | 'AB+' | 'AB-' | 'O+' | 'O-';
  component_type: 'whole_blood' | 'prbc' | 'ffp' | 'platelets' | 'cryoprecipitate';
  volume_ml: number;
  collected_at: string;
  expires_at: string;
  status: 'available' | 'reserved' | 'cross_matched' | 'transfused' | 'quarantined' | 'discarded';
  screening_passed: boolean;
}

export interface BloodTransfusionItem {
  id: UUID;
  request_number: string;
  blood_unit_id: UUID;
  unit_number: string | null;
  blood_group: string | null;
  component_type: string | null;
  patient_id: UUID;
  patient_code: string | null;
  patient_name: string;
  doctor_name: string | null;
  cross_match_status: 'pending' | 'compatible' | 'incompatible';
  status: 'requested' | 'cross_matched' | 'transfusing' | 'completed' | 'reaction_reported' | 'cancelled';
  reaction_notes: string | null;
  performed_by_name: string | null;
  created_at: string | null;
}

export interface BloodBankInventoryResponse {
  metrics: {
    available_units: number;
    cross_matched_units: number;
    active_transfusions: number;
  };
  units: BloodUnitItem[];
  transfusions: BloodTransfusionItem[];
}

export interface MedicalDeviceItem {
  id: UUID;
  branch_id: UUID;
  branch?: { id: UUID; code: string; name: string } | null;
  device_code: string;
  name: string;
  category: 'patient_monitor' | 'lab_analyzer' | 'ventilator' | 'imaging_modality' | 'infusion_pump';
  protocol: 'hl7_mllp' | 'fhir_r4' | 'astm' | 'dicom' | 'serial_bridge';
  manufacturer: string | null;
  model: string | null;
  endpoint_host: string | null;
  connectivity_status: 'online' | 'stale' | 'offline';
  last_heartbeat_at: string | null;
  is_active: boolean;
}

export interface DeviceIngestionItem {
  id: UUID;
  medical_device_id: UUID;
  device?: { id: UUID; device_code: string; name: string } | null;
  patient_id: UUID | null;
  patient?: { id: UUID; patient_code: string; first_name: string; last_name: string } | null;
  protocol: string;
  message_type: string;
  payload_summary: Record<string, unknown> | null;
  validation_status: 'accepted' | 'rejected';
  error_detail: string | null;
  received_at: string;
}

export interface DevicesOverviewResponse {
  devices: MedicalDeviceItem[];
  ingestions: DeviceIngestionItem[];
}
