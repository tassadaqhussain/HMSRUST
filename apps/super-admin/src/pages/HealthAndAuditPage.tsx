import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ShieldCheck } from 'lucide-react';
import type { AuditLogEntry } from '@hms/shared-types';
import { Alert, Button, Card, CardContent, CardHeader, CardTitle, DataTable, PageHeader, Switch, useToast } from '@hms/ui';
import { apiClient } from '../lib/api';

export function HealthAndAuditPage() {
  const { pushToast } = useToast();
  const qc = useQueryClient();
  const [page, setPage] = React.useState(1);

  const maintenanceQuery = useQuery({
    queryKey: ['platform-maintenance'],
    queryFn: () => apiClient.platform.getMaintenance(),
  });

  const auditQuery = useQuery({
    queryKey: ['platform-audit-logs', page],
    queryFn: () => apiClient.platform.auditLogs({ page, per_page: 50 }),
  });

  const verifyMutation = useMutation({
    mutationFn: () => apiClient.platform.verifyAuditChain(),
  });

  const toggleMaintenance = useMutation({
    mutationFn: (enabled: boolean) => apiClient.platform.setMaintenance({ enabled }),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['platform-maintenance'] });
      await qc.invalidateQueries({ queryKey: ['platform-dashboard'] });
      pushToast({ title: 'Maintenance setting updated', tone: 'info' });
    },
  });

  return (
    <div className="space-y-6">
      <PageHeader
        breadcrumbs={[{ label: 'Platform' }, { label: 'Health & Audit' }]}
        title="Platform Maintenance & Audit Trail"
        description="Global maintenance controls and tamper-evident platform audit log verification."
        actions={
          <Button variant="outline" onClick={() => verifyMutation.mutate()} loading={verifyMutation.isPending}>
            <ShieldCheck className="h-4 w-4 text-[#15803D]" aria-hidden="true" />
            Verify Platform Audit Chain
          </Button>
        }
      />

      {verifyMutation.data && (
        <Alert
          variant={verifyMutation.data.data.intact ? 'success' : 'error'}
          title={verifyMutation.data.data.intact ? 'Platform Audit Chain Verified Intact' : 'Audit Tampering Detected'}
        >
          {verifyMutation.data.data.intact
            ? 'All SHA-256 hash links verified without discrepancy.'
            : `Mismatch at sequence #${verifyMutation.data.data.first_broken_seq}.`}
        </Alert>
      )}

      <Card>
        <CardHeader>
          <CardTitle>Global Maintenance Mode</CardTitle>
        </CardHeader>
        <CardContent className="flex items-center justify-between gap-4">
          <div className="text-[13px] text-[#475569]">
            Enable maintenance flag during planned schema migrations or infrastructure upgrades.
          </div>
          <Switch
            aria-label="Toggle maintenance mode"
            checked={Boolean(maintenanceQuery.data?.data?.enabled)}
            onCheckedChange={(checked) => toggleMaintenance.mutate(checked)}
          />
        </CardContent>
      </Card>

      <DataTable<AuditLogEntry>
        tableId="platform-audit-logs"
        data={auditQuery.data?.data ?? []}
        totalCount={auditQuery.data?.total ?? 0}
        page={page}
        perPage={50}
        onPageChange={setPage}
        exportFilename="platform-audit-logs"
        isLoading={auditQuery.isLoading}
        columns={[
          {
            accessorKey: 'seq',
            header: 'Seq',
            cell: ({ row }) => <span className="font-mono tabular-nums">#{row.original.seq}</span>,
          },
          { accessorKey: 'action', header: 'Action' },
          { accessorKey: 'entity_type', header: 'Resource' },
          {
            accessorKey: 'entry_hash',
            header: 'Entry Hash',
            cell: ({ row }) => <span className="font-mono text-[12px] text-[#475569]">{row.original.entry_hash.slice(0, 16)}...</span>,
          },
          {
            accessorKey: 'occurred_at',
            header: 'Timestamp (UTC)',
            cell: ({ row }) => <span className="tabular-nums text-[12px]">{new Date(row.original.occurred_at).toISOString()}</span>,
          },
        ]}
      />
    </div>
  );
}
