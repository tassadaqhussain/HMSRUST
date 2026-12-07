import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckSquare, Plus, Scissors } from 'lucide-react';
import type { OperationTheatreItem, SurgeryItem } from '@hms/shared-types';
import {
  Button,
  Card,
  CardContent,
  DataTable,
  Dialog,
  DialogContent,
  Drawer,
  FormField,
  Input,
  PageHeader,
  SelectNative,
  StatusBadge,
  statusToneFromValue,
  Textarea,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function OperationTheatrePage() {
  const { user, hasPermission, branchId } = useAuth();
  const canManageTheatres = hasPermission('ot.theatres.manage');
  const canSchedule = hasPermission('ot.surgeries.schedule');
  const canPerform = hasPermission('ot.surgeries.perform');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const branches = user?.branches ?? [];
  const [page, setPage] = React.useState(1);
  const [theatreDrawer, setTheatreDrawer] = React.useState(false);
  const [theatreForm, setTheatreForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    code: '',
    name: '',
    theatre_type: 'major',
  });

  const [schedDrawer, setSchedDrawer] = React.useState(false);
  const [schedForm, setSchedForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    operation_theatre_id: '',
    patient_id: '',
    lead_surgeon_id: '',
    procedure_name: '',
    pre_op_diagnosis: '',
    priority: 'elective',
    scheduled_start: new Date(Date.now() + 86400000).toISOString().slice(0, 16),
    scheduled_end: new Date(Date.now() + 90000000).toISOString().slice(0, 16),
  });

  const [activeSurgery, setActiveSurgery] = React.useState<SurgeryItem | null>(null);
  const [opNotes, setOpNotes] = React.useState('');

  const theatresQuery = useQuery({
    queryKey: ['ot-theatres', branchId],
    queryFn: () => apiClient.ot.theatres({ branch_id: branchId || undefined }),
  });

  const surgeriesQuery = useQuery({
    queryKey: ['ot-surgeries', page],
    queryFn: () => apiClient.ot.surgeries({ page, per_page: 25 }),
  });

  const patientsQuery = useQuery({
    queryKey: ['patients-dropdown'],
    queryFn: () => apiClient.patients.list({ per_page: 100 }),
    enabled: schedDrawer,
  });

  const doctorsQuery = useQuery({
    queryKey: ['doctors-dropdown'],
    queryFn: () => apiClient.doctors.list({ per_page: 100 }),
    enabled: schedDrawer,
  });

  const invalidateOt = async () => {
    await qc.invalidateQueries({ queryKey: ['ot-theatres'] });
    await qc.invalidateQueries({ queryKey: ['ot-surgeries'] });
  };

  const createTheatreMutation = useMutation({
    mutationFn: () => apiClient.ot.createTheatre({ ...theatreForm, branch_id: theatreForm.branch_id || branches[0]?.id }),
    onSuccess: async () => {
      setTheatreDrawer(false);
      setTheatreForm((s) => ({ ...s, code: '', name: '' }));
      await invalidateOt();
      pushToast({ title: 'Operation theatre registered', tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Unable to create theatre', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const scheduleMutation = useMutation({
    mutationFn: () =>
      apiClient.ot.scheduleSurgery({
        ...schedForm,
        branch_id: schedForm.branch_id || branches[0]?.id,
        scheduled_start: new Date(schedForm.scheduled_start).toISOString(),
        scheduled_end: new Date(schedForm.scheduled_end).toISOString(),
      }),
    onSuccess: async (res) => {
      setSchedDrawer(false);
      setSchedForm((s) => ({ ...s, procedure_name: '', pre_op_diagnosis: '' }));
      await invalidateOt();
      pushToast({ title: `Scheduled ${res.data.surgery_number}`, tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Scheduling conflict', description: e instanceof Error ? e.message : 'Overlap', tone: 'error' }),
  });

  const checklistMutation = useMutation({
    mutationFn: ({ id, flags }: { id: string; flags: Record<string, boolean> }) =>
      apiClient.ot.updateChecklist(id, flags),
    onSuccess: async (res) => {
      setActiveSurgery(res.data);
      await invalidateOt();
      pushToast({ title: 'WHO Surgical Safety Checklist updated', tone: 'success' });
    },
  });

  const statusMutation = useMutation({
    mutationFn: ({ id, status, operative_notes }: { id: string; status: string; operative_notes?: string }) =>
      apiClient.ot.updateStatus(id, { status, operative_notes }),
    onSuccess: async (res) => {
      setActiveSurgery(res.data);
      await invalidateOt();
      pushToast({ title: `Surgery moved to ${res.data.status}`, tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Safety check required', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const theatres = theatresQuery.data?.data ?? [];

  return (
    <div className="space-y-5">
      <PageHeader
        breadcrumbs={[{ label: 'Inpatient & Acute Care' }, { label: 'Operation Theatre' }]}
        title="Operation Theatre (OT) & Surgical Safety"
        description="Conflict-locked OT scheduling, suite readiness status, WHO Surgical Safety Checklist verification, and operative documentation."
        actions={
          <div className="flex flex-wrap gap-2">
            {canManageTheatres && (
              <Button variant="outline" onClick={() => setTheatreDrawer(true)}>
                <Plus className="h-4 w-4" aria-hidden="true" />
                Add Theatre
              </Button>
            )}
            {canSchedule && (
              <Button
                onClick={() => {
                  setSchedForm((s) => ({
                    ...s,
                    branch_id: branchId || branches[0]?.id || '',
                    operation_theatre_id: theatres[0]?.id || '',
                  }));
                  setSchedDrawer(true);
                }}
              >
                <Scissors className="h-4 w-4" aria-hidden="true" />
                Schedule Surgery
              </Button>
            )}
          </div>
        }
      />

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {theatres.map((t: OperationTheatreItem) => (
          <Card key={t.id}>
            <CardContent className="p-4 flex items-center justify-between gap-2">
              <div>
                <div className="font-mono text-[13px] font-semibold text-[#0F172A]">{t.code}</div>
                <div className="text-[13px] text-[#475569]">{t.name}</div>
                <div className="text-[11px] capitalize text-[#64748B]">{t.theatre_type}</div>
              </div>
              <StatusBadge label={t.status} tone={statusToneFromValue(t.status)} />
            </CardContent>
          </Card>
        ))}
      </div>

      <DataTable<SurgeryItem>
        tableId="ot-surgeries"
        data={surgeriesQuery.data?.data ?? []}
        totalCount={surgeriesQuery.data?.total ?? 0}
        page={page}
        perPage={25}
        onPageChange={setPage}
        isLoading={surgeriesQuery.isLoading}
        columns={[
          { accessorKey: 'surgery_number', header: 'Case #' },
          {
            id: 'procedure',
            header: 'Procedure & Theatre',
            cell: ({ row }) => (
              <div>
                <div className="font-medium text-[#0F172A]">{row.original.procedure_name}</div>
                <div className="text-[12px] text-[#64748B]">{row.original.theatre_code} • {row.original.patient_name}</div>
              </div>
            ),
          },
          { accessorKey: 'lead_surgeon_name', header: 'Lead Surgeon' },
          {
            id: 'window',
            header: 'Scheduled (UTC)',
            cell: ({ row }) => <span className="tabular-nums text-[12px]">{new Date(row.original.scheduled_start).toLocaleString()}</span>,
          },
          {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />,
          },
          {
            id: 'actions',
            header: 'Safety & Workflow',
            cell: ({ row }) => (
              <Button
                size="sm"
                variant="outline"
                onClick={() => {
                  setActiveSurgery(row.original);
                  setOpNotes(row.original.operative_notes || '');
                }}
              >
                <CheckSquare className="h-3.5 w-3.5" aria-hidden="true" />
                WHO Checklist & Case
              </Button>
            ),
          },
        ]}
      />

      <Drawer
        open={theatreDrawer}
        onOpenChange={setTheatreDrawer}
        title="Register Operation Theatre"
        footer={
          <>
            <Button variant="outline" onClick={() => setTheatreDrawer(false)}>Cancel</Button>
            <Button disabled={!theatreForm.code || !theatreForm.name} loading={createTheatreMutation.isPending} onClick={() => createTheatreMutation.mutate()}>
              Save Theatre
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Branch" htmlFor="ot-br" required>
            <SelectNative id="ot-br" value={theatreForm.branch_id} onChange={(e) => setTheatreForm((s) => ({ ...s, branch_id: e.target.value }))}>
              {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </SelectNative>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Code" htmlFor="ot-cd" required>
              <Input id="ot-cd" placeholder="OT-03" value={theatreForm.code} onChange={(e) => setTheatreForm((s) => ({ ...s, code: e.target.value.toUpperCase() }))} />
            </FormField>
            <FormField label="Type" htmlFor="ot-tp">
              <SelectNative id="ot-tp" value={theatreForm.theatre_type} onChange={(e) => setTheatreForm((s) => ({ ...s, theatre_type: e.target.value }))}>
                <option value="major">Major</option>
                <option value="cardiac">Cardiac</option>
                <option value="orthopedic">Orthopedic</option>
                <option value="emergency">Emergency</option>
              </SelectNative>
            </FormField>
          </div>
          <FormField label="Theatre Name" htmlFor="ot-nm" required>
            <Input id="ot-nm" value={theatreForm.name} onChange={(e) => setTheatreForm((s) => ({ ...s, name: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>

      <Drawer
        open={schedDrawer}
        onOpenChange={setSchedDrawer}
        title="Schedule Surgical Case"
        footer={
          <>
            <Button variant="outline" onClick={() => setSchedDrawer(false)}>Cancel</Button>
            <Button disabled={!schedForm.operation_theatre_id || !schedForm.patient_id || !schedForm.lead_surgeon_id || !schedForm.procedure_name} loading={scheduleMutation.isPending} onClick={() => scheduleMutation.mutate()}>
              Confirm OT Booking
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Operation Theatre" htmlFor="sg-ot" required>
            <SelectNative id="sg-ot" value={schedForm.operation_theatre_id} onChange={(e) => setSchedForm((s) => ({ ...s, operation_theatre_id: e.target.value }))}>
              <option value="">Select theatre...</option>
              {theatres.map((t) => <option key={t.id} value={t.id}>{t.code} — {t.name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Patient" htmlFor="sg-pt" required>
            <SelectNative id="sg-pt" value={schedForm.patient_id} onChange={(e) => setSchedForm((s) => ({ ...s, patient_id: e.target.value }))}>
              <option value="">Select patient...</option>
              {(patientsQuery.data?.data ?? []).map((p) => <option key={p.id} value={p.id}>{p.patient_code} — {p.full_name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Lead Surgeon" htmlFor="sg-dr" required>
            <SelectNative id="sg-dr" value={schedForm.lead_surgeon_id} onChange={(e) => setSchedForm((s) => ({ ...s, lead_surgeon_id: e.target.value }))}>
              <option value="">Select surgeon...</option>
              {(doctorsQuery.data?.data ?? []).map((d) => <option key={d.id} value={d.id}>{d.full_name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Procedure Name" htmlFor="sg-pr" required>
            <Input id="sg-pr" value={schedForm.procedure_name} onChange={(e) => setSchedForm((s) => ({ ...s, procedure_name: e.target.value }))} />
          </FormField>
          <FormField label="Pre-Op Diagnosis" htmlFor="sg-dx" required>
            <Input id="sg-dx" value={schedForm.pre_op_diagnosis} onChange={(e) => setSchedForm((s) => ({ ...s, pre_op_diagnosis: e.target.value }))} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Start (UTC)" htmlFor="sg-st"><Input id="sg-st" type="datetime-local" value={schedForm.scheduled_start} onChange={(e) => setSchedForm((s) => ({ ...s, scheduled_start: e.target.value }))} /></FormField>
            <FormField label="End (UTC)" htmlFor="sg-en"><Input id="sg-en" type="datetime-local" value={schedForm.scheduled_end} onChange={(e) => setSchedForm((s) => ({ ...s, scheduled_end: e.target.value }))} /></FormField>
          </div>
        </div>
      </Drawer>

      <Dialog open={Boolean(activeSurgery)} onOpenChange={(o) => !o && setActiveSurgery(null)}>
        <DialogContent
          className="max-w-xl"
          title={activeSurgery ? `${activeSurgery.surgery_number} — ${activeSurgery.procedure_name}` : 'Surgery Details'}
          description={activeSurgery ? `${activeSurgery.patient_name} • ${activeSurgery.theatre_name} • Status: ${activeSurgery.status}` : undefined}
        >
          {activeSurgery && (
            <div className="space-y-4 text-[13px]">
              <div className="rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] p-3 space-y-2">
                <div className="font-semibold text-[#0F172A]">WHO Surgical Safety Checklist</div>
                {[
                  ['sign_in_completed', 'Sign-In Completed (Patient Identity, Site & Anesthesia Check)'],
                  ['time_out_completed', 'Time-Out Completed (Team Brief, Antibiotic Prophylaxis & Sterility)'],
                  ['sign_out_completed', 'Sign-Out Completed (Instrument/Sponge Count & Specimen Labeling)'],
                ].map(([key, label]) => {
                  const checked = Boolean(activeSurgery.who_checklist?.[key]);
                  return (
                    <label key={key} className="flex items-center gap-2 cursor-pointer">
                      <input
                        type="checkbox"
                        disabled={!canPerform}
                        checked={checked}
                        onChange={(e) => {
                          const nextVal = e.target.checked;
                          setActiveSurgery((prev) =>
                            prev ? { ...prev, who_checklist: { ...(prev.who_checklist ?? {}), [key]: nextVal } } : prev
                          );
                          checklistMutation.mutate({ id: activeSurgery.id, flags: { [key]: nextVal } });
                        }}
                      />
                      <span>{label}</span>
                    </label>
                  );
                })}
              </div>

              {canPerform && (
                <div className="space-y-3">
                  <FormField label="Operative Notes" htmlFor="ot-opnotes">
                    <Textarea id="ot-opnotes" rows={3} value={opNotes} onChange={(e) => setOpNotes(e.target.value)} />
                  </FormField>
                  <div className="flex flex-wrap gap-2">
                    {['scheduled', 'pre_op_ready'].includes(activeSurgery.status) && (
                      <Button onClick={() => statusMutation.mutate({ id: activeSurgery.id, status: 'in_progress' })}>
                        Start Surgery
                      </Button>
                    )}
                    {['in_progress', 'recovery'].includes(activeSurgery.status) && (
                      <Button
                        disabled={opNotes.trim().length < 3}
                        onClick={() => statusMutation.mutate({ id: activeSurgery.id, status: 'completed', operative_notes: opNotes })}
                      >
                        Complete Surgery
                      </Button>
                    )}
                  </div>
                </div>
              )}
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
