import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { KeyRound, Plus, ShieldCheck } from 'lucide-react';
import type { SupportTicket, UserSession } from '@hms/shared-types';
import { supportTicketCreateSchema } from '@hms/validation';
import {
  Alert,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  DataTable,
  Drawer,
  FormField,
  Input,
  PageHeader,
  SelectNative,
  StatusBadge,
  statusToneFromValue,
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
  Textarea,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function SupportAndSecurityPage({ defaultTab = 'security' }: { defaultTab?: 'security' | 'support' }) {
  const { user, refreshUser, hasPermission } = useAuth();
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [mfaSecret, setMfaSecret] = React.useState<{ secret: string; otpauth_uri: string } | null>(null);
  const [mfaCode, setMfaCode] = React.useState('');
  const [recoveryCodes, setRecoveryCodes] = React.useState<string[] | null>(null);
  const [ticketDrawer, setTicketDrawer] = React.useState(false);

  const sessionsQuery = useQuery({
    queryKey: ['my-sessions'],
    queryFn: () => apiClient.auth.sessions(),
  });

  const ticketsQuery = useQuery({
    queryKey: ['tenant-support-tickets'],
    queryFn: () => apiClient.hospitalAdmin.supportTickets({ per_page: 25 }),
    enabled: hasPermission('support.tickets.view'),
  });

  const revokeSessionMutation = useMutation({
    mutationFn: (id: string) => apiClient.auth.revokeSession(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['my-sessions'] });
      pushToast({ title: 'Session revoked', tone: 'info' });
    },
  });

  const setupMfaMutation = useMutation({
    mutationFn: () => apiClient.auth.setupMfa(),
    onSuccess: (res) => setMfaSecret(res.data),
    onError: (err) => pushToast({ title: 'MFA setup error', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  const confirmMfaMutation = useMutation({
    mutationFn: (code: string) => apiClient.auth.confirmMfa({ code }),
    onSuccess: async (res) => {
      setRecoveryCodes(res.data.recovery_codes);
      setMfaSecret(null);
      setMfaCode('');
      await refreshUser();
      pushToast({ title: 'MFA enabled on your account', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Invalid code', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  const ticketForm = useForm({
    resolver: zodResolver(supportTicketCreateSchema),
    defaultValues: { subject: '', description: '', category: 'technical', priority: 'medium' as const },
  });

  const createTicketMutation = useMutation({
    mutationFn: (v: Record<string, unknown>) => apiClient.hospitalAdmin.createSupportTicket(v),
    onSuccess: async () => {
      setTicketDrawer(false);
      await qc.invalidateQueries({ queryKey: ['tenant-support-tickets'] });
      pushToast({ title: 'Support ticket submitted', tone: 'success' });
    },
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Account' }, { label: 'Security & Support' }]}
        title="Account Security & Platform Support"
        description="Manage multi-factor authentication, active device sessions, and platform support requests."
      />

      <Tabs defaultValue={defaultTab}>
        <TabsList>
          <TabsTrigger value="security">MFA & Active Sessions</TabsTrigger>
          {hasPermission('support.tickets.view') && <TabsTrigger value="support">Platform Support Tickets</TabsTrigger>}
        </TabsList>

        <TabsContent value="security" className="pt-4 space-y-6">
          <Card>
            <CardHeader className="flex flex-row items-center justify-between">
              <CardTitle>Two-Factor Authentication (TOTP)</CardTitle>
              <StatusBadge label={user?.mfa_enabled ? 'Enabled' : 'Not Enrolled'} tone={user?.mfa_enabled ? 'success' : 'warning'} />
            </CardHeader>
            <CardContent className="space-y-4">
              {recoveryCodes && (
                <Alert variant="success" title="Save Your Recovery Codes">
                  <div className="mt-1 font-mono text-[12px]">{recoveryCodes.join('  •  ')}</div>
                </Alert>
              )}

              {!user?.mfa_enabled && !mfaSecret && (
                <Button onClick={() => setupMfaMutation.mutate()} loading={setupMfaMutation.isPending}>
                  <KeyRound className="h-4 w-4" aria-hidden="true" />
                  Begin MFA Enrollment
                </Button>
              )}

              {mfaSecret && (
                <div className="space-y-3 rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] p-4">
                  <div className="text-[13px] font-medium">Authenticator Secret Key (Base32):</div>
                  <div className="font-mono text-[14px] font-semibold text-[#1D4ED8]">{mfaSecret.secret}</div>
                  <div className="flex flex-wrap items-end gap-3">
                    <FormField label="Enter 6-Digit Verification Code" htmlFor="mfa-verify-input">
                      <Input
                        id="mfa-verify-input"
                        maxLength={6}
                        value={mfaCode}
                        onChange={(e) => setMfaCode(e.target.value)}
                        className="w-40"
                      />
                    </FormField>
                    <Button onClick={() => confirmMfaMutation.mutate(mfaCode)} loading={confirmMfaMutation.isPending}>
                      <ShieldCheck className="h-4 w-4" />
                      Verify & Enable
                    </Button>
                  </div>
                </div>
              )}
            </CardContent>
          </Card>

          <DataTable<UserSession>
            tableId="my-active-sessions"
            data={sessionsQuery.data?.data ?? []}
            totalCount={sessionsQuery.data?.data?.length ?? 0}
            isLoading={sessionsQuery.isLoading}
            columns={[
              { accessorKey: 'device_name', header: 'Device' },
              { accessorKey: 'ip_address', header: 'IP Address' },
              {
                accessorKey: 'is_current',
                header: 'Session',
                cell: ({ row }) => (
                  <StatusBadge label={row.original.is_current ? 'Current' : 'Active'} tone={row.original.is_current ? 'info' : 'neutral'} />
                ),
              },
              {
                id: 'actions',
                header: 'Actions',
                cell: ({ row }) =>
                  !row.original.is_current ? (
                    <Button size="sm" variant="outline" onClick={() => revokeSessionMutation.mutate(row.original.id)}>
                      Revoke
                    </Button>
                  ) : (
                    <span className="text-[12px] text-[#64748B]">Current session</span>
                  ),
              },
            ]}
          />
        </TabsContent>

        {hasPermission('support.tickets.view') && (
          <TabsContent value="support" className="pt-4 space-y-3">
            {hasPermission('support.tickets.manage') && (
              <div className="flex justify-end">
                <Button onClick={() => setTicketDrawer(true)}>
                  <Plus className="h-4 w-4" aria-hidden="true" />
                  New Support Ticket
                </Button>
              </div>
            )}

            <DataTable<SupportTicket>
              tableId="tenant-support-tickets"
              data={ticketsQuery.data?.data ?? []}
              totalCount={ticketsQuery.data?.total ?? 0}
              isLoading={ticketsQuery.isLoading}
              columns={[
                { accessorKey: 'ticket_number', header: 'Ticket #' },
                { accessorKey: 'subject', header: 'Subject' },
                { accessorKey: 'category', header: 'Category' },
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
              ]}
            />
          </TabsContent>
        )}
      </Tabs>

      <Drawer
        open={ticketDrawer}
        onOpenChange={setTicketDrawer}
        title="Submit Platform Support Ticket"
        description="Do not include patient PHI in support ticket descriptions."
        footer={
          <>
            <Button variant="outline" onClick={() => setTicketDrawer(false)}>Cancel</Button>
            <Button type="submit" form="tkt-form" loading={createTicketMutation.isPending}>Submit Ticket</Button>
          </>
        }
      >
        <form id="tkt-form" onSubmit={ticketForm.handleSubmit((v) => createTicketMutation.mutate(v))} className="space-y-4">
          <FormField label="Subject" htmlFor="tk-sub" required error={ticketForm.formState.errors.subject?.message}>
            <Input id="tk-sub" {...ticketForm.register('subject')} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Category" htmlFor="tk-cat" required>
              <SelectNative id="tk-cat" {...ticketForm.register('category')}>
                <option value="technical">Technical</option>
                <option value="integrations">Integrations / HL7</option>
                <option value="billing">Subscription & Billing</option>
                <option value="access">Access & Licensing</option>
              </SelectNative>
            </FormField>
            <FormField label="Priority" htmlFor="tk-pri" required>
              <SelectNative id="tk-pri" {...ticketForm.register('priority')}>
                <option value="low">Low</option>
                <option value="medium">Medium</option>
                <option value="high">High</option>
                <option value="urgent">Urgent</option>
              </SelectNative>
            </FormField>
          </div>
          <FormField label="Description" htmlFor="tk-desc" required error={ticketForm.formState.errors.description?.message}>
            <Textarea id="tk-desc" rows={5} {...ticketForm.register('description')} />
          </FormField>
        </form>
      </Drawer>
    </div>
  );
}
