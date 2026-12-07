import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { CheckCircle2, Plus } from 'lucide-react';
import type { HospitalPolicy } from '@hms/shared-types';
import { hospitalPolicySchema } from '@hms/validation';
import {
  Button,
  ConfirmDialog,
  DataTable,
  Drawer,
  FormField,
  Input,
  PageHeader,
  StatusBadge,
  statusToneFromValue,
  Textarea,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

type PolicyValues = { code: string; title: string; category: string; content: string; effective_from?: string };

export function PoliciesPage() {
  const { hasPermission } = useAuth();
  const canManage = hasPermission('hospital.policies.manage');
  const canApprove = hasPermission('hospital.policies.approve');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [drawerOpen, setDrawerOpen] = React.useState(false);
  const [approving, setApproving] = React.useState<HospitalPolicy | null>(null);

  const query = useQuery({
    queryKey: ['hospital-policies'],
    queryFn: () => apiClient.hospitalAdmin.policies({ per_page: 50 }),
  });

  const { register, handleSubmit, reset, formState: { errors } } = useForm<PolicyValues>({
    resolver: zodResolver(hospitalPolicySchema),
    defaultValues: { code: '', title: '', category: 'clinical_safety', content: '', effective_from: '' },
  });

  const createMutation = useMutation({
    mutationFn: (v: PolicyValues) => apiClient.hospitalAdmin.createPolicy({ ...v, effective_from: v.effective_from || null }),
    onSuccess: async () => {
      setDrawerOpen(false);
      await qc.invalidateQueries({ queryKey: ['hospital-policies'] });
      pushToast({ title: 'Policy draft created', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Save failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  const approveMutation = useMutation({
    mutationFn: (id: string) => apiClient.hospitalAdmin.approvePolicy(id),
    onSuccess: async () => {
      setApproving(null);
      await qc.invalidateQueries({ queryKey: ['hospital-policies'] });
      pushToast({ title: 'Policy approved & activated', tone: 'success' });
    },
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Hospital Admin' }, { label: 'Policies' }]}
        title="Hospital Policies & SOPs"
        description="Versioned governance policies; approved policies are immutable and audited."
        actions={
          canManage && (
            <Button onClick={() => { reset(); setDrawerOpen(true); }}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              New Policy Draft
            </Button>
          )
        }
      />

      <DataTable<HospitalPolicy>
        tableId="hospital-policies"
        data={query.data?.data ?? []}
        totalCount={query.data?.total ?? 0}
        isLoading={query.isLoading}
        columns={[
          { accessorKey: 'code', header: 'Code' },
          { accessorKey: 'title', header: 'Title' },
          { accessorKey: 'category', header: 'Category' },
          {
            accessorKey: 'version',
            header: 'Version',
            cell: ({ row }) => <span className="font-mono">v{row.original.version}</span>,
          },
          {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => (
              <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />
            ),
          },
          {
            id: 'actions',
            header: 'Actions',
            cell: ({ row }) =>
              canApprove && row.original.status === 'draft' ? (
                <Button size="sm" variant="outline" onClick={() => setApproving(row.original)}>
                  <CheckCircle2 className="h-3.5 w-3.5 text-[#15803D]" />
                  Approve
                </Button>
              ) : (
                <span className="text-[12px] text-[#64748B]">—</span>
              ),
          },
        ]}
      />

      <Drawer
        open={drawerOpen}
        onOpenChange={setDrawerOpen}
        title="Draft Hospital Policy"
        footer={
          <>
            <Button variant="outline" onClick={() => setDrawerOpen(false)}>Cancel</Button>
            <Button type="submit" form="pol-form" loading={createMutation.isPending}>Save Draft</Button>
          </>
        }
      >
        <form id="pol-form" onSubmit={handleSubmit((v) => createMutation.mutate(v))} className="space-y-4">
          <FormField label="Policy Code" htmlFor="pl-code" required error={errors.code?.message}>
            <Input id="pl-code" placeholder="POL-HYG-03" {...register('code')} />
          </FormField>
          <FormField label="Title" htmlFor="pl-title" required error={errors.title?.message}>
            <Input id="pl-title" {...register('title')} />
          </FormField>
          <FormField label="Category" htmlFor="pl-cat" required error={errors.category?.message}>
            <Input id="pl-cat" {...register('category')} />
          </FormField>
          <FormField label="Policy Content" htmlFor="pl-content" required error={errors.content?.message}>
            <Textarea id="pl-content" rows={5} {...register('content')} />
          </FormField>
        </form>
      </Drawer>

      <ConfirmDialog
        open={Boolean(approving)}
        onOpenChange={(o) => !o && setApproving(null)}
        title="Approve & Activate Policy"
        description={`Approving "${approving?.title}" v${approving?.version} will mark any prior active version as superseded and lock this version against edits.`}
        confirmLabel="Approve Policy"
        variant="primary"
        loading={approveMutation.isPending}
        onConfirm={() => {
          if (approving) approveMutation.mutate(approving.id);
        }}
      />
    </div>
  );
}
