import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, FilePenLine, Lock, Plus, Stethoscope } from 'lucide-react';
import type { ClinicalNote, EncounterSummary } from '@hms/shared-types';
import {
  Alert,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Drawer,
  ErrorState,
  FormField,
  Input,
  MetricCard,
  PageHeader,
  SelectNative,
  Skeleton,
  StatusBadge,
  statusToneFromValue,
  Textarea,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function OpdWorkspacePage({
  initialEncounterId,
  onSelectPatient,
}: {
  initialEncounterId?: string | null;
  onSelectPatient: (patientId: string) => void;
}) {
  const { user, hasPermission, branchId } = useAuth();
  const canManage = hasPermission('clinical.encounters.manage');
  const canSign = hasPermission('clinical.notes.sign');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [selectedEncounterId, setSelectedEncounterId] = React.useState<string | null>(initialEncounterId ?? null);
  const [startOpen, setStartOpen] = React.useState(false);
  const [amendTarget, setAmendTarget] = React.useState<ClinicalNote | null>(null);
  const [amendForm, setAmendForm] = React.useState({ amendment_reason: '', plan: '' });

  const branches = user?.branches ?? [];
  const [startForm, setStartForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    patient_id: '',
    doctor_id: '',
    chief_complaint: '',
  });
  const [soapForm, setSoapForm] = React.useState({ subjective: '', objective: '', assessment: '', plan: '' });
  const [orderForm, setOrderForm] = React.useState({ order_type: 'laboratory', summary: '', priority: 'routine' });

  const dashQuery = useQuery({
    queryKey: ['opd-dashboard'],
    queryFn: () => apiClient.clinical.opdDashboard(),
  });

  const listQuery = useQuery({
    queryKey: ['encounters-list'],
    queryFn: () => apiClient.clinical.encounters({ per_page: 25 }),
  });

  const detailQuery = useQuery({
    queryKey: ['encounter-detail', selectedEncounterId],
    queryFn: () => apiClient.clinical.getEncounter(selectedEncounterId!),
    enabled: Boolean(selectedEncounterId),
  });

  const patientsQuery = useQuery({
    queryKey: ['patients-dropdown'],
    queryFn: () => apiClient.patients.list({ per_page: 100 }),
  });

  const doctorsQuery = useQuery({
    queryKey: ['doctors-dropdown'],
    queryFn: () => apiClient.doctors.list({ per_page: 100 }),
  });

  const startEncounterMutation = useMutation({
    mutationFn: (payload: Record<string, unknown>) => apiClient.clinical.createEncounter(payload),
    onSuccess: async (res) => {
      setStartOpen(false);
      setSelectedEncounterId(res.data.id);
      await qc.invalidateQueries({ queryKey: ['opd-dashboard'] });
      await qc.invalidateQueries({ queryKey: ['encounters-list'] });
      pushToast({ title: `Started Encounter ${res.data.encounter_number}`, tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Error', description: err instanceof Error ? err.message : 'Failed', tone: 'error' }),
  });

  const addNoteMutation = useMutation({
    mutationFn: () => apiClient.clinical.addNote(selectedEncounterId!, soapForm),
    onSuccess: async () => {
      setSoapForm({ subjective: '', objective: '', assessment: '', plan: '' });
      await qc.invalidateQueries({ queryKey: ['encounter-detail', selectedEncounterId] });
      await qc.invalidateQueries({ queryKey: ['opd-dashboard'] });
      pushToast({ title: 'SOAP note draft saved', tone: 'success' });
    },
  });

  const signNoteMutation = useMutation({
    mutationFn: (noteId: string) => apiClient.clinical.signNote(noteId),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['encounter-detail', selectedEncounterId] });
      await qc.invalidateQueries({ queryKey: ['opd-dashboard'] });
      pushToast({ title: 'Clinical note signed & locked', tone: 'success' });
    },
  });

  const amendNoteMutation = useMutation({
    mutationFn: () =>
      apiClient.clinical.amendNote(amendTarget!.id, {
        amendment_reason: amendForm.amendment_reason,
        plan: amendForm.plan,
      }),
    onSuccess: async () => {
      setAmendTarget(null);
      setAmendForm({ amendment_reason: '', plan: '' });
      await qc.invalidateQueries({ queryKey: ['encounter-detail', selectedEncounterId] });
      pushToast({ title: 'Signed amendment recorded', tone: 'success' });
    },
  });

  const addOrderMutation = useMutation({
    mutationFn: () => apiClient.clinical.addOrder(selectedEncounterId!, orderForm),
    onSuccess: async () => {
      setOrderForm({ order_type: 'laboratory', summary: '', priority: 'routine' });
      await qc.invalidateQueries({ queryKey: ['encounter-detail', selectedEncounterId] });
      pushToast({ title: 'Clinical order placed', tone: 'success' });
    },
  });

  const signEncounterMutation = useMutation({
    mutationFn: () => apiClient.clinical.signEncounter(selectedEncounterId!),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['encounter-detail', selectedEncounterId] });
      await qc.invalidateQueries({ queryKey: ['opd-dashboard'] });
      await qc.invalidateQueries({ queryKey: ['encounters-list'] });
      pushToast({ title: 'Encounter signed & completed', tone: 'success' });
    },
  });

  if (dashQuery.isLoading) return <Skeleton className="h-96 w-full" />;
  if (dashQuery.isError) return <ErrorState message="Unable to load OPD workspace." onRetry={() => void dashQuery.refetch()} />;

  const dash = dashQuery.data!.data;
  const detail = detailQuery.data?.data;

  return (
    <div className="space-y-6">
      <PageHeader
        breadcrumbs={[{ label: 'Clinical & OPD' }, { label: 'OPD Workspace' }]}
        title="Outpatient Department (OPD) Workspace"
        description="Clinician consultation workbench, SOAP documentation, immutable signed notes, and clinical orders."
        actions={
          canManage && (
            <Button
              onClick={() => {
                const pts = patientsQuery.data?.data ?? [];
                const docs = doctorsQuery.data?.data ?? [];
                setStartForm({
                  branch_id: branchId || branches[0]?.id || '',
                  patient_id: pts[0]?.id || '',
                  doctor_id: docs[0]?.id || '',
                  chief_complaint: '',
                });
                setStartOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              New OPD Encounter
            </Button>
          )
        }
      />

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <MetricCard label="Waiting Queue" value={dash.metrics.waiting_patients} hint="Ready for consultation" />
        <MetricCard label="In-Progress Encounters" value={dash.metrics.in_progress_encounters} hint="Active consultations" />
        <MetricCard label="Unsigned Draft Notes" value={dash.metrics.unsigned_notes} hint="Pending clinician signature" />
        <MetricCard label="Completed Today" value={dash.metrics.completed_today} hint="Signed OPD encounters" />
      </div>

      <div className="grid gap-6 lg:grid-cols-3">
        {/* Left column: Queue & Encounters */}
        <div className="space-y-4">
          <Card>
            <CardHeader><CardTitle>Waiting Queue</CardTitle></CardHeader>
            <CardContent className="space-y-2">
              {dash.waiting_queue.length === 0 ? (
                <p className="text-[13px] text-[#64748B]">No patients waiting in queue.</p>
              ) : (
                dash.waiting_queue.map((q) => (
                  <div key={q.id} className="flex items-center justify-between gap-2 rounded-[6px] border border-[#E2E8F0] p-3 text-[13px]">
                    <div>
                      <div className="font-mono font-semibold text-[#1D4ED8]">{q.token_number}</div>
                      <div className="font-medium">{q.patient_name}</div>
                      <div className="text-[11px] text-[#64748B]">{q.doctor_name || 'OPD'}</div>
                    </div>
                    {canManage && q.doctor_id && (
                      <Button
                        size="sm"
                        onClick={() =>
                          startEncounterMutation.mutate({
                            branch_id: q.branch_id,
                            patient_id: q.patient_id,
                            doctor_id: q.doctor_id,
                            queue_entry_id: q.id,
                          })
                        }
                      >
                        <Stethoscope className="h-3.5 w-3.5" />
                        Consult
                      </Button>
                    )}
                  </div>
                ))
              )}
            </CardContent>
          </Card>

          <Card>
            <CardHeader><CardTitle>Recent Encounters</CardTitle></CardHeader>
            <CardContent className="space-y-2">
              {(listQuery.data?.data ?? []).map((enc: EncounterSummary) => (
                <button
                  key={enc.id}
                  type="button"
                  onClick={() => setSelectedEncounterId(enc.id)}
                  className={`w-full rounded-[6px] border p-3 text-left text-[13px] cursor-pointer ${
                    selectedEncounterId === enc.id ? 'border-[#2563EB] bg-[#EFF6FF]' : 'border-[#E2E8F0] hover:bg-[#F8FAFC]'
                  }`}
                >
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-mono font-semibold">{enc.encounter_number}</span>
                    <StatusBadge label={enc.status} tone={statusToneFromValue(enc.status)} />
                  </div>
                  <div className="mt-1 font-medium text-[#0F172A]">{enc.patient_name}</div>
                  <div className="text-[12px] text-[#64748B] truncate">{enc.chief_complaint || 'OPD Visit'}</div>
                </button>
              ))}
            </CardContent>
          </Card>
        </div>

        {/* Right 2 columns: Encounter Workbench */}
        <div className="lg:col-span-2 space-y-4">
          {!selectedEncounterId ? (
            <Card>
              <CardContent className="p-8 text-center text-[14px] text-[#64748B]">
                Select an encounter from the left list or start a consultation from the waiting queue.
              </CardContent>
            </Card>
          ) : detailQuery.isLoading ? (
            <Skeleton className="h-96 w-full" />
          ) : detail ? (
            <>
              <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <CardTitle>{detail.encounter_number} — {detail.patient_name}</CardTitle>
                    <div className="mt-0.5 text-[12px] text-[#475569]">
                      {detail.doctor_name} • Chief Complaint: {detail.chief_complaint || 'Not specified'}
                    </div>
                  </div>
                  <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" onClick={() => onSelectPatient(detail.patient_id)}>
                      Open Full Chart
                    </Button>
                    {canSign && detail.status !== 'signed' && (
                      <Button size="sm" onClick={() => signEncounterMutation.mutate()} loading={signEncounterMutation.isPending}>
                        <CheckCircle2 className="h-3.5 w-3.5" />
                        Sign & Close Encounter
                      </Button>
                    )}
                  </div>
                </CardHeader>
                {detail.allergies.length > 0 && (
                  <CardContent className="pt-0">
                    <Alert variant="error" title="Active Patient Allergies">
                      {detail.allergies.map((a) => `${a.allergen} (${a.severity})`).join(', ')}
                    </Alert>
                  </CardContent>
                )}
              </Card>

              {/* Clinical SOAP Notes + Immutability & Amendments */}
              <Card>
                <CardHeader><CardTitle>SOAP Clinical Documentation</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                  {detail.notes.map((note) => (
                    <div key={note.id} className="rounded-[6px] border border-[#E2E8F0] p-4 space-y-2 text-[13px]">
                      <div className="flex items-center justify-between gap-2">
                        <div className="flex items-center gap-2 font-semibold">
                          <span className="capitalize">{note.note_type} v{note.version}</span>
                          {note.status === 'signed' && <Lock className="h-3.5 w-3.5 text-[#15803D]" aria-hidden="true" />}
                        </div>
                        <div className="flex items-center gap-2">
                          <StatusBadge label={note.status} tone={statusToneFromValue(note.status)} />
                          {canSign && note.status === 'draft' && (
                            <Button size="sm" onClick={() => signNoteMutation.mutate(note.id)}>
                              Sign Note
                            </Button>
                          )}
                          {canSign && note.status === 'signed' && (
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => {
                                setAmendTarget(note);
                                setAmendForm({ amendment_reason: '', plan: note.plan || '' });
                              }}
                            >
                              <FilePenLine className="h-3.5 w-3.5" />
                              Amend
                            </Button>
                          )}
                        </div>
                      </div>
                      {note.amendment_reason && <Alert variant="info">Amendment Reason: {note.amendment_reason}</Alert>}
                      {note.subjective && <div><strong>Subjective:</strong> {note.subjective}</div>}
                      {note.objective && <div><strong>Objective:</strong> {note.objective}</div>}
                      {note.assessment && <div><strong>Assessment:</strong> {note.assessment}</div>}
                      {note.plan && <div><strong>Plan:</strong> {note.plan}</div>}
                    </div>
                  ))}

                  {hasPermission('clinical.emr.manage') && (
                    <div className="border-t border-[#E2E8F0] pt-4 space-y-3">
                      <div className="text-[13px] font-semibold">New SOAP Note Draft</div>
                      <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Subjective" htmlFor="soap-s"><Textarea id="soap-s" rows={2} value={soapForm.subjective} onChange={(e) => setSoapForm((f) => ({ ...f, subjective: e.target.value }))} /></FormField>
                        <FormField label="Objective" htmlFor="soap-o"><Textarea id="soap-o" rows={2} value={soapForm.objective} onChange={(e) => setSoapForm((f) => ({ ...f, objective: e.target.value }))} /></FormField>
                        <FormField label="Assessment" htmlFor="soap-a"><Textarea id="soap-a" rows={2} value={soapForm.assessment} onChange={(e) => setSoapForm((f) => ({ ...f, assessment: e.target.value }))} /></FormField>
                        <FormField label="Plan" htmlFor="soap-p"><Textarea id="soap-p" rows={2} value={soapForm.plan} onChange={(e) => setSoapForm((f) => ({ ...f, plan: e.target.value }))} /></FormField>
                      </div>
                      <Button size="sm" onClick={() => addNoteMutation.mutate()} loading={addNoteMutation.isPending}>
                        Save SOAP Draft
                      </Button>
                    </div>
                  )}
                </CardContent>
              </Card>

              {/* Clinical Orders */}
              <Card>
                <CardHeader><CardTitle>Investigation, Prescription & Referral Orders</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                  <div className="space-y-2">
                    {detail.orders.map((ord) => (
                      <div key={ord.id} className="flex items-center justify-between rounded border border-[#E2E8F0] px-3 py-2 text-[13px]">
                        <div>
                          <span className="capitalize font-semibold">{ord.order_type}:</span> {ord.summary}
                        </div>
                        <StatusBadge label={ord.priority} tone={ord.priority === 'stat' ? 'error' : 'info'} />
                      </div>
                    ))}
                  </div>
                  {canManage && (
                    <div className="flex flex-wrap items-end gap-2 border-t border-[#E2E8F0] pt-3">
                      <SelectNative
                        aria-label="Order type"
                        value={orderForm.order_type}
                        onChange={(e) => setOrderForm((f) => ({ ...f, order_type: e.target.value }))}
                        className="w-40"
                      >
                        <option value="laboratory">Laboratory</option>
                        <option value="radiology">Radiology</option>
                        <option value="prescription">Prescription</option>
                        <option value="referral">Referral</option>
                      </SelectNative>
                      <Input
                        aria-label="Order summary"
                        placeholder="e.g. CBC, Chest PA X-Ray"
                        value={orderForm.summary}
                        onChange={(e) => setOrderForm((f) => ({ ...f, summary: e.target.value }))}
                        className="flex-1 min-w-[200px]"
                      />
                      <Button size="sm" disabled={orderForm.summary.trim().length < 2} onClick={() => addOrderMutation.mutate()}>
                        Place Order
                      </Button>
                    </div>
                  )}
                </CardContent>
              </Card>
            </>
          ) : null}
        </div>
      </div>

      {/* Start Encounter Drawer */}
      <Drawer
        open={startOpen}
        onOpenChange={setStartOpen}
        title="Start Outpatient Encounter"
        footer={
          <>
            <Button variant="outline" onClick={() => setStartOpen(false)}>Cancel</Button>
            <Button
              disabled={!startForm.patient_id || !startForm.doctor_id}
              loading={startEncounterMutation.isPending}
              onClick={() => startEncounterMutation.mutate(startForm)}
            >
              Start Encounter
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Branch" htmlFor="en-br" required>
            <SelectNative id="en-br" value={startForm.branch_id} onChange={(e) => setStartForm((f) => ({ ...f, branch_id: e.target.value }))}>
              {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Patient" htmlFor="en-pt" required>
            <SelectNative id="en-pt" value={startForm.patient_id} onChange={(e) => setStartForm((f) => ({ ...f, patient_id: e.target.value }))}>
              <option value="">Select patient...</option>
              {(patientsQuery.data?.data ?? []).map((p) => (
                <option key={p.id} value={p.id}>{p.patient_code} — {p.full_name}</option>
              ))}
            </SelectNative>
          </FormField>
          <FormField label="Attending Doctor" htmlFor="en-dr" required>
            <SelectNative id="en-dr" value={startForm.doctor_id} onChange={(e) => setStartForm((f) => ({ ...f, doctor_id: e.target.value }))}>
              <option value="">Select doctor...</option>
              {(doctorsQuery.data?.data ?? []).map((d) => (
                <option key={d.id} value={d.id}>{d.full_name}</option>
              ))}
            </SelectNative>
          </FormField>
          <FormField label="Chief Complaint" htmlFor="en-cc">
            <Textarea id="en-cc" value={startForm.chief_complaint} onChange={(e) => setStartForm((f) => ({ ...f, chief_complaint: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>

      {/* Versioned Amendment Drawer */}
      <Drawer
        open={Boolean(amendTarget)}
        onOpenChange={(o) => !o && setAmendTarget(null)}
        title={`Amend Signed Note (v${amendTarget?.version ?? 1})`}
        description="Signed clinical notes are immutable; submitting records a new versioned amendment preserving the original note."
        footer={
          <>
            <Button variant="outline" onClick={() => setAmendTarget(null)}>Cancel</Button>
            <Button
              disabled={amendForm.amendment_reason.trim().length < 5}
              loading={amendNoteMutation.isPending}
              onClick={() => amendNoteMutation.mutate()}
            >
              Sign Amendment
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Amendment Reason" htmlFor="am-rsn" required>
            <Textarea
              id="am-rsn"
              value={amendForm.amendment_reason}
              onChange={(e) => setAmendForm((f) => ({ ...f, amendment_reason: e.target.value }))}
              placeholder="Explain clinical correction or addendum..."
            />
          </FormField>
          <FormField label="Updated Plan / Addendum" htmlFor="am-pln">
            <Textarea
              id="am-pln"
              rows={4}
              value={amendForm.plan}
              onChange={(e) => setAmendForm((f) => ({ ...f, plan: e.target.value }))}
            />
          </FormField>
        </div>
      </Drawer>
    </div>
  );
}
