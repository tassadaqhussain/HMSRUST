import type {
  AdmissionDetail,
  AdmissionSummary,
  ApiEnvelope,
  ApiErrorPayload,
  Appointment,
  AppointmentWaitlist,
  AuditLogEntry,
  AuditVerifyResult,
  AuthUser,
  AvailabilitySlot,
  BedStatus,
  BloodBankInventoryResponse,
  BloodTransfusionItem,
  BloodUnitItem,
  Branch,
  ClinicalNote,
  Department,
  DeviceIngestionItem,
  DevicesOverviewResponse,
  DoctorLeave,
  DoctorProfile,
  DoctorSchedule,
  DuplicateMatch,
  EmergencyVisit,
  EmrSummary,
  EncounterDetail,
  EncounterOrder,
  EncounterSummary,
  FeatureFlag,
  Holiday,
  HospitalDashboardMetrics,
  HospitalPolicy,
  IcuOverview,
  IpdProgressNote,
  LabOrderItem,
  LabTestItem,
  LoginResponse,
  MaternityCase,
  MedicalDeviceItem,
  MedicationAdministrationItem,
  MedicationBatchItem,
  MedicationItem,
  MfaEnrollment,
  NumberingSequence,
  NursingCareItem,
  OpdDashboard,
  OperatingHour,
  OperationTheatreItem,
  PaginatedResponse,
  PatientAccessLog,
  PatientAllergy,
  PatientConsent,
  PatientDetail,
  PatientEmergencyContact,
  PatientInsurance,
  PatientMedicalHistory,
  PatientProblem,
  PatientSummary,
  PermissionItem,
  PharmacyDispenseItem,
  PlatformDashboardMetrics,
  PrescriptionSummary,
  ProviderConfig,
  QueueDisplayItem,
  QueueEntry,
  RadiologyOrderItem,
  RoleDetail,
  ServiceCatalogItem,
  Specialty,
  StaffUser,
  SubscriptionPlan,
  SupportTicket,
  SurgeryItem,
  SystemAnnouncement,
  TenantModuleLicense,
  TenantSummary,
  TimelineItem,
  UserSession,
  VitalSign,
  WardBoardResponse,
} from '@hms/shared-types';

export class ApiClientError extends Error {
  public readonly status: number;
  public readonly code: string;
  public readonly details?: Record<string, string[]>;

  constructor(status: number, payload?: ApiErrorPayload, fallbackMessage?: string) {
    const firstValidationErr = payload?.errors ? Object.values(payload.errors)[0]?.[0] : undefined;
    const msg = payload?.error?.message || firstValidationErr || payload?.message || fallbackMessage || `Request failed (${status})`;
    super(msg);
    this.name = 'ApiClientError';
    this.status = status;
    this.code = payload?.error?.code || 'HTTP_ERROR';
    this.details = payload?.errors || payload?.error?.details;
  }
}

export interface ApiClientConfig {
  baseUrl: string;
  getToken: () => string | null;
  getBranchId?: () => string | null;
  onUnauthorized?: () => void;
}

export interface ListQuery {
  page?: number;
  per_page?: number;
  search?: string;
  sort?: string;
  dir?: 'asc' | 'desc';
  [key: string]: string | number | boolean | undefined | null;
}

function buildQuery(params?: ListQuery): string {
  if (!params) return '';
  const search = new URLSearchParams();
  Object.entries(params).forEach(([key, val]) => {
    if (val !== undefined && val !== null && val !== '') {
      search.set(key, String(val));
    }
  });
  const qs = search.toString();
  return qs ? `?${qs}` : '';
}

