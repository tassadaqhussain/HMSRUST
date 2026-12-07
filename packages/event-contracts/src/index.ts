export interface EventEnvelope<TPayload = Record<string, unknown>> {
  event_id: string;
  event_type: string;
  contract_version: 'v1';
  tenant_id: string | null;
  correlation_id: string;
  occurred_at: string;
  payload: TPayload;
}

export interface TenantStatusChangedPayload {
  tenant_id: string;
  previous_status: string;
  new_status: string;
  reason?: string | null;
}

export interface DeviceObservationIngestedPayload {
  device_id: string;
  patient_id: string;
  observation_code: string;
  value: string;
  unit: string;
  measured_at: string;
}

export interface AdtBedChangedPayload {
  admission_id: string;
  patient_id: string;
  movement_type: 'admit' | 'transfer' | 'discharge';
  from_bed_id?: string | null;
  to_bed_id?: string | null;
}

export interface OtScheduleUpdatedPayload {
  surgery_id: string;
  operation_theatre_id: string;
  status: string;
  scheduled_start: string;
  scheduled_end: string;
}

export interface CriticalIcuAlertPayload {
  observation_id: string;
  admission_id: string;
  patient_id: string;
  parameter_name: string;
  parameter_value: string;
  unit: string;
}

export interface PrescriptionDispensedPayload {
  prescription_id: string;
  prescription_number: string;
  dispense_number: string;
  medication_id: string;
  batch_number: string;
  quantity_dispensed: number;
  total_price: string;
  currency: string;
}

export interface LabResultVerifiedPayload {
  lab_order_id: string;
  order_number: string;
  patient_id: string;
  test_code: string;
  result_value: string;
  abnormal_flag: 'normal' | 'low' | 'high' | 'critical';
  verified_at: string;
}

export interface BloodTransfusionEventPayload {
  transfusion_id: string;
  request_number: string;
  blood_unit_id: string;
  patient_id: string;
  status: string;
  cross_match_status: string;
}
