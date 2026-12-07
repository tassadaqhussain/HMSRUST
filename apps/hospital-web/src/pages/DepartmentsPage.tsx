import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Plus } from 'lucide-react';
import type { Department } from '@hms/shared-types';
import { departmentSchema } from '@hms/validation';
import { Button, DataTable, Drawer, FormField, Input, PageHeader, SelectNative, StatusBadge, useToast } from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

type DeptValues = {
  branch_id: string;
  code: string;
  name: string;
  category: string;
  cost_center_code?: string;
  phone_extension?: string;
  is_active: boolean;
};

export function DepartmentsPage() {
  const { user, hasPermission, branchId } = useAuth();
  const canManage = hasPermission('hospital.departments.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [page, setPage] = React.useState(1);
  const [search, setSearch] = React.useState('');
  const [drawerOpen, setDrawerOpen] = React.useState(false);

  const query = useQuery({
    queryKey: ['departments', page, search, branchId],
    queryFn: () => apiClient.hospitalAdmin.departments({ page, per_page: 25, search, branch_id: branchId || undefined }),
  });

  const branches = user?.branches ?? [];
  const { register, handleSubmit, reset, formState: { errors } } = useForm({
    resolver: zodResolver(departmentSchema),
    defaultValues: {
      branch_id: branchId || branches[0]?.id || '',
      code: '',
      name: '',
      category: 'clinical',
      cost_center_code: '',
      phone_extension: '',
      is_active: true,
    },
  });

  const createMutation = useMutation({
    mutationFn: (v: DeptValues) => apiClient.hospitalAdmin.createDepartment(v),
    onSuccess: async () => {
      setDrawerOpen(false);
      await qc.invalidateQueries({ queryKey: ['departments'] });
      pushToast({ title: 'Department created', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Save failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Hospital Admin' }, { label: 'Departments' }]}
        title="Departments"
        description="Clinical, diagnostic, emergency, and administrative departments scoped by branch."
        actions={
          canManage && (
            <Button
              onClick={() => {
                reset({
                  branch_id: branchId || branches[0]?.id || '',
                  code: '',
                  name: '',
                  category: 'clinical',
                  cost_center_code: '',
                  phone_extension: '',
                  is_active: true,
                });
                setDrawerOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              New Department
            </Button>
          )
        }
      />

      <DataTable<Department>
        tableId="hospital-departments"
        data={query.data?.data ?? []}
        totalCount={query.data?.total ?? 0}
        page={page}
        perPage={25}
        onPageChange={setPage}
        search={search}
        onSearchChange={setSearch}
        exportFilename="departments"
        isLoading={query.isLoading}
        errorMessage={query.isError ? 'Unable to load departments.' : null}
        columns={[
          { accessorKey: 'code', header: 'Code' },
          { accessorKey: 'name', header: 'Department' },
          { accessorKey: 'branch_name', header: 'Branch' },
          { accessorKey: 'category', header: 'Category' },
          { accessorKey: 'cost_center_code', header: 'Cost Center' },
          {
            accessorKey: 'is_active',
            header: 'Status',
            cell: ({ row }) => (
              <StatusBadge label={row.original.is_active ? 'Active' : 'Inactive'} tone={row.original.is_active ? 'success' : 'error'} />
            ),
          },
        ]}
      />

      <Drawer
        open={drawerOpen}
        onOpenChange={setDrawerOpen}
        title="Create Department"
        footer={
          <>
            <Button variant="outline" onClick={() => setDrawerOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" form="dept-form" loading={createMutation.isPending}>
              Create Department
            </Button>
          </>
        }
      >
        <form id="dept-form" onSubmit={handleSubmit((v) => createMutation.mutate(v))} className="space-y-4">
          <FormField label="Branch" htmlFor="dp-branch" required error={errors.branch_id?.message}>
            <SelectNative id="dp-branch" {...register('branch_id')}>
              {branches.map((b) => (
                <option key={b.id} value={b.id}>
                  {b.code} — {b.name}
                </option>
              ))}
            </SelectNative>
          </FormField>
          <FormField label="Code" htmlFor="dp-code" required error={errors.code?.message}>
            <Input id="dp-code" placeholder="NEUR" {...register('code')} />
          </FormField>
          <FormField label="Name" htmlFor="dp-name" required error={errors.name?.message}>
            <Input id="dp-name" placeholder="Neurology" {...register('name')} />
          </FormField>
          <FormField label="Category" htmlFor="dp-cat" required error={errors.category?.message}>
            <SelectNative id="dp-cat" {...register('category')}>
              <option value="clinical">Clinical</option>
              <option value="outpatient">Outpatient</option>
              <option value="emergency">Emergency</option>
              <option value="diagnostics">Diagnostics</option>
              <option value="pharmacy">Pharmacy</option>
              <option value="support">Administrative / Support</option>
            </SelectNative>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Cost Center" htmlFor="dp-cc" error={errors.cost_center_code?.message}>
              <Input id="dp-cc" placeholder="CC-400" {...register('cost_center_code')} />
            </FormField>
            <FormField label="Phone Extension" htmlFor="dp-ext" error={errors.phone_extension?.message}>
              <Input id="dp-ext" placeholder="4500" {...register('phone_extension')} />
            </FormField>
          </div>
        </form>
      </Drawer>
    </div>
  );
}
