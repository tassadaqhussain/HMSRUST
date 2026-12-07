import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Plus } from 'lucide-react';
import type { ServiceCatalogItem } from '@hms/shared-types';
import { serviceCatalogSchema } from '@hms/validation';
import { Button, DataTable, Drawer, FormField, Input, PageHeader, SelectNative, StatusBadge, useToast } from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

type ServiceValues = {
  department_id?: string;
  code: string;
  name: string;
  category: 'consultation' | 'procedure' | 'laboratory' | 'radiology' | 'room' | 'pharmacy' | 'package' | 'other';
  unit_price: string;
  tax_rate: string;
  currency: string;
  is_taxable: boolean;
  is_active: boolean;
};

export function ServiceCatalogPage() {
  const { user, hasPermission } = useAuth();
  const canManage = hasPermission('hospital.services.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();
  const [page, setPage] = React.useState(1);
  const [search, setSearch] = React.useState('');
  const [category, setCategory] = React.useState('');
  const [drawerOpen, setDrawerOpen] = React.useState(false);

  const query = useQuery({
    queryKey: ['service-catalog', page, search, category],
    queryFn: () => apiClient.hospitalAdmin.serviceCatalog({ page, per_page: 25, search, category }),
  });

  const deptsQuery = useQuery({
    queryKey: ['departments-all'],
    queryFn: () => apiClient.hospitalAdmin.departments({ per_page: 100 }),
  });

  const { register, handleSubmit, reset, formState: { errors } } = useForm({
    resolver: zodResolver(serviceCatalogSchema),
    defaultValues: {
      department_id: '',
      code: '',
      name: '',
      category: 'consultation' as const,
      unit_price: '0.00',
      tax_rate: '0.00',
      currency: user?.tenant?.currency || 'USD',
      is_taxable: false,
      is_active: true,
    },
  });

  const createMutation = useMutation({
    mutationFn: (v: ServiceValues) =>
      apiClient.hospitalAdmin.createServiceItem({ ...v, department_id: v.department_id || null }),
    onSuccess: async () => {
      setDrawerOpen(false);
      await qc.invalidateQueries({ queryKey: ['service-catalog'] });
      pushToast({ title: 'Service catalog item created', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Save failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Hospital Admin' }, { label: 'Service Catalog' }]}
        title="Hospital Service Catalog"
        description="Authoritative exact-decimal pricing schedule for consultations, procedures, diagnostics, and packages."
        actions={
          canManage && (
            <Button onClick={() => { reset(); setDrawerOpen(true); }}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              New Service Item
            </Button>
          )
        }
      />

      <DataTable<ServiceCatalogItem>
        tableId="hospital-service-catalog"
        data={query.data?.data ?? []}
        totalCount={query.data?.total ?? 0}
        page={page}
        perPage={25}
        onPageChange={setPage}
        search={search}
        onSearchChange={setSearch}
        exportFilename="service-catalog"
        isLoading={query.isLoading}
        errorMessage={query.isError ? 'Unable to load service catalog.' : null}
        toolbarExtra={
          <SelectNative
            aria-label="Filter by category"
            value={category}
            onChange={(e) => {
              setCategory(e.target.value);
              setPage(1);
            }}
            className="w-44"
          >
            <option value="">All Categories</option>
            <option value="consultation">Consultation</option>
            <option value="procedure">Procedure</option>
            <option value="laboratory">Laboratory</option>
            <option value="radiology">Radiology</option>
            <option value="room">Room</option>
            <option value="pharmacy">Pharmacy</option>
            <option value="package">Package</option>
          </SelectNative>
        }
        columns={[
          { accessorKey: 'code', header: 'Code' },
          { accessorKey: 'name', header: 'Service Name' },
          {
            accessorKey: 'category',
            header: 'Category',
            cell: ({ row }) => <span className="capitalize">{row.original.category}</span>,
          },
          {
            accessorKey: 'department_name',
            header: 'Department',
            cell: ({ row }) => row.original.department_name || 'Hospital-wide',
          },
          {
            accessorKey: 'unit_price',
            header: 'Unit Price',
            cell: ({ row }) => (
              <span className="font-mono tabular-nums">
                {row.original.currency} {row.original.unit_price}
              </span>
            ),
          },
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
        title="Add Service Catalog Item"
        description="Monetary values use exact decimal representation (no floating point rounding)."
        footer={
          <>
            <Button variant="outline" onClick={() => setDrawerOpen(false)}>Cancel</Button>
            <Button type="submit" form="svc-form" loading={createMutation.isPending}>Save Service</Button>
          </>
        }
      >
        <form id="svc-form" onSubmit={handleSubmit((v) => createMutation.mutate(v))} className="space-y-4">
          <FormField label="Service Code" htmlFor="sv-code" required error={errors.code?.message}>
            <Input id="sv-code" placeholder="PROC-MRI" {...register('code')} />
          </FormField>
          <FormField label="Service Name" htmlFor="sv-name" required error={errors.name?.message}>
            <Input id="sv-name" placeholder="Brain MRI without Contrast" {...register('name')} />
          </FormField>
          <FormField label="Category" htmlFor="sv-cat" required error={errors.category?.message}>
            <SelectNative id="sv-cat" {...register('category')}>
              <option value="consultation">Consultation</option>
              <option value="procedure">Procedure</option>
              <option value="laboratory">Laboratory</option>
              <option value="radiology">Radiology</option>
              <option value="room">Room</option>
              <option value="pharmacy">Pharmacy</option>
              <option value="package">Package</option>
              <option value="other">Other</option>
            </SelectNative>
          </FormField>
          <FormField label="Department (Optional)" htmlFor="sv-dept">
            <SelectNative id="sv-dept" {...register('department_id')}>
              <option value="">Hospital-wide</option>
              {(deptsQuery.data?.data ?? []).map((d) => (
                <option key={d.id} value={d.id}>{d.code} — {d.name}</option>
              ))}
            </SelectNative>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-3">
            <FormField label="Unit Price" htmlFor="sv-price" required error={errors.unit_price?.message}>
              <Input id="sv-price" className="font-mono" {...register('unit_price')} />
            </FormField>
            <FormField label="Tax Rate (%)" htmlFor="sv-tax" error={errors.tax_rate?.message}>
              <Input id="sv-tax" className="font-mono" {...register('tax_rate')} />
            </FormField>
            <FormField label="Currency" htmlFor="sv-curr" required error={errors.currency?.message}>
              <Input id="sv-curr" maxLength={3} {...register('currency')} />
            </FormField>
          </div>
        </form>
      </Drawer>
    </div>
  );
}
