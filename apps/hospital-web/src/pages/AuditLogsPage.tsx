import * as React from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { ShieldCheck } from 'lucide-react';
import type { AuditLogEntry } from '@hms/shared-types';
import { Alert, Button, DataTable, PageHeader } from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function AuditLogsPage() {
  const { hasPermission } = useAuth();
  const [page, setPage] = React.useState(1);

  const query = useQuery({
    queryKey: ['audit-logs', page],
    queryFn: () => apiClient.audit.logs({ page, per_page: 50 }),
  });

  const verifyMutation = useMutation({
    mutationFn: () => apiClient.audit.verify(),
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Compliance' }, { label: 'Audit Logs' }]}
        title="Tamper-Evident Audit Trail"
        description="Append-only PostgreSQL SHA-256 hash-chained activity log across your hospital."
        actions={
          hasPermission('audit.logs.verify') && (
            <Button variant="outline" onClick={() => verifyMutation.mutate()} loading={verifyMutation.isPending}>
              <ShieldCheck className="h-4 w-4 text-[#15803D]" aria-hidden="true" />
              Verify Hash Chain
            </Button>
          )
        }
      />

      {verifyMutation.data && (
        <Alert
          variant={verifyMutation.data.data.intact ? 'success' : 'error'}
          title={verifyMutation.data.data.intact ? 'Hash Chain Verified Intact' : 'Hash Chain Tampering Detected'}
        >
          {verifyMutation.data.data.intact
            ? 'Every entry hash and previous_hash link matches canonical PostgreSQL computation.'
            : `First mismatch detected at sequence #${verifyMutation.data.data.first_broken_seq}.`}
        </Alert>
      )}

      <DataTable<AuditLogEntry>
        tableId="hospital-audit-logs"
        data={query.data?.data ?? []}
        totalCount={query.data?.total ?? 0}
        page={page}
        perPage={50}
        onPageChange={setPage}
        exportFilename="hospital-audit-logs"
        isLoading={query.isLoading}
        errorMessage={query.isError ? 'Unable to load audit logs.' : null}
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
