import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Baby, Plus } from 'lucide-react';
import type { MaternityCase } from '@hms/shared-types';
import {
  Button,
  DataTable,
  Drawer,
  FormField,
  Input,
  PageHeader,
  SelectNative,
  StatusBadge,
  statusToneFromValue,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function MaternityPage() {
  const { user, hasPermission, branchId } = useAuth();
  const canManage = hasPermission('maternity.records.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const branches = user?.branches ?? [];
  const [page, setPage] = React.useState(1);
  const [newCaseOpen, setNewCaseOpen] = React.useState(false);
  const [caseForm, setCaseForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    mother_patient_id: '',
    obstetrician_id: '',
    gravida: '1',
    para: '0',
    gestational_weeks: '39',
    risk_level: 'low',
  });

  const [deliveryTarget, setDeliveryTarget] = React.useState<MaternityCase | null>(null);
  const [deliveryForm, setDeliveryForm] = React.useState({
    delivery_mode: 'spontaneous_vaginal',
    sex: 'female',
    birth_weight_grams: '3250',
    apgar_1min: '8',
    apgar_5min: '9',
    register_baby_in_mpi: true,
    baby_first_name: '',
  });

  const recordsQuery = useQuery({
    queryKey: ['maternity-records', page],
    queryFn: () => apiClient.maternity.records({ page, per_page: 25 }),
  });

  const patientsQuery = useQuery({
    queryKey: ['patients-dropdown'],
    queryFn: () => apiClient.patients.list({ per_page: 100 }),
    enabled: newCaseOpen,
  });

  const doctorsQuery = useQuery({
    queryKey: ['doctors-dropdown'],
    queryFn: () => apiClient.doctors.list({ per_page: 100 }),
    enabled: newCaseOpen,
  });

  const createMutation = useMutation({
    mutationFn: () =>
      apiClient.maternity.createRecord({
        ...caseForm,
        branch_id: caseForm.branch_id || branches[0]?.id,
        gravida: Number(caseForm.gravida),
        para: Number(caseForm.para),
        gestational_weeks: Number(caseForm.gestational_weeks),
      }),
    onSuccess: async () => {
      setNewCaseOpen(false);
      await qc.invalidateQueries({ queryKey: ['maternity-records'] });
      pushToast({ title: 'Maternity care record created', tone: 'success' });
    },
  });

  const deliveryMutation = useMutation({
    mutationFn: () =>
      apiClient.maternity.recordDelivery(deliveryTarget!.id, {
        ...deliveryForm,
        birth_weight_grams: Number(deliveryForm.birth_weight_grams),
        apgar_1min: Number(deliveryForm.apgar_1min),
        apgar_5min: Number(deliveryForm.apgar_5min),
      }),
    onSuccess: async () => {
      setDeliveryTarget(null);
      await qc.invalidateQueries({ queryKey: ['maternity-records'] });
      await qc.invalidateQueries({ queryKey: ['patients'] });
      pushToast({ title: 'Delivery & newborn MPI record saved', tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Delivery save failed', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  return (
    <div className="space-y-5">
      <PageHeader
        breadcrumbs={[{ label: 'Inpatient & Acute Care' }, { label: 'Maternity & Newborn' }]}
        title="Maternity, Labor & Newborn Registry"
        description="Obstetric caseload, risk tracking, delivery summary, APGAR scoring, and automated newborn Master Patient Index registration."
        actions={
          canManage && (
            <Button
              onClick={() => {
                setCaseForm((s) => ({ ...s, branch_id: branchId || branches[0]?.id || '' }));
                setNewCaseOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              New Maternity Case
            </Button>
          )
        }
      />

      <DataTable<MaternityCase>
        tableId="maternity-cases"
        data={recordsQuery.data?.data ?? []}
        totalCount={recordsQuery.data?.total ?? 0}
        page={page}
        perPage={25}
        onPageChange={setPage}
        isLoading={recordsQuery.isLoading}
        columns={[
          { accessorKey: 'maternity_number', header: 'Case #' },
          {
            id: 'mother',
            header: 'Mother & Gravida/Para',
            cell: ({ row }) => (
              <div>
                <div className="font-medium text-[#0F172A]">{row.original.mother_name}</div>
                <div className="text-[12px] text-[#64748B]">
                  {row.original.mother_patient_code} • G{row.original.gravida} P{row.original.para} ({row.original.gestational_weeks ?? '—'}w)
                </div>
              </div>
            ),
          },
          { accessorKey: 'obstetrician_name', header: 'Obstetrician' },
          {
            accessorKey: 'risk_level',
            header: 'Risk',
            cell: ({ row }) => <StatusBadge label={row.original.risk_level} tone={statusToneFromValue(row.original.risk_level)} />,
          },
          {
            id: 'newborns',
            header: 'Status & Newborns',
            cell: ({ row }) => (
              <div className="space-y-1">
                <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />
                {row.original.newborns.map((n) => (
                  <div key={n.id} className="text-[11px] font-mono text-[#0369A1]">
                    #{n.birth_order} ({n.sex}, {n.birth_weight_grams}g, APGAR {n.apgar_1min}/{n.apgar_5min}) {n.baby_patient_code ? `→ ${n.baby_patient_code}` : ''}
                  </div>
                ))}
              </div>
            ),
          },
          {
            id: 'actions',
            header: 'Delivery Actions',
            cell: ({ row }) =>
              canManage ? (
                <Button size="sm" variant="outline" onClick={() => setDeliveryTarget(row.original)}>
                  <Baby className="h-3.5 w-3.5" aria-hidden="true" />
                  Record Delivery
                </Button>
              ) : null,
          },
        ]}
      />

      <Drawer
        open={newCaseOpen}
        onOpenChange={setNewCaseOpen}
        title="Register Maternity Case"
        footer={
          <>
            <Button variant="outline" onClick={() => setNewCaseOpen(false)}>Cancel</Button>
            <Button disabled={!caseForm.mother_patient_id || !caseForm.obstetrician_id} loading={createMutation.isPending} onClick={() => createMutation.mutate()}>
              Save Maternity Case
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Branch" htmlFor="mt-br" required>
            <SelectNative id="mt-br" value={caseForm.branch_id} onChange={(e) => setCaseForm((s) => ({ ...s, branch_id: e.target.value }))}>
              {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Mother Patient" htmlFor="mt-pt" required>
            <SelectNative id="mt-pt" value={caseForm.mother_patient_id} onChange={(e) => setCaseForm((s) => ({ ...s, mother_patient_id: e.target.value }))}>
              <option value="">Select patient...</option>
              {(patientsQuery.data?.data ?? []).map((p) => <option key={p.id} value={p.id}>{p.patient_code} — {p.full_name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Obstetrician" htmlFor="mt-dr" required>
            <SelectNative id="mt-dr" value={caseForm.obstetrician_id} onChange={(e) => setCaseForm((s) => ({ ...s, obstetrician_id: e.target.value }))}>
              <option value="">Select physician...</option>
              {(doctorsQuery.data?.data ?? []).map((d) => <option key={d.id} value={d.id}>{d.full_name}</option>)}
            </SelectNative>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-3">
            <FormField label="Gravida" htmlFor="mt-g"><Input id="mt-g" value={caseForm.gravida} onChange={(e) => setCaseForm((s) => ({ ...s, gravida: e.target.value }))} /></FormField>
            <FormField label="Para" htmlFor="mt-p"><Input id="mt-p" value={caseForm.para} onChange={(e) => setCaseForm((s) => ({ ...s, para: e.target.value }))} /></FormField>
            <FormField label="Gest. Weeks" htmlFor="mt-w"><Input id="mt-w" value={caseForm.gestational_weeks} onChange={(e) => setCaseForm((s) => ({ ...s, gestational_weeks: e.target.value }))} /></FormField>
          </div>
          <FormField label="Risk Level" htmlFor="mt-rk">
            <SelectNative id="mt-rk" value={caseForm.risk_level} onChange={(e) => setCaseForm((s) => ({ ...s, risk_level: e.target.value }))}>
              <option value="low">Low</option>
              <option value="moderate">Moderate</option>
              <option value="high">High</option>
            </SelectNative>
          </FormField>
        </div>
      </Drawer>

      <Drawer
        open={Boolean(deliveryTarget)}
        onOpenChange={(o) => !o && setDeliveryTarget(null)}
        title={`Record Delivery (${deliveryTarget?.maternity_number ?? ''})`}
        footer={
          <>
            <Button variant="outline" onClick={() => setDeliveryTarget(null)}>Cancel</Button>
            <Button loading={deliveryMutation.isPending} onClick={() => deliveryMutation.mutate()}>
              Save Delivery & Newborn
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Delivery Mode" htmlFor="dl-md">
            <SelectNative id="dl-md" value={deliveryForm.delivery_mode} onChange={(e) => setDeliveryForm((s) => ({ ...s, delivery_mode: e.target.value }))}>
              <option value="spontaneous_vaginal">Spontaneous Vaginal</option>
              <option value="assisted_vaginal">Assisted Vaginal</option>
              <option value="cesarean_elective">Cesarean (Elective)</option>
              <option value="cesarean_emergency">Cesarean (Emergency)</option>
            </SelectNative>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Newborn Sex" htmlFor="dl-sx">
              <SelectNative id="dl-sx" value={deliveryForm.sex} onChange={(e) => setDeliveryForm((s) => ({ ...s, sex: e.target.value }))}>
                <option value="female">Female</option>
                <option value="male">Male</option>
                <option value="intersex">Intersex</option>
                <option value="unknown">Unknown</option>
              </SelectNative>
            </FormField>
            <FormField label="Birth Weight (grams)" htmlFor="dl-wt" required>
              <Input id="dl-wt" value={deliveryForm.birth_weight_grams} onChange={(e) => setDeliveryForm((s) => ({ ...s, birth_weight_grams: e.target.value }))} />
            </FormField>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="APGAR 1 Min (0-10)" htmlFor="dl-a1"><Input id="dl-a1" value={deliveryForm.apgar_1min} onChange={(e) => setDeliveryForm((s) => ({ ...s, apgar_1min: e.target.value }))} /></FormField>
            <FormField label="APGAR 5 Min (0-10)" htmlFor="dl-a5"><Input id="dl-a5" value={deliveryForm.apgar_5min} onChange={(e) => setDeliveryForm((s) => ({ ...s, apgar_5min: e.target.value }))} /></FormField>
          </div>
          <FormField label="Newborn First Name (for MPI)" htmlFor="dl-fn">
            <Input id="dl-fn" placeholder="Optional — defaults to Baby of Mother" value={deliveryForm.baby_first_name} onChange={(e) => setDeliveryForm((s) => ({ ...s, baby_first_name: e.target.value }))} />
          </FormField>
          <label className="flex items-center gap-2 text-[13px] cursor-pointer">
            <input type="checkbox" checked={deliveryForm.register_baby_in_mpi} onChange={(e) => setDeliveryForm((s) => ({ ...s, register_baby_in_mpi: e.target.checked }))} />
            <span>Auto-register newborn in Master Patient Index</span>
          </label>
        </div>
      </Drawer>
    </div>
  );
}
