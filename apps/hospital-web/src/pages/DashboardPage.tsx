import { useQuery } from '@tanstack/react-query';
import { Building2, Calendar, ClipboardList, Layers, Shield, Stethoscope, UserCheck, Users } from 'lucide-react';
import {
  Alert,
  Button,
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
import { apiClient, useAuth } from '../lib/api';

export function DashboardPage({ onNavigate }: { onNavigate: (path: string) => void }) {
  const { user, hasPermission } = useAuth();
  const isAdminDashboard = hasPermission('hospital.branches.manage') || hasPermission('access.users.manage');
  const isClinicianDashboard = !isAdminDashboard && hasPermission('clinical.encounters.view');
  const isReceptionDashboard = !isAdminDashboard && !isClinicianDashboard && hasPermission('reception.queue.view');

  const query = useQuery({
    queryKey: ['hospital-dashboard'],
    queryFn: () => apiClient.hospitalAdmin.dashboard(),
    enabled: isAdminDashboard,
  });

  const opdQuery = useQuery({
    queryKey: ['dashboard-opd'],
    queryFn: () => apiClient.clinical.opdDashboard(),
    enabled: isClinicianDashboard,
  });

  const queueQuery = useQuery({
    queryKey: ['dashboard-queue'],
    queryFn: () => apiClient.reception.queue(),
    enabled: isReceptionDashboard,
  });

  if (isClinicianDashboard) {
    if (opdQuery.isLoading) return <Skeleton className="h-64 w-full" />;
    if (opdQuery.isError) {
      return (
        <ErrorState
          message={opdQuery.error instanceof Error ? opdQuery.error.message : 'Unable to load clinical dashboard.'}
          onRetry={() => void opdQuery.refetch()}
        />
      );
    }
    const opd = opdQuery.data!.data;
    return (
      <div className="space-y-6">
        <PageHeader
          breadcrumbs={[{ label: user?.tenant?.name || 'Hospital' }, { label: 'Clinician Dashboard' }]}
          title="Clinical Operations Dashboard"
          description={`Daily outpatient queue, active consultations, and pending chart signatures for ${user?.name ?? 'Clinician'}.`}
          actions={
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" onClick={() => onNavigate('/patients')}>
                <UserCheck className="h-4 w-4" aria-hidden="true" />
                Patient Directory
              </Button>
              <Button onClick={() => onNavigate('/opd')}>
                <Stethoscope className="h-4 w-4" aria-hidden="true" />
                Open OPD Workspace
              </Button>
            </div>
          }
        />

        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <MetricCard label="Waiting Queue" value={opd.metrics.waiting_patients} hint="Patients checked in today" icon={<ClipboardList className="h-4 w-4" />} />
          <MetricCard label="In-Progress Encounters" value={opd.metrics.in_progress_encounters} hint="Active consultations" icon={<Stethoscope className="h-4 w-4" />} />
          <MetricCard label="Unsigned Draft Notes" value={opd.metrics.unsigned_notes} hint="Awaiting clinician signature" icon={<Shield className="h-4 w-4" />} />
          <MetricCard label="Completed Today" value={opd.metrics.completed_today} hint="Signed outpatient visits" icon={<Calendar className="h-4 w-4" />} />
        </div>

        <div className="grid gap-6 lg:grid-cols-2">
          <Card>
            <CardHeader className="flex flex-row items-center justify-between">
              <CardTitle>Today&apos;s Waiting Queue</CardTitle>
              <button type="button" onClick={() => onNavigate('/opd')} className="text-[13px] font-medium text-[#2563EB] hover:underline cursor-pointer">
                Start consultations
              </button>
            </CardHeader>
            <CardContent className="space-y-2">
              {opd.waiting_queue.length === 0 ? (
                <p className="text-[13px] text-[#64748B]">No patients currently waiting in queue.</p>
              ) : (
                opd.waiting_queue.slice(0, 6).map((q) => (
                  <div key={q.id} className="flex items-center justify-between rounded-[6px] border border-[#E2E8F0] px-3 py-2.5 text-[13px]">
                    <div>
                      <span className="font-mono font-semibold text-[#1D4ED8]">{q.token_number}</span>
                      <span className="ml-2 font-medium text-[#0F172A]">{q.patient_name}</span>
                      <div className="text-[12px] text-[#64748B]">{q.doctor_name || 'OPD Triage'}</div>
                    </div>
                    <StatusBadge label={q.status} tone={statusToneFromValue(q.status)} />
                  </div>
                ))
              )}
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="flex flex-row items-center justify-between">
              <CardTitle>Active OPD Encounters</CardTitle>
              <button type="button" onClick={() => onNavigate('/appointments')} className="text-[13px] font-medium text-[#2563EB] hover:underline cursor-pointer">
                View schedule
              </button>
            </CardHeader>
            <CardContent className="space-y-2">
              {opd.active_encounters.length === 0 ? (
                <p className="text-[13px] text-[#64748B]">No open encounters right now.</p>
              ) : (
                opd.active_encounters.slice(0, 6).map((enc) => (
                  <div key={enc.id} className="flex items-center justify-between rounded-[6px] border border-[#E2E8F0] px-3 py-2.5 text-[13px]">
                    <div>
                      <div className="font-mono font-semibold text-[#0F172A]">{enc.encounter_number}</div>
                      <div className="text-[12px] text-[#475569]">{enc.patient_name}</div>
                    </div>
                    <StatusBadge label={enc.status} tone={statusToneFromValue(enc.status)} />
                  </div>
                ))
              )}
            </CardContent>
          </Card>
        </div>
      </div>
    );
  }

  if (isReceptionDashboard) {
    if (queueQuery.isLoading) return <Skeleton className="h-64 w-full" />;
    if (queueQuery.isError) {
      return (
        <ErrorState
          message={queueQuery.error instanceof Error ? queueQuery.error.message : 'Unable to load reception dashboard.'}
          onRetry={() => void queueQuery.refetch()}
        />
      );
    }
    const queue = queueQuery.data?.data ?? [];
    return (
      <div className="space-y-6">
        <PageHeader
          breadcrumbs={[{ label: user?.tenant?.name || 'Hospital' }, { label: 'Front Desk Dashboard' }]}
          title="Reception Operations Dashboard"
          description="Live patient registration, appointment check-ins, and queue progression."
          actions={
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" onClick={() => onNavigate('/patients')}>Patients &amp; MPI</Button>
              <Button variant="outline" onClick={() => onNavigate('/appointments')}>Appointments</Button>
              <Button onClick={() => onNavigate('/queue')}>Open Reception Queue</Button>
            </div>
          }
        />
        <div className="grid gap-4 sm:grid-cols-3">
          <MetricCard label="Waiting in Queue" value={queue.filter((q) => q.status === 'waiting').length} hint="Ready to be called" />
          <MetricCard label="Called to Room" value={queue.filter((q) => q.status === 'called').length} hint="Proceeding to desk/room" />
          <MetricCard label="In Consultation" value={queue.filter((q) => q.status === 'in_consultation').length} hint="Active outpatient visits" />
        </div>
      </div>
    );
  }

  if (!isAdminDashboard) {
    return (
      <div className="space-y-6">
        <PageHeader
          breadcrumbs={[{ label: user?.tenant?.name || 'Hospital' }, { label: 'Workspace' }]}
          title="Hospital Staff Workspace"
          description={`Signed in as ${user?.name ?? 'Staff'} (${user?.roles?.[0]?.name ?? 'Staff'}). Use the navigation sidebar to access your authorized modules.`}
        />
      </div>
    );
  }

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
        message={query.error instanceof Error ? query.error.message : 'Unable to load hospital dashboard.'}
        onRetry={() => void query.refetch()}
      />
    );
  }

  const data = query.data!.data;

  return (
    <div className="space-y-6">
      <PageHeader
        breadcrumbs={[{ label: user?.tenant?.name || 'Hospital' }, { label: 'Administration Dashboard' }]}
        title="Hospital Operations Overview"
        description={`Live tenant configuration and organizational status for ${user?.tenant?.name ?? 'your hospital'}.`}
      />

      {data.announcements.length > 0 && (
        <div className="space-y-2">
          {data.announcements.slice(0, 2).map((ann) => (
            <Alert key={ann.id} variant={ann.severity === 'critical' ? 'error' : ann.severity === 'warning' ? 'warning' : 'info'} title={ann.title}>
              {ann.body}
            </Alert>
          ))}
        </div>
      )}

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <MetricCard
          label="Active Branches"
          value={data.metrics.active_branches}
          hint={`${data.metrics.total_branches} total configured`}
          icon={<Building2 className="h-4 w-4" />}
        />
        <MetricCard
          label="Departments"
          value={data.metrics.active_departments}
          hint="Clinical & support units"
          icon={<Layers className="h-4 w-4" />}
        />
        <MetricCard
          label="Active Staff"
          value={data.metrics.active_staff}
          hint="Provisioned user accounts"
          icon={<Users className="h-4 w-4" />}
        />
        <MetricCard
          label="Billable Services"
          value={data.metrics.active_services}
          hint="Published catalog items"
          icon={<Stethoscope className="h-4 w-4" />}
        />
        <MetricCard
          label="Licensed Modules"
          value={data.metrics.enabled_modules_count}
          hint="Active platform entitlements"
          icon={<Shield className="h-4 w-4" />}
        />
      </div>

      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <CardTitle>Branch Operational Breakdown</CardTitle>
            <button
              type="button"
              onClick={() => onNavigate('/branches')}
              className="text-[13px] font-medium text-[#2563EB] hover:underline cursor-pointer"
            >
              Manage branches
            </button>
          </CardHeader>
          <CardContent className="p-0">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-[13px]">
                <thead className="border-b border-[#E2E8F0] bg-[#F8FAFC] text-[12px] font-semibold uppercase text-[#475569]">
                  <tr>
                    <th className="px-4 py-2.5">Code</th>
                    <th className="px-4 py-2.5">Branch Name</th>
                    <th className="px-4 py-2.5">Type</th>
                    <th className="px-4 py-2.5">Departments</th>
                    <th className="px-4 py-2.5">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#E2E8F0]">
                  {data.branch_breakdown.map((b) => (
                    <tr key={b.id} className="hover:bg-[#F8FAFC]">
                      <td className="px-4 py-3 font-medium tabular-nums">{b.code}</td>
                      <td className="px-4 py-3">{b.name}</td>
                      <td className="px-4 py-3 capitalize text-[#475569]">{b.branch_type}</td>
                      <td className="px-4 py-3 tabular-nums">{b.departments_count}</td>
                      <td className="px-4 py-3">
                        <StatusBadge label={b.is_active ? 'Active' : 'Inactive'} tone={b.is_active ? 'success' : 'error'} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <CardTitle>Recent Audit Trail</CardTitle>
            <button
              type="button"
              onClick={() => onNavigate('/audit')}
              className="text-[13px] font-medium text-[#2563EB] hover:underline cursor-pointer"
            >
              View full log
            </button>
          </CardHeader>
          <CardContent className="p-0">
            <div className="divide-y divide-[#E2E8F0]">
              {data.recent_audit_logs.map((entry) => (
                <div key={entry.id} className="flex items-center justify-between gap-3 px-5 py-3 text-[13px]">
                  <div className="min-w-0">
                    <div className="truncate font-medium text-[#0F172A]">{entry.action}</div>
                    <div className="text-[12px] text-[#64748B]">
                      {entry.entity_type || 'system'} {entry.entity_id ? `• ${entry.entity_id.slice(0, 8)}` : ''}
                    </div>
                  </div>
                  <div className="shrink-0 text-right">
                    <StatusBadge label={`#${entry.seq}`} tone={statusToneFromValue('valid')} />
                    <div className="mt-1 text-[11px] text-[#64748B] tabular-nums">
                      {new Date(entry.occurred_at).toLocaleString()}
                    </div>
                  </div>
                </div>
              ))}
            </div>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
