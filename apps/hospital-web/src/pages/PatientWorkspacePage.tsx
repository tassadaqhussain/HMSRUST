import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, ArrowLeft, CalendarPlus, IdCard, Lock, Plus, ShieldCheck, Stethoscope } from 'lucide-react';
import type { ClinicalNote, PatientAllergy, PatientProblem, VitalSign } from '@hms/shared-types';
import {
  Alert,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Dialog,
  DialogContent,
  Drawer,
  EmptyState,
  ErrorState,
  FormField,
  Input,
  PageHeader,
  SelectNative,
  Skeleton,
  StatusBadge,
  statusToneFromValue,
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
  Textarea,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

function BarcodeSvg({ value }: { value: string }) {
  const bars = value.split('').flatMap((ch, idx) => {
    const code = ch.charCodeAt(0);
    return [((code + idx) % 3) + 1, ((code >> 2) % 2) + 1, ((code >> 4) % 3) + 1];
  });
  let x = 4;
  return (
    <svg viewBox="0 0 220 44" className="h-11 w-full" role="img" aria-label={`Barcode ${value}`}>
      {bars.map((w, i) => {
        const rect = i % 2 === 0 ? <rect key={i} x={x} y={4} width={w} height={34} fill="#0F172A" /> : null;
        x += w + 1;
        return rect;
      })}
    </svg>
  );
}

function QrMatrixSvg({ seed }: { seed: string }) {
  const cells: React.ReactNode[] = [];
  for (let r = 0; r < 9; r++) {
    for (let c = 0; c < 9; c++) {
      const ch = seed.charCodeAt((r * 9 + c) % seed.length);
      const isCorner = (r < 3 && c < 3) || (r < 3 && c > 5) || (r > 5 && c < 3);
      if (isCorner || (ch + r * 3 + c) % 2 === 0) {
        cells.push(<rect key={`${r}-${c}`} x={c * 6 + 3} y={r * 6 + 3} width={5} height={5} fill="#0F172A" />);
      }
    }
  }
  return (
    <svg viewBox="0 0 60 60" className="h-16 w-16 border border-[#E2E8F0] rounded p-0.5 bg-white" role="img" aria-label={`QR code ${seed}`}>
      {cells}
    </svg>
  );
}

export function PatientWorkspacePage({
  patientId,
  onBack,
  onNavigate,
  onOpenEncounter,
}: {
  patientId: string;
  onBack: () => void;
  onNavigate: (path: string) => void;
  onOpenEncounter: (encounterId: string) => void;
}) {
  const { hasPermission } = useAuth();
  const canEmrView = hasPermission('clinical.emr.view');
  const canEmrManage = hasPermission('clinical.emr.manage');
  const canAccessLogs = hasPermission('patients.access_logs.view');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [idCardOpen, setIdCardOpen] = React.useState(false);
  const [timelineFilter, setTimelineFilter] = React.useState('');
  const [allergyDrawer, setAllergyDrawer] = React.useState(false);
  const [allergyForm, setAllergyForm] = React.useState({ allergen: '', category: 'medication', severity: 'moderate', reaction: '' });
  const [vitalDrawer, setVitalDrawer] = React.useState(false);
  const [vitalForm, setVitalForm] = React.useState({ temperature_c: '36.8', systolic_bp: '120', diastolic_bp: '80', heart_rate_bpm: '72', spo2_percent: '98.5' });
  const [problemDrawer, setProblemDrawer] = React.useState(false);
  const [problemForm, setProblemForm] = React.useState({ coding_system: 'ICD-10', code: '', description: '', diagnosis_type: 'primary' });

  const patientQuery = useQuery({
    queryKey: ['patient-detail', patientId],
    queryFn: () => apiClient.patients.get(patientId),
  });

  const timelineQuery = useQuery({
    queryKey: ['patient-timeline', patientId],
    queryFn: () => apiClient.patients.timeline(patientId),
  });

  const emrQuery = useQuery({
    queryKey: ['patient-emr', patientId],
    queryFn: () => apiClient.clinical.emrSummary(patientId),
    enabled: canEmrView,
  });

  const accessQuery = useQuery({
    queryKey: ['patient-access-logs', patientId],
    queryFn: () => apiClient.patients.accessLogs(patientId),
    enabled: canAccessLogs,
  });

  const addAllergyMutation = useMutation({
    mutationFn: () => apiClient.clinical.addAllergy(patientId, allergyForm),
    onSuccess: async () => {
      setAllergyDrawer(false);
      setAllergyForm({ allergen: '', category: 'medication', severity: 'moderate', reaction: '' });
      await qc.invalidateQueries({ queryKey: ['patient-detail', patientId] });
      await qc.invalidateQueries({ queryKey: ['patient-emr', patientId] });
      pushToast({ title: 'Allergy recorded', tone: 'success' });
    },
  });

  const addVitalMutation = useMutation({
    mutationFn: () =>
      apiClient.clinical.addVital(patientId, {
        temperature_c: Number(vitalForm.temperature_c),
        systolic_bp: Number(vitalForm.systolic_bp),
        diastolic_bp: Number(vitalForm.diastolic_bp),
        heart_rate_bpm: Number(vitalForm.heart_rate_bpm),
        spo2_percent: Number(vitalForm.spo2_percent),
      }),
    onSuccess: async () => {
      setVitalDrawer(false);
      await qc.invalidateQueries({ queryKey: ['patient-emr', patientId] });
      await qc.invalidateQueries({ queryKey: ['patient-timeline', patientId] });
      pushToast({ title: 'Vital signs saved', tone: 'success' });
    },
  });

  const addProblemMutation = useMutation({
    mutationFn: () => apiClient.clinical.addProblem(patientId, problemForm),
    onSuccess: async () => {
      setProblemDrawer(false);
      setProblemForm({ coding_system: 'ICD-10', code: '', description: '', diagnosis_type: 'primary' });
      await qc.invalidateQueries({ queryKey: ['patient-emr', patientId] });
      await qc.invalidateQueries({ queryKey: ['patient-timeline', patientId] });
      pushToast({ title: 'Problem added to problem list', tone: 'success' });
    },
  });

  if (patientQuery.isLoading) return <Skeleton className="h-96 w-full" />;
  if (patientQuery.isError) return <ErrorState message="Unable to load patient record." onRetry={() => void patientQuery.refetch()} />;

  const patient = patientQuery.data!.data;
  const emr = emrQuery.data?.data;
  const timeline = (timelineQuery.data?.data ?? []).filter((t) => !timelineFilter || t.category === timelineFilter);

  return (
    <div className="space-y-5">
      <div className="flex items-center gap-2">
        <Button variant="ghost" size="sm" onClick={onBack}>
          <ArrowLeft className="h-4 w-4" />
          Back to Directory
        </Button>
      </div>

      {/* Persistent Patient Identity Header */}
      <Card>
        <CardContent className="p-5">
          <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div className="flex items-start gap-4">
              <div className="flex h-14 w-14 shrink-0 items-center justify-center rounded-[8px] bg-[#EFF6FF] text-[18px] font-semibold text-[#1D4ED8] border border-[#BFDBFE]">
                {patient.first_name[0]}{patient.last_name[0]}
              </div>
              <div className="space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                  <h1 className="text-[22px] font-semibold text-[#0F172A]">{patient.full_name}</h1>
                  <StatusBadge label={patient.status} tone={statusToneFromValue(patient.status)} />
                  {patient.blood_group && <StatusBadge label={`Blood: ${patient.blood_group}`} tone="info" />}
                </div>
                <div className="flex flex-wrap gap-x-4 gap-y-1 text-[13px] text-[#475569] tabular-nums">
                  <span>Code: <strong className="font-mono text-[#0F172A]">{patient.patient_code}</strong></span>
                  <span>MRN: <strong className="font-mono text-[#0F172A]">{patient.mrn}</strong></span>
                  <span>DOB: {patient.date_of_birth} ({patient.age_years ?? '—'} yrs)</span>
                  <span className="capitalize">Sex: {patient.sex}</span>
                  <span>Phone: {patient.phone}</span>
                </div>
                {patient.active_allergies.length > 0 && (
                  <div className="flex flex-wrap items-center gap-1.5 pt-1">
                    {patient.active_allergies.map((al) => (
                      <span
                        key={al.id}
                        className="inline-flex items-center gap-1 rounded-[4px] border border-[#FECACA] bg-[#FEE2E2] px-2 py-0.5 text-[12px] font-medium text-[#B91C1C]"
                      >
                        <AlertTriangle className="h-3 w-3" aria-hidden="true" />
                        Allergy: {al.allergen} ({al.severity})
                      </span>
                    ))}
                  </div>
                )}
              </div>
            </div>

            <div className="flex flex-wrap gap-2">
              <Button variant="outline" size="sm" onClick={() => setIdCardOpen(true)}>
                <IdCard className="h-4 w-4" aria-hidden="true" />
                Patient ID Card
              </Button>
              {hasPermission('appointments.create') && (
                <Button variant="outline" size="sm" onClick={() => onNavigate('/appointments')}>
                  <CalendarPlus className="h-4 w-4" aria-hidden="true" />
                  Book Appointment
                </Button>
              )}
              {hasPermission('clinical.encounters.manage') && (
                <Button size="sm" onClick={() => onNavigate('/opd')}>
                  <Stethoscope className="h-4 w-4" aria-hidden="true" />
                  OPD Workspace
                </Button>
              )}
            </div>
          </div>
        </CardContent>
      </Card>

      <Tabs defaultValue="overview">
        <TabsList>
          <TabsTrigger value="overview">Overview & Timeline</TabsTrigger>
          {canEmrView && <TabsTrigger value="emr">Allergies, Problems & History</TabsTrigger>}
          {canEmrView && <TabsTrigger value="vitals">Vital Signs</TabsTrigger>}
          {canEmrView && <TabsTrigger value="notes">Encounters & Notes</TabsTrigger>}
          <TabsTrigger value="demographics">Contacts, Insurance & Consent</TabsTrigger>
          {canAccessLogs && <TabsTrigger value="access">Access History</TabsTrigger>}
        </TabsList>

        <TabsContent value="overview" className="pt-4 space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="text-[16px] font-semibold text-[#0F172A]">Chronological Patient Timeline</h2>
            <SelectNative
              aria-label="Filter timeline"
              value={timelineFilter}
              onChange={(e) => setTimelineFilter(e.target.value)}
              className="w-48"
            >
              <option value="">All Categories</option>
              <option value="appointment">Appointments</option>
              <option value="encounter">Encounters</option>
              <option value="vitals">Vital Signs</option>
              <option value="diagnosis">Diagnoses</option>
            </SelectNative>
          </div>
          {timeline.length === 0 ? (
            <EmptyState title="No timeline events" description="Appointments, vitals, and clinical encounters will appear here chronologically." />
          ) : (
            <div className="space-y-2">
              {timeline.map((item) => (
                <Card key={item.id}>
                  <CardContent className="p-4 flex items-center justify-between gap-4">
                    <div>
                      <div className="text-[14px] font-medium text-[#0F172A]">{item.title}</div>
                      <div className="text-[13px] text-[#475569]">{item.summary}</div>
                    </div>
                    <div className="text-right shrink-0">
                      <StatusBadge label={item.category} tone="info" />
                      <div className="mt-1 text-[11px] text-[#64748B] tabular-nums">
                        {new Date(item.occurred_at).toLocaleString()}
                      </div>
                    </div>
                  </CardContent>
                </Card>
              ))}
            </div>
          )}
        </TabsContent>

        {canEmrView && (
          <TabsContent value="emr" className="pt-4 space-y-6">
            <div className="grid gap-6 lg:grid-cols-2">
              <Card>
                <CardHeader className="flex flex-row items-center justify-between">
                  <CardTitle>Allergies & Adverse Reactions</CardTitle>
                  {canEmrManage && (
                    <Button size="sm" variant="outline" onClick={() => setAllergyDrawer(true)}>
                      <Plus className="h-3.5 w-3.5" /> Add Allergy
                    </Button>
                  )}
                </CardHeader>
                <CardContent className="space-y-2">
                  {(emr?.allergies ?? []).length === 0 ? (
                    <p className="text-[13px] text-[#64748B]">No allergies documented.</p>
                  ) : (
                    emr!.allergies.map((a: PatientAllergy) => (
                      <div key={a.id} className="flex items-center justify-between rounded-[6px] border border-[#E2E8F0] p-3 text-[13px]">
                        <div>
                          <div className="font-medium text-[#0F172A]">{a.allergen}</div>
                          <div className="text-[12px] text-[#64748B]">{a.category} {a.reaction ? `• ${a.reaction}` : ''}</div>
                        </div>
                        <StatusBadge label={a.severity} tone={a.severity === 'severe' || a.severity === 'life_threatening' ? 'error' : 'warning'} />
                      </div>
                    ))
                  )}
                </CardContent>
              </Card>

              <Card>
                <CardHeader className="flex flex-row items-center justify-between">
                  <CardTitle>Problem List & Diagnoses</CardTitle>
                  {canEmrManage && (
                    <Button size="sm" variant="outline" onClick={() => setProblemDrawer(true)}>
                      <Plus className="h-3.5 w-3.5" /> Add Problem
                    </Button>
                  )}
                </CardHeader>
                <CardContent className="space-y-2">
                  {(emr?.problems ?? []).length === 0 ? (
                    <p className="text-[13px] text-[#64748B]">No active or historical problems recorded.</p>
                  ) : (
                    emr!.problems.map((p: PatientProblem) => (
                      <div key={p.id} className="flex items-center justify-between rounded-[6px] border border-[#E2E8F0] p-3 text-[13px]">
                        <div>
                          <div className="font-medium text-[#0F172A]">{p.code ? `[${p.code}] ` : ''}{p.description}</div>
                          <div className="text-[12px] text-[#64748B]">{p.diagnosis_type} • {p.coding_system || 'Clinical'}</div>
                        </div>
                        <StatusBadge label={p.clinical_status} tone={statusToneFromValue(p.clinical_status)} />
                      </div>
                    ))
                  )}
                </CardContent>
              </Card>
            </div>
          </TabsContent>
        )}

        {canEmrView && (
          <TabsContent value="vitals" className="pt-4 space-y-3">
            {canEmrManage && (
              <div className="flex justify-end">
                <Button size="sm" onClick={() => setVitalDrawer(true)}>
                  <Plus className="h-4 w-4" /> Record Vital Signs
                </Button>
              </div>
            )}
            <Card>
              <CardContent className="p-0 overflow-x-auto">
                <table className="w-full text-left text-[13px]">
                  <thead className="border-b border-[#E2E8F0] bg-[#F8FAFC] text-[12px] font-semibold uppercase text-[#475569]">
                    <tr>
                      <th className="px-4 py-2.5">Recorded</th>
                      <th className="px-4 py-2.5">BP (mmHg)</th>
                      <th className="px-4 py-2.5">HR (bpm)</th>
                      <th className="px-4 py-2.5">Temp (°C)</th>
                      <th className="px-4 py-2.5">SpO2 (%)</th>
                      <th className="px-4 py-2.5">Recorded By</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#E2E8F0]">
                    {(emr?.vitals ?? []).map((v: VitalSign) => (
                      <tr key={v.id}>
                        <td className="px-4 py-3 tabular-nums">{new Date(v.recorded_at).toLocaleString()}</td>
                        <td className="px-4 py-3 tabular-nums">{v.systolic_bp}/{v.diastolic_bp}</td>
                        <td className="px-4 py-3 tabular-nums">{v.heart_rate_bpm ?? '—'}</td>
                        <td className="px-4 py-3 tabular-nums">{v.temperature_c ?? '—'}</td>
                        <td className="px-4 py-3 tabular-nums">{v.spo2_percent ?? '—'}</td>
                        <td className="px-4 py-3 text-[#475569]">{v.recorded_by_name}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </CardContent>
            </Card>
          </TabsContent>
        )}

        {canEmrView && (
          <TabsContent value="notes" className="pt-4 space-y-4">
            {(emr?.encounters ?? []).map((enc) => (
              <Card key={enc.id}>
                <CardHeader className="flex flex-row items-center justify-between">
                  <div>
                    <CardTitle>{enc.encounter_number} — {enc.chief_complaint || 'OPD Consultation'}</CardTitle>
                    <div className="text-[12px] text-[#64748B]">{new Date(enc.started_at).toLocaleString()}</div>
                  </div>
                  <div className="flex items-center gap-2">
                    <StatusBadge label={enc.status} tone={statusToneFromValue(enc.status)} />
                    <Button size="sm" variant="outline" onClick={() => onOpenEncounter(enc.id)}>Open Encounter</Button>
                  </div>
                </CardHeader>
              </Card>
            ))}

            {(emr?.notes ?? []).map((n: ClinicalNote) => (
              <Card key={n.id}>
                <CardHeader className="flex flex-row items-center justify-between">
                  <div className="flex items-center gap-2">
                    <CardTitle className="capitalize">{n.note_type} Note (v{n.version})</CardTitle>
                    {n.status === 'signed' && <Lock className="h-3.5 w-3.5 text-[#15803D]" aria-hidden="true" />}
                  </div>
                  <StatusBadge label={n.status} tone={statusToneFromValue(n.status)} />
                </CardHeader>
                <CardContent className="space-y-2 text-[13px]">
                  {n.amendment_reason && <Alert variant="info">Amendment Reason: {n.amendment_reason}</Alert>}
                  {n.subjective && <div><strong>S:</strong> {n.subjective}</div>}
                  {n.objective && <div><strong>O:</strong> {n.objective}</div>}
                  {n.assessment && <div><strong>A:</strong> {n.assessment}</div>}
                  {n.plan && <div><strong>P:</strong> {n.plan}</div>}
                </CardContent>
              </Card>
            ))}
          </TabsContent>
        )}

        <TabsContent value="demographics" className="pt-4 grid gap-6 lg:grid-cols-3">
          <Card>
            <CardHeader><CardTitle>Emergency Contacts</CardTitle></CardHeader>
            <CardContent className="space-y-2 text-[13px]">
              {patient.contacts.length === 0 ? <p className="text-[#64748B]">None recorded.</p> : patient.contacts.map((c) => (
                <div key={c.id} className="rounded border border-[#E2E8F0] p-3">
                  <div className="font-medium">{c.name} ({c.relationship})</div>
                  <div className="text-[#475569]">{c.phone}</div>
                </div>
              ))}
            </CardContent>
          </Card>
          <Card>
            <CardHeader><CardTitle>Insurance Policies</CardTitle></CardHeader>
            <CardContent className="space-y-2 text-[13px]">
              {patient.insurances.length === 0 ? <p className="text-[#64748B]">Self-pay / none recorded.</p> : patient.insurances.map((ins) => (
                <div key={ins.id} className="rounded border border-[#E2E8F0] p-3">
                  <div className="font-medium">{ins.payer_name}</div>
                  <div className="font-mono text-[12px] text-[#475569]">Policy: {ins.policy_number}</div>
                </div>
              ))}
            </CardContent>
          </Card>
          <Card>
            <CardHeader><CardTitle>Consent Records</CardTitle></CardHeader>
            <CardContent className="space-y-2 text-[13px]">
              {patient.consents.length === 0 ? <p className="text-[#64748B]">No consents recorded.</p> : patient.consents.map((co) => (
                <div key={co.id} className="flex items-center justify-between rounded border border-[#E2E8F0] p-3">
                  <span className="capitalize">{co.consent_type.replace('_', ' ')}</span>
                  <StatusBadge label={co.status} tone={statusToneFromValue(co.status)} />
                </div>
              ))}
            </CardContent>
          </Card>
        </TabsContent>

        {canAccessLogs && (
          <TabsContent value="access" className="pt-4">
            <Card>
              <CardHeader className="flex flex-row items-center gap-2">
                <ShieldCheck className="h-4 w-4 text-[#15803D]" />
                <CardTitle>Record Access History (Append-Only)</CardTitle>
              </CardHeader>
              <CardContent className="p-0 overflow-x-auto">
                <table className="w-full text-left text-[13px]">
                  <thead className="border-b border-[#E2E8F0] bg-[#F8FAFC] text-[12px] font-semibold uppercase text-[#475569]">
                    <tr>
                      <th className="px-4 py-2.5">Timestamp (UTC)</th>
                      <th className="px-4 py-2.5">Actor</th>
                      <th className="px-4 py-2.5">Action</th>
                      <th className="px-4 py-2.5">Context</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#E2E8F0]">
                    {(accessQuery.data?.data ?? []).map((log) => (
                      <tr key={log.id}>
                        <td className="px-4 py-3 tabular-nums">{new Date(log.accessed_at).toISOString()}</td>
                        <td className="px-4 py-3">{log.actor_name}</td>
                        <td className="px-4 py-3 font-mono text-[12px]">{log.action}</td>
                        <td className="px-4 py-3 text-[#475569]">{log.context || '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </CardContent>
            </Card>
          </TabsContent>
        )}
      </Tabs>

      {/* Patient Identification Card Modal */}
      <Dialog open={idCardOpen} onOpenChange={setIdCardOpen}>
        <DialogContent title="Patient Identification Card" description="Contains only identification codes and demographics — never sensitive clinical details.">
          <div className="rounded-[8px] border border-[#CBD5E1] bg-[#F8FAFC] p-4 space-y-3">
            <div className="flex items-start justify-between gap-3">
              <div>
                <div className="text-[11px] font-semibold uppercase tracking-wider text-[#2563EB]">Enterprise HMS Patient ID</div>
                <div className="text-[18px] font-semibold text-[#0F172A]">{patient.full_name}</div>
                <div className="mt-1 text-[12px] text-[#475569] tabular-nums">
                  DOB: {patient.date_of_birth} • Sex: {patient.sex} {patient.blood_group ? `• Blood: ${patient.blood_group}` : ''}
                </div>
                <div className="mt-1 font-mono text-[12px] text-[#0F172A]">
                  Code: {patient.patient_code} | MRN: {patient.mrn}
                </div>
              </div>
              <QrMatrixSvg seed={patient.patient_code} />
            </div>
            <BarcodeSvg value={patient.patient_code} />
          </div>
        </DialogContent>
      </Dialog>

      {/* Add Allergy Drawer */}
      <Drawer
        open={allergyDrawer}
        onOpenChange={setAllergyDrawer}
        title="Document Patient Allergy"
        footer={
          <>
            <Button variant="outline" onClick={() => setAllergyDrawer(false)}>Cancel</Button>
            <Button onClick={() => addAllergyMutation.mutate()} loading={addAllergyMutation.isPending}>Save Allergy</Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Allergen" htmlFor="al-name" required>
            <Input id="al-name" value={allergyForm.allergen} onChange={(e) => setAllergyForm((s) => ({ ...s, allergen: e.target.value }))} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Category" htmlFor="al-cat">
              <SelectNative id="al-cat" value={allergyForm.category} onChange={(e) => setAllergyForm((s) => ({ ...s, category: e.target.value }))}>
                <option value="medication">Medication</option>
                <option value="food">Food</option>
                <option value="environmental">Environmental</option>
                <option value="other">Other</option>
              </SelectNative>
            </FormField>
            <FormField label="Severity" htmlFor="al-sev">
              <SelectNative id="al-sev" value={allergyForm.severity} onChange={(e) => setAllergyForm((s) => ({ ...s, severity: e.target.value }))}>
                <option value="mild">Mild</option>
                <option value="moderate">Moderate</option>
                <option value="severe">Severe</option>
                <option value="life_threatening">Life Threatening</option>
              </SelectNative>
            </FormField>
          </div>
          <FormField label="Reaction" htmlFor="al-rx">
            <Input id="al-rx" value={allergyForm.reaction} onChange={(e) => setAllergyForm((s) => ({ ...s, reaction: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>

      {/* Record Vitals Drawer */}
      <Drawer
        open={vitalDrawer}
        onOpenChange={setVitalDrawer}
        title="Record Vital Signs"
        footer={
          <>
            <Button variant="outline" onClick={() => setVitalDrawer(false)}>Cancel</Button>
            <Button onClick={() => addVitalMutation.mutate()} loading={addVitalMutation.isPending}>Save Vitals</Button>
          </>
        }
      >
        <div className="grid gap-4 sm:grid-cols-2">
          <FormField label="Temperature (°C)" htmlFor="vt-t"><Input id="vt-t" value={vitalForm.temperature_c} onChange={(e) => setVitalForm((s) => ({ ...s, temperature_c: e.target.value }))} /></FormField>
          <FormField label="SpO2 (%)" htmlFor="vt-sp"><Input id="vt-sp" value={vitalForm.spo2_percent} onChange={(e) => setVitalForm((s) => ({ ...s, spo2_percent: e.target.value }))} /></FormField>
          <FormField label="Systolic BP" htmlFor="vt-sbp"><Input id="vt-sbp" value={vitalForm.systolic_bp} onChange={(e) => setVitalForm((s) => ({ ...s, systolic_bp: e.target.value }))} /></FormField>
          <FormField label="Diastolic BP" htmlFor="vt-dbp"><Input id="vt-dbp" value={vitalForm.diastolic_bp} onChange={(e) => setVitalForm((s) => ({ ...s, diastolic_bp: e.target.value }))} /></FormField>
          <FormField label="Heart Rate (bpm)" htmlFor="vt-hr"><Input id="vt-hr" value={vitalForm.heart_rate_bpm} onChange={(e) => setVitalForm((s) => ({ ...s, heart_rate_bpm: e.target.value }))} /></FormField>
        </div>
      </Drawer>

      {/* Add Problem Drawer */}
      <Drawer
        open={problemDrawer}
        onOpenChange={setProblemDrawer}
        title="Add Problem / Diagnosis"
        footer={
          <>
            <Button variant="outline" onClick={() => setProblemDrawer(false)}>Cancel</Button>
            <Button onClick={() => addProblemMutation.mutate()} loading={addProblemMutation.isPending}>Save Problem</Button>
          </>
        }
      >
        <div className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Coding System" htmlFor="pr-sys"><Input id="pr-sys" value={problemForm.coding_system} onChange={(e) => setProblemForm((s) => ({ ...s, coding_system: e.target.value }))} /></FormField>
            <FormField label="Code (ICD-10)" htmlFor="pr-cd"><Input id="pr-cd" placeholder="e.g. I10" value={problemForm.code} onChange={(e) => setProblemForm((s) => ({ ...s, code: e.target.value }))} /></FormField>
          </div>
          <FormField label="Description" htmlFor="pr-ds" required><Textarea id="pr-ds" value={problemForm.description} onChange={(e) => setProblemForm((s) => ({ ...s, description: e.target.value }))} /></FormField>
        </div>
      </Drawer>
    </div>
  );
}
