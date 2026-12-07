import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRightLeft, BedDouble, CheckCircle2, FilePenLine, Lock, Pill, Plus } from 'lucide-react';
import type { AdmissionSummary, IpdProgressNote, MedicationAdministrationItem, NursingCareItem } from '@hms/shared-types';
import {
  Alert,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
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

export function InpatientAdtPage({ initialAdmissionId }: { initialAdmissionId?: string | null }) {
  const { user, hasPermission, branchId } = useAuth();
  const canManageAdt = hasPermission('ipd.admissions.manage');
  const canNoteManage = hasPermission('ipd.notes.manage');
  const canNoteSign = hasPermission('ipd.notes.sign');
  const canMarView = hasPermission('nursing.mar.view');
  const canMarAdmin = hasPermission('nursing.mar.administer');
  const canCareManage = hasPermission('nursing.care.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const branches = user?.branches ?? [];
  const [selectedId, setSelectedId] = React.useState<string | null>(initialAdmissionId ?? null);
  const [statusFilter, setStatusFilter] = React.useState('');

  React.useEffect(() => {
    if (initialAdmissionId) setSelectedId(initialAdmissionId);
  }, [initialAdmissionId]);

  const [requestOpen, setRequestOpen] = React.useState(false);
  const [reqForm, setReqForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    patient_id: '',
    attending_doctor_id: '',
    admission_type: 'elective',
    admission_reason: '',
    provisional_diagnosis: '',
  });

  const [bedModalMode, setBedModalMode] = React.useState<'admit' | 'transfer' | null>(null);
  const [selectedBedId, setSelectedBedId] = React.useState('');
  const [transferReason, setTransferReason] = React.useState('');

  const [dischargeOpen, setDischargeOpen] = React.useState(false);
  const [dischargeForm, setDischargeForm] = React.useState({
    discharge_type: 'normal',
    discharge_summary: '',
    discharge_instructions: '',
  });

  const [noteForm, setNoteForm] = React.useState({ clinical_findings: '', care_plan: '' });
  const [amendTarget, setAmendTarget] = React.useState<IpdProgressNote | null>(null);
  const [amendForm, setAmendForm] = React.useState({ amendment_reason: '', care_plan: '' });

  const [marDrawer, setMarDrawer] = React.useState(false);
  const [marForm, setMarForm] = React.useState({
    medication_name: '',
    dose: '',
    route: 'oral',
    frequency: 'BID',
    scheduled_for: new Date().toISOString().slice(0, 16),
  });
  const [holdTarget, setHoldTarget] = React.useState<MedicationAdministrationItem | null>(null);
  const [holdReason, setHoldReason] = React.useState('');

  const [careDrawer, setCareDrawer] = React.useState(false);
  const [careForm, setCareForm] = React.useState({
    entry_type: 'intake_output',
    shift: 'morning',
    intake_ml: '500',
    output_ml: '400',
    fluid_type: 'Normal Saline IV',
    summary: '',
    incoming_nurse_name: '',
  });

  const listQuery = useQuery({
    queryKey: ['ipd-admissions', statusFilter, branchId],
    queryFn: () => apiClient.ipd.admissions({ status: statusFilter || undefined, branch_id: branchId || undefined, per_page: 50 }),
  });

  React.useEffect(() => {
    const first = listQuery.data?.data?.[0];
    if (!selectedId && first) setSelectedId(first.id);
  }, [listQuery.data, selectedId]);

  const detailQuery = useQuery({
    queryKey: ['ipd-admission-detail', selectedId],
    queryFn: () => apiClient.ipd.getAdmission(selectedId!),
    enabled: Boolean(selectedId),
  });

  const boardQuery = useQuery({
    queryKey: ['wards-board-available'],
    queryFn: () => apiClient.wards.board(),
    enabled: Boolean(bedModalMode || requestOpen),
  });

  const patientsQuery = useQuery({
    queryKey: ['patients-dropdown'],
    queryFn: () => apiClient.patients.list({ per_page: 100 }),
    enabled: requestOpen,
  });

  const doctorsQuery = useQuery({
    queryKey: ['doctors-dropdown'],
    queryFn: () => apiClient.doctors.list({ per_page: 100 }),
    enabled: requestOpen,
  });

  const invalidateAdmission = async () => {
    await qc.invalidateQueries({ queryKey: ['ipd-admissions'] });
    await qc.invalidateQueries({ queryKey: ['ipd-admission-detail', selectedId] });
    await qc.invalidateQueries({ queryKey: ['wards-board'] });
  };

  const requestMutation = useMutation({
    mutationFn: () => apiClient.ipd.createAdmission({ ...reqForm, branch_id: reqForm.branch_id || branches[0]?.id }),
    onSuccess: async (res) => {
      setRequestOpen(false);
      setSelectedId(res.data.id);
      await invalidateAdmission();
      pushToast({ title: `Admission ${res.data.admission_number} requested`, tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Unable to request admission', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const actionMutation = useMutation({
    mutationFn: async (action: 'approve' | 'request_discharge' | 'clear_discharge') => {
      if (action === 'approve') return apiClient.ipd.approve(selectedId!);
      if (action === 'request_discharge') return apiClient.ipd.requestDischarge(selectedId!);
      return apiClient.ipd.clearDischarge(selectedId!);
    },
    onSuccess: async () => {
      await invalidateAdmission();
      pushToast({ title: 'ADT status updated', tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'ADT transition failed', description: e instanceof Error ? e.message : 'Conflict', tone: 'error' }),
  });

  const bedActionMutation = useMutation({
    mutationFn: () => {
      if (bedModalMode === 'admit') {
        return apiClient.ipd.admit(selectedId!, { bed_id: selectedBedId });
      }
      return apiClient.ipd.transfer(selectedId!, { to_bed_id: selectedBedId, reason: transferReason });
    },
    onSuccess: async () => {
      setBedModalMode(null);
      setSelectedBedId('');
      setTransferReason('');
      await invalidateAdmission();
      pushToast({ title: bedModalMode === 'admit' ? 'Patient admitted & bed allocated' : 'Bed transfer completed', tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Bed allocation conflict', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const dischargeMutation = useMutation({
    mutationFn: () => apiClient.ipd.discharge(selectedId!, dischargeForm),
    onSuccess: async () => {
      setDischargeOpen(false);
      await invalidateAdmission();
      pushToast({ title: 'Patient discharged & bed released to cleaning', tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Discharge failed', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const addNoteMutation = useMutation({
    mutationFn: () => apiClient.ipd.addNote(selectedId!, noteForm),
    onSuccess: async () => {
      setNoteForm({ clinical_findings: '', care_plan: '' });
      await invalidateAdmission();
      pushToast({ title: 'Ward round note draft saved', tone: 'success' });
    },
  });

  const signNoteMutation = useMutation({
    mutationFn: (id: string) => apiClient.ipd.signNote(id),
    onSuccess: async () => {
      await invalidateAdmission();
      pushToast({ title: 'IPD note signed & locked', tone: 'success' });
    },
  });

  const amendNoteMutation = useMutation({
    mutationFn: () => apiClient.ipd.amendNote(amendTarget!.id, amendForm),
    onSuccess: async () => {
      setAmendTarget(null);
      await invalidateAdmission();
      pushToast({ title: 'Signed IPD amendment recorded', tone: 'success' });
    },
  });

  const scheduleMarMutation = useMutation({
    mutationFn: () =>
      apiClient.nursing.scheduleMar(selectedId!, {
        ...marForm,
        scheduled_for: new Date(marForm.scheduled_for).toISOString(),
      }),
    onSuccess: async () => {
      setMarDrawer(false);
      setMarForm((s) => ({ ...s, medication_name: '', dose: '' }));
      await invalidateAdmission();
      pushToast({ title: 'Medication scheduled on MAR', tone: 'success' });
    },
  });

  const recordMarMutation = useMutation({
    mutationFn: ({ marId, status, reason }: { marId: string; status: string; reason?: string }) =>
      apiClient.nursing.recordMar(marId, { status, hold_or_refusal_reason: reason }),
    onSuccess: async () => {
      setHoldTarget(null);
      setHoldReason('');
      await invalidateAdmission();
      pushToast({ title: 'MAR dose recorded', tone: 'success' });
    },
  });

  const addCareMutation = useMutation({
    mutationFn: () =>
      apiClient.nursing.addCareEntry(selectedId!, {
        entry_type: careForm.entry_type,
        shift: careForm.shift,
        intake_ml: careForm.intake_ml ? Number(careForm.intake_ml) : null,
        output_ml: careForm.output_ml ? Number(careForm.output_ml) : null,
        fluid_type: careForm.fluid_type || null,
        summary: careForm.summary,
        incoming_nurse_name: careForm.incoming_nurse_name || null,
      }),
    onSuccess: async () => {
      setCareDrawer(false);
      setCareForm((s) => ({ ...s, summary: '' }));
      await invalidateAdmission();
      pushToast({ title: 'Nursing care entry saved', tone: 'success' });
    },
  });

  const ackHandoverMutation = useMutation({
    mutationFn: (entryId: string) => apiClient.nursing.acknowledgeHandover(entryId),
    onSuccess: async () => {
      await invalidateAdmission();
      pushToast({ title: 'Shift handover acknowledged', tone: 'success' });
    },
  });

  const availableBeds = React.useMemo(() => {
    const wards = boardQuery.data?.data.wards ?? [];
    return wards.flatMap((w) =>
      w.rooms.flatMap((r) =>
        r.beds.filter((b) => b.status === 'available').map((b) => ({
          id: b.id,
          label: `${w.code} · Room ${r.room_number} · Bed ${b.bed_number} (${r.currency} ${r.daily_rate}/day)`,
        }))
      )
    );
  }, [boardQuery.data]);

  if (listQuery.isLoading) return <Skeleton className="h-96 w-full" />;
  if (listQuery.isError) return <ErrorState message="Unable to load inpatient admissions." onRetry={() => void listQuery.refetch()} />;

  const admissions = listQuery.data?.data ?? [];
  const detail = detailQuery.data?.data;

  return (
    <div className="space-y-6">
      <PageHeader
        breadcrumbs={[{ label: 'Inpatient & Acute Care' }, { label: 'Inpatient & ADT' }]}
        title="Inpatient Department (IPD) & ADT Workbench"
        description="Manage admission requests, atomic bed allocation, bed transfers, discharge clearance, ward round notes, MAR, and nursing handover."
        actions={
          canManageAdt && (
            <Button
              onClick={() => {
                setReqForm((s) => ({ ...s, branch_id: branchId || branches[0]?.id || '' }));
                setRequestOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              Request Admission
            </Button>
          )
        }
      />

      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-3">
          <SelectNative aria-label="Filter admissions" value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)}>
            <option value="">All Admission Statuses</option>
            <option value="requested">Requested</option>
            <option value="approved">Approved</option>
            <option value="admitted">Admitted</option>
            <option value="transferred">Transferred</option>
            <option value="discharge_requested">Discharge Requested</option>
            <option value="cleared">Cleared</option>
            <option value="discharged">Discharged</option>
          </SelectNative>

          <Card>
            <CardHeader><CardTitle>Admissions Census ({admissions.length})</CardTitle></CardHeader>
            <CardContent className="space-y-2">
              {admissions.length === 0 ? (
                <EmptyState title="No admissions" description="Create an admission request or convert an ED triage case." />
              ) : (
                admissions.map((adm: AdmissionSummary) => (
                  <button
                    key={adm.id}
                    type="button"
                    onClick={() => setSelectedId(adm.id)}
                    className={`w-full rounded-[6px] border p-3 text-left text-[13px] cursor-pointer ${
                      selectedId === adm.id ? 'border-[#2563EB] bg-[#EFF6FF]' : 'border-[#E2E8F0] hover:bg-[#F8FAFC]'
                    }`}
                  >
                    <div className="flex items-center justify-between gap-2">
                      <span className="font-mono font-semibold text-[#0F172A]">{adm.admission_number}</span>
                      <StatusBadge label={adm.status} tone={statusToneFromValue(adm.status)} />
                    </div>
                    <div className="mt-1 font-medium text-[#0F172A]">{adm.patient_name}</div>
                    <div className="text-[12px] text-[#64748B]">
                      {adm.current_ward_name ? `${adm.current_ward_name} · Bed ${adm.current_bed_number}` : 'Awaiting bed allocation'}
                    </div>
                  </button>
                ))
              )}
            </CardContent>
          </Card>
        </div>

        <div className="lg:col-span-2 space-y-4">
          {!selectedId ? (
            <Card><CardContent className="p-8 text-center text-[14px] text-[#64748B]">Select an admission from the left census.</CardContent></Card>
          ) : detailQuery.isLoading ? (
            <Skeleton className="h-96 w-full" />
          ) : detail ? (
            <>
              <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                  <div>
                    <div className="flex flex-wrap items-center gap-2">
                      <CardTitle>{detail.admission_number} — {detail.patient_name}</CardTitle>
                      <StatusBadge label={detail.status} tone={statusToneFromValue(detail.status)} />
                    </div>
                    <div className="mt-1 text-[12px] text-[#475569]">
                      Code: <span className="font-mono">{detail.patient_code}</span> • Attending: {detail.attending_doctor_name} • {detail.current_ward_name ? `${detail.current_ward_name} (Bed ${detail.current_bed_number})` : 'Unassigned Bed'}
                    </div>
                    <div className="mt-1 text-[13px] text-[#0F172A]">{detail.admission_reason}</div>
                  </div>
                  {canManageAdt && (
                    <div className="flex flex-wrap gap-2">
                      {detail.status === 'requested' && (
                        <Button size="sm" variant="outline" onClick={() => actionMutation.mutate('approve')}>Approve</Button>
                      )}
                      {(detail.status === 'requested' || detail.status === 'approved') && (
                        <Button size="sm" onClick={() => setBedModalMode('admit')}>
                          <BedDouble className="h-3.5 w-3.5" aria-hidden="true" />
                          Admit & Allocate Bed
                        </Button>
                      )}
                      {(detail.status === 'admitted' || detail.status === 'transferred') && (
                        <>
                          <Button size="sm" variant="outline" onClick={() => setBedModalMode('transfer')}>
                            <ArrowRightLeft className="h-3.5 w-3.5" aria-hidden="true" />
                            Transfer Bed
                          </Button>
                          <Button size="sm" variant="outline" onClick={() => actionMutation.mutate('request_discharge')}>
                            Request Discharge
                          </Button>
                        </>
                      )}
                      {detail.status === 'discharge_requested' && (
                        <Button size="sm" onClick={() => actionMutation.mutate('clear_discharge')}>Clear for Discharge</Button>
                      )}
                      {detail.status === 'cleared' && (
                        <Button size="sm" onClick={() => setDischargeOpen(true)}>Complete Discharge</Button>
                      )}
                    </div>
                  )}
                </CardHeader>
                {detail.allergies.length > 0 && (
                  <CardContent className="pt-0">
                    <Alert variant="error" title="Active Patient Allergies">
                      {detail.allergies.map((a) => `${a.allergen} (${a.severity})`).join(', ')}
                    </Alert>
                  </CardContent>
                )}
              </Card>

              <Tabs defaultValue="rounds">
                <TabsList>
                  <TabsTrigger value="rounds">Ward Rounds & ADT History</TabsTrigger>
                  {canMarView && <TabsTrigger value="mar">Medication Administration (MAR)</TabsTrigger>}
                  {canMarView && <TabsTrigger value="nursing">Nursing Care, I/O & Handover</TabsTrigger>}
                </TabsList>

                <TabsContent value="rounds" className="pt-4 space-y-4">
                  <Card>
                    <CardHeader><CardTitle>Immutable Bed Movement & Transfer Log</CardTitle></CardHeader>
                    <CardContent className="space-y-2 text-[13px]">
                      {detail.transfers.length === 0 ? (
                        <p className="text-[#64748B]">No bed movements recorded yet.</p>
                      ) : (
                        detail.transfers.map((t) => (
                          <div key={t.id} className="flex items-center justify-between rounded border border-[#E2E8F0] px-3 py-2">
                            <div>
                              <span className="capitalize font-semibold">{t.movement_type}</span>
                              {t.from_bed_number ? ` from ${t.from_bed_number}` : ''}
                              {t.to_bed_number ? ` → ${t.to_bed_number}` : ''}
                              {t.reason ? ` • ${t.reason}` : ''}
                            </div>
                            <div className="text-[11px] text-[#64748B] tabular-nums">{t.transferred_by_name} · {new Date(t.transferred_at).toLocaleString()}</div>
                          </div>
                        ))
                      )}
                    </CardContent>
                  </Card>

                  <Card>
                    <CardHeader><CardTitle>IPD Ward Round Progress Notes</CardTitle></CardHeader>
                    <CardContent className="space-y-3">
                      {detail.notes.map((n: IpdProgressNote) => (
                        <div key={n.id} className="rounded-[6px] border border-[#E2E8F0] p-3.5 space-y-2 text-[13px]">
                          <div className="flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2 font-semibold">
                              <span className="capitalize">{n.note_type.replace('_', ' ')} v{n.version}</span>
                              {n.status === 'signed' && <Lock className="h-3.5 w-3.5 text-[#15803D]" aria-hidden="true" />}
                            </div>
                            <div className="flex items-center gap-2">
                              <StatusBadge label={n.status} tone={statusToneFromValue(n.status)} />
                              {canNoteSign && n.status === 'draft' && (
                                <Button size="sm" onClick={() => signNoteMutation.mutate(n.id)}>Sign IPD Note</Button>
                              )}
                              {canNoteSign && n.status === 'signed' && (
                                <Button size="sm" variant="outline" onClick={() => { setAmendTarget(n); setAmendForm({ amendment_reason: '', care_plan: n.care_plan || '' }); }}>
                                  <FilePenLine className="h-3.5 w-3.5" aria-hidden="true" /> Amend
                                </Button>
                              )}
                            </div>
                          </div>
                          {n.amendment_reason && <Alert variant="info">Amendment Reason: {n.amendment_reason}</Alert>}
                          {n.clinical_findings && <div><strong>Findings:</strong> {n.clinical_findings}</div>}
                          {n.care_plan && <div><strong>Care Plan:</strong> {n.care_plan}</div>}
                        </div>
                      ))}

                      {canNoteManage && (
                        <div className="border-t border-[#E2E8F0] pt-3 space-y-3">
                          <FormField label="Clinical Findings" htmlFor="ipd-find">
                            <Textarea id="ipd-find" rows={2} value={noteForm.clinical_findings} onChange={(e) => setNoteForm((s) => ({ ...s, clinical_findings: e.target.value }))} />
                          </FormField>
                          <FormField label="Inpatient Care Plan" htmlFor="ipd-plan">
                            <Textarea id="ipd-plan" rows={2} value={noteForm.care_plan} onChange={(e) => setNoteForm((s) => ({ ...s, care_plan: e.target.value }))} />
                          </FormField>
                          <Button size="sm" disabled={noteForm.clinical_findings.trim().length < 3} loading={addNoteMutation.isPending} onClick={() => addNoteMutation.mutate()}>
                            Save Ward Round Draft
                          </Button>
                        </div>
                      )}
                    </CardContent>
                  </Card>
                </TabsContent>

                {canMarView && (
                  <TabsContent value="mar" className="pt-4 space-y-3">
                    {(canMarAdmin || canNoteManage) && (
                      <div className="flex justify-end">
                        <Button size="sm" onClick={() => setMarDrawer(true)}>
                          <Pill className="h-4 w-4" aria-hidden="true" /> Schedule MAR Dose
                        </Button>
                      </div>
                    )}
                    <Card>
                      <CardContent className="p-0 overflow-x-auto">
                        <table className="w-full text-left text-[13px]">
                          <thead className="border-b border-[#E2E8F0] bg-[#F8FAFC] text-[12px] font-semibold uppercase text-[#475569]">
                            <tr>
                              <th className="px-4 py-2.5">Medication</th>
                              <th className="px-4 py-2.5">Route / Freq</th>
                              <th className="px-4 py-2.5">Scheduled</th>
                              <th className="px-4 py-2.5">Status</th>
                              <th className="px-4 py-2.5">MAR Actions</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-[#E2E8F0]">
                            {detail.medication_administrations.map((m) => (
                              <tr key={m.id}>
                                <td className="px-4 py-3 font-medium">{m.medication_name} <span className="text-[#64748B]">({m.dose})</span></td>
                                <td className="px-4 py-3 uppercase text-[12px] text-[#475569]">{m.route} · {m.frequency}</td>
                                <td className="px-4 py-3 tabular-nums text-[12px]">{new Date(m.scheduled_for).toLocaleString()}</td>
                                <td className="px-4 py-3">
                                  <StatusBadge label={m.status} tone={statusToneFromValue(m.status)} />
                                  {m.hold_or_refusal_reason && <div className="text-[11px] text-[#B45309] mt-0.5">{m.hold_or_refusal_reason}</div>}
                                </td>
                                <td className="px-4 py-3">
                                  {canMarAdmin && m.status === 'scheduled' && (
                                    <div className="flex gap-1.5">
                                      <Button size="sm" onClick={() => recordMarMutation.mutate({ marId: m.id, status: 'administered' })}>Administer</Button>
                                      <Button size="sm" variant="outline" onClick={() => setHoldTarget(m)}>Hold</Button>
                                    </div>
                                  )}
                                  {m.administered_by_name && <span className="text-[11px] text-[#64748B]">{m.administered_by_name}</span>}
                                </td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </CardContent>
                    </Card>
                  </TabsContent>
                )}

                {canMarView && (
                  <TabsContent value="nursing" className="pt-4 space-y-3">
                    {canCareManage && (
                      <div className="flex justify-end">
                        <Button size="sm" onClick={() => setCareDrawer(true)}>
                          <Plus className="h-4 w-4" aria-hidden="true" /> Record Nursing / Handover / I&O
                        </Button>
                      </div>
                    )}
                    <div className="space-y-2">
                      {detail.nursing_care_entries.map((entry: NursingCareItem) => (
                        <Card key={entry.id}>
                          <CardContent className="p-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between text-[13px]">
                            <div>
                              <div className="flex items-center gap-2">
                                <StatusBadge label={entry.entry_type.replace('_', ' ')} tone="info" />
                                {entry.shift && <span className="capitalize text-[12px] text-[#64748B]">{entry.shift} shift</span>}
                              </div>
                              <div className="mt-1 font-medium text-[#0F172A]">{entry.summary}</div>
                              {(entry.intake_ml !== null || entry.output_ml !== null) && (
                                <div className="text-[12px] text-[#475569] tabular-nums">
                                  Intake: {entry.intake_ml ?? 0} mL • Output: {entry.output_ml ?? 0} mL {entry.fluid_type ? `(${entry.fluid_type})` : ''}
                                </div>
                              )}
                              <div className="text-[11px] text-[#64748B] mt-0.5">
                                Recorded by {entry.recorded_by_name} · {new Date(entry.recorded_at).toLocaleString()}
                              </div>
                            </div>
                            <div className="shrink-0">
                              {entry.entry_type === 'shift_handover' && (
                                entry.acknowledged_at ? (
                                  <StatusBadge label={`Ack by ${entry.acknowledged_by_name}`} tone="success" />
                                ) : canCareManage ? (
                                  <Button size="sm" variant="outline" onClick={() => ackHandoverMutation.mutate(entry.id)}>
                                    <CheckCircle2 className="h-3.5 w-3.5 text-[#15803D]" aria-hidden="true" /> Acknowledge Handover
                                  </Button>
                                ) : null
                              )}
                            </div>
                          </CardContent>
                        </Card>
                      ))}
                    </div>
                  </TabsContent>
                )}
              </Tabs>
            </>
          ) : null}
        </div>
      </div>

      <Drawer
        open={requestOpen}
        onOpenChange={setRequestOpen}
        title="Request Inpatient Admission"
        footer={
          <>
            <Button variant="outline" onClick={() => setRequestOpen(false)}>Cancel</Button>
            <Button disabled={!reqForm.patient_id || !reqForm.attending_doctor_id || !reqForm.admission_reason} loading={requestMutation.isPending} onClick={() => requestMutation.mutate()}>
              Submit Admission Request
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Branch" htmlFor="adm-br" required>
            <SelectNative id="adm-br" value={reqForm.branch_id} onChange={(e) => setReqForm((f) => ({ ...f, branch_id: e.target.value }))}>
              {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Patient" htmlFor="adm-pt" required>
            <SelectNative id="adm-pt" value={reqForm.patient_id} onChange={(e) => setReqForm((f) => ({ ...f, patient_id: e.target.value }))}>
              <option value="">Select patient...</option>
              {(patientsQuery.data?.data ?? []).map((p) => <option key={p.id} value={p.id}>{p.patient_code} — {p.full_name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Attending Doctor" htmlFor="adm-dr" required>
            <SelectNative id="adm-dr" value={reqForm.attending_doctor_id} onChange={(e) => setReqForm((f) => ({ ...f, attending_doctor_id: e.target.value }))}>
              <option value="">Select doctor...</option>
              {(doctorsQuery.data?.data ?? []).map((d) => <option key={d.id} value={d.id}>{d.full_name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Admission Type" htmlFor="adm-tp">
            <SelectNative id="adm-tp" value={reqForm.admission_type} onChange={(e) => setReqForm((f) => ({ ...f, admission_type: e.target.value }))}>
              <option value="elective">Elective</option>
              <option value="emergency">Emergency</option>
              <option value="icu_direct">ICU Direct</option>
              <option value="maternity">Maternity</option>
            </SelectNative>
          </FormField>
          <FormField label="Admission Reason" htmlFor="adm-rsn" required>
            <Textarea id="adm-rsn" value={reqForm.admission_reason} onChange={(e) => setReqForm((f) => ({ ...f, admission_reason: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>

      <Drawer
        open={Boolean(bedModalMode)}
        onOpenChange={(o) => !o && setBedModalMode(null)}
        title={bedModalMode === 'admit' ? 'Admit & Allocate Bed' : 'Transfer Inpatient to Another Bed'}
        footer={
          <>
            <Button variant="outline" onClick={() => setBedModalMode(null)}>Cancel</Button>
            <Button
              key={bedModalMode || 'bed-action'}
              disabled={!selectedBedId || (bedModalMode === 'transfer' && transferReason.trim().length < 3)}
              loading={bedActionMutation.isPending}
              onClick={() => bedActionMutation.mutate()}
            >
              {bedModalMode === 'admit' ? 'Confirm Admission & Occupy Bed' : 'Confirm Bed Transfer'}
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Available Bed" htmlFor="adt-bed" required>
            <SelectNative id="adt-bed" value={selectedBedId} onChange={(e) => setSelectedBedId(e.target.value)}>
              <option value="">Select available bed...</option>
              {availableBeds.map((b) => <option key={b.id} value={b.id}>{b.label}</option>)}
            </SelectNative>
          </FormField>
          {bedModalMode === 'transfer' && (
            <FormField label="Clinical Reason for Transfer" htmlFor="adt-tr-rsn" required>
              <Input id="adt-tr-rsn" value={transferReason} onChange={(e) => setTransferReason(e.target.value)} />
            </FormField>
          )}
        </div>
      </Drawer>

      <Drawer
        open={dischargeOpen}
        onOpenChange={setDischargeOpen}
        title="Complete Inpatient Discharge"
        footer={
          <>
            <Button variant="outline" onClick={() => setDischargeOpen(false)}>Cancel</Button>
            <Button disabled={dischargeForm.discharge_summary.trim().length < 5} loading={dischargeMutation.isPending} onClick={() => dischargeMutation.mutate()}>
              Finalize Discharge
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Discharge Disposition" htmlFor="dc-tp">
            <SelectNative id="dc-tp" value={dischargeForm.discharge_type} onChange={(e) => setDischargeForm((s) => ({ ...s, discharge_type: e.target.value }))}>
              <option value="normal">Normal / Home</option>
              <option value="referred">Referred</option>
              <option value="against_medical_advice">Against Medical Advice (AMA)</option>
            </SelectNative>
          </FormField>
          <FormField label="Discharge Summary" htmlFor="dc-sum" required>
            <Textarea id="dc-sum" rows={3} value={dischargeForm.discharge_summary} onChange={(e) => setDischargeForm((s) => ({ ...s, discharge_summary: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>

      <Drawer
        open={Boolean(amendTarget)}
        onOpenChange={(o) => !o && setAmendTarget(null)}
        title={`Amend Signed IPD Note (v${amendTarget?.version ?? 1})`}
        footer={
          <>
            <Button variant="outline" onClick={() => setAmendTarget(null)}>Cancel</Button>
            <Button disabled={amendForm.amendment_reason.trim().length < 5} loading={amendNoteMutation.isPending} onClick={() => amendNoteMutation.mutate()}>
              Sign IPD Amendment
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Amendment Reason" htmlFor="ipd-am-rsn" required>
            <Textarea id="ipd-am-rsn" value={amendForm.amendment_reason} onChange={(e) => setAmendForm((f) => ({ ...f, amendment_reason: e.target.value }))} />
          </FormField>
          <FormField label="Updated Care Plan" htmlFor="ipd-am-pln">
            <Textarea id="ipd-am-pln" rows={3} value={amendForm.care_plan} onChange={(e) => setAmendForm((f) => ({ ...f, care_plan: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>

      <Drawer
        open={marDrawer}
        onOpenChange={setMarDrawer}
        title="Schedule MAR Medication"
        footer={
          <>
            <Button variant="outline" onClick={() => setMarDrawer(false)}>Cancel</Button>
            <Button disabled={!marForm.medication_name || !marForm.dose} loading={scheduleMarMutation.isPending} onClick={() => scheduleMarMutation.mutate()}>
              Add to MAR
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Medication Name" htmlFor="mar-nm" required>
            <Input id="mar-nm" value={marForm.medication_name} onChange={(e) => setMarForm((s) => ({ ...s, medication_name: e.target.value }))} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Dose" htmlFor="mar-ds" required>
              <Input id="mar-ds" placeholder="500 mg" value={marForm.dose} onChange={(e) => setMarForm((s) => ({ ...s, dose: e.target.value }))} />
            </FormField>
            <FormField label="Route" htmlFor="mar-rt">
              <SelectNative id="mar-rt" value={marForm.route} onChange={(e) => setMarForm((s) => ({ ...s, route: e.target.value }))}>
                <option value="oral">Oral</option>
                <option value="iv">IV</option>
                <option value="im">IM</option>
                <option value="sc">SC</option>
              </SelectNative>
            </FormField>
          </div>
          <FormField label="Frequency" htmlFor="mar-fq">
            <Input id="mar-fq" value={marForm.frequency} onChange={(e) => setMarForm((s) => ({ ...s, frequency: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>

      <Drawer
        open={Boolean(holdTarget)}
        onOpenChange={(o) => !o && setHoldTarget(null)}
        title={`Hold Scheduled Dose (${holdTarget?.medication_name ?? ''})`}
        footer={
          <>
            <Button variant="outline" onClick={() => setHoldTarget(null)}>Cancel</Button>
            <Button disabled={holdReason.trim().length < 3} onClick={() => recordMarMutation.mutate({ marId: holdTarget!.id, status: 'held', reason: holdReason })}>
              Confirm Hold
            </Button>
          </>
        }
      >
        <FormField label="Clinical Hold Reason" htmlFor="hold-rsn" required>
          <Textarea id="hold-rsn" value={holdReason} onChange={(e) => setHoldReason(e.target.value)} />
        </FormField>
      </Drawer>

      <Drawer
        open={careDrawer}
        onOpenChange={setCareDrawer}
        title="Record Nursing Care / Fluid I&O / Handover"
        footer={
          <>
            <Button variant="outline" onClick={() => setCareDrawer(false)}>Cancel</Button>
            <Button disabled={careForm.summary.trim().length < 3} loading={addCareMutation.isPending} onClick={() => addCareMutation.mutate()}>
              Save Entry
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Entry Type" htmlFor="nc-tp">
              <SelectNative id="nc-tp" value={careForm.entry_type} onChange={(e) => setCareForm((s) => ({ ...s, entry_type: e.target.value }))}>
                <option value="intake_output">Fluid Intake / Output</option>
                <option value="shift_handover">Shift Handover</option>
                <option value="care_plan">Care Plan</option>
                <option value="nursing_assessment">Nursing Assessment</option>
              </SelectNative>
            </FormField>
            <FormField label="Shift" htmlFor="nc-sh">
              <SelectNative id="nc-sh" value={careForm.shift} onChange={(e) => setCareForm((s) => ({ ...s, shift: e.target.value }))}>
                <option value="morning">Morning</option>
                <option value="evening">Evening</option>
                <option value="night">Night</option>
              </SelectNative>
            </FormField>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Intake (mL)" htmlFor="nc-in"><Input id="nc-in" value={careForm.intake_ml} onChange={(e) => setCareForm((s) => ({ ...s, intake_ml: e.target.value }))} /></FormField>
            <FormField label="Output (mL)" htmlFor="nc-out"><Input id="nc-out" value={careForm.output_ml} onChange={(e) => setCareForm((s) => ({ ...s, output_ml: e.target.value }))} /></FormField>
          </div>
          <FormField label="Summary / Handover Note" htmlFor="nc-sum" required>
            <Textarea id="nc-sum" value={careForm.summary} onChange={(e) => setCareForm((s) => ({ ...s, summary: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>
    </div>
  );
}
