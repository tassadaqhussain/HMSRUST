import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BedDouble, Plus, Siren } from 'lucide-react';
import type { EmergencyVisit } from '@hms/shared-types';
import {
  Button,
  DataTable,
  Drawer,
  FormField,
  Input,
  MetricCard,
  PageHeader,
  SelectNative,
  StatusBadge,
  statusToneFromValue,
  Textarea,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

const ACUITY_LABELS: Record<number, { label: string; tone: 'error' | 'warning' | 'info' | 'neutral' }> = {
  1: { label: 'L1 Resuscitation', tone: 'error' },
  2: { label: 'L2 Emergent', tone: 'error' },
  3: { label: 'L3 Urgent', tone: 'warning' },
  4: { label: 'L4 Less Urgent', tone: 'info' },
  5: { label: 'L5 Non-Urgent', tone: 'neutral' },
};

export function EmergencyPage({ onOpenAdmission }: { onOpenAdmission: (admissionId: string) => void }) {
  const { user, hasPermission, branchId } = useAuth();
  const canTriage = hasPermission('emergency.visits.triage');
  const canDisposition = hasPermission('emergency.visits.disposition');
  const canAdmitIpd = hasPermission('ipd.admissions.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const branches = user?.branches ?? [];
  const [page, setPage] = React.useState(1);
  const [statusFilter, setStatusFilter] = React.useState('');
  const [triageOpen, setTriageOpen] = React.useState(false);
  const [triageForm, setTriageForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    patient_id: '',
    arrival_mode: 'walk_in',
    acuity_level: '3',
    chief_complaint: '',
    bay_label: 'ED-Bay-01',
    triage_notes: '',
  });

  const [admitTarget, setAdmitTarget] = React.useState<EmergencyVisit | null>(null);
  const [admitForm, setAdmitForm] = React.useState({
    attending_doctor_id: '',
    bed_id: '',
    provisional_diagnosis: '',
  });

  const visitsQuery = useQuery({
    queryKey: ['emergency-visits', page, statusFilter],
    queryFn: () => apiClient.emergency.visits({ page, per_page: 25, status: statusFilter || undefined }),
  });

  const patientsQuery = useQuery({
    queryKey: ['patients-dropdown'],
    queryFn: () => apiClient.patients.list({ per_page: 100 }),
    enabled: triageOpen,
  });

  const doctorsQuery = useQuery({
    queryKey: ['doctors-dropdown'],
    queryFn: () => apiClient.doctors.list({ per_page: 100 }),
    enabled: Boolean(admitTarget),
  });

  const boardQuery = useQuery({
    queryKey: ['wards-board-ed'],
    queryFn: () => apiClient.wards.board(),
    enabled: Boolean(admitTarget),
  });

  const triageMutation = useMutation({
    mutationFn: () =>
      apiClient.emergency.triageArrival({
        ...triageForm,
        branch_id: triageForm.branch_id || branches[0]?.id,
        acuity_level: Number(triageForm.acuity_level),
      }),
    onSuccess: async (res) => {
      setTriageOpen(false);
      setTriageForm((s) => ({ ...s, chief_complaint: '', triage_notes: '' }));
      await qc.invalidateQueries({ queryKey: ['emergency-visits'] });
      pushToast({ title: `Triaged ${res.data.ed_number}`, tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Triage failed', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const statusMutation = useMutation({
    mutationFn: ({ id, status }: { id: string; status: string }) =>
      apiClient.emergency.updateVisit(id, { status }),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['emergency-visits'] });
      pushToast({ title: 'ED visit updated', tone: 'success' });
    },
  });

  const admitMutation = useMutation({
    mutationFn: () =>
      apiClient.emergency.admitToIpd(admitTarget!.id, {
        attending_doctor_id: admitForm.attending_doctor_id,
        bed_id: admitForm.bed_id || null,
        provisional_diagnosis: admitForm.provisional_diagnosis || undefined,
      }),
    onSuccess: async (res) => {
      setAdmitTarget(null);
      await qc.invalidateQueries({ queryKey: ['emergency-visits'] });
      await qc.invalidateQueries({ queryKey: ['wards-board'] });
      pushToast({ title: `Admitted to IPD (${res.data.admission.admission_number})`, tone: 'success' });
      onOpenAdmission(res.data.admission.id);
    },
    onError: (e) => pushToast({ title: 'IPD admission failed', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const availableBeds = React.useMemo(() => {
    const wards = boardQuery.data?.data.wards ?? [];
    return wards.flatMap((w) =>
      w.rooms.flatMap((r) =>
        r.beds.filter((b) => b.status === 'available').map((b) => ({
          id: b.id,
          label: `${w.code} · Room ${r.room_number} · Bed ${b.bed_number}`,
        }))
      )
    );
  }, [boardQuery.data]);

  const rows = visitsQuery.data?.data ?? [];

  return (
    <div className="space-y-5">
      <PageHeader
        breadcrumbs={[{ label: 'Inpatient & Acute Care' }, { label: 'Emergency Department' }]}
        title="Emergency Department & Triage Board"
        description="Acuity-sorted arrival triage, bay assignments, emergency disposition, and direct IPD inpatient conversion."
        actions={
          canTriage && (
            <Button
              onClick={() => {
                setTriageForm((s) => ({ ...s, branch_id: branchId || branches[0]?.id || '' }));
                setTriageOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              Triage Arrival
            </Button>
          )
        }
      />

      <div className="grid gap-4 sm:grid-cols-3">
        <MetricCard label="Active ED Visits" value={rows.filter((r) => ['triaged', 'in_treatment', 'observation'].includes(r.status)).length} hint="Sorted by clinical acuity" icon={<Siren className="h-4 w-4" />} />
        <MetricCard label="High Acuity (L1–L2)" value={rows.filter((r) => r.acuity_level <= 2).length} hint="Immediate stabilization" />
        <MetricCard label="Admitted to IPD" value={rows.filter((r) => r.status === 'admitted_to_ipd').length} hint="Converted to inpatient care" />
      </div>

      <DataTable<EmergencyVisit>
        tableId="emergency-board"
        data={rows}
        totalCount={visitsQuery.data?.total ?? 0}
        page={page}
        perPage={25}
        onPageChange={setPage}
        isLoading={visitsQuery.isLoading}
        toolbarExtra={
          <SelectNative aria-label="Filter ED status" value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)} className="w-44">
            <option value="">All Statuses</option>
            <option value="triaged">Triaged</option>
            <option value="in_treatment">In Treatment</option>
            <option value="observation">Observation</option>
            <option value="admitted_to_ipd">Admitted to IPD</option>
            <option value="discharged">Discharged</option>
          </SelectNative>
        }
        columns={[
          { accessorKey: 'ed_number', header: 'ED #' },
          {
            id: 'acuity',
            header: 'Acuity (ESI)',
            cell: ({ row }) => {
              const info = ACUITY_LABELS[row.original.acuity_level] ?? { label: `L${row.original.acuity_level}`, tone: 'neutral' as const };
              return <StatusBadge label={info.label} tone={info.tone} />;
            },
          },
          {
            id: 'patient',
            header: 'Patient & Bay',
            cell: ({ row }) => (
              <div>
                <div className="font-medium text-[#0F172A]">{row.original.patient_name}</div>
                <div className="text-[12px] text-[#64748B]">{row.original.patient_code} • {row.original.bay_label || 'Unassigned Bay'}</div>
              </div>
            ),
          },
          { accessorKey: 'chief_complaint', header: 'Chief Complaint' },
          {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />,
          },
          {
            id: 'actions',
            header: 'Disposition',
            cell: ({ row }) => {
              const v = row.original;
              return (
                <div className="flex flex-wrap gap-1.5">
                  {canDisposition && v.status === 'triaged' && (
                    <Button size="sm" variant="outline" onClick={() => statusMutation.mutate({ id: v.id, status: 'in_treatment' })}>
                      Start Treatment
                    </Button>
                  )}
                  {canDisposition && canAdmitIpd && !v.linked_admission_id && ['triaged', 'in_treatment', 'observation'].includes(v.status) && (
                    <Button size="sm" onClick={() => setAdmitTarget(v)}>
                      <BedDouble className="h-3.5 w-3.5" aria-hidden="true" />
                      Admit to IPD
                    </Button>
                  )}
                  {v.linked_admission_id && (
                    <Button size="sm" variant="ghost" onClick={() => onOpenAdmission(v.linked_admission_id!)}>
                      Open Admission →
                    </Button>
                  )}
                </div>
              );
            },
          },
        ]}
      />

      <Drawer
        open={triageOpen}
        onOpenChange={setTriageOpen}
        title="Triage Emergency Arrival"
        footer={
          <>
            <Button variant="outline" onClick={() => setTriageOpen(false)}>Cancel</Button>
            <Button disabled={!triageForm.patient_id || !triageForm.chief_complaint} loading={triageMutation.isPending} onClick={() => triageMutation.mutate()}>
              Complete Triage
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Branch" htmlFor="ed-br" required>
            <SelectNative id="ed-br" value={triageForm.branch_id} onChange={(e) => setTriageForm((s) => ({ ...s, branch_id: e.target.value }))}>
              {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Patient" htmlFor="ed-pt" required>
            <SelectNative id="ed-pt" value={triageForm.patient_id} onChange={(e) => setTriageForm((s) => ({ ...s, patient_id: e.target.value }))}>
              <option value="">Select patient...</option>
              {(patientsQuery.data?.data ?? []).map((p) => <option key={p.id} value={p.id}>{p.patient_code} — {p.full_name}</option>)}
            </SelectNative>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-3">
            <FormField label="Acuity (ESI 1–5)" htmlFor="ed-acq">
              <SelectNative id="ed-acq" value={triageForm.acuity_level} onChange={(e) => setTriageForm((s) => ({ ...s, acuity_level: e.target.value }))}>
                <option value="1">1 — Resuscitation</option>
                <option value="2">2 — Emergent</option>
                <option value="3">3 — Urgent</option>
                <option value="4">4 — Less Urgent</option>
                <option value="5">5 — Non-Urgent</option>
              </SelectNative>
            </FormField>
            <FormField label="Arrival Mode" htmlFor="ed-md">
              <SelectNative id="ed-md" value={triageForm.arrival_mode} onChange={(e) => setTriageForm((s) => ({ ...s, arrival_mode: e.target.value }))}>
                <option value="walk_in">Walk In</option>
                <option value="ambulance">Ambulance</option>
                <option value="referral">Referral</option>
              </SelectNative>
            </FormField>
            <FormField label="ED Bay" htmlFor="ed-bay">
              <Input id="ed-bay" value={triageForm.bay_label} onChange={(e) => setTriageForm((s) => ({ ...s, bay_label: e.target.value }))} />
            </FormField>
          </div>
          <FormField label="Chief Complaint" htmlFor="ed-cc" required>
            <Textarea id="ed-cc" value={triageForm.chief_complaint} onChange={(e) => setTriageForm((s) => ({ ...s, chief_complaint: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>

      <Drawer
        open={Boolean(admitTarget)}
        onOpenChange={(o) => !o && setAdmitTarget(null)}
        title={`Convert ${admitTarget?.ed_number ?? ''} to Inpatient Admission`}
        footer={
          <>
            <Button variant="outline" onClick={() => setAdmitTarget(null)}>Cancel</Button>
            <Button disabled={!admitForm.attending_doctor_id} loading={admitMutation.isPending} onClick={() => admitMutation.mutate()}>
              Create Inpatient Admission
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Attending Doctor" htmlFor="ed-ipd-dr" required>
            <SelectNative id="ed-ipd-dr" value={admitForm.attending_doctor_id} onChange={(e) => setAdmitForm((s) => ({ ...s, attending_doctor_id: e.target.value }))}>
              <option value="">Select attending physician...</option>
              {(doctorsQuery.data?.data ?? []).map((d) => <option key={d.id} value={d.id}>{d.full_name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Direct Bed Allocation (Optional)" htmlFor="ed-ipd-bed">
            <SelectNative id="ed-ipd-bed" value={admitForm.bed_id} onChange={(e) => setAdmitForm((s) => ({ ...s, bed_id: e.target.value }))}>
              <option value="">Leave requested for Bed Management</option>
              {availableBeds.map((b) => <option key={b.id} value={b.id}>{b.label}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Provisional Diagnosis" htmlFor="ed-ipd-dx">
            <Input id="ed-ipd-dx" value={admitForm.provisional_diagnosis} onChange={(e) => setAdmitForm((s) => ({ ...s, provisional_diagnosis: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>
    </div>
  );
}
