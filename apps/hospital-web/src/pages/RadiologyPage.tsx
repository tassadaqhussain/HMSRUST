import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { FileCheck2, Plus } from 'lucide-react';
import type { RadiologyOrderItem } from '@hms/shared-types';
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

export function RadiologyPage() {
  const { user, hasPermission, branchId } = useAuth();
  const canOrder = hasPermission('radiology.orders.manage');
  const canReport = hasPermission('radiology.reports.sign');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const branches = user?.branches ?? [];
  const [page, setPage] = React.useState(1);
  const [statusFilter, setStatusFilter] = React.useState('');

  const [newOrderOpen, setNewOrderOpen] = React.useState(false);
  const [orderForm, setOrderForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    patient_id: '',
    ordered_by_doctor_id: '',
    modality: 'xray',
    study_name: '',
    clinical_indication: '',
    priority: 'routine',
  });

  const [reportTarget, setReportTarget] = React.useState<RadiologyOrderItem | null>(null);
  const [reportForm, setReportForm] = React.useState({
    findings: '',
    impression: '',
    verify: true,
  });

  const ordersQuery = useQuery({
    queryKey: ['radiology-orders', page, statusFilter],
    queryFn: () =>
      apiClient.radiology.orders({
        page,
        per_page: 25,
        status: statusFilter || undefined,
      }),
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
      apiClient.radiology.createOrder({
        ...orderForm,
        branch_id: orderForm.branch_id || branches[0]?.id,
      }),
    onSuccess: async () => {
      setNewOrderOpen(false);
      await qc.invalidateQueries({ queryKey: ['radiology-orders'] });
      pushToast({ title: 'Imaging study ordered', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Imaging order failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const reportMutation = useMutation({
    mutationFn: () => apiClient.radiology.report(reportTarget!.id, reportForm),
    onSuccess: async () => {
      setReportTarget(null);
      await qc.invalidateQueries({ queryKey: ['radiology-orders'] });
      pushToast({
        title: reportForm.verify ? 'Radiology report signed & verified' : 'Draft radiology report saved',
        tone: 'success',
      });
    },
    onError: (e) =>
      pushToast({
        title: 'Report submission failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  return (
    <div className="space-y-5">
      <PageHeader
        breadcrumbs={[{ label: 'Diagnostics & Pharmacy' }, { label: 'Radiology (RIS)' }]}
        title="Radiology Information System (RIS)"
        description="Modality worklist, DICOM Study Instance UID tracking, and immutable radiologist report verification."
        actions={
          canOrder && (
            <Button
              onClick={() => {
                setOrderForm((s) => ({ ...s, branch_id: branchId || branches[0]?.id || '' }));
                setNewOrderOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              Order Imaging Study
            </Button>
          )
        }
      />

      <div className="flex flex-wrap items-center gap-3">
        <SelectNative
          aria-label="Filter radiology status"
          value={statusFilter}
          onChange={(e) => {
            setStatusFilter(e.target.value);
            setPage(1);
          }}
          className="w-48"
        >
          <option value="">All statuses</option>
          <option value="ordered">Ordered</option>
          <option value="reported">Reported (Draft)</option>
          <option value="verified">Verified</option>
        </SelectNative>
      </div>

      <DataTable<RadiologyOrderItem>
        tableId="radiology-orders"
        data={ordersQuery.data?.data ?? []}
        isLoading={ordersQuery.isLoading}
        page={page}
        perPage={25}
        totalCount={ordersQuery.data?.total ?? 0}
        onPageChange={setPage}
        columns={[
          {
            id: 'order_number',
            header: 'Study Order',
            cell: ({ row }) => (
              <div>
                <div className="font-semibold text-[#0F172A]">{row.original.order_number}</div>
                <div className="text-[12px] uppercase text-[#64748B]">{row.original.modality}</div>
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
            id: 'study',
            header: 'Study & Indication',
            cell: ({ row }) => (
              <div>
                <div className="font-medium text-[#0F172A]">{row.original.study_name}</div>
                <div className="text-[12px] text-[#475569]">{row.original.clinical_indication}</div>
                {row.original.study_instance_uid && (
                  <div className="text-[11px] font-mono text-[#64748B]">UID: {row.original.study_instance_uid}</div>
                )}
              </div>
            ),
          },
          {
            id: 'report',
            header: 'Impression',
            cell: ({ row }) =>
              row.original.impression ? (
                <div className="max-w-xs">
                  <div className="text-[13px] font-medium text-[#0F172A]">{row.original.impression}</div>
                  <div className="text-[12px] text-[#64748B]">
                    {row.original.verified_by_name
                      ? `Verified by ${row.original.verified_by_name}`
                      : row.original.reported_by_name}
                  </div>
                </div>
              ) : (
                <span className="text-[12px] text-[#64748B]">Awaiting report</span>
              ),
          },
          {
            id: 'status',
            header: 'Status',
            cell: ({ row }) => (
              <div className="flex flex-wrap items-center gap-1.5">
                <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />
                <StatusBadge label={row.original.priority} tone={statusToneFromValue(row.original.priority)} />
              </div>
            ),
          },
          {
            id: 'actions',
            header: 'Actions',
            cell: ({ row }) =>
              canReport && row.original.status !== 'verified' ? (
                <Button
                  size="sm"
                  onClick={() => {
                    setReportTarget(row.original);
                    setReportForm({
                      findings: row.original.findings ?? '',
                      impression: row.original.impression ?? '',
                      verify: true,
                    });
                  }}
                >
                  <FileCheck2 className="h-3.5 w-3.5" aria-hidden="true" />
                  Report & Verify
                </Button>
              ) : null,
          },
        ]}
      />

      {/* Order Study Drawer */}
      <Drawer
        open={newOrderOpen}
        onOpenChange={setNewOrderOpen}
        title="Order Imaging Study"
        description="Adds a study to the RIS modality worklist."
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

          <div className="grid grid-cols-2 gap-3">
            <FormField label="Modality" required>
              <SelectNative
                value={orderForm.modality}
                onChange={(e) => setOrderForm((s) => ({ ...s, modality: e.target.value }))}
              >
                <option value="xray">X-Ray</option>
                <option value="ct">CT</option>
                <option value="mri">MRI</option>
                <option value="ultrasound">Ultrasound</option>
                <option value="mammography">Mammography</option>
                <option value="fluoroscopy">Fluoroscopy</option>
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
          </div>

          <FormField label="Study Name" required>
            <Input
              value={orderForm.study_name}
              onChange={(e) => setOrderForm((s) => ({ ...s, study_name: e.target.value }))}
              placeholder="Chest X-Ray PA & Lateral"
              required
            />
          </FormField>

          <FormField label="Clinical Indication" required>
            <Textarea
              value={orderForm.clinical_indication}
              onChange={(e) => setOrderForm((s) => ({ ...s, clinical_indication: e.target.value }))}
              rows={3}
              required
            />
          </FormField>

          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="secondary" onClick={() => setNewOrderOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={createOrderMutation.isPending}>
              {createOrderMutation.isPending ? 'Ordering...' : 'Submit Study Order'}
            </Button>
          </div>
        </form>
      </Drawer>

      {/* Report & Verify Drawer */}
      <Drawer
        open={Boolean(reportTarget)}
        onOpenChange={(open) => !open && setReportTarget(null)}
        title={`Radiology Report — ${reportTarget?.order_number ?? ''}`}
        description="Verified reports are permanently locked and generate a DICOM Study Instance UID."
      >
        {reportTarget && (
          <form
            className="space-y-4"
            onSubmit={(e) => {
              e.preventDefault();
              reportMutation.mutate();
            }}
          >
            <div className="rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] p-3 text-[13px]">
              <div className="font-semibold text-[#0F172A]">{reportTarget.study_name}</div>
              <div className="text-[#475569]">
                {reportTarget.patient_name} ({reportTarget.patient_code}) · {reportTarget.modality.toUpperCase()}
              </div>
            </div>

            <FormField label="Findings" required>
              <Textarea
                value={reportForm.findings}
                onChange={(e) => setReportForm((s) => ({ ...s, findings: e.target.value }))}
                rows={4}
                required
              />
            </FormField>

            <FormField label="Impression" required>
              <Textarea
                value={reportForm.impression}
                onChange={(e) => setReportForm((s) => ({ ...s, impression: e.target.value }))}
                rows={2}
                required
              />
            </FormField>

            <label className="flex items-center gap-2 text-[13px] text-[#0F172A]">
              <input
                type="checkbox"
                checked={reportForm.verify}
                onChange={(e) => setReportForm((s) => ({ ...s, verify: e.target.checked }))}
                className="h-4 w-4 rounded border-[#CBD5E1] text-[#2563EB]"
              />
              <span>Sign and lock report as final verified</span>
            </label>

            <div className="flex justify-end gap-2 pt-2">
              <Button type="button" variant="secondary" onClick={() => setReportTarget(null)}>
                Cancel
              </Button>
              <Button type="submit" disabled={reportMutation.isPending}>
                {reportMutation.isPending ? 'Submitting...' : 'Submit Report'}
              </Button>
            </div>
          </form>
        )}
      </Drawer>
    </div>
  );
}
