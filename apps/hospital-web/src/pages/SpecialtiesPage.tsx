import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Plus } from 'lucide-react';
import type { Specialty } from '@hms/shared-types';
import { specialtySchema } from '@hms/validation';
import { Button, DataTable, Drawer, FormField, Input, PageHeader, StatusBadge, Textarea, useToast } from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

type SpecValues = { code: string; name: string; description?: string; is_active: boolean };

export function SpecialtiesPage() {
  const { hasPermission } = useAuth();
  const canManage = hasPermission('hospital.specialties.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();
  const [page, setPage] = React.useState(1);
  const [search, setSearch] = React.useState('');
  const [drawerOpen, setDrawerOpen] = React.useState(false);

  const query = useQuery({
    queryKey: ['specialties', page, search],
    queryFn: () => apiClient.hospitalAdmin.specialties({ page, per_page: 25, search }),
  });

  const { register, handleSubmit, reset, formState: { errors } } = useForm({
    resolver: zodResolver(specialtySchema),
    defaultValues: { code: '', name: '', description: '', is_active: true },
  });

  const createMutation = useMutation({
    mutationFn: (v: SpecValues) => apiClient.hospitalAdmin.createSpecialty(v),
    onSuccess: async () => {
      setDrawerOpen(false);
      await qc.invalidateQueries({ queryKey: ['specialties'] });
      pushToast({ title: 'Specialty created', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Error', description: err instanceof Error ? err.message : 'Failed', tone: 'error' }),
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Hospital Admin' }, { label: 'Specialties' }]}
        title="Clinical Specialties"
        description="Medical and surgical specialty catalog used across doctor profiles and scheduling."
        actions={
          canManage && (
            <Button onClick={() => { reset(); setDrawerOpen(true); }}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              New Specialty
            </Button>
          )
        }
      />

      <DataTable<Specialty>
        tableId="hospital-specialties"
        data={query.data?.data ?? []}
        totalCount={query.data?.total ?? 0}
        page={page}
        perPage={25}
        onPageChange={setPage}
        search={search}
        onSearchChange={setSearch}
        isLoading={query.isLoading}
        errorMessage={query.isError ? 'Unable to load specialties.' : null}
        columns={[
          { accessorKey: 'code', header: 'Code' },
          { accessorKey: 'name', header: 'Specialty' },
          { accessorKey: 'description', header: 'Description' },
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
        title="Add Clinical Specialty"
        footer={
          <>
            <Button variant="outline" onClick={() => setDrawerOpen(false)}>Cancel</Button>
            <Button type="submit" form="spec-form" loading={createMutation.isPending}>Save Specialty</Button>
          </>
        }
      >
        <form id="spec-form" onSubmit={handleSubmit((v) => createMutation.mutate(v))} className="space-y-4">
          <FormField label="Code" htmlFor="sp-code" required error={errors.code?.message}>
            <Input id="sp-code" placeholder="ORTH" {...register('code')} />
          </FormField>
          <FormField label="Specialty Name" htmlFor="sp-name" required error={errors.name?.message}>
            <Input id="sp-name" placeholder="Orthopedic Surgery" {...register('name')} />
          </FormField>
          <FormField label="Description" htmlFor="sp-desc" error={errors.description?.message}>
            <Textarea id="sp-desc" {...register('description')} />
          </FormField>
        </form>
      </Drawer>
    </div>
  );
}
