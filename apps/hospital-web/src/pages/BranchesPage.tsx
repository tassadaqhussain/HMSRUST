import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Plus } from 'lucide-react';
import type { Branch } from '@hms/shared-types';
import { branchSchema } from '@hms/validation';
import {
  Button,
  ConfirmDialog,
  DataTable,
  Drawer,
  FormField,
  Input,
  PageHeader,
  SelectNative,
  StatusBadge,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

type BranchValues = {
  code: string;
  name: string;
  branch_type: 'main' | 'satellite' | 'clinic' | 'diagnostic';
  phone?: string;
  email?: string;
  timezone: string;
  is_active: boolean;
};

export function BranchesPage() {
  const { hasPermission, refreshUser } = useAuth();
  const canManage = hasPermission('hospital.branches.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [page, setPage] = React.useState(1);
  const [search, setSearch] = React.useState('');
  const [drawerOpen, setDrawerOpen] = React.useState(false);
  const [editing, setEditing] = React.useState<Branch | null>(null);
  const [deactivating, setDeactivating] = React.useState<Branch | null>(null);

  const query = useQuery({
    queryKey: ['branches', page, search],
    queryFn: () => apiClient.hospitalAdmin.branches({ page, per_page: 25, search }),
  });

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm({
    resolver: zodResolver(branchSchema),
    defaultValues: { code: '', name: '', branch_type: 'clinic' as const, phone: '', email: '', timezone: 'UTC', is_active: true },
  });

  const openCreate = () => {
    setEditing(null);
    reset({ code: '', name: '', branch_type: 'clinic', phone: '', email: '', timezone: 'UTC', is_active: true });
    setDrawerOpen(true);
  };

  const openEdit = (branch: Branch) => {
    setEditing(branch);
    reset({
      code: branch.code,
      name: branch.name,
      branch_type: branch.branch_type,
      phone: branch.phone || '',
      email: branch.email || '',
      timezone: branch.timezone || 'UTC',
      is_active: branch.is_active,
    });
    setDrawerOpen(true);
  };

  const saveMutation = useMutation({
    mutationFn: (values: BranchValues) =>
      editing
        ? apiClient.hospitalAdmin.updateBranch(editing.id, { ...values, email: values.email || null, phone: values.phone || null })
        : apiClient.hospitalAdmin.createBranch({ ...values, email: values.email || null, phone: values.phone || null }),
    onSuccess: async () => {
      setDrawerOpen(false);
      await qc.invalidateQueries({ queryKey: ['branches'] });
      await refreshUser();
      pushToast({ title: editing ? 'Branch updated' : 'Branch created', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Save failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  const deactivateMutation = useMutation({
    mutationFn: (id: string) => apiClient.hospitalAdmin.deactivateBranch(id),
    onSuccess: async () => {
      setDeactivating(null);
      await qc.invalidateQueries({ queryKey: ['branches'] });
      await refreshUser();
      pushToast({ title: 'Branch deactivated', tone: 'info' });
    },
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Hospital Admin' }, { label: 'Branches' }]}
        title="Hospital Branches"
        description="Manage main campuses, outpatient clinics, and diagnostic centers."
        actions={
          canManage && (
            <Button onClick={openCreate}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              New Branch
            </Button>
          )
        }
      />

      <DataTable<Branch>
        tableId="hospital-branches"
        data={query.data?.data ?? []}
        totalCount={query.data?.meta?.total ?? query.data?.total ?? 0}
        page={page}
        perPage={25}
        onPageChange={setPage}
        search={search}
        onSearchChange={(v) => {
          setSearch(v);
          setPage(1);
        }}
        exportFilename="hospital-branches"
        isLoading={query.isLoading}
        errorMessage={query.isError ? 'Unable to fetch branches.' : null}
        onRetry={() => void query.refetch()}
        columns={[
          { accessorKey: 'code', header: 'Code' },
          { accessorKey: 'name', header: 'Branch Name' },
          {
            accessorKey: 'branch_type',
            header: 'Type',
            cell: ({ row }) => <span className="capitalize">{row.original.branch_type}</span>,
          },
          { accessorKey: 'timezone', header: 'Timezone' },
          {
            accessorKey: 'is_active',
            header: 'Status',
            cell: ({ row }) => (
              <StatusBadge label={row.original.is_active ? 'Active' : 'Inactive'} tone={row.original.is_active ? 'success' : 'error'} />
            ),
          },
          ...(canManage
            ? [
                {
                  id: 'actions',
                  header: 'Actions',
                  cell: ({ row }: { row: { original: Branch } }) => (
                    <div className="flex items-center gap-2">
                      <Button variant="outline" size="sm" onClick={() => openEdit(row.original)}>
                        Edit
                      </Button>
                      {row.original.is_active && (
                        <Button variant="ghost" size="sm" onClick={() => setDeactivating(row.original)}>
                          Deactivate
                        </Button>
                      )}
                    </div>
                  ),
                },
              ]
            : []),
        ]}
      />

      <Drawer
        open={drawerOpen}
        onOpenChange={setDrawerOpen}
        title={editing ? `Edit Branch (${editing.code})` : 'Create Hospital Branch'}
        description="Branch codes must be unique within your hospital."
        footer={
          <>
            <Button variant="outline" onClick={() => setDrawerOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" form="branch-form" loading={saveMutation.isPending}>
              Save Branch
            </Button>
          </>
        }
      >
        <form id="branch-form" onSubmit={handleSubmit((v) => saveMutation.mutate(v))} className="space-y-4">
          <FormField label="Branch Code" htmlFor="br-code" required error={errors.code?.message}>
            <Input id="br-code" placeholder="NORTH" {...register('code')} />
          </FormField>
          <FormField label="Branch Name" htmlFor="br-name" required error={errors.name?.message}>
            <Input id="br-name" placeholder="Northside Surgical Center" {...register('name')} />
          </FormField>
          <FormField label="Branch Type" htmlFor="br-type" required error={errors.branch_type?.message}>
            <SelectNative id="br-type" {...register('branch_type')}>
              <option value="main">Main Campus</option>
              <option value="satellite">Satellite Hospital</option>
              <option value="clinic">Outpatient Clinic</option>
              <option value="diagnostic">Diagnostic Center</option>
            </SelectNative>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Phone" htmlFor="br-phone" error={errors.phone?.message}>
              <Input id="br-phone" {...register('phone')} />
            </FormField>
            <FormField label="Email" htmlFor="br-email" error={errors.email?.message}>
              <Input id="br-email" type="email" {...register('email')} />
            </FormField>
          </div>
          <FormField label="Timezone" htmlFor="br-tz" required error={errors.timezone?.message}>
            <Input id="br-tz" {...register('timezone')} />
          </FormField>
        </form>
      </Drawer>

      <ConfirmDialog
        open={Boolean(deactivating)}
        onOpenChange={(o) => !o && setDeactivating(null)}
        title="Deactivate Branch"
        description={`Deactivate ${deactivating?.name}? Historical clinical and financial records remain preserved.`}
        confirmLabel="Deactivate"
        loading={deactivateMutation.isPending}
        onConfirm={() => {
          if (deactivating) deactivateMutation.mutate(deactivating.id);
        }}
      />
    </div>
  );
}
