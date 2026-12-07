import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Droplets, Plus, ShieldAlert } from 'lucide-react';
import {
  Button,
  Drawer,
  FormField,
  Input,
  MetricCard,
  PageHeader,
  SelectNative,
  Skeleton,
  StatusBadge,
  statusToneFromValue,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function BloodBankPage() {
  const { user, hasPermission, branchId } = useAuth();
  const canManageInventory = hasPermission('bloodbank.inventory.manage');
  const canManageTransfusion = hasPermission('bloodbank.transfusion.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const branches = user?.branches ?? [];
  const [groupFilter, setGroupFilter] = React.useState('');

  const [newUnitOpen, setNewUnitOpen] = React.useState(false);
  const [unitForm, setUnitForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    unit_number: '',
    blood_group: 'O+',
    component_type: 'prbc',
    volume_ml: '350',
    expires_at: '',
  });

  const [newTransfusionOpen, setNewTransfusionOpen] = React.useState(false);
  const [transfusionForm, setTransfusionForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    blood_unit_id: '',
    patient_id: '',
    ordered_by_doctor_id: '',
    pre_transfusion_vitals: 'BP 118/76, HR 78, Temp 36.8C',
  });

  const inventoryQuery = useQuery({
    queryKey: ['blood-bank-inventory', groupFilter],
    queryFn: () => apiClient.bloodBank.inventory({ blood_group: groupFilter || undefined }),
  });

  const patientsQuery = useQuery({
    queryKey: ['patients-dropdown'],
    queryFn: () => apiClient.patients.list({ per_page: 100 }),
    enabled: newTransfusionOpen,
  });

  const doctorsQuery = useQuery({
    queryKey: ['doctors-dropdown'],
    queryFn: () => apiClient.doctors.list({ per_page: 100 }),
    enabled: newTransfusionOpen,
  });

  const addUnitMutation = useMutation({
    mutationFn: () =>
      apiClient.bloodBank.addUnit({
        ...unitForm,
        branch_id: unitForm.branch_id || branches[0]?.id,
        volume_ml: Number(unitForm.volume_ml),
      }),
    onSuccess: async () => {
      setNewUnitOpen(false);
      await qc.invalidateQueries({ queryKey: ['blood-bank-inventory'] });
      pushToast({ title: 'Screened blood unit added to inventory', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Add unit failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const requestTransfusionMutation = useMutation({
    mutationFn: () =>
      apiClient.bloodBank.requestTransfusion({
        ...transfusionForm,
        branch_id: transfusionForm.branch_id || branches[0]?.id,
      }),
    onSuccess: async () => {
      setNewTransfusionOpen(false);
      await qc.invalidateQueries({ queryKey: ['blood-bank-inventory'] });
      pushToast({ title: 'Transfusion requested; blood unit reserved for cross-match', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Transfusion request failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const updateTransfusionMutation = useMutation({
    mutationFn: (vars: {
      id: string;
      action: 'cross_match_compatible' | 'cross_match_incompatible' | 'start' | 'complete' | 'reaction';
      reaction_notes?: string;
    }) => apiClient.bloodBank.updateTransfusion(vars.id, { action: vars.action, reaction_notes: vars.reaction_notes }),
    onSuccess: async (_, vars) => {
      await qc.invalidateQueries({ queryKey: ['blood-bank-inventory'] });
      pushToast({ title: `Transfusion updated (${vars.action.replace(/_/g, ' ')})`, tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Action rejected',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const data = inventoryQuery.data?.data;
  const availableUnits = (data?.units ?? []).filter((u) => u.status === 'available');

  return (
    <div className="space-y-5">
      <PageHeader
        breadcrumbs={[{ label: 'Diagnostics & Pharmacy' }, { label: 'Blood Bank' }]}
        title="Blood Bank & Transfusion Safety"
        description="Screened blood component inventory, mandatory compatible cross-match gating, transfusion tracking, and adverse reaction quarantine."
        actions={
          <div className="flex flex-wrap gap-2">
            {canManageInventory && (
              <Button
                variant="secondary"
                onClick={() => {
                  setUnitForm((s) => ({ ...s, branch_id: branchId || branches[0]?.id || '' }));
                  setNewUnitOpen(true);
                }}
              >
                <Plus className="h-4 w-4" aria-hidden="true" />
                Add Blood Unit
              </Button>
            )}
            {canManageTransfusion && (
              <Button
                onClick={() => {
                  setTransfusionForm((s) => ({
                    ...s,
                    branch_id: branchId || branches[0]?.id || '',
                    blood_unit_id: availableUnits[0]?.id || s.blood_unit_id,
                  }));
                  setNewTransfusionOpen(true);
                }}
              >
                <Droplets className="h-4 w-4" aria-hidden="true" />
                Request Transfusion
              </Button>
            )}
          </div>
        }
      />

      {inventoryQuery.isLoading ? (
        <div className="grid gap-4 md:grid-cols-3">
          <Skeleton className="h-24" />
          <Skeleton className="h-24" />
          <Skeleton className="h-24" />
        </div>
      ) : (
        <div className="grid gap-4 md:grid-cols-3">
          <MetricCard
            label="Available Screened Units"
            value={data?.metrics.available_units ?? 0}
            hint="Ready for cross-match"
          />
          <MetricCard
            label="Cross-Matched Units"
            value={data?.metrics.cross_matched_units ?? 0}
            hint="Cleared for transfusion"
          />
          <MetricCard
            label="Active Transfusions"
            value={data?.metrics.active_transfusions ?? 0}
            hint="Requested, cross-matched, or infusing"
          />
        </div>
      )}

      <div className="grid gap-5 lg:grid-cols-2">
        {/* Blood Units Inventory */}
        <section className="rounded-[8px] border border-[#E2E8F0] bg-white">
          <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#E2E8F0] px-4 py-3">
            <div>
              <h2 className="text-[15px] font-semibold text-[#0F172A]">Blood Component Inventory</h2>
              <p className="text-[12px] text-[#64748B]">Ordered by earliest expiry date</p>
            </div>
            <SelectNative
              aria-label="Filter blood group"
              value={groupFilter}
              onChange={(e) => setGroupFilter(e.target.value)}
              className="w-36"
            >
              <option value="">All groups</option>
              {['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'].map((g) => (
                <option key={g} value={g}>
                  {g}
                </option>
              ))}
            </SelectNative>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="border-b border-[#E2E8F0] bg-[#F8FAFC] text-[12px] font-semibold uppercase tracking-wide text-[#475569]">
                  <th className="px-4 py-2.5">Unit Number</th>
                  <th className="px-4 py-2.5">Group / Component</th>
                  <th className="px-4 py-2.5">Volume</th>
                  <th className="px-4 py-2.5">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#E2E8F0] text-[13px]">
                {(data?.units ?? []).map((u) => (
                  <tr key={u.id} className="hover:bg-[#F8FAFC]">
                    <td className="px-4 py-2.5 font-mono font-medium text-[#0F172A]">{u.unit_number}</td>
                    <td className="px-4 py-2.5">
                      <span className="font-semibold text-[#0F172A]">{u.blood_group}</span>{' '}
                      <span className="uppercase text-[12px] text-[#64748B]">{u.component_type}</span>
                    </td>
                    <td className="px-4 py-2.5 text-[#475569]">{u.volume_ml} mL</td>
                    <td className="px-4 py-2.5">
                      <StatusBadge label={u.status.replace(/_/g, ' ')} tone={statusToneFromValue(u.status)} />
                    </td>
                  </tr>
                ))}
                {(data?.units ?? []).length === 0 && (
                  <tr>
                    <td colSpan={4} className="px-4 py-6 text-center text-[#64748B]">
                      No blood units match this filter.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </section>

        {/* Transfusion Requests & Cross-Match */}
        <section className="rounded-[8px] border border-[#E2E8F0] bg-white">
          <div className="border-b border-[#E2E8F0] px-4 py-3">
            <h2 className="text-[15px] font-semibold text-[#0F172A]">Transfusion Requests & Cross-Match</h2>
            <p className="text-[12px] text-[#64748B]">Compatible cross-match required before infusion start</p>
          </div>
          <div className="divide-y divide-[#E2E8F0]">
            {(data?.transfusions ?? []).map((t) => (
              <div key={t.id} className="p-4 space-y-2.5">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <div className="font-semibold text-[#0F172A]">
                      {t.request_number} · {t.patient_name}
                    </div>
                    <div className="text-[12px] text-[#64748B]">
                      Unit <span className="font-mono text-[#0F172A]">{t.unit_number}</span> ({t.blood_group}{' '}
                      {t.component_type?.toUpperCase()})
                    </div>
                  </div>
                  <div className="flex flex-wrap gap-1.5">
                    <StatusBadge
                      label={`XM: ${t.cross_match_status}`}
                      tone={statusToneFromValue(t.cross_match_status)}
                    />
                    <StatusBadge label={t.status.replace(/_/g, ' ')} tone={statusToneFromValue(t.status)} />
                  </div>
                </div>

                {t.reaction_notes && (
                  <div className="flex items-start gap-2 rounded-[6px] border border-[#FECACA] bg-[#FEE2E2] px-3 py-2 text-[12px] text-[#991B1B]">
                    <ShieldAlert className="h-4 w-4 shrink-0 mt-0.5" aria-hidden="true" />
                    <span>{t.reaction_notes}</span>
                  </div>
                )}

                {canManageTransfusion && (
                  <div className="flex flex-wrap gap-2">
                    {t.status === 'requested' && (
                      <>
                        <Button
                          size="sm"
                          onClick={() =>
                            updateTransfusionMutation.mutate({ id: t.id, action: 'cross_match_compatible' })
                          }
                          disabled={updateTransfusionMutation.isPending}
                        >
                          Confirm Compatible XM
                        </Button>
                        <Button
                          size="sm"
                          variant="secondary"
                          onClick={() =>
                            updateTransfusionMutation.mutate({ id: t.id, action: 'cross_match_incompatible' })
                          }
                          disabled={updateTransfusionMutation.isPending}
                        >
                          Incompatible
                        </Button>
                      </>
                    )}
                    {t.status === 'cross_matched' && (
                      <Button
                        size="sm"
                        onClick={() => updateTransfusionMutation.mutate({ id: t.id, action: 'start' })}
                        disabled={updateTransfusionMutation.isPending}
                      >
                        Start Transfusion
                      </Button>
                    )}
                    {t.status === 'transfusing' && (
                      <>
                        <Button
                          size="sm"
                          onClick={() => updateTransfusionMutation.mutate({ id: t.id, action: 'complete' })}
                          disabled={updateTransfusionMutation.isPending}
                        >
                          Complete Transfusion
                        </Button>
                        <Button
                          size="sm"
                          variant="danger"
                          onClick={() =>
                            updateTransfusionMutation.mutate({
                              id: t.id,
                              action: 'reaction',
                              reaction_notes: 'Acute febrile reaction flagged; infusion halted and unit quarantined.',
                            })
                          }
                          disabled={updateTransfusionMutation.isPending}
                        >
                          Flag Reaction & Quarantine
                        </Button>
                      </>
                    )}
                  </div>
                )}
              </div>
            ))}
            {(data?.transfusions ?? []).length === 0 && (
              <div className="p-6 text-center text-[13px] text-[#64748B]">
                No transfusion requests recorded yet.
              </div>
            )}
          </div>
        </section>
      </div>

      {/* Add Blood Unit Drawer */}
      <Drawer
        open={newUnitOpen}
        onOpenChange={setNewUnitOpen}
        title="Add Screened Blood Unit"
        description="Register a screened donor blood component unit into inventory."
      >
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            addUnitMutation.mutate();
          }}
        >
          <FormField label="Unit Number" required>
            <Input
              value={unitForm.unit_number}
              onChange={(e) => setUnitForm((s) => ({ ...s, unit_number: e.target.value.toUpperCase() }))}
              placeholder="MGH-UNIT-A-POS-03"
              required
            />
          </FormField>
          <div className="grid grid-cols-2 gap-3">
            <FormField label="Blood Group" required>
              <SelectNative
                value={unitForm.blood_group}
                onChange={(e) => setUnitForm((s) => ({ ...s, blood_group: e.target.value }))}
              >
                {['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'].map((g) => (
                  <option key={g} value={g}>
                    {g}
                  </option>
                ))}
              </SelectNative>
            </FormField>
            <FormField label="Component" required>
              <SelectNative
                value={unitForm.component_type}
                onChange={(e) => setUnitForm((s) => ({ ...s, component_type: e.target.value }))}
              >
                <option value="prbc">PRBC</option>
                <option value="whole_blood">Whole Blood</option>
                <option value="ffp">FFP</option>
                <option value="platelets">Platelets</option>
                <option value="cryoprecipitate">Cryoprecipitate</option>
              </SelectNative>
            </FormField>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <FormField label="Volume (mL)" required>
              <Input
                type="number"
                min={50}
                max={600}
                value={unitForm.volume_ml}
                onChange={(e) => setUnitForm((s) => ({ ...s, volume_ml: e.target.value }))}
                required
              />
            </FormField>
            <FormField label="Expiry Date" required>
              <Input
                type="date"
                value={unitForm.expires_at}
                onChange={(e) => setUnitForm((s) => ({ ...s, expires_at: e.target.value }))}
                required
              />
            </FormField>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="secondary" onClick={() => setNewUnitOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={addUnitMutation.isPending}>
              {addUnitMutation.isPending ? 'Saving...' : 'Add Unit'}
            </Button>
          </div>
        </form>
      </Drawer>

      {/* Request Transfusion Drawer */}
      <Drawer
        open={newTransfusionOpen}
        onOpenChange={setNewTransfusionOpen}
        title="Request Blood Transfusion"
        description="Reserves the selected blood unit pending compatible cross-match."
      >
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            requestTransfusionMutation.mutate();
          }}
        >
          <FormField label="Available Blood Unit" required>
            <SelectNative
              value={transfusionForm.blood_unit_id}
              onChange={(e) => setTransfusionForm((s) => ({ ...s, blood_unit_id: e.target.value }))}
              required
            >
              <option value="">Select available unit...</option>
              {availableUnits.map((u) => (
                <option key={u.id} value={u.id}>
                  {u.unit_number} — {u.blood_group} {u.component_type.toUpperCase()} ({u.volume_ml} mL)
                </option>
              ))}
            </SelectNative>
          </FormField>
          <FormField label="Patient" required>
            <SelectNative
              value={transfusionForm.patient_id}
              onChange={(e) => setTransfusionForm((s) => ({ ...s, patient_id: e.target.value }))}
              required
            >
              <option value="">Select patient...</option>
              {(patientsQuery.data?.data ?? []).map((p) => (
                <option key={p.id} value={p.id}>
                  {p.patient_code} — {p.full_name}
                </option>
              ))}
            </SelectNative>
          </FormField>
          <FormField label="Ordering Clinician" required>
            <SelectNative
              value={transfusionForm.ordered_by_doctor_id}
              onChange={(e) => setTransfusionForm((s) => ({ ...s, ordered_by_doctor_id: e.target.value }))}
              required
            >
              <option value="">Select clinician...</option>
              {(doctorsQuery.data?.data ?? []).map((d) => (
                <option key={d.id} value={d.id}>
                  {d.full_name}
                </option>
              ))}
            </SelectNative>
          </FormField>
          <FormField label="Pre-Transfusion Baseline Vitals">
            <Input
              value={transfusionForm.pre_transfusion_vitals}
              onChange={(e) => setTransfusionForm((s) => ({ ...s, pre_transfusion_vitals: e.target.value }))}
            />
          </FormField>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="secondary" onClick={() => setNewTransfusionOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={requestTransfusionMutation.isPending}>
              {requestTransfusionMutation.isPending ? 'Submitting...' : 'Submit Request'}
            </Button>
          </div>
        </form>
      </Drawer>
    </div>
  );
}
