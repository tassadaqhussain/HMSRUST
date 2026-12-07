import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, CheckCircle2, FlaskConical, Plus, TestTube2 } from 'lucide-react';
import type { LabOrderItem } from '@hms/shared-types';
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

export function LaboratoryPage() {
  const { user, hasPermission, branchId } = useAuth();
  const canOrder = hasPermission('lab.orders.manage');
  const canEnterResult = hasPermission('lab.results.enter');
  const canVerifyResult = hasPermission('lab.results.verify');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const branches = user?.branches ?? [];
  const [activeTab, setActiveTab] = React.useState<'orders' | 'catalog'>('orders');
  const [page, setPage] = React.useState(1);
  const [statusFilter, setStatusFilter] = React.useState('');

  // Order Test Drawer
  const [newOrderOpen, setNewOrderOpen] = React.useState(false);
  const [orderForm, setOrderForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    patient_id: '',
    ordered_by_doctor_id: '',
    lab_test_id: '',
    priority: 'routine',
  });

  // Enter Result Drawer
  const [resultTarget, setResultTarget] = React.useState<LabOrderItem | null>(null);
  const [resultForm, setResultForm] = React.useState({
    result_value: '',
    abnormal_flag: 'normal' as 'normal' | 'low' | 'high' | 'critical',
    result_notes: '',
  });

  const ordersQuery = useQuery({
    queryKey: ['lab-orders', page, statusFilter],
    queryFn: () =>
      apiClient.lab.orders({
        page,
        per_page: 25,
        status: statusFilter || undefined,
      }),
  });

  const testsQuery = useQuery({
    queryKey: ['lab-tests'],
    queryFn: () => apiClient.lab.tests(),
  });

  const patientsQuery = useQuery({
    queryKey: ['patients-dropdown'],
    queryFn: () => apiClient.patients.list({ per_page: 100 }),
    enabled: newOrderOpen,
  });

  const doctorsQuery = useQuery({
    queryKey: ['doctors-dropdown'],
    queryFn: () => apiClient.doctors.list({ per_page: 100 }),
    enabled: newOrderOpen,
  });

  const createOrderMutation = useMutation({
    mutationFn: () =>
      apiClient.lab.createOrder({
        ...orderForm,
        branch_id: orderForm.branch_id || branches[0]?.id,
      }),
    onSuccess: async () => {
      setNewOrderOpen(false);
      await qc.invalidateQueries({ queryKey: ['lab-orders'] });
      pushToast({ title: 'Laboratory test ordered', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Order failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const collectMutation = useMutation({
    mutationFn: (id: string) => apiClient.lab.collectSample(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['lab-orders'] });
      pushToast({ title: 'Specimen collected and barcoded', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Sample collection failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const enterResultMutation = useMutation({
    mutationFn: () => apiClient.lab.enterResult(resultTarget!.id, resultForm),
    onSuccess: async () => {
      setResultTarget(null);
      await qc.invalidateQueries({ queryKey: ['lab-orders'] });
      pushToast({ title: 'Result recorded; awaiting clinician verification', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Result entry failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const verifyMutation = useMutation({
    mutationFn: (id: string) => apiClient.lab.verifyResult(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['lab-orders'] });
      pushToast({ title: 'Lab result verified and locked immutable', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Verification failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const acknowledgeMutation = useMutation({
    mutationFn: (id: string) => apiClient.lab.acknowledgeCritical(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['lab-orders'] });
      pushToast({ title: 'Critical value alert acknowledged', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Acknowledgment failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const tests = testsQuery.data?.data ?? [];

  return (
    <div className="space-y-5">
      <PageHeader
        breadcrumbs={[{ label: 'Diagnostics & Pharmacy' }, { label: 'Laboratory (LIS)' }]}
        title="Laboratory Information System (LIS)"
        description="Specimen barcoding, structured result entry, abnormal/critical value flagging, and immutable clinician verification."
        actions={
          canOrder && (
            <Button
              onClick={() => {
                setOrderForm((s) => ({
                  ...s,
                  branch_id: branchId || branches[0]?.id || '',
                  lab_test_id: tests[0]?.id || s.lab_test_id,
                }));
                setNewOrderOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              Order Lab Test
            </Button>
          )
        }
      />

      <div className="flex flex-wrap gap-2 border-b border-[#E2E8F0] pb-2" role="tablist" aria-label="Laboratory views">
        <button
          type="button"
          role="tab"
          aria-selected={activeTab === 'orders'}
          onClick={() => setActiveTab('orders')}
          className={`rounded-[6px] px-3.5 py-2 text-[13px] font-medium transition-colors ${
            activeTab === 'orders'
              ? 'bg-[#2563EB] text-white'
              : 'bg-white text-[#475569] border border-[#E2E8F0] hover:bg-[#F8FAFC]'
          }`}
        >
          Lab Orders & Results
        </button>
        <button
          type="button"
          role="tab"
          aria-selected={activeTab === 'catalog'}
          onClick={() => setActiveTab('catalog')}
          className={`rounded-[6px] px-3.5 py-2 text-[13px] font-medium transition-colors ${
            activeTab === 'catalog'
              ? 'bg-[#2563EB] text-white'
              : 'bg-white text-[#475569] border border-[#E2E8F0] hover:bg-[#F8FAFC]'
          }`}
        >
          Test Catalog ({tests.length})
        </button>
      </div>

      {activeTab === 'orders' ? (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-3">
            <SelectNative
              aria-label="Filter lab order status"
              value={statusFilter}
              onChange={(e) => {
                setStatusFilter(e.target.value);
                setPage(1);
              }}
              className="w-52"
            >
              <option value="">All statuses</option>
              <option value="ordered">Ordered</option>
              <option value="sample_collected">Sample Collected</option>
              <option value="result_entered">Result Entered</option>
              <option value="verified">Verified</option>
            </SelectNative>
          </div>

          <DataTable<LabOrderItem>
            tableId="lab-orders"
            data={ordersQuery.data?.data ?? []}
            isLoading={ordersQuery.isLoading}
            page={page}
            perPage={25}
            totalCount={ordersQuery.data?.total ?? 0}
            onPageChange={setPage}
            columns={[
              {
                id: 'order_number',
                header: 'Order / Barcode',
                cell: ({ row }) => (
                  <div>
                    <div className="font-semibold text-[#0F172A]">{row.original.order_number}</div>
                    <div className="text-[12px] font-mono text-[#64748B]">
                      {row.original.specimen_barcode || 'Awaiting collection'}
                    </div>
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
                id: 'test',
                header: 'Test & Priority',
                cell: ({ row }) => (
                  <div className="space-y-1">
                    <div className="font-medium text-[#0F172A]">{row.original.test_name}</div>
                    <div className="flex items-center gap-2 text-[12px] text-[#64748B]">
                      <span>{row.original.test_code}</span>
                      <StatusBadge label={row.original.priority} tone={statusToneFromValue(row.original.priority)} />
                    </div>
                  </div>
                ),
              },
              {
                id: 'result',
                header: 'Result & Flag',
                cell: ({ row }) =>
                  row.original.result_value ? (
                    <div className="space-y-1">
                      <div className="font-semibold text-[#0F172A]">
                        {row.original.result_value} {row.original.result_unit}
                      </div>
                      <div className="flex flex-wrap items-center gap-1.5">
                        {row.original.abnormal_flag && (
                          <StatusBadge
                            label={row.original.abnormal_flag}
                            tone={statusToneFromValue(row.original.abnormal_flag)}
                          />
                        )}
                        {row.original.abnormal_flag === 'critical' && row.original.critical_acknowledged_at && (
                          <StatusBadge label="Critical Ack" tone="info" />
                        )}
                      </div>
                    </div>
                  ) : (
                    <span className="text-[12px] text-[#64748B]">Pending</span>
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
                header: 'Workflow',
                cell: ({ row }) => {
                  const ord = row.original;
                  return (
                    <div className="flex flex-wrap gap-2">
                      {canEnterResult && ord.status === 'ordered' && (
                        <Button
                          size="sm"
                          variant="secondary"
                          onClick={() => collectMutation.mutate(ord.id)}
                          disabled={collectMutation.isPending}
                        >
                          <TestTube2 className="h-3.5 w-3.5" aria-hidden="true" />
                          Collect Sample
                        </Button>
                      )}
                      {canEnterResult && ord.status === 'sample_collected' && (
                        <Button
                          size="sm"
                          onClick={() => {
                            setResultTarget(ord);
                            setResultForm({ result_value: '', abnormal_flag: 'normal', result_notes: '' });
                          }}
                        >
                          <FlaskConical className="h-3.5 w-3.5" aria-hidden="true" />
                          Enter Result
                        </Button>
                      )}
                      {canVerifyResult && ord.status === 'result_entered' && (
                        <Button
                          size="sm"
                          onClick={() => verifyMutation.mutate(ord.id)}
                          disabled={verifyMutation.isPending}
                        >
                          <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                          Verify Result
                        </Button>
                      )}
                      {canVerifyResult &&
                        ord.abnormal_flag === 'critical' &&
                        !ord.critical_acknowledged_at && (
                          <Button
                            size="sm"
                            variant="danger"
                            onClick={() => acknowledgeMutation.mutate(ord.id)}
                            disabled={acknowledgeMutation.isPending}
                          >
                            <AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" />
                            Acknowledge Critical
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
                <th className="px-4 py-3">Code</th>
                <th className="px-4 py-3">Test Name</th>
                <th className="px-4 py-3">Category / Specimen</th>
                <th className="px-4 py-3">Reference Range</th>
                <th className="px-4 py-3">TAT</th>
                <th className="px-4 py-3">Price</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#E2E8F0] text-[13px]">
              {tests.map((t) => (
                <tr key={t.id} className="hover:bg-[#F8FAFC]">
                  <td className="px-4 py-3 font-mono font-medium text-[#0F172A]">{t.code}</td>
                  <td className="px-4 py-3 font-medium text-[#0F172A]">{t.name}</td>
                  <td className="px-4 py-3 text-[#475569]">
                    {t.category} · {t.specimen_type}
                  </td>
                  <td className="px-4 py-3 text-[#475569]">
                    {t.reference_range ? `${t.reference_range} ${t.unit ?? ''}` : '—'}
                  </td>
                  <td className="px-4 py-3 text-[#475569]">{t.turnaround_hours}h</td>
                  <td className="px-4 py-3 font-medium text-[#0F172A]">
                    {t.currency} {t.price}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* Order Lab Test Drawer */}
      <Drawer
        open={newOrderOpen}
        onOpenChange={setNewOrderOpen}
        title="Order Laboratory Test"
        description="Creates a trackable LIS order ready for specimen collection and barcoding."
      >
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            createOrderMutation.mutate();
          }}
        >
          <FormField label="Patient" required>
            <SelectNative
              value={orderForm.patient_id}
              onChange={(e) => setOrderForm((s) => ({ ...s, patient_id: e.target.value }))}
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
              value={orderForm.ordered_by_doctor_id}
              onChange={(e) => setOrderForm((s) => ({ ...s, ordered_by_doctor_id: e.target.value }))}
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

          <FormField label="Lab Test" required>
            <SelectNative
              value={orderForm.lab_test_id}
              onChange={(e) => setOrderForm((s) => ({ ...s, lab_test_id: e.target.value }))}
              required
            >
              <option value="">Select test...</option>
              {tests.map((t) => (
                <option key={t.id} value={t.id}>
                  {t.code} — {t.name}
                </option>
              ))}
            </SelectNative>
          </FormField>

          <FormField label="Priority" required>
            <SelectNative
              value={orderForm.priority}
              onChange={(e) => setOrderForm((s) => ({ ...s, priority: e.target.value }))}
            >
              <option value="routine">Routine</option>
              <option value="urgent">Urgent</option>
              <option value="stat">STAT</option>
            </SelectNative>
          </FormField>

          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="secondary" onClick={() => setNewOrderOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={createOrderMutation.isPending}>
              {createOrderMutation.isPending ? 'Ordering...' : 'Submit Lab Order'}
            </Button>
          </div>
        </form>
      </Drawer>

      {/* Enter Result Drawer */}
      <Drawer
        open={Boolean(resultTarget)}
        onOpenChange={(open) => !open && setResultTarget(null)}
        title={`Enter Lab Result — ${resultTarget?.order_number ?? ''}`}
        description="Recorded results require clinician verification before locking as immutable."
      >
        {resultTarget && (
          <form
            className="space-y-4"
            onSubmit={(e) => {
              e.preventDefault();
              enterResultMutation.mutate();
            }}
          >
            <div className="rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] p-3 text-[13px]">
              <div className="font-semibold text-[#0F172A]">{resultTarget.test_name}</div>
              <div className="text-[#475569]">
                Reference: {resultTarget.reference_range || 'Standard'} {resultTarget.result_unit ?? ''}
              </div>
            </div>

            <FormField label={`Result Value (${resultTarget.result_unit || 'value'})`} required>
              <Input
                value={resultForm.result_value}
                onChange={(e) => setResultForm((s) => ({ ...s, result_value: e.target.value }))}
                placeholder="e.g. 6.4"
                required
              />
            </FormField>

            <FormField label="Abnormal / Critical Flag" required>
              <SelectNative
                value={resultForm.abnormal_flag}
                onChange={(e) =>
                  setResultForm((s) => ({
                    ...s,
                    abnormal_flag: e.target.value as 'normal' | 'low' | 'high' | 'critical',
                  }))
                }
              >
                <option value="normal">Normal</option>
                <option value="low">Low</option>
                <option value="high">High</option>
                <option value="critical">Critical</option>
              </SelectNative>
            </FormField>

            <FormField label="Technician Notes">
              <Textarea
                value={resultForm.result_notes}
                onChange={(e) => setResultForm((s) => ({ ...s, result_notes: e.target.value }))}
                rows={3}
              />
            </FormField>

            <div className="flex justify-end gap-2 pt-2">
              <Button type="button" variant="secondary" onClick={() => setResultTarget(null)}>
                Cancel
              </Button>
              <Button type="submit" disabled={enterResultMutation.isPending}>
                {enterResultMutation.isPending ? 'Saving...' : 'Save Result'}
              </Button>
            </div>
          </form>
        )}
      </Drawer>
    </div>
  );
}
