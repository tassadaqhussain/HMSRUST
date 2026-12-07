import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { PackagePlus, Pill, Plus, ShieldAlert } from 'lucide-react';
import type { MedicationItem, PrescriptionItemDetail, PrescriptionSummary } from '@hms/shared-types';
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
  Textarea,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function PharmacyPage() {
  const { user, hasPermission, branchId } = useAuth();
  const canCreateRx = hasPermission('prescriptions.create');
  const canSignRx = hasPermission('prescriptions.sign');
  const canDispense = hasPermission('pharmacy.dispense');
  const canManageInventory = hasPermission('pharmacy.inventory.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const branches = user?.branches ?? [];
  const [activeTab, setActiveTab] = React.useState<'prescriptions' | 'formulary'>('prescriptions');
  const [page, setPage] = React.useState(1);
  const [statusFilter, setStatusFilter] = React.useState('');

  // Create Prescription Drawer
  const [newRxOpen, setNewRxOpen] = React.useState(false);
  const [rxForm, setRxForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    patient_id: '',
    prescriber_id: '',
    medication_id: '',
    dose: '500 mg',
    route: 'oral',
    frequency: 'TID',
    duration_days: '7',
    quantity_prescribed: '21',
    instructions: 'Take after meals',
    clinical_notes: '',
    allergy_acknowledged: false,
  });

  // FEFO Dispense Drawer
  const [dispenseTarget, setDispenseTarget] = React.useState<{
    rx: PrescriptionSummary;
    item: PrescriptionItemDetail;
  } | null>(null);
  const [dispenseQty, setDispenseQty] = React.useState('1');
  const [dispenseNotes, setDispenseNotes] = React.useState('');

  // Add Medication Drawer
  const [newMedOpen, setNewMedOpen] = React.useState(false);
  const [medForm, setMedForm] = React.useState({
    code: '',
    generic_name: '',
    brand_name: '',
    dosage_form: 'tablet',
    strength: '',
    unit_price: '1.00',
    currency: 'USD',
    reorder_level: '20',
    is_controlled_substance: false,
  });

  // Receive Batch Drawer
  const [batchTarget, setBatchTarget] = React.useState<MedicationItem | null>(null);
  const [batchForm, setBatchForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    batch_number: '',
    expiry_date: '',
    quantity_received: '100',
    unit_cost: '0.50',
  });

  const prescriptionsQuery = useQuery({
    queryKey: ['pharmacy-prescriptions', page, statusFilter],
    queryFn: () =>
      apiClient.pharmacy.prescriptions({
        page,
        per_page: 25,
        status: statusFilter || undefined,
      }),
  });

  const medicationsQuery = useQuery({
    queryKey: ['pharmacy-medications', branchId],
    queryFn: () => apiClient.pharmacy.medications({ branch_id: branchId || undefined }),
  });

  const patientsQuery = useQuery({
    queryKey: ['patients-dropdown'],
    queryFn: () => apiClient.patients.list({ per_page: 100 }),
    enabled: newRxOpen,
  });

  const doctorsQuery = useQuery({
    queryKey: ['doctors-dropdown'],
    queryFn: () => apiClient.doctors.list({ per_page: 100 }),
    enabled: newRxOpen,
  });

  const createRxMutation = useMutation({
    mutationFn: () =>
      apiClient.pharmacy.createPrescription({
        branch_id: rxForm.branch_id || branches[0]?.id,
        patient_id: rxForm.patient_id,
        prescriber_id: rxForm.prescriber_id,
        allergy_acknowledged: rxForm.allergy_acknowledged,
        clinical_notes: rxForm.clinical_notes || undefined,
        items: [
          {
            medication_id: rxForm.medication_id,
            dose: rxForm.dose,
            route: rxForm.route,
            frequency: rxForm.frequency,
            duration_days: Number(rxForm.duration_days),
            quantity_prescribed: Number(rxForm.quantity_prescribed),
            instructions: rxForm.instructions || undefined,
          },
        ],
      }),
    onSuccess: async () => {
      setNewRxOpen(false);
      await qc.invalidateQueries({ queryKey: ['pharmacy-prescriptions'] });
      pushToast({ title: 'Prescription created in draft status', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Unable to save prescription',
        description: e instanceof Error ? e.message : 'Validation failed',
        tone: 'error',
      }),
  });

  const signRxMutation = useMutation({
    mutationFn: (id: string) => apiClient.pharmacy.signPrescription(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['pharmacy-prescriptions'] });
      pushToast({ title: 'Prescription digitally signed and ready for dispensing', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Sign failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const dispenseMutation = useMutation({
    mutationFn: () =>
      apiClient.pharmacy.dispense(dispenseTarget!.rx.id, {
        prescription_item_id: dispenseTarget!.item.id,
        quantity: Number(dispenseQty),
        notes: dispenseNotes || undefined,
      }),
    onSuccess: async (res) => {
      setDispenseTarget(null);
      setDispenseNotes('');
      await qc.invalidateQueries({ queryKey: ['pharmacy-prescriptions'] });
      await qc.invalidateQueries({ queryKey: ['pharmacy-medications'] });
      const count = res.data.dispenses.length;
      pushToast({
        title: `Dispensed via FEFO across ${count} batch${count === 1 ? '' : 'es'}`,
        tone: 'success',
      });
    },
    onError: (e) =>
      pushToast({
        title: 'Dispense rejected',
        description: e instanceof Error ? e.message : 'Insufficient non-expired stock',
        tone: 'error',
      }),
  });

  const createMedMutation = useMutation({
    mutationFn: () =>
      apiClient.pharmacy.createMedication({
        ...medForm,
        reorder_level: Number(medForm.reorder_level),
      }),
    onSuccess: async () => {
      setNewMedOpen(false);
      await qc.invalidateQueries({ queryKey: ['pharmacy-medications'] });
      pushToast({ title: 'Medication added to formulary', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Failed to add medication',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const receiveBatchMutation = useMutation({
    mutationFn: () =>
      apiClient.pharmacy.receiveBatch(batchTarget!.id, {
        branch_id: batchForm.branch_id || branches[0]?.id,
        batch_number: batchForm.batch_number,
        expiry_date: batchForm.expiry_date,
        quantity_received: Number(batchForm.quantity_received),
        unit_cost: batchForm.unit_cost,
      }),
    onSuccess: async () => {
      setBatchTarget(null);
      await qc.invalidateQueries({ queryKey: ['pharmacy-medications'] });
      pushToast({ title: 'Medication batch received into inventory', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Batch receipt failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const meds = medicationsQuery.data?.data ?? [];
  const lowStockCount = meds.filter((m) => m.low_stock).length;
  const dispenseMed = dispenseTarget
    ? meds.find((m) => m.id === dispenseTarget.item.medication_id)
    : undefined;

  return (
    <div className="space-y-5">
      <PageHeader
        breadcrumbs={[{ label: 'Diagnostics & Pharmacy' }, { label: 'Prescriptions & Pharmacy' }]}
        title="Prescriptions & FEFO Pharmacy Dispensing"
        description="Allergy-checked prescribing, digital sign-off, First-Expired-First-Out (FEFO) batch deduction, and immutable dispense ledger."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {canManageInventory && (
              <Button variant="secondary" onClick={() => setNewMedOpen(true)}>
                <PackagePlus className="h-4 w-4" aria-hidden="true" />
                Add Medication
              </Button>
            )}
            {canCreateRx && (
              <Button
                onClick={() => {
                  setRxForm((s) => ({
                    ...s,
                    branch_id: branchId || branches[0]?.id || '',
                    medication_id: meds[0]?.id || s.medication_id,
                  }));
                  setNewRxOpen(true);
                }}
              >
                <Plus className="h-4 w-4" aria-hidden="true" />
                New Prescription
              </Button>
            )}
          </div>
        }
      />

      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#E2E8F0] pb-2">
        <div className="flex flex-wrap gap-2" role="tablist" aria-label="Pharmacy sections">
          <button
            type="button"
            role="tab"
            aria-selected={activeTab === 'prescriptions'}
            onClick={() => setActiveTab('prescriptions')}
            className={`rounded-[6px] px-3.5 py-2 text-[13px] font-medium transition-colors ${
              activeTab === 'prescriptions'
                ? 'bg-[#2563EB] text-white'
                : 'bg-white text-[#475569] border border-[#E2E8F0] hover:bg-[#F8FAFC]'
            }`}
          >
            Prescriptions & Dispensing
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={activeTab === 'formulary'}
            onClick={() => setActiveTab('formulary')}
            className={`rounded-[6px] px-3.5 py-2 text-[13px] font-medium transition-colors ${
              activeTab === 'formulary'
                ? 'bg-[#2563EB] text-white'
                : 'bg-white text-[#475569] border border-[#E2E8F0] hover:bg-[#F8FAFC]'
            }`}
          >
            Formulary & Batch Stock ({meds.length})
          </button>
        </div>

        {lowStockCount > 0 && (
          <div className="flex items-center gap-2 rounded-[6px] border border-[#FDE68A] bg-[#FEF3C7] px-3 py-1.5 text-[12px] font-medium text-[#92400E]">
            <ShieldAlert className="h-4 w-4 shrink-0" aria-hidden="true" />
            <span>{lowStockCount} formulary item(s) at or below reorder threshold</span>
          </div>
        )}
      </div>

      {activeTab === 'prescriptions' ? (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-3">
            <SelectNative
              aria-label="Filter prescription status"
              value={statusFilter}
              onChange={(e) => {
                setStatusFilter(e.target.value);
                setPage(1);
              }}
              className="w-48"
            >
              <option value="">All statuses</option>
              <option value="draft">Draft</option>
              <option value="signed">Signed</option>
              <option value="partially_dispensed">Partially Dispensed</option>
              <option value="dispensed">Dispensed</option>
            </SelectNative>
          </div>

          <DataTable<PrescriptionSummary>
            tableId="pharmacy-prescriptions"
            data={prescriptionsQuery.data?.data ?? []}
            isLoading={prescriptionsQuery.isLoading}
            page={page}
            perPage={25}
            totalCount={prescriptionsQuery.data?.total ?? 0}
            onPageChange={setPage}
            columns={[
              {
                id: 'prescription_number',
                header: 'Rx Number',
                cell: ({ row }) => (
                  <div>
                    <div className="font-semibold text-[#0F172A]">{row.original.prescription_number}</div>
                    <div className="text-[12px] text-[#64748B]">{row.original.prescriber_name || 'Prescriber'}</div>
                  </div>
                ),
              },
              {
                id: 'patient',
                header: 'Patient',
                cell: ({ row }) => (
                  <div>
                    <div className="font-medium text-[#0F172A]">{row.original.patient_name}</div>
                    <div className="text-[12px] text-[#64748B]">{row.original.patient_code}</div>
                  </div>
                ),
              },
              {
                id: 'items',
                header: 'Medications & Progress',
                cell: ({ row }) => (
                  <div className="space-y-1">
                    {row.original.items.map((item) => (
                      <div key={item.id} className="text-[13px] text-[#0F172A]">
                        <span className="font-medium">{item.medication_name}</span>{' '}
                        <span className="text-[#475569]">
                          ({item.dose}, {item.frequency}) — {item.quantity_dispensed}/{item.quantity_prescribed} dispensed
                        </span>
                      </div>
                    ))}
                  </div>
                ),
              },
              {
                id: 'status',
                header: 'Status',
                cell: ({ row }) => (
                  <StatusBadge
                    label={row.original.status.replace(/_/g, ' ')}
                    tone={statusToneFromValue(row.original.status)}
                  />
                ),
              },
              {
                id: 'actions',
                header: 'Actions',
                cell: ({ row }) => {
                  const rx = row.original;
                  const pendingItem = rx.items.find((i) => i.quantity_dispensed < i.quantity_prescribed);
                  return (
                    <div className="flex flex-wrap gap-2">
                      {canSignRx && rx.status === 'draft' && (
                        <Button
                          size="sm"
                          variant="secondary"
                          onClick={() => signRxMutation.mutate(rx.id)}
                          disabled={signRxMutation.isPending}
                        >
                          Sign Rx
                        </Button>
                      )}
                      {canDispense &&
                        (rx.status === 'signed' || rx.status === 'partially_dispensed') &&
                        pendingItem && (
                          <Button
                            size="sm"
                            onClick={() => {
                              setDispenseTarget({ rx, item: pendingItem });
                              setDispenseQty(String(pendingItem.quantity_prescribed - pendingItem.quantity_dispensed));
                            }}
                          >
                            <Pill className="h-3.5 w-3.5" aria-hidden="true" />
                            Dispense FEFO
                          </Button>
                        )}
                    </div>
                  );
                },
              },
            ]}
          />
        </div>
      ) : (
        <div className="rounded-[8px] border border-[#E2E8F0] bg-white overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="border-b border-[#E2E8F0] bg-[#F8FAFC] text-[12px] font-semibold uppercase tracking-wide text-[#475569]">
                <th className="px-4 py-3">Code & Medication</th>
                <th className="px-4 py-3">Form / Strength</th>
                <th className="px-4 py-3">Unit Price</th>
                <th className="px-4 py-3">Available Stock</th>
                <th className="px-4 py-3">FEFO Batches</th>
                <th className="px-4 py-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#E2E8F0] text-[13px]">
              {meds.map((med) => (
                <tr key={med.id} className="hover:bg-[#F8FAFC]">
                  <td className="px-4 py-3">
                    <div className="font-semibold text-[#0F172A]">{med.generic_name}</div>
                    <div className="text-[12px] text-[#64748B]">
                      {med.code}
                      {med.brand_name ? ` · ${med.brand_name}` : ''}
                    </div>
                  </td>
                  <td className="px-4 py-3 text-[#475569]">
                    {med.dosage_form} · {med.strength}
                  </td>
                  <td className="px-4 py-3 font-medium text-[#0F172A]">
                    {med.currency} {med.unit_price}
                  </td>
                  <td className="px-4 py-3">
                    <div className="flex items-center gap-2">
                      <span className="font-semibold text-[#0F172A]">{med.available_stock}</span>
                      <StatusBadge
                        label={med.low_stock ? 'Low Stock' : 'In Stock'}
                        tone={med.low_stock ? 'warning' : 'success'}
                      />
                    </div>
                  </td>
                  <td className="px-4 py-3">
                    <div className="space-y-1">
                      {med.batches.map((b) => (
                        <div key={b.id} className="flex flex-wrap items-center gap-2 text-[12px]">
                          <span className="font-mono text-[#0F172A]">{b.batch_number}</span>
                          <span className="text-[#64748B]">Exp {b.expiry_date}</span>
                          <span className="font-medium text-[#0F172A]">Qty {b.quantity_available}</span>
                          {b.is_expired && <StatusBadge label="Expired" tone="error" />}
                        </div>
                      ))}
                    </div>
                  </td>
                  <td className="px-4 py-3">
                    {canManageInventory && (
                      <Button
                        size="sm"
                        variant="secondary"
                        onClick={() => {
                          setBatchTarget(med);
                          setBatchForm((s) => ({
                            ...s,
                            branch_id: branchId || branches[0]?.id || '',
                            batch_number: '',
                            expiry_date: '',
                          }));
                        }}
                      >
                        Receive Batch
                      </Button>
                    )}
                  </td>
                </tr>
              ))}
              {meds.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-4 py-8 text-center text-[#64748B]">
                    No formulary medications configured.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* New Prescription Drawer */}
      <Drawer
        open={newRxOpen}
        onOpenChange={setNewRxOpen}
        title="Create Prescription"
        description="Orders are saved in draft and require clinician sign-off before FEFO pharmacy dispensing."
      >
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            createRxMutation.mutate();
          }}
        >
          <FormField label="Branch" required>
            <SelectNative
              value={rxForm.branch_id}
              onChange={(e) => setRxForm((s) => ({ ...s, branch_id: e.target.value }))}
              required
            >
              {branches.map((b) => (
                <option key={b.id} value={b.id}>
                  {b.name}
                </option>
              ))}
            </SelectNative>
          </FormField>

          <FormField label="Patient" required>
            <SelectNative
              value={rxForm.patient_id}
              onChange={(e) => setRxForm((s) => ({ ...s, patient_id: e.target.value }))}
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

          <FormField label="Prescribing Clinician" required>
            <SelectNative
              value={rxForm.prescriber_id}
              onChange={(e) => setRxForm((s) => ({ ...s, prescriber_id: e.target.value }))}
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

          <FormField label="Medication" required>
            <SelectNative
              value={rxForm.medication_id}
              onChange={(e) => setRxForm((s) => ({ ...s, medication_id: e.target.value }))}
              required
            >
              <option value="">Select formulary medication...</option>
              {meds.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.generic_name} {m.strength} (Stock: {m.available_stock})
                </option>
              ))}
            </SelectNative>
          </FormField>

          <div className="grid grid-cols-2 gap-3">
            <FormField label="Dose" required>
              <Input
                value={rxForm.dose}
                onChange={(e) => setRxForm((s) => ({ ...s, dose: e.target.value }))}
                required
              />
            </FormField>
            <FormField label="Frequency" required>
              <Input
                value={rxForm.frequency}
                onChange={(e) => setRxForm((s) => ({ ...s, frequency: e.target.value }))}
                required
              />
            </FormField>
          </div>

          <div className="grid grid-cols-2 gap-3">
            <FormField label="Duration (Days)" required>
              <Input
                type="number"
                min={1}
                value={rxForm.duration_days}
                onChange={(e) => setRxForm((s) => ({ ...s, duration_days: e.target.value }))}
                required
              />
            </FormField>
            <FormField label="Quantity" required>
              <Input
                type="number"
                min={1}
                value={rxForm.quantity_prescribed}
                onChange={(e) => setRxForm((s) => ({ ...s, quantity_prescribed: e.target.value }))}
                required
              />
            </FormField>
          </div>

          <FormField label="Clinical Notes">
            <Textarea
              value={rxForm.clinical_notes}
              onChange={(e) => setRxForm((s) => ({ ...s, clinical_notes: e.target.value }))}
              rows={2}
            />
          </FormField>

          <label className="flex items-start gap-2.5 rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] p-3 text-[13px] text-[#0F172A]">
            <input
              type="checkbox"
              checked={rxForm.allergy_acknowledged}
              onChange={(e) => setRxForm((s) => ({ ...s, allergy_acknowledged: e.target.checked }))}
              className="mt-0.5 h-4 w-4 rounded border-[#CBD5E1] text-[#2563EB]"
            />
            <span>I have reviewed the patient&apos;s active allergy profile and verified safe prescribing.</span>
          </label>

          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="secondary" onClick={() => setNewRxOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={createRxMutation.isPending}>
              {createRxMutation.isPending ? 'Saving...' : 'Save Draft Rx'}
            </Button>
          </div>
        </form>
      </Drawer>

      {/* FEFO Dispense Drawer */}
      <Drawer
        open={Boolean(dispenseTarget)}
        onOpenChange={(open) => !open && setDispenseTarget(null)}
        title={`FEFO Dispense — ${dispenseTarget?.rx.prescription_number ?? ''}`}
        description="System automatically deducts earliest-expiring non-expired batches and writes immutable dispense ledger entries."
      >
        {dispenseTarget && (
          <form
            className="space-y-4"
            onSubmit={(e) => {
              e.preventDefault();
              dispenseMutation.mutate();
            }}
          >
            <div className="rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] p-3 text-[13px] space-y-1">
              <div className="font-semibold text-[#0F172A]">{dispenseTarget.item.medication_name}</div>
              <div className="text-[#475569]">
                Patient: {dispenseTarget.rx.patient_name} ({dispenseTarget.rx.patient_code})
              </div>
              <div className="text-[#475569]">
                Remaining to dispense:{' '}
                <strong className="text-[#0F172A]">
                  {dispenseTarget.item.quantity_prescribed - dispenseTarget.item.quantity_dispensed}
                </strong>{' '}
                of {dispenseTarget.item.quantity_prescribed}
              </div>
            </div>

            {dispenseMed && (
              <div className="space-y-1.5">
                <div className="text-[12px] font-semibold uppercase tracking-wide text-[#475569]">
                  Active FEFO Batch Queue
                </div>
                {dispenseMed.batches.map((b) => (
                  <div
                    key={b.id}
                    className="flex items-center justify-between rounded-[6px] border border-[#E2E8F0] px-3 py-2 text-[12px]"
                  >
                    <span className="font-mono font-medium text-[#0F172A]">{b.batch_number}</span>
                    <span className="text-[#475569]">Exp {b.expiry_date}</span>
                    <span className="font-semibold text-[#0F172A]">Qty {b.quantity_available}</span>
                    {b.is_expired ? (
                      <StatusBadge label="Skipped (Expired)" tone="error" />
                    ) : (
                      <StatusBadge label="Eligible" tone="success" />
                    )}
                  </div>
                ))}
              </div>
            )}

            <FormField label="Quantity to Dispense" required>
              <Input
                type="number"
                min={1}
                max={dispenseTarget.item.quantity_prescribed - dispenseTarget.item.quantity_dispensed}
                value={dispenseQty}
                onChange={(e) => setDispenseQty(e.target.value)}
                required
              />
            </FormField>

            <FormField label="Counseling / Dispense Notes">
              <Textarea
                value={dispenseNotes}
                onChange={(e) => setDispenseNotes(e.target.value)}
                placeholder="Patient counseled on dosage schedule and side effects."
                rows={2}
              />
            </FormField>

            <div className="flex justify-end gap-2 pt-2">
              <Button type="button" variant="secondary" onClick={() => setDispenseTarget(null)}>
                Cancel
              </Button>
              <Button type="submit" disabled={dispenseMutation.isPending}>
                {dispenseMutation.isPending ? 'Dispensing...' : 'Confirm FEFO Dispense'}
              </Button>
            </div>
          </form>
        )}
      </Drawer>

      {/* Add Medication Drawer */}
      <Drawer
        open={newMedOpen}
        onOpenChange={setNewMedOpen}
        title="Add Formulary Medication"
        description="Register a standardized drug entry for prescribing and FEFO inventory management."
      >
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            createMedMutation.mutate();
          }}
        >
          <FormField label="Medication Code" required>
            <Input
              value={medForm.code}
              onChange={(e) => setMedForm((s) => ({ ...s, code: e.target.value.toUpperCase() }))}
              placeholder="MED-AZITH-500"
              required
            />
          </FormField>
          <FormField label="Generic Name" required>
            <Input
              value={medForm.generic_name}
              onChange={(e) => setMedForm((s) => ({ ...s, generic_name: e.target.value }))}
              required
            />
          </FormField>
          <div className="grid grid-cols-2 gap-3">
            <FormField label="Dosage Form" required>
              <SelectNative
                value={medForm.dosage_form}
                onChange={(e) => setMedForm((s) => ({ ...s, dosage_form: e.target.value }))}
              >
                <option value="tablet">Tablet</option>
                <option value="capsule">Capsule</option>
                <option value="syrup">Syrup</option>
                <option value="injection">Injection</option>
                <option value="inhaler">Inhaler</option>
                <option value="iv_fluid">IV Fluid</option>
              </SelectNative>
            </FormField>
            <FormField label="Strength" required>
              <Input
                value={medForm.strength}
                onChange={(e) => setMedForm((s) => ({ ...s, strength: e.target.value }))}
                placeholder="500 mg"
                required
              />
            </FormField>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <FormField label="Unit Price (USD)" required>
              <Input
                value={medForm.unit_price}
                onChange={(e) => setMedForm((s) => ({ ...s, unit_price: e.target.value }))}
                required
              />
            </FormField>
            <FormField label="Reorder Level" required>
              <Input
                type="number"
                min={0}
                value={medForm.reorder_level}
                onChange={(e) => setMedForm((s) => ({ ...s, reorder_level: e.target.value }))}
                required
              />
            </FormField>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="secondary" onClick={() => setNewMedOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={createMedMutation.isPending}>
              {createMedMutation.isPending ? 'Saving...' : 'Save Medication'}
            </Button>
          </div>
        </form>
      </Drawer>

      {/* Receive Batch Drawer */}
      <Drawer
        open={Boolean(batchTarget)}
        onOpenChange={(open) => !open && setBatchTarget(null)}
        title={`Receive Batch — ${batchTarget?.generic_name ?? ''}`}
        description="Log incoming lot number, expiry date, and exact unit cost for FEFO allocation."
      >
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            receiveBatchMutation.mutate();
          }}
        >
          <FormField label="Batch / Lot Number" required>
            <Input
              value={batchForm.batch_number}
              onChange={(e) => setBatchForm((s) => ({ ...s, batch_number: e.target.value }))}
              placeholder="LOT-2027-01"
              required
            />
          </FormField>
          <FormField label="Expiry Date (YYYY-MM-DD)" required>
            <Input
              type="date"
              value={batchForm.expiry_date}
              onChange={(e) => setBatchForm((s) => ({ ...s, expiry_date: e.target.value }))}
              required
            />
          </FormField>
          <div className="grid grid-cols-2 gap-3">
            <FormField label="Quantity Received" required>
              <Input
                type="number"
                min={1}
                value={batchForm.quantity_received}
                onChange={(e) => setBatchForm((s) => ({ ...s, quantity_received: e.target.value }))}
                required
              />
            </FormField>
            <FormField label="Unit Cost" required>
              <Input
                value={batchForm.unit_cost}
                onChange={(e) => setBatchForm((s) => ({ ...s, unit_cost: e.target.value }))}
                required
              />
            </FormField>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="secondary" onClick={() => setBatchTarget(null)}>
              Cancel
            </Button>
            <Button type="submit" disabled={receiveBatchMutation.isPending}>
              {receiveBatchMutation.isPending ? 'Receiving...' : 'Receive Batch'}
            </Button>
          </div>
        </form>
      </Drawer>
    </div>
  );
}