function makeCorrelationId(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return `cid-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

export class HmsApiClient {
  private readonly config: ApiClientConfig;

  constructor(config: ApiClientConfig) {
    this.config = config;
  }

  public async request<T>(
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    path: string,
    body?: unknown,
    options?: { idempotencyKey?: string }
  ): Promise<T> {
    const headers: Record<string, string> = {
      Accept: 'application/json',
      'X-Correlation-ID': makeCorrelationId(),
    };

    const token = this.config.getToken();
    if (token) {
      headers.Authorization = `Bearer ${token}`;
    }

    const branchId = this.config.getBranchId?.();
    if (branchId) {
      headers['X-Branch-Id'] = branchId;
    }

    if (options?.idempotencyKey) {
      headers['Idempotency-Key'] = options.idempotencyKey;
    }

    if (body !== undefined) {
      headers['Content-Type'] = 'application/json';
    }

    const response = await fetch(`${this.config.baseUrl}${path}`, {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });

    if (response.status === 401 && this.config.onUnauthorized && path !== '/auth/login') {
      this.config.onUnauthorized();
    }

    const text = await response.text();
    const json = text ? JSON.parse(text) : null;

    if (!response.ok) {
      throw new ApiClientError(response.status, json as ApiErrorPayload | undefined, response.statusText);
    }

    return json as T;
  }

  public readonly auth = {
    login: (payload: { tenant_code?: string | null; email: string; password: string; otp?: string; device_name?: string }) =>
      this.request<ApiEnvelope<LoginResponse>>('POST', '/auth/login', payload),
    logout: () => this.request<null>('POST', '/auth/logout'),
    me: () => this.request<ApiEnvelope<AuthUser>>('GET', '/auth/me'),
    forgotPassword: (payload: { tenant_code?: string | null; email: string }) =>
      this.request<ApiEnvelope<{ message: string; dev_reset_token?: string }>>('POST', '/auth/password/forgot', payload),
    resetPassword: (payload: { tenant_code?: string | null; email: string; token: string; password: string; password_confirmation: string }) =>
      this.request<ApiEnvelope<{ reset: boolean }>>('POST', '/auth/password/reset', payload),
    sessions: () => this.request<ApiEnvelope<UserSession[]>>('GET', '/auth/sessions'),
    revokeSession: (id: string) =>
      this.request<ApiEnvelope<{ revoked: boolean }>>('DELETE', `/auth/sessions/${id}`),
    setupMfa: () => this.request<ApiEnvelope<MfaEnrollment>>('POST', '/auth/mfa/setup'),
    confirmMfa: (payload: { code: string }) =>
      this.request<ApiEnvelope<{ mfa_enabled: boolean; recovery_codes: string[] }>>('POST', '/auth/mfa/confirm', payload),
    disableMfa: (payload: { password: string }) =>
      this.request<ApiEnvelope<{ mfa_enabled: boolean }>>('POST', '/auth/mfa/disable', payload),
  };

  public readonly platform = {
    dashboard: () => this.request<ApiEnvelope<PlatformDashboardMetrics>>('GET', '/platform/dashboard'),
    tenants: (query?: ListQuery) =>
      this.request<PaginatedResponse<TenantSummary>>('GET', `/platform/tenants${buildQuery(query)}`),
    getTenant: (id: string) =>
      this.request<ApiEnvelope<TenantSummary & { module_licenses: TenantModuleLicense[] }>>('GET', `/platform/tenants/${id}`),
    createTenant: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<TenantSummary>>('POST', '/platform/tenants', payload),
    approveTenant: (id: string, payload?: { status?: 'active' | 'trial'; trial_days?: number }) =>
      this.request<ApiEnvelope<TenantSummary>>('POST', `/platform/tenants/${id}/approve`, payload ?? {}),
    suspendTenant: (id: string, payload: { reason: string }) =>
      this.request<ApiEnvelope<TenantSummary>>('POST', `/platform/tenants/${id}/suspend`, payload),
    reactivateTenant: (id: string) =>
      this.request<ApiEnvelope<TenantSummary>>('POST', `/platform/tenants/${id}/reactivate`),
    updateTenantModules: (id: string, modules: Array<{ module_code: string; is_enabled: boolean }>) =>
      this.request<ApiEnvelope<TenantModuleLicense[]>>('PUT', `/platform/tenants/${id}/modules`, { modules }),
    plans: () => this.request<ApiEnvelope<SubscriptionPlan[]>>('GET', '/platform/plans'),
    createPlan: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<SubscriptionPlan>>('POST', '/platform/plans', payload),
    updatePlan: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<SubscriptionPlan>>('PATCH', `/platform/plans/${id}`, payload),
    featureFlags: () => this.request<ApiEnvelope<FeatureFlag[]>>('GET', '/platform/feature-flags'),
    updateFeatureFlag: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<FeatureFlag>>('PATCH', `/platform/feature-flags/${id}`, payload),
    announcements: (query?: ListQuery) =>
      this.request<PaginatedResponse<SystemAnnouncement>>('GET', `/platform/announcements${buildQuery(query)}`),
    createAnnouncement: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<SystemAnnouncement>>('POST', '/platform/announcements', payload),
    deleteAnnouncement: (id: string) =>
      this.request<ApiEnvelope<{ deleted: boolean }>>('DELETE', `/platform/announcements/${id}`),
    supportTickets: (query?: ListQuery) =>
      this.request<PaginatedResponse<SupportTicket>>('GET', `/platform/support-tickets${buildQuery(query)}`),
    updateSupportTicket: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<SupportTicket>>('PATCH', `/platform/support-tickets/${id}`, payload),
    addTicketComment: (id: string, payload: { body: string; is_internal?: boolean }) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('POST', `/platform/support-tickets/${id}/comments`, payload),
    providers: () => this.request<ApiEnvelope<ProviderConfig[]>>('GET', '/platform/providers'),
    createProvider: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<ProviderConfig>>('POST', '/platform/providers', payload),
    deleteProvider: (id: string) =>
      this.request<ApiEnvelope<{ deleted: boolean }>>('DELETE', `/platform/providers/${id}`),
    getMaintenance: () =>
      this.request<ApiEnvelope<{ enabled: boolean; message: string }>>('GET', '/platform/settings/maintenance'),
    setMaintenance: (payload: { enabled: boolean; message?: string }) =>
      this.request<ApiEnvelope<{ enabled: boolean; message: string }>>('PATCH', '/platform/settings/maintenance', payload),
    auditLogs: (query?: ListQuery) =>
      this.request<PaginatedResponse<AuditLogEntry>>('GET', `/platform/audit-logs${buildQuery(query)}`),
    verifyAuditChain: () =>
      this.request<ApiEnvelope<AuditVerifyResult>>('GET', '/platform/audit-logs/verify'),
  };

  public readonly hospitalAdmin = {
    dashboard: () => this.request<ApiEnvelope<HospitalDashboardMetrics>>('GET', '/hospital/dashboard'),
    getProfile: () => this.request<ApiEnvelope<TenantSummary>>('GET', '/hospital/profile'),
    updateProfile: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<TenantSummary>>('PATCH', '/hospital/profile', payload),
    branches: (query?: ListQuery) =>
      this.request<PaginatedResponse<Branch>>('GET', `/branches${buildQuery(query)}`),
    createBranch: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Branch>>('POST', '/branches', payload),
    updateBranch: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Branch>>('PATCH', `/branches/${id}`, payload),
    deactivateBranch: (id: string) =>
      this.request<ApiEnvelope<Branch>>('DELETE', `/branches/${id}`),
    departments: (query?: ListQuery) =>
      this.request<PaginatedResponse<Department>>('GET', `/departments${buildQuery(query)}`),
    createDepartment: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Department>>('POST', '/departments', payload),
    updateDepartment: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Department>>('PATCH', `/departments/${id}`, payload),
    specialties: (query?: ListQuery) =>
      this.request<PaginatedResponse<Specialty>>('GET', `/specialties${buildQuery(query)}`),
    createSpecialty: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Specialty>>('POST', '/specialties', payload),
    operatingHours: (branchId: string) =>
      this.request<ApiEnvelope<OperatingHour[]>>('GET', `/operating-hours?branch_id=${encodeURIComponent(branchId)}`),
    saveOperatingHours: (payload: { branch_id: string; hours: OperatingHour[] }) =>
      this.request<ApiEnvelope<OperatingHour[]>>('PUT', '/operating-hours', payload),
    holidays: (query?: ListQuery) =>
      this.request<PaginatedResponse<Holiday>>('GET', `/holidays${buildQuery(query)}`),
    createHoliday: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Holiday>>('POST', '/holidays', payload),
    deleteHoliday: (id: string) =>
      this.request<ApiEnvelope<{ deleted: boolean }>>('DELETE', `/holidays/${id}`),
    serviceCatalog: (query?: ListQuery) =>
      this.request<PaginatedResponse<ServiceCatalogItem>>('GET', `/service-catalog${buildQuery(query)}`),
    createServiceItem: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<ServiceCatalogItem>>('POST', '/service-catalog', payload),
    updateServiceItem: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<ServiceCatalogItem>>('PATCH', `/service-catalog/${id}`, payload),
    policies: (query?: ListQuery) =>
      this.request<PaginatedResponse<HospitalPolicy>>('GET', `/policies${buildQuery(query)}`),
    createPolicy: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<HospitalPolicy>>('POST', '/policies', payload),
    approvePolicy: (id: string) =>
      this.request<ApiEnvelope<HospitalPolicy>>('POST', `/policies/${id}/approve`),
    numberingSequences: () =>
      this.request<ApiEnvelope<NumberingSequence[]>>('GET', '/numbering-sequences'),
    saveNumberingSequence: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<NumberingSequence>>('POST', '/numbering-sequences', payload),
    generateNextNumber: (id: string) =>
      this.request<ApiEnvelope<{ generated_code: string; sequence: NumberingSequence }>>('POST', `/numbering-sequences/${id}/next`),
    announcements: () =>
      this.request<ApiEnvelope<SystemAnnouncement[]>>('GET', '/announcements'),
    supportTickets: (query?: ListQuery) =>
      this.request<PaginatedResponse<SupportTicket>>('GET', `/support-tickets${buildQuery(query)}`),
    createSupportTicket: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<SupportTicket>>('POST', '/support-tickets', payload),
  };

  public readonly accessControl = {
    users: (query?: ListQuery) =>
      this.request<PaginatedResponse<StaffUser>>('GET', `/users${buildQuery(query)}`),
    createUser: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<StaffUser>>('POST', '/users', payload),
    updateUser: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<StaffUser>>('PATCH', `/users/${id}`, payload),
    assignRoles: (id: string, payload: { role_ids: string[] }) =>
      this.request<ApiEnvelope<{ updated: boolean }>>('POST', `/users/${id}/roles`, payload),
    revokeUserSessions: (id: string) =>
      this.request<ApiEnvelope<{ revoked_count: number }>>('POST', `/users/${id}/revoke-sessions`),
    roles: () => this.request<ApiEnvelope<RoleDetail[]>>('GET', '/roles'),
    permissions: () => this.request<ApiEnvelope<PermissionItem[]>>('GET', '/permissions'),
  };

  public readonly audit = {
    logs: (query?: ListQuery) =>
      this.request<PaginatedResponse<AuditLogEntry>>('GET', `/audit-logs${buildQuery(query)}`),
    verify: () =>
      this.request<ApiEnvelope<AuditVerifyResult>>('GET', '/audit-logs/verify'),
  };

  public readonly patients = {
    list: (query?: ListQuery) =>
      this.request<PaginatedResponse<PatientSummary>>('GET', `/patients${buildQuery(query)}`),
    get: (id: string) =>
      this.request<ApiEnvelope<PatientDetail>>('GET', `/patients/${id}`),
    create: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<PatientSummary>>('POST', '/patients', payload),
    update: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<PatientSummary>>('PATCH', `/patients/${id}`, payload),
    checkDuplicates: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<DuplicateMatch[]>>('POST', '/patients/check-duplicates', payload),
    merge: (payload: { source_patient_id: string; target_patient_id: string; reason: string }) =>
      this.request<ApiEnvelope<PatientSummary>>('POST', '/patients/merge', payload),
    addContact: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<PatientEmergencyContact>>('POST', `/patients/${id}/contacts`, payload),
    addInsurance: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<PatientInsurance>>('POST', `/patients/${id}/insurances`, payload),
    addConsent: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<PatientConsent>>('POST', `/patients/${id}/consents`, payload),
    accessLogs: (id: string) =>
      this.request<ApiEnvelope<PatientAccessLog[]>>('GET', `/patients/${id}/access-logs`),
    timeline: (id: string) =>
      this.request<ApiEnvelope<TimelineItem[]>>('GET', `/patients/${id}/timeline`),
  };

  public readonly doctors = {
    list: (query?: ListQuery) =>
      this.request<PaginatedResponse<DoctorProfile>>('GET', `/doctors${buildQuery(query)}`),
    create: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<DoctorProfile>>('POST', '/doctors', payload),
    update: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<DoctorProfile>>('PATCH', `/doctors/${id}`, payload),
    schedules: (id: string) =>
      this.request<ApiEnvelope<{ schedules: DoctorSchedule[]; leaves: DoctorLeave[] }>>('GET', `/doctors/${id}/schedules`),
    saveSchedules: (id: string, schedules: DoctorSchedule[]) =>
      this.request<ApiEnvelope<DoctorSchedule[]>>('PUT', `/doctors/${id}/schedules`, { schedules }),
    addLeave: (id: string, payload: { starts_at: string; ends_at: string; reason?: string }) =>
      this.request<ApiEnvelope<DoctorLeave>>('POST', `/doctors/${id}/leaves`, payload),
    availability: (id: string, date: string) =>
      this.request<ApiEnvelope<AvailabilitySlot[]>>('GET', `/doctors/${id}/availability?date=${encodeURIComponent(date)}`),
  };

  public readonly appointments = {
    list: (query?: ListQuery) =>
      this.request<PaginatedResponse<Appointment>>('GET', `/appointments${buildQuery(query)}`),
    book: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Appointment>>('POST', '/appointments', payload),
    reschedule: (id: string, payload: { scheduled_start: string; duration_minutes?: number }) =>
      this.request<ApiEnvelope<Appointment>>('PATCH', `/appointments/${id}`, payload),
    confirm: (id: string) =>
      this.request<ApiEnvelope<Appointment>>('POST', `/appointments/${id}/confirm`),
    cancel: (id: string, reason: string) =>
      this.request<ApiEnvelope<Appointment>>('POST', `/appointments/${id}/cancel`, { reason }),
    checkIn: (id: string, payload?: { priority?: 'normal' | 'priority' | 'urgent'; counter_or_room?: string }) =>
      this.request<ApiEnvelope<QueueEntry>>('POST', `/appointments/${id}/check-in`, payload ?? {}),
    waitlists: () =>
      this.request<ApiEnvelope<AppointmentWaitlist[]>>('GET', '/waitlists'),
    addWaitlist: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<AppointmentWaitlist>>('POST', '/waitlists', payload),
  };

  public readonly reception = {
    queue: (query?: ListQuery) =>
      this.request<ApiEnvelope<QueueEntry[]>>('GET', `/queue${buildQuery(query)}`),
    display: (date?: string) =>
      this.request<ApiEnvelope<QueueDisplayItem[]>>('GET', `/queue/display${date ? `?date=${encodeURIComponent(date)}` : ''}`),
    checkIn: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<QueueEntry>>('POST', '/queue/check-in', payload),
    call: (id: string, counter_or_room?: string) =>
      this.request<ApiEnvelope<QueueEntry>>('POST', `/queue/${id}/call`, { counter_or_room }),
    start: (id: string) =>
      this.request<ApiEnvelope<QueueEntry>>('POST', `/queue/${id}/start`),
    transfer: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<QueueEntry>>('POST', `/queue/${id}/transfer`, payload),
    complete: (id: string) =>
      this.request<ApiEnvelope<QueueEntry>>('POST', `/queue/${id}/complete`),
  };

  public readonly clinical = {
    opdDashboard: () =>
      this.request<ApiEnvelope<OpdDashboard>>('GET', '/opd/dashboard'),
    encounters: (query?: ListQuery) =>
      this.request<PaginatedResponse<EncounterSummary>>('GET', `/encounters${buildQuery(query)}`),
    getEncounter: (id: string) =>
      this.request<ApiEnvelope<EncounterDetail>>('GET', `/encounters/${id}`),
    createEncounter: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<EncounterDetail>>('POST', '/encounters', payload),
    updateEncounter: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<EncounterDetail>>('PATCH', `/encounters/${id}`, payload),
    signEncounter: (id: string) =>
      this.request<ApiEnvelope<EncounterDetail>>('POST', `/encounters/${id}/sign`),
    addNote: (encounterId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<ClinicalNote>>('POST', `/encounters/${encounterId}/notes`, payload),
    signNote: (noteId: string) =>
      this.request<ApiEnvelope<ClinicalNote>>('POST', `/clinical-notes/${noteId}/sign`),
    amendNote: (noteId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<ClinicalNote>>('POST', `/clinical-notes/${noteId}/amend`, payload),
    addOrder: (encounterId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<EncounterOrder>>('POST', `/encounters/${encounterId}/orders`, payload),
    emrSummary: (patientId: string) =>
      this.request<ApiEnvelope<EmrSummary>>('GET', `/patients/${patientId}/emr-summary`),
    addVital: (patientId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<VitalSign>>('POST', `/patients/${patientId}/vitals`, payload),
    addAllergy: (patientId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<PatientAllergy>>('POST', `/patients/${patientId}/allergies`, payload),
    addProblem: (patientId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<PatientProblem>>('POST', `/patients/${patientId}/problems`, payload),
    addHistory: (patientId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<PatientMedicalHistory>>('POST', `/patients/${patientId}/medical-history`, payload),
  };

  public readonly wards = {
    board: (query?: ListQuery) =>
      this.request<ApiEnvelope<WardBoardResponse>>('GET', `/wards/board${buildQuery(query)}`),
    list: () => this.request<ApiEnvelope<Array<{ id: string; code: string; name: string }>>>('GET', '/wards'),
    createWard: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('POST', '/wards', payload),
    createRoom: (wardId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('POST', `/wards/${wardId}/rooms`, payload),
    createBed: (roomId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('POST', `/rooms/${roomId}/beds`, payload),
    updateBedStatus: (bedId: string, status: BedStatus) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('PATCH', `/beds/${bedId}/status`, { status }),
  };

  public readonly ipd = {
    admissions: (query?: ListQuery) =>
      this.request<PaginatedResponse<AdmissionSummary>>('GET', `/admissions${buildQuery(query)}`),
    getAdmission: (id: string) =>
      this.request<ApiEnvelope<AdmissionDetail>>('GET', `/admissions/${id}`),
    createAdmission: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<AdmissionSummary>>('POST', '/admissions', payload),
    approve: (id: string) =>
      this.request<ApiEnvelope<AdmissionSummary>>('POST', `/admissions/${id}/approve`),
    admit: (id: string, payload: { bed_id: string; reason?: string }) =>
      this.request<ApiEnvelope<AdmissionSummary>>('POST', `/admissions/${id}/admit`, payload),
    transfer: (id: string, payload: { to_bed_id: string; reason: string }) =>
      this.request<ApiEnvelope<AdmissionSummary>>('POST', `/admissions/${id}/transfer`, payload),
    requestDischarge: (id: string) =>
      this.request<ApiEnvelope<AdmissionSummary>>('POST', `/admissions/${id}/request-discharge`),
    clearDischarge: (id: string) =>
      this.request<ApiEnvelope<AdmissionSummary>>('POST', `/admissions/${id}/clear-discharge`),
    discharge: (id: string, payload: { discharge_type: string; discharge_summary: string; discharge_instructions?: string }) =>
      this.request<ApiEnvelope<AdmissionSummary>>('POST', `/admissions/${id}/discharge`, payload),
    addNote: (admissionId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<IpdProgressNote>>('POST', `/admissions/${admissionId}/notes`, payload),
    signNote: (noteId: string) =>
      this.request<ApiEnvelope<IpdProgressNote>>('POST', `/ipd-notes/${noteId}/sign`),
    amendNote: (noteId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<IpdProgressNote>>('POST', `/ipd-notes/${noteId}/amend`, payload),
  };

  public readonly nursing = {
    marList: (admissionId: string) =>
      this.request<ApiEnvelope<MedicationAdministrationItem[]>>('GET', `/admissions/${admissionId}/mar`),
    scheduleMar: (admissionId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<MedicationAdministrationItem>>('POST', `/admissions/${admissionId}/mar`, payload),
    recordMar: (marId: string, payload: { status: string; hold_or_refusal_reason?: string; notes?: string }) =>
      this.request<ApiEnvelope<MedicationAdministrationItem>>('POST', `/mar/${marId}/record`, payload),
    careList: (admissionId: string) =>
      this.request<ApiEnvelope<NursingCareItem[]>>('GET', `/admissions/${admissionId}/nursing-care`),
    addCareEntry: (admissionId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<NursingCareItem>>('POST', `/admissions/${admissionId}/nursing-care`, payload),
    acknowledgeHandover: (entryId: string) =>
      this.request<ApiEnvelope<NursingCareItem>>('POST', `/nursing-care/${entryId}/acknowledge`),
  };

  public readonly emergency = {
    visits: (query?: ListQuery) =>
      this.request<PaginatedResponse<EmergencyVisit>>('GET', `/emergency/visits${buildQuery(query)}`),
    triageArrival: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<EmergencyVisit>>('POST', '/emergency/visits', payload),
    updateVisit: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<EmergencyVisit>>('PATCH', `/emergency/visits/${id}`, payload),
    admitToIpd: (id: string, payload: { attending_doctor_id: string; bed_id?: string | null; provisional_diagnosis?: string }) =>
      this.request<ApiEnvelope<{ emergency_visit: EmergencyVisit; admission: AdmissionSummary }>>('POST', `/emergency/visits/${id}/admit-to-ipd`, payload),
  };

  public readonly ot = {
    theatres: (query?: ListQuery) =>
      this.request<ApiEnvelope<OperationTheatreItem[]>>('GET', `/ot/theatres${buildQuery(query)}`),
    createTheatre: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<OperationTheatreItem>>('POST', '/ot/theatres', payload),
    updateTheatre: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<OperationTheatreItem>>('PATCH', `/ot/theatres/${id}`, payload),
    surgeries: (query?: ListQuery) =>
      this.request<PaginatedResponse<SurgeryItem>>('GET', `/ot/surgeries${buildQuery(query)}`),
    scheduleSurgery: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<SurgeryItem>>('POST', '/ot/surgeries', payload),
    updateChecklist: (surgeryId: string, payload: Record<string, boolean>) =>
      this.request<ApiEnvelope<SurgeryItem>>('POST', `/ot/surgeries/${surgeryId}/checklist`, payload),
    updateStatus: (surgeryId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<SurgeryItem>>('POST', `/ot/surgeries/${surgeryId}/status`, payload),
  };

  public readonly icu = {
    overview: () => this.request<ApiEnvelope<IcuOverview>>('GET', '/icu/overview'),
    bindDevice: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('POST', '/icu/device-bindings', payload),
    unbindDevice: (bindingId: string) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('POST', `/icu/device-bindings/${bindingId}/unbind`),
    recordObservation: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('POST', '/icu/observations', payload),
    acknowledgeObservation: (observationId: string, payload: { acknowledgment_note?: string }) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('POST', `/icu/observations/${observationId}/acknowledge`, payload),
  };

  public readonly maternity = {
    records: (query?: ListQuery) =>
      this.request<PaginatedResponse<MaternityCase>>('GET', `/maternity/records${buildQuery(query)}`),
    createRecord: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('POST', '/maternity/records', payload),
    updateRecord: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('PATCH', `/maternity/records/${id}`, payload),
    recordDelivery: (id: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<Record<string, unknown>>>('POST', `/maternity/records/${id}/deliveries`, payload),
  };

  public readonly pharmacy = {
    medications: (query?: ListQuery) =>
      this.request<ApiEnvelope<MedicationItem[]>>('GET', `/pharmacy/medications${buildQuery(query)}`),
    createMedication: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<MedicationItem>>('POST', '/pharmacy/medications', payload),
    receiveBatch: (medicationId: string, payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<MedicationBatchItem>>('POST', `/pharmacy/medications/${medicationId}/batches`, payload),
    prescriptions: (query?: ListQuery) =>
      this.request<PaginatedResponse<PrescriptionSummary>>('GET', `/prescriptions${buildQuery(query)}`),
    createPrescription: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<PrescriptionSummary>>('POST', '/prescriptions', payload),
    signPrescription: (id: string) =>
      this.request<ApiEnvelope<PrescriptionSummary>>('POST', `/prescriptions/${id}/sign`),
    dispense: (id: string, payload: { prescription_item_id: string; quantity: number; notes?: string }) =>
      this.request<ApiEnvelope<{ prescription: PrescriptionSummary; dispenses: PharmacyDispenseItem[] }>>('POST', `/prescriptions/${id}/dispense`, payload),
  };

  public readonly lab = {
    tests: () => this.request<ApiEnvelope<LabTestItem[]>>('GET', '/lab/tests'),
    createTest: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<LabTestItem>>('POST', '/lab/tests', payload),
    orders: (query?: ListQuery) =>
      this.request<PaginatedResponse<LabOrderItem>>('GET', `/lab/orders${buildQuery(query)}`),
    createOrder: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<LabOrderItem>>('POST', '/lab/orders', payload),
    collectSample: (id: string, payload?: { specimen_barcode?: string }) =>
      this.request<ApiEnvelope<LabOrderItem>>('POST', `/lab/orders/${id}/collect-sample`, payload ?? {}),
    enterResult: (id: string, payload: { result_value: string; abnormal_flag: 'normal' | 'low' | 'high' | 'critical'; result_notes?: string }) =>
      this.request<ApiEnvelope<LabOrderItem>>('POST', `/lab/orders/${id}/enter-result`, payload),
    verifyResult: (id: string) =>
      this.request<ApiEnvelope<LabOrderItem>>('POST', `/lab/orders/${id}/verify`),
    acknowledgeCritical: (id: string) =>
      this.request<ApiEnvelope<LabOrderItem>>('POST', `/lab/orders/${id}/acknowledge-critical`),
  };

  public readonly radiology = {
    orders: (query?: ListQuery) =>
      this.request<PaginatedResponse<RadiologyOrderItem>>('GET', `/radiology/orders${buildQuery(query)}`),
    createOrder: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<RadiologyOrderItem>>('POST', '/radiology/orders', payload),
    report: (id: string, payload: { findings: string; impression: string; verify?: boolean }) =>
      this.request<ApiEnvelope<RadiologyOrderItem>>('POST', `/radiology/orders/${id}/report`, payload),
  };

  public readonly bloodBank = {
    inventory: (query?: ListQuery) =>
      this.request<ApiEnvelope<BloodBankInventoryResponse>>('GET', `/blood-bank/inventory${buildQuery(query)}`),
    addUnit: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<BloodUnitItem>>('POST', '/blood-bank/units', payload),
    requestTransfusion: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<BloodTransfusionItem>>('POST', '/blood-bank/transfusions', payload),
    updateTransfusion: (id: string, payload: { action: 'cross_match_compatible' | 'cross_match_incompatible' | 'start' | 'complete' | 'reaction'; reaction_notes?: string }) =>
      this.request<ApiEnvelope<BloodTransfusionItem>>('POST', `/blood-bank/transfusions/${id}/update`, payload),
  };

  public readonly devices = {
    overview: () => this.request<ApiEnvelope<DevicesOverviewResponse>>('GET', '/devices'),
    register: (payload: Record<string, unknown>) =>
      this.request<ApiEnvelope<MedicalDeviceItem>>('POST', '/devices', payload),
    ingestHeartbeat: (id: string, payload: { patient_id?: string; message_type: string; payload_summary?: Record<string, unknown> }) =>
      this.request<ApiEnvelope<DeviceIngestionItem>>('POST', `/devices/${id}/ingest`, payload),
  };
}
