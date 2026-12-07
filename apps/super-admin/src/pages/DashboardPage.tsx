import { useQuery } from '@tanstack/react-query';
import { Activity, Building2, CreditCard, LifeBuoy, ShieldAlert } from 'lucide-react';
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  ErrorState,
  MetricCard,
  PageHeader,
  Skeleton,
  StatusBadge,
  statusToneFromValue,
} from '@hms/ui';
import { apiClient } from '../lib/api';

export function DashboardPage({ onNavigate }: { onNavigate: (path: string) => void }) {
  const query = useQuery({
    queryKey: ['platform-dashboard'],
    queryFn: () => apiClient.platform.dashboard(),
  });

  if (query.isLoading) {
    return (
      <div className="space-y-4">
        <Skeleton className="h-12 w-64" />
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
          {Array.from({ length: 5 }).map((_, i) => (
            <Skeleton key={i} className="h-28" />
          ))}
        </div>
      </div>
    );
  }

  if (query.isError) {
    return (
      <ErrorState
        message={query.error instanceof Error ? query.error.message : 'Unable to load platform dashboard.'}
        onRetry={() => void query.refetch()}
      />
    );
  }

  const data = query.data!.data;

  return (
    <div className="space-y-6">
      <PageHeader
        breadcrumbs={[{ label: 'Platform' }, { label: 'Overview' }]}
        title="Platform Operations Overview"
        description="Live multi-tenant hospital fleet, licensing health, and system infrastructure status."
      />

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <MetricCard
          label="Total Hospitals"
          value={data.metrics.total_tenants}
          hint={`${data.metrics.active_tenants} active • ${data.metrics.trial_tenants} trial`}
          icon={<Building2 className="h-4 w-4" />}
        />
        <MetricCard
          label="Pending Approvals"
          value={data.metrics.pending_tenants}
          hint="Awaiting onboarding activation"
          icon={<Activity className="h-4 w-4" />}
        />
        <MetricCard
          label="Suspended Tenants"
          value={data.metrics.suspended_tenants}
          hint="Access revoked"
          icon={<ShieldAlert className="h-4 w-4" />}
        />
        <MetricCard
          label="Open Support Tickets"
          value={data.metrics.open_support_tickets}
          hint="Operational requests"
          icon={<LifeBuoy className="h-4 w-4" />}
        />
        <MetricCard
          label="Active Plans"
          value={data.metrics.active_plans}
          hint="Commercial SaaS tiers"
          icon={<CreditCard className="h-4 w-4" />}
        />
      </div>

      <Card>
        <CardHeader>
          <CardTitle>Infrastructure Readiness</CardTitle>
        </CardHeader>
        <CardContent className="flex flex-wrap gap-6 text-[13px]">
          <div className="flex items-center gap-2">
            <span className="text-[#475569]">PostgreSQL 18:</span>
            <StatusBadge label={data.health.database} tone={statusToneFromValue(data.health.database)} />
          </div>
          <div className="flex items-center gap-2">
            <span className="text-[#475569]">Redis Cache & Queues:</span>
            <StatusBadge label={data.health.redis} tone={statusToneFromValue(data.health.redis)} />
          </div>
          <div className="flex items-center gap-2">
            <span className="text-[#475569]">Maintenance Mode:</span>
            <StatusBadge
              label={data.health.maintenance_mode ? 'Enabled' : 'Normal Operation'}
              tone={data.health.maintenance_mode ? 'warning' : 'success'}
            />
          </div>
        </CardContent>
      </Card>

      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <CardTitle>Recent Hospital Organizations</CardTitle>
            <button
              type="button"
              onClick={() => onNavigate('/tenants')}
              className="text-[13px] font-medium text-[#2563EB] hover:underline cursor-pointer"
            >
              Manage hospitals
            </button>
          </CardHeader>
          <CardContent className="p-0">
            <div className="divide-y divide-[#E2E8F0]">
              {data.recent_tenants.map((t) => (
                <div key={t.id} className="flex items-center justify-between px-5 py-3 text-[13px]">
                  <div>
                    <div className="font-medium text-[#0F172A]">{t.name}</div>
                    <div className="text-[12px] text-[#64748B]">{t.code} • {t.timezone}</div>
                  </div>
                  <StatusBadge label={t.status} tone={statusToneFromValue(t.status)} />
                </div>
              ))}
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <CardTitle>Recent Platform Audit Events</CardTitle>
            <button
              type="button"
              onClick={() => onNavigate('/health-audit')}
              className="text-[13px] font-medium text-[#2563EB] hover:underline cursor-pointer"
            >
              Verify chain
            </button>
          </CardHeader>
          <CardContent className="p-0">
            <div className="divide-y divide-[#E2E8F0]">
              {data.recent_audit_logs.map((entry) => (
                <div key={entry.id} className="flex items-center justify-between px-5 py-3 text-[13px]">
                  <div>
                    <div className="font-medium text-[#0F172A]">{entry.action}</div>
                    <div className="text-[12px] text-[#64748B]">{entry.entity_type || 'platform'}</div>
                  </div>
                  <span className="font-mono text-[12px] text-[#475569]">#{entry.seq}</span>
                </div>
              ))}
            </div>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
