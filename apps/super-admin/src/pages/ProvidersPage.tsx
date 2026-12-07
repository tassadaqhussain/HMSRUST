import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Lock, Plus, Trash2 } from 'lucide-react';
import type { ProviderConfig } from '@hms/shared-types';
import { providerConfigSchema } from '@hms/validation';
import {
  Alert,
  Button,
  DataTable,
  Drawer,
  FormField,
  Input,
  PageHeader,
  SelectNative,
  StatusBadge,
  useToast,
} from '@hms/ui';
import { apiClient } from '../lib/api';

export function ProvidersPage() {
  const { pushToast } = useToast();
  const qc = useQueryClient();
  const [drawerOpen, setDrawerOpen] = React.useState(false);

  const query = useQuery({
    queryKey: ['platform-providers'],
    queryFn: () => apiClient.platform.providers(),
  });

  const form = useForm({
    resolver: zodResolver(providerConfigSchema),
    defaultValues: {
      category: 'email' as const,
      driver: 'smtp',
      name: '',
      secret: '',
      is_active: true,
      is_default: false,
    },
  });

  const createMutation = useMutation({
    mutationFn: (v: Record<string, unknown>) => apiClient.platform.createProvider(v),
    onSuccess: async () => {
      setDrawerOpen(false);
      await qc.invalidateQueries({ queryKey: ['platform-providers'] });
      pushToast({ title: 'Provider saved with encrypted credentials', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Error', description: err instanceof Error ? err.message : 'Failed', tone: 'error' }),
  });

  const deleteMutation = useMutation({
    mutationFn: (id: string) => apiClient.platform.deleteProvider(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['platform-providers'] });
      pushToast({ title: 'Provider removed', tone: 'info' });
    },
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Platform' }, { label: 'Integration Providers' }]}
        title="Platform Integration Providers"
        description="Adapter-based Email, SMS, Payment, S3 Storage, and Push adapters with write-only encrypted credentials."
        actions={
          <Button onClick={() => { form.reset(); setDrawerOpen(true); }}>
            <Plus className="h-4 w-4" aria-hidden="true" />
            Add Provider
          </Button>
        }
      />

      <Alert variant="info">
        Provider secrets are encrypted with AES-256 on save and never returned in plaintext by the API.
      </Alert>

      <DataTable<ProviderConfig>
        tableId="platform-providers"
        data={query.data?.data ?? []}
        totalCount={query.data?.data?.length ?? 0}
        isLoading={query.isLoading}
        columns={[
          {
            accessorKey: 'category',
            header: 'Category',
            cell: ({ row }) => <span className="capitalize font-medium">{row.original.category}</span>,
          },
          { accessorKey: 'driver', header: 'Driver' },
          { accessorKey: 'name', header: 'Display Name' },
          {
            accessorKey: 'masked_hint',
            header: 'Credentials',
            cell: ({ row }) =>
              row.original.has_credentials ? (
                <span className="inline-flex items-center gap-1 font-mono text-[12px] text-[#15803D]">
                  <Lock className="h-3 w-3" aria-hidden="true" />
                  {row.original.masked_hint || 'Encrypted'}
                </span>
              ) : (
                <span className="text-[12px] text-[#64748B]">None</span>
              ),
          },
          {
            accessorKey: 'is_active',
            header: 'Status',
            cell: ({ row }) => (
              <StatusBadge label={row.original.is_active ? 'Active' : 'Inactive'} tone={row.original.is_active ? 'success' : 'neutral'} />
            ),
          },
          {
            id: 'actions',
            header: 'Actions',
            cell: ({ row }) => (
              <Button size="sm" variant="ghost" onClick={() => deleteMutation.mutate(row.original.id)}>
                <Trash2 className="h-4 w-4 text-[#DC2626]" />
                Remove
              </Button>
            ),
          },
        ]}
      />

      <Drawer
        open={drawerOpen}
        onOpenChange={setDrawerOpen}
        title="Configure Integration Provider"
        footer={
          <>
            <Button variant="outline" onClick={() => setDrawerOpen(false)}>Cancel</Button>
            <Button type="submit" form="prov-form" loading={createMutation.isPending}>Encrypt & Save</Button>
          </>
        }
      >
        <form id="prov-form" onSubmit={form.handleSubmit((v) => createMutation.mutate(v))} className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Category" htmlFor="pr-cat" required>
              <SelectNative id="pr-cat" {...form.register('category')}>
                <option value="email">Email</option>
                <option value="sms">SMS</option>
                <option value="payment">Payment Gateway</option>
                <option value="storage">Object Storage (S3)</option>
                <option value="push">Push Notifications</option>
              </SelectNative>
            </FormField>
            <FormField label="Adapter Driver" htmlFor="pr-drv" required error={form.formState.errors.driver?.message}>
              <Input id="pr-drv" placeholder="postmark / twilio / stripe" {...form.register('driver')} />
            </FormField>
          </div>
          <FormField label="Provider Name" htmlFor="pr-name" required error={form.formState.errors.name?.message}>
            <Input id="pr-name" placeholder="Primary SMS Gateway" {...form.register('name')} />
          </FormField>
          <FormField
            label="API Key / Secret (Write-only)"
            htmlFor="pr-sec"
            helperText="Stored encrypted at rest; only the last 4 characters are displayed afterward."
          >
            <Input id="pr-sec" type="password" {...form.register('secret')} />
          </FormField>
        </form>
      </Drawer>
    </div>
  );
}
