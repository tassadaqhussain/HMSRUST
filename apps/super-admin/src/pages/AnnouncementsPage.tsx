import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Plus, Trash2 } from 'lucide-react';
import type { SystemAnnouncement } from '@hms/shared-types';
import { announcementSchema } from '@hms/validation';
import {
  Button,
  DataTable,
  Drawer,
  FormField,
  Input,
  PageHeader,
  SelectNative,
  StatusBadge,
  statusToneFromValue,
  Textarea,
  useToast,
} from '@hms/ui';
import { apiClient } from '../lib/api';

export function AnnouncementsPage() {
  const { pushToast } = useToast();
  const qc = useQueryClient();
  const [drawerOpen, setDrawerOpen] = React.useState(false);

  const query = useQuery({
    queryKey: ['platform-announcements'],
    queryFn: () => apiClient.platform.announcements({ per_page: 25 }),
  });

  const form = useForm({
    resolver: zodResolver(announcementSchema),
    defaultValues: { title: '', body: '', severity: 'info' as const, is_active: true },
  });

  const createMutation = useMutation({
    mutationFn: (v: Record<string, unknown>) => apiClient.platform.createAnnouncement(v),
    onSuccess: async () => {
      setDrawerOpen(false);
      await qc.invalidateQueries({ queryKey: ['platform-announcements'] });
      pushToast({ title: 'Announcement published', tone: 'success' });
    },
  });

  const deleteMutation = useMutation({
    mutationFn: (id: string) => apiClient.platform.deleteAnnouncement(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['platform-announcements'] });
      pushToast({ title: 'Announcement removed', tone: 'info' });
    },
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Platform' }, { label: 'Announcements' }]}
        title="System Announcements"
        description="Broadcast operational notices and maintenance windows to hospital tenants."
        actions={
          <Button onClick={() => { form.reset(); setDrawerOpen(true); }}>
            <Plus className="h-4 w-4" aria-hidden="true" />
            New Announcement
          </Button>
        }
      />

      <DataTable<SystemAnnouncement>
        tableId="platform-announcements"
        data={query.data?.data ?? []}
        totalCount={query.data?.total ?? 0}
        isLoading={query.isLoading}
        columns={[
          { accessorKey: 'title', header: 'Title' },
          {
            accessorKey: 'severity',
            header: 'Severity',
            cell: ({ row }) => <StatusBadge label={row.original.severity} tone={statusToneFromValue(row.original.severity)} />,
          },
          {
            accessorKey: 'is_active',
            header: 'State',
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
                Delete
              </Button>
            ),
          },
        ]}
      />

      <Drawer
        open={drawerOpen}
        onOpenChange={setDrawerOpen}
        title="Publish System Announcement"
        footer={
          <>
            <Button variant="outline" onClick={() => setDrawerOpen(false)}>Cancel</Button>
            <Button type="submit" form="ann-form" loading={createMutation.isPending}>Publish</Button>
          </>
        }
      >
        <form id="ann-form" onSubmit={form.handleSubmit((v) => createMutation.mutate(v))} className="space-y-4">
          <FormField label="Title" htmlFor="an-title" required error={form.formState.errors.title?.message}>
            <Input id="an-title" {...form.register('title')} />
          </FormField>
          <FormField label="Severity" htmlFor="an-sev" required>
            <SelectNative id="an-sev" {...form.register('severity')}>
              <option value="info">Info</option>
              <option value="warning">Warning</option>
              <option value="critical">Critical</option>
            </SelectNative>
          </FormField>
          <FormField label="Message Body" htmlFor="an-body" required error={form.formState.errors.body?.message}>
            <Textarea id="an-body" rows={5} {...form.register('body')} />
          </FormField>
        </form>
      </Drawer>
    </div>
  );
}
