import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { CheckCircle2, Plus, Settings2 } from 'lucide-react';
import type { TenantSummary } from '@hms/shared-types';
import { tenantOnboardSchema } from '@hms/validation';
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
  statusToneFromValue,
  Switch,
  useToast,
} from '@hms/ui';
import { apiClient } from '../lib/api';

const AVAILABLE_MODULES = [
  'hospital_admin',
  'patients',
  'appointments',
  'opd',
  'ipd',
  'icu',
  'pharmacy',
  'laboratory',
  'radiology',
  'billing',
  'accounting',
  'interoperability',
  'audit',
];

export function TenantsPage() {
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [page, setPage] = React.useState(1);
  const [search, setSearch] = React.useState('');
  const [statusFilter, setStatusFilter] = React.useState('');
  const [onboardOpen, setOnboardOpen] = React.useState(false);
  const [selectedTenantId, setSelectedTenantId] = React.useState<string | null>(null);
  const [suspending, setSuspending] = React.useState<TenantSummary | null>(null);

  const query = useQuery({
    queryKey: ['platform-tenants', page, search, statusFilter],
    queryFn: () => apiClient.platform.tenants({ page, per_page: 25, search, status: statusFilter }),
  });

  const plansQuery = useQuery({
    queryKey: ['platform-plans'],
    queryFn: () => apiClient.platform.plans(),
  });

  const detailQuery = useQuery({
    queryKey: ['platform-tenant-detail', selectedTenantId],
    queryFn: () => apiClient.platform.getTenant(selectedTenantId!),
    enabled: Boolean(selectedTenantId),
  });

  const form = useForm({
    resolver: zodResolver(tenantOnboardSchema),
    defaultValues: {
      code: '',
      name: '',
      legal_name: '',
      contact_email: '',
      contact_phone: '',
      timezone: 'UTC',
      currency: 'USD',
      subscription_plan_id: '',
      admin_name: '',
      admin_email: '',
      admin_password: '',
    },
  });

  const onboardMutation = useMutation({
    mutationFn: (v: Record<string, unknown>) =>
      apiClient.platform.createTenant({ ...v, subscription_plan_id: v.subscription_plan_id || null }),
    onSuccess: async () => {
      setOnboardOpen(false);
      await qc.invalidateQueries({ queryKey: ['platform-tenants'] });
      await qc.invalidateQueries({ queryKey: ['platform-dashboard'] });
      pushToast({ title: 'Hospital onboarded (Pending approval)', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Onboarding failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  const approveMutation = useMutation({
    mutationFn: (id: string) => apiClient.platform.approveTenant(id, { status: 'active' }),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['platform-tenants'] });
      await qc.invalidateQueries({ queryKey: ['platform-tenant-detail'] });
      await qc.invalidateQueries({ queryKey: ['platform-dashboard'] });
      pushToast({ title: 'Hospital approved & activated', tone: 'success' });
    },
  });

  const suspendMutation = useMutation({
    mutationFn: ({ id, reason }: { id: string; reason: string }) => apiClient.platform.suspendTenant(id, { reason }),
    onSuccess: async () => {
      setSuspending(null);
      await qc.invalidateQueries({ queryKey: ['platform-tenants'] });
      await qc.invalidateQueries({ queryKey: ['platform-tenant-detail'] });
      pushToast({ title: 'Hospital suspended and tokens revoked', tone: 'info' });
    },
  });

  const reactivateMutation = useMutation({
    mutationFn: (id: string) => apiClient.platform.reactivateTenant(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['platform-tenants'] });
      await qc.invalidateQueries({ queryKey: ['platform-tenant-detail'] });
      pushToast({ title: 'Hospital reactivated', tone: 'success' });
    },
  });

  const toggleModuleMutation = useMutation({
    mutationFn: ({ tenantId, moduleCode, isEnabled }: { tenantId: string; moduleCode: string; isEnabled: boolean }) =>
      apiClient.platform.updateTenantModules(tenantId, [{ module_code: moduleCode, is_enabled: isEnabled }]),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['platform-tenant-detail'] });
      pushToast({ title: 'Module license updated', tone: 'success' });
    },
  });

  const detail = detailQuery.data?.data;
  const enabledSet = new Set((detail?.module_licenses ?? []).filter((m) => m.is_enabled).map((m) => m.module_code));

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Platform' }, { label: 'Hospital Organizations' }]}
        title="Hospital Organizations (Tenants)"
        description="Onboard, approve, suspend, and configure module licenses per hospital tenant."
        actions={
          <Button onClick={() => { form.reset(); setOnboardOpen(true); }}>
            <Plus className="h-4 w-4" aria-hidden="true" />
            Onboard Hospital
          </Button>
        }
      />

      <DataTable<TenantSummary>
        tableId="platform-tenants"
        data={query.data?.data ?? []}
        totalCount={query.data?.total ?? 0}
        page={page}
        perPage={25}
        onPageChange={setPage}
        search={search}
        onSearchChange={setSearch}
        exportFilename="platform-hospitals"
        isLoading={query.isLoading}
        errorMessage={query.isError ? 'Unable to load hospital tenants.' : null}
        toolbarExtra={
          <SelectNative
            aria-label="Filter by status"
            value={statusFilter}
            onChange={(e) => {
              setStatusFilter(e.target.value);
              setPage(1);
            }}
            className="w-40"
          >
            <option value="">All Statuses</option>
            <option value="pending">Pending</option>
            <option value="trial">Trial</option>
            <option value="active">Active</option>
            <option value="suspended">Suspended</option>
          </SelectNative>
        }
        columns={[
          { accessorKey: 'code', header: 'Code' },
          { accessorKey: 'name', header: 'Hospital Name' },
          { accessorKey: 'plan_name', header: 'Plan' },
          { accessorKey: 'branches_count', header: 'Branches' },
          { accessorKey: 'users_count', header: 'Users' },
          {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />,
          },
          {
            id: 'actions',
            header: 'Actions',
            cell: ({ row }) => (
              <div className="flex items-center gap-2">
                {row.original.status === 'pending' && (
                  <Button size="sm" variant="primary" onClick={() => approveMutation.mutate(row.original.id)}>
                    <CheckCircle2 className="h-3.5 w-3.5" />
                    Approve
                  </Button>
                )}
                <Button size="sm" variant="outline" onClick={() => setSelectedTenantId(row.original.id)}>
                  <Settings2 className="h-3.5 w-3.5" />
                  Manage
                </Button>
              </div>
            ),
          },
        ]}
      />

      {/* Onboard Drawer */}
      <Drawer
        open={onboardOpen}
        onOpenChange={setOnboardOpen}
        title="Onboard Hospital Organization"
        description="Creates the hospital tenant, primary campus branch, and initial Hospital Admin user."
        footer={
          <>
            <Button variant="outline" onClick={() => setOnboardOpen(false)}>Cancel</Button>
            <Button type="submit" form="onboard-form" loading={onboardMutation.isPending}>Create Tenant</Button>
          </>
        }
      >
        <form id="onboard-form" onSubmit={form.handleSubmit((v) => onboardMutation.mutate(v))} className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Hospital Code" htmlFor="ob-code" required error={form.formState.errors.code?.message}>
              <Input id="ob-code" placeholder="SUMMIT" {...form.register('code')} />
            </FormField>
            <FormField label="Currency" htmlFor="ob-curr" required error={form.formState.errors.currency?.message}>
              <Input id="ob-curr" maxLength={3} {...form.register('currency')} />
            </FormField>
          </div>
          <FormField label="Hospital Name" htmlFor="ob-name" required error={form.formState.errors.name?.message}>
            <Input id="ob-name" placeholder="Summit Regional Medical Center" {...form.register('name')} />
          </FormField>
          <FormField label="Subscription Plan" htmlFor="ob-plan">
            <SelectNative id="ob-plan" {...form.register('subscription_plan_id')}>
              <option value="">Default Active Plan</option>
              {(plansQuery.data?.data ?? []).map((p) => (
                <option key={p.id} value={p.id}>{p.name} ({p.currency} {p.monthly_price}/mo)</option>
              ))}
            </SelectNative>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Operations Email" htmlFor="ob-cemail" required error={form.formState.errors.contact_email?.message}>
              <Input id="ob-cemail" type="email" {...form.register('contact_email')} />
            </FormField>
            <FormField label="Timezone" htmlFor="ob-tz" required error={form.formState.errors.timezone?.message}>
              <Input id="ob-tz" {...form.register('timezone')} />
            </FormField>
          </div>
          <div className="border-t border-[#E2E8F0] pt-4 space-y-3">
            <div className="text-[13px] font-semibold text-[#0F172A]">Initial Hospital Administrator</div>
            <FormField label="Admin Full Name" htmlFor="ob-aname" required error={form.formState.errors.admin_name?.message}>
              <Input id="ob-aname" {...form.register('admin_name')} />
            </FormField>
            <FormField label="Admin Email" htmlFor="ob-aemail" required error={form.formState.errors.admin_email?.message}>
              <Input id="ob-aemail" type="email" {...form.register('admin_email')} />
            </FormField>
            <FormField label="Initial Password (min 12 chars)" htmlFor="ob-apass" required error={form.formState.errors.admin_password?.message}>
              <Input id="ob-apass" type="password" {...form.register('admin_password')} />
            </FormField>
          </div>
        </form>
      </Drawer>

      {/* Tenant Management & Module Licensing Drawer */}
      <Drawer
        open={Boolean(selectedTenantId)}
        onOpenChange={(o) => !o && setSelectedTenantId(null)}
        title={detail ? `${detail.name} (${detail.code})` : 'Hospital Details'}
        description={detail?.contact_email || 'Lifecycle & module license management'}
      >
        {detail && (
          <div className="space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-[8px] border border-[#E2E8F0] bg-[#F8FAFC] p-4">
              <div>
                <div className="text-[12px] text-[#64748B]">Current Status</div>
                <div className="mt-1">
                  <StatusBadge label={detail.status} tone={statusToneFromValue(detail.status)} />
                </div>
              </div>
              <div className="flex flex-wrap gap-2">
                {detail.status === 'pending' && (
                  <Button size="sm" onClick={() => approveMutation.mutate(detail.id)}>
                    Approve & Activate
                  </Button>
                )}
                {(detail.status === 'active' || detail.status === 'trial') && (
                  <Button size="sm" variant="danger" onClick={() => setSuspending(detail)}>
                    Suspend Hospital
                  </Button>
                )}
                {detail.status === 'suspended' && (
                  <Button size="sm" onClick={() => reactivateMutation.mutate(detail.id)}>
                    Reactivate Hospital
                  </Button>
                )}
              </div>
            </div>

            <div>
              <h3 className="mb-3 text-[14px] font-semibold text-[#0F172A]">Module Entitlements</h3>
              <div className="divide-y divide-[#E2E8F0] rounded-[8px] border border-[#E2E8F0]">
                {AVAILABLE_MODULES.map((mod) => {
                  const enabled = enabledSet.has(mod);
                  return (
                    <div key={mod} className="flex items-center justify-between px-4 py-2.5 text-[13px]">
                      <span className="font-mono">{mod}</span>
                      <Switch
                        aria-label={`Toggle ${mod}`}
                        checked={enabled}
                        onCheckedChange={(checked) =>
                          toggleModuleMutation.mutate({ tenantId: detail.id, moduleCode: mod, isEnabled: checked })
                        }
                      />
                    </div>
                  );
                })}
              </div>
            </div>
          </div>
        )}
      </Drawer>

      <ConfirmDialog
        open={Boolean(suspending)}
        onOpenChange={(o) => !o && setSuspending(null)}
        title="Suspend Hospital Organization"
        description={`Suspending ${suspending?.name} immediately revokes all active staff tokens and blocks logins.`}
        confirmLabel="Suspend Hospital"
        requireReason={true}
        reasonLabel="Audit Reason for Suspension"
        loading={suspendMutation.isPending}
        onConfirm={(reason) => {
          if (suspending && reason) {
            suspendMutation.mutate({ id: suspending.id, reason });
          }
        }}
      />
    </div>
  );
}
