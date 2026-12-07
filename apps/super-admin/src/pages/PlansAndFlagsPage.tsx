import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Plus } from 'lucide-react';
import type { FeatureFlag, SubscriptionPlan } from '@hms/shared-types';
import { subscriptionPlanSchema } from '@hms/validation';
import {
  Button,
  DataTable,
  Drawer,
  FormField,
  Input,
  PageHeader,
  StatusBadge,
  Switch,
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
  Textarea,
  useToast,
} from '@hms/ui';
import { apiClient } from '../lib/api';

export function PlansAndFlagsPage() {
  const { pushToast } = useToast();
  const qc = useQueryClient();
  const [planDrawer, setPlanDrawer] = React.useState(false);

  const plansQuery = useQuery({ queryKey: ['platform-plans'], queryFn: () => apiClient.platform.plans() });
  const flagsQuery = useQuery({ queryKey: ['platform-flags'], queryFn: () => apiClient.platform.featureFlags() });

  const form = useForm({
    resolver: zodResolver(subscriptionPlanSchema),
    defaultValues: {
      code: '',
      name: '',
      description: '',
      monthly_price: '499.00',
      annual_price: '4990.00',
      currency: 'USD',
      max_branches: 5,
      max_users: 200,
      storage_quota_mb: 50000,
    },
  });

  const createPlanMutation = useMutation({
    mutationFn: (v: Record<string, unknown>) =>
      apiClient.platform.createPlan({ ...v, included_modules: ['hospital_admin', 'patients', 'appointments', 'audit'] }),
    onSuccess: async () => {
      setPlanDrawer(false);
      await qc.invalidateQueries({ queryKey: ['platform-plans'] });
      pushToast({ title: 'Subscription plan created', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Error', description: err instanceof Error ? err.message : 'Failed', tone: 'error' }),
  });

  const toggleFlagMutation = useMutation({
    mutationFn: ({ id, enabled }: { id: string; enabled: boolean }) =>
      apiClient.platform.updateFeatureFlag(id, { is_global_enabled: enabled }),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['platform-flags'] });
      pushToast({ title: 'Feature flag updated', tone: 'success' });
    },
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Platform' }, { label: 'Plans & Feature Flags' }]}
        title="Subscription Plans & Feature Flags"
        description="Manage commercial SaaS pricing tiers and global capability rollouts."
      />

      <Tabs defaultValue="plans">
        <TabsList>
          <TabsTrigger value="plans">Subscription Plans</TabsTrigger>
          <TabsTrigger value="flags">Feature Flags</TabsTrigger>
        </TabsList>

        <TabsContent value="plans" className="pt-4 space-y-3">
          <div className="flex justify-end">
            <Button onClick={() => { form.reset(); setPlanDrawer(true); }}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              New Plan
            </Button>
          </div>
          <DataTable<SubscriptionPlan>
            tableId="platform-plans"
            data={plansQuery.data?.data ?? []}
            totalCount={plansQuery.data?.data?.length ?? 0}
            isLoading={plansQuery.isLoading}
            columns={[
              { accessorKey: 'code', header: 'Code' },
              { accessorKey: 'name', header: 'Plan Name' },
              {
                accessorKey: 'monthly_price',
                header: 'Monthly',
                cell: ({ row }) => <span className="font-mono">{row.original.currency} {row.original.monthly_price}</span>,
              },
              {
                accessorKey: 'annual_price',
                header: 'Annual',
                cell: ({ row }) => <span className="font-mono">{row.original.currency} {row.original.annual_price}</span>,
              },
              { accessorKey: 'max_branches', header: 'Max Branches' },
              {
                accessorKey: 'is_active',
                header: 'Status',
                cell: ({ row }) => (
                  <StatusBadge label={row.original.is_active ? 'Active' : 'Archived'} tone={row.original.is_active ? 'success' : 'neutral'} />
                ),
              },
            ]}
          />
        </TabsContent>

        <TabsContent value="flags" className="pt-4">
          <DataTable<FeatureFlag>
            tableId="platform-feature-flags"
            data={flagsQuery.data?.data ?? []}
            totalCount={flagsQuery.data?.data?.length ?? 0}
            isLoading={flagsQuery.isLoading}
            columns={[
              {
                accessorKey: 'key',
                header: 'Flag Key',
                cell: ({ row }) => <span className="font-mono text-[12px]">{row.original.key}</span>,
              },
              { accessorKey: 'name', header: 'Name' },
              { accessorKey: 'description', header: 'Description' },
              {
                accessorKey: 'is_global_enabled',
                header: 'Global Enabled',
                cell: ({ row }) => (
                  <Switch
                    aria-label={`Toggle ${row.original.key}`}
                    checked={row.original.is_global_enabled}
                    onCheckedChange={(checked) => toggleFlagMutation.mutate({ id: row.original.id, enabled: checked })}
                  />
                ),
              },
            ]}
          />
        </TabsContent>
      </Tabs>

      <Drawer
        open={planDrawer}
        onOpenChange={setPlanDrawer}
        title="Create Subscription Plan"
        footer={
          <>
            <Button variant="outline" onClick={() => setPlanDrawer(false)}>Cancel</Button>
            <Button type="submit" form="plan-form" loading={createPlanMutation.isPending}>Save Plan</Button>
          </>
        }
      >
        <form id="plan-form" onSubmit={form.handleSubmit((v) => createPlanMutation.mutate(v))} className="space-y-4">
          <FormField label="Code" htmlFor="pl-c" required error={form.formState.errors.code?.message}>
            <Input id="pl-c" placeholder="regional_plus" {...form.register('code')} />
          </FormField>
          <FormField label="Name" htmlFor="pl-n" required error={form.formState.errors.name?.message}>
            <Input id="pl-n" {...form.register('name')} />
          </FormField>
          <FormField label="Description" htmlFor="pl-d">
            <Textarea id="pl-d" {...form.register('description')} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Monthly Price" htmlFor="pl-mp" required error={form.formState.errors.monthly_price?.message}>
              <Input id="pl-mp" className="font-mono" {...form.register('monthly_price')} />
            </FormField>
            <FormField label="Annual Price" htmlFor="pl-ap" required error={form.formState.errors.annual_price?.message}>
              <Input id="pl-ap" className="font-mono" {...form.register('annual_price')} />
            </FormField>
          </div>
          <div className="grid gap-4 sm:grid-cols-3">
            <FormField label="Max Branches" htmlFor="pl-mb" required>
              <Input id="pl-mb" type="number" {...form.register('max_branches')} />
            </FormField>
            <FormField label="Max Users" htmlFor="pl-mu" required>
              <Input id="pl-mu" type="number" {...form.register('max_users')} />
            </FormField>
            <FormField label="Storage (MB)" htmlFor="pl-st" required>
              <Input id="pl-st" type="number" {...form.register('storage_quota_mb')} />
            </FormField>
          </div>
        </form>
      </Drawer>
    </div>
  );
}
