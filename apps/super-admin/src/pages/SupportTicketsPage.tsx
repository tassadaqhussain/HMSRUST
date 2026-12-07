import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { MessageSquare } from 'lucide-react';
import type { SupportTicket } from '@hms/shared-types';
import { Button, DataTable, Drawer, FormField, PageHeader, SelectNative, StatusBadge, statusToneFromValue, Textarea, useToast } from '@hms/ui';
import { apiClient } from '../lib/api';

export function SupportTicketsPage() {
  const { pushToast } = useToast();
  const qc = useQueryClient();
  const [selected, setSelected] = React.useState<SupportTicket | null>(null);
  const [commentBody, setCommentBody] = React.useState('');

  const query = useQuery({
    queryKey: ['platform-support-tickets'],
    queryFn: () => apiClient.platform.supportTickets({ per_page: 25 }),
  });

  const statusMutation = useMutation({
    mutationFn: ({ id, status }: { id: string; status: string }) =>
      apiClient.platform.updateSupportTicket(id, { status }),
    onSuccess: async (res) => {
      setSelected(res.data);
      await qc.invalidateQueries({ queryKey: ['platform-support-tickets'] });
      pushToast({ title: 'Ticket status updated', tone: 'success' });
    },
  });

  const commentMutation = useMutation({
    mutationFn: ({ id, body }: { id: string; body: string }) =>
      apiClient.platform.addTicketComment(id, { body }),
    onSuccess: async () => {
      setCommentBody('');
      await qc.invalidateQueries({ queryKey: ['platform-support-tickets'] });
      pushToast({ title: 'Reply posted', tone: 'success' });
    },
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Platform' }, { label: 'Support Tickets' }]}
        title="Tenant Support Queue"
        description="Operational support tickets submitted by hospital organizations (non-PHI)."
      />

      <DataTable<SupportTicket>
        tableId="platform-support-tickets"
        data={query.data?.data ?? []}
        totalCount={query.data?.total ?? 0}
        isLoading={query.isLoading}
        columns={[
          { accessorKey: 'ticket_number', header: 'Ticket #' },
          { accessorKey: 'tenant_name', header: 'Hospital' },
          { accessorKey: 'subject', header: 'Subject' },
          {
            accessorKey: 'priority',
            header: 'Priority',
            cell: ({ row }) => <StatusBadge label={row.original.priority} tone={statusToneFromValue(row.original.priority)} />,
          },
          {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />,
          },
          {
            id: 'actions',
            header: 'Actions',
            cell: ({ row }) => (
              <Button size="sm" variant="outline" onClick={() => setSelected(row.original)}>
                <MessageSquare className="h-3.5 w-3.5" />
                Triage
              </Button>
            ),
          },
        ]}
      />

      <Drawer
        open={Boolean(selected)}
        onOpenChange={(o) => !o && setSelected(null)}
        title={selected ? `${selected.ticket_number} — ${selected.subject}` : 'Ticket'}
        description={selected?.tenant_name}
      >
        {selected && (
          <div className="space-y-5">
            <div className="rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] p-3 text-[13px] text-[#0F172A]">
              {selected.description}
            </div>
            <FormField label="Workflow Status" htmlFor="tk-status">
              <SelectNative
                id="tk-status"
                value={selected.status}
                onChange={(e) => statusMutation.mutate({ id: selected.id, status: e.target.value })}
              >
                <option value="open">Open</option>
                <option value="in_progress">In Progress</option>
                <option value="waiting_customer">Waiting Customer</option>
                <option value="resolved">Resolved</option>
                <option value="closed">Closed</option>
              </SelectNative>
            </FormField>

            <div className="space-y-2">
              <div className="text-[13px] font-semibold">Activity Thread</div>
              {(selected.comments ?? []).map((c) => (
                <div key={c.id} className="rounded-[6px] border border-[#E2E8F0] p-3 text-[13px]">
                  <div className="font-medium text-[#0F172A]">{c.author_name}</div>
                  <div className="mt-1 text-[#475569]">{c.body}</div>
                </div>
              ))}
            </div>

            <div className="space-y-2">
              <FormField label="Post Update" htmlFor="tk-reply">
                <Textarea id="tk-reply" value={commentBody} onChange={(e) => setCommentBody(e.target.value)} />
              </FormField>
              <Button
                disabled={commentBody.trim().length < 2}
                loading={commentMutation.isPending}
                onClick={() => commentMutation.mutate({ id: selected.id, body: commentBody.trim() })}
              >
                Post Reply
              </Button>
            </div>
          </div>
        )}
      </Drawer>
    </div>
  );
}
