import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Megaphone, Monitor, Plus, UserCheck } from 'lucide-react';
import type { QueueEntry } from '@hms/shared-types';
import {
  Button,
  DataTable,
  Dialog,
  DialogContent,
  Drawer,
  FormField,
  Input,
  MetricCard,
  PageHeader,
  SelectNative,
  StatusBadge,
  statusToneFromValue,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function ReceptionQueuePage() {
  const { user, hasPermission, branchId } = useAuth();
  const canManage = hasPermission('reception.queue.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [checkInOpen, setCheckInOpen] = React.useState(false);
  const [boardOpen, setBoardOpen] = React.useState(false);
  const branches = user?.branches ?? [];

  const [form, setForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    patient_id: '',
    doctor_id: '',
    priority: 'normal' as 'normal' | 'priority' | 'urgent',
    counter_or_room: 'Consult Room 1',
  });

  const queueQuery = useQuery({
    queryKey: ['reception-queue', branchId],
    queryFn: () => apiClient.reception.queue({ branch_id: branchId || undefined }),
  });

  const displayQuery = useQuery({
    queryKey: ['reception-display'],
    queryFn: () => apiClient.reception.display(),
    enabled: boardOpen,
  });

  const patientsQuery = useQuery({
    queryKey: ['patients-dropdown'],
    queryFn: () => apiClient.patients.list({ per_page: 100 }),
  });

  const doctorsQuery = useQuery({
    queryKey: ['doctors-dropdown'],
    queryFn: () => apiClient.doctors.list({ per_page: 100 }),
  });

  const checkInMutation = useMutation({
    mutationFn: () =>
      apiClient.reception.checkIn({
        branch_id: form.branch_id || branches[0]?.id,
        patient_id: form.patient_id,
        doctor_id: form.doctor_id || null,
        priority: form.priority,
        counter_or_room: form.counter_or_room || null,
      }),
    onSuccess: async (res) => {
      setCheckInOpen(false);
      await qc.invalidateQueries({ queryKey: ['reception-queue'] });
      pushToast({ title: `Issued Queue Token ${res.data.token_number}`, tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Check-in failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  const transitionMutation = useMutation({
    mutationFn: ({ id, action }: { id: string; action: 'call' | 'start' | 'complete' }) => {
      if (action === 'call') return apiClient.reception.call(id);
      if (action === 'start') return apiClient.reception.start(id);
      return apiClient.reception.complete(id);
    },
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['reception-queue'] });
      await qc.invalidateQueries({ queryKey: ['reception-display'] });
    },
  });

  const entries = queueQuery.data?.data ?? [];
  const waitingCount = entries.filter((e) => e.status === 'waiting').length;
  const calledCount = entries.filter((e) => e.status === 'called').length;
  const inConsultCount = entries.filter((e) => e.status === 'in_consultation').length;

  return (
    <div className="space-y-5">
      <PageHeader
        breadcrumbs={[{ label: 'Patient Services' }, { label: 'Reception & Queue' }]}
        title="Reception Desk & Priority Queue"
        description="Walk-in token issuance, priority queue progression, and sanitized waiting room display."
        actions={
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" onClick={() => setBoardOpen(true)}>
              <Monitor className="h-4 w-4" aria-hidden="true" />
              Waiting Room Display
            </Button>
            {canManage && (
              <Button
                onClick={() => {
                  const pts = patientsQuery.data?.data ?? [];
                  const docs = doctorsQuery.data?.data ?? [];
                  setForm({
                    branch_id: branchId || branches[0]?.id || '',
                    patient_id: pts[0]?.id || '',
                    doctor_id: docs[0]?.id || '',
                    priority: 'normal',
                    counter_or_room: 'Consult Room 1',
                  });
                  setCheckInOpen(true);
                }}
              >
                <Plus className="h-4 w-4" aria-hidden="true" />
                Walk-In Check-In
              </Button>
            )}
          </div>
        }
      />

      <div className="grid gap-4 sm:grid-cols-3">
        <MetricCard label="Waiting in Queue" value={waitingCount} hint="Ordered by clinical priority & arrival" />
        <MetricCard label="Called to Room" value={calledCount} hint="Awaiting room entry" />
        <MetricCard label="In Consultation" value={inConsultCount} hint="Currently with clinician" />
      </div>

      <DataTable<QueueEntry>
        tableId="reception-queue"
        data={entries}
        totalCount={entries.length}
        isLoading={queueQuery.isLoading}
        columns={[
          {
            accessorKey: 'token_number',
            header: 'Token',
            cell: ({ row }) => <span className="font-mono font-semibold text-[#1D4ED8]">{row.original.token_number}</span>,
          },
          {
            accessorKey: 'patient_name',
            header: 'Patient',
            cell: ({ row }) => (
              <div>
                <div className="font-medium">{row.original.patient_name}</div>
                <div className="font-mono text-[11px] text-[#64748B]">{row.original.patient_code}</div>
              </div>
            ),
          },
          { accessorKey: 'doctor_name', header: 'Doctor', cell: ({ row }) => row.original.doctor_name || 'Unassigned' },
          {
            accessorKey: 'priority',
            header: 'Priority',
            cell: ({ row }) => (
              <StatusBadge
                label={row.original.priority}
                tone={row.original.priority === 'urgent' ? 'error' : row.original.priority === 'priority' ? 'warning' : 'neutral'}
              />
            ),
          },
          {
            accessorKey: 'wait_minutes',
            header: 'Wait',
            cell: ({ row }) => <span className="tabular-nums">{row.original.wait_minutes} min</span>,
          },
          {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />,
          },
          ...(canManage
            ? [
                {
                  id: 'actions',
                  header: 'Desk Actions',
                  cell: ({ row }: { row: { original: QueueEntry } }) => {
                    const q = row.original;
                    return (
                      <div className="flex flex-wrap gap-1.5">
                        {q.status === 'waiting' && (
                          <Button size="sm" variant="outline" onClick={() => transitionMutation.mutate({ id: q.id, action: 'call' })}>
                            <Megaphone className="h-3.5 w-3.5" /> Call
                          </Button>
                        )}
                        {(q.status === 'waiting' || q.status === 'called') && (
                          <Button size="sm" onClick={() => transitionMutation.mutate({ id: q.id, action: 'start' })}>
                            <UserCheck className="h-3.5 w-3.5" /> Start
                          </Button>
                        )}
                        {q.status === 'in_consultation' && (
                          <Button size="sm" variant="outline" onClick={() => transitionMutation.mutate({ id: q.id, action: 'complete' })}>
                            <CheckCircle2 className="h-3.5 w-3.5 text-[#15803D]" /> Complete
                          </Button>
                        )}
                      </div>
                    );
                  },
                },
              ]
            : []),
        ]}
      />

      <Drawer
        open={checkInOpen}
        onOpenChange={setCheckInOpen}
        title="Walk-In Patient Check-In"
        footer={
          <>
            <Button variant="outline" onClick={() => setCheckInOpen(false)}>Cancel</Button>
            <Button disabled={!form.patient_id} loading={checkInMutation.isPending} onClick={() => checkInMutation.mutate()}>
              Issue Queue Token
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Branch" htmlFor="qi-br" required>
            <SelectNative id="qi-br" value={form.branch_id} onChange={(e) => setForm((f) => ({ ...f, branch_id: e.target.value }))}>
              {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Patient" htmlFor="qi-pt" required>
            <SelectNative id="qi-pt" value={form.patient_id} onChange={(e) => setForm((f) => ({ ...f, patient_id: e.target.value }))}>
              <option value="">Select patient...</option>
              {(patientsQuery.data?.data ?? []).map((p) => (
                <option key={p.id} value={p.id}>{p.patient_code} — {p.full_name}</option>
              ))}
            </SelectNative>
          </FormField>
          <FormField label="Doctor (Optional)" htmlFor="qi-dr">
            <SelectNative id="qi-dr" value={form.doctor_id} onChange={(e) => setForm((f) => ({ ...f, doctor_id: e.target.value }))}>
              <option value="">General Triage / Next Available</option>
              {(doctorsQuery.data?.data ?? []).map((d) => (
                <option key={d.id} value={d.id}>{d.full_name}</option>
              ))}
            </SelectNative>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Priority" htmlFor="qi-pr">
              <SelectNative id="qi-pr" value={form.priority} onChange={(e) => setForm((f) => ({ ...f, priority: e.target.value as 'normal' | 'priority' | 'urgent' }))}>
                <option value="normal">Normal</option>
                <option value="priority">Priority</option>
                <option value="urgent">Urgent</option>
              </SelectNative>
            </FormField>
            <FormField label="Room / Counter" htmlFor="qi-rm">
              <Input id="qi-rm" value={form.counter_or_room} onChange={(e) => setForm((f) => ({ ...f, counter_or_room: e.target.value }))} />
            </FormField>
          </div>
        </div>
      </Drawer>

      {/* Sanitized Public Waiting Room Display Board */}
      <Dialog open={boardOpen} onOpenChange={setBoardOpen}>
        <DialogContent
          className="max-w-2xl"
          title="Waiting Room Queue Display Board"
          description="Privacy-safe display showing only token numbers, room assignments, and status (no patient names or PHI)."
        >
          <div className="space-y-2 max-h-96 overflow-y-auto">
            {(displayQuery.data?.data ?? []).length === 0 ? (
              <div className="py-6 text-center text-[13px] text-[#64748B]">No active queue tokens right now.</div>
            ) : (
              displayQuery.data!.data.map((item) => (
                <div key={item.id} className="flex items-center justify-between rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] px-4 py-3">
                  <div>
                    <span className="font-mono text-[18px] font-bold text-[#1D4ED8]">{item.token_number}</span>
                    <span className="ml-3 text-[13px] text-[#475569]">{item.counter_or_room || item.department_name || 'Main Desk'}</span>
                  </div>
                  <StatusBadge label={item.status} tone={statusToneFromValue(item.status)} />
                </div>
              ))
            )}
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
