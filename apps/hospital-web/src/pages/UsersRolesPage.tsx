import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Plus, ShieldAlert } from 'lucide-react';
import type { RoleDetail, StaffUser } from '@hms/shared-types';
import { staffUserCreateSchema } from '@hms/validation';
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
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

type CreateStaffValues = { name: string; email: string; password: string; role_ids: string[] };

export function UsersRolesPage() {
  const { hasPermission } = useAuth();
  const canManageUsers = hasPermission('access.users.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [page, setPage] = React.useState(1);
  const [search, setSearch] = React.useState('');
  const [drawerOpen, setDrawerOpen] = React.useState(false);

  const usersQuery = useQuery({
    queryKey: ['staff-users', page, search],
    queryFn: () => apiClient.accessControl.users({ page, per_page: 25, search }),
  });

  const rolesQuery = useQuery({
    queryKey: ['rbac-roles'],
    queryFn: () => apiClient.accessControl.roles(),
  });

  const roles = rolesQuery.data?.data ?? [];

  const { register, handleSubmit, setValue, watch, reset, formState: { errors } } = useForm<CreateStaffValues>({
    resolver: zodResolver(staffUserCreateSchema),
    defaultValues: { name: '', email: '', password: '', role_ids: [] },
  });

  const selectedRoleId = watch('role_ids')?.[0] || '';

  const createMutation = useMutation({
    mutationFn: (v: CreateStaffValues) => apiClient.accessControl.createUser(v),
    onSuccess: async () => {
      setDrawerOpen(false);
      await qc.invalidateQueries({ queryKey: ['staff-users'] });
      pushToast({ title: 'Staff user provisioned', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Creation failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  const revokeMutation = useMutation({
    mutationFn: (id: string) => apiClient.accessControl.revokeUserSessions(id),
    onSuccess: (res) => pushToast({ title: `Revoked ${res.data.revoked_count} active token(s)`, tone: 'info' }),
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Access Control' }, { label: 'Users & Roles' }]}
        title="Staff Users & RBAC Matrix"
        description="Manage hospital staff accounts, branch-scoped role grants, and backend-enforced permissions."
        actions={
          canManageUsers && (
            <Button onClick={() => { reset({ name: '', email: '', password: '', role_ids: roles[0] ? [roles[0].id] : [] }); setDrawerOpen(true); }}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              Provision Staff User
            </Button>
          )
        }
      />

      <Tabs defaultValue="users">
        <TabsList>
          <TabsTrigger value="users">Hospital Staff</TabsTrigger>
          <TabsTrigger value="roles">Roles & Permission Catalog</TabsTrigger>
        </TabsList>

        <TabsContent value="users" className="pt-4">
          <DataTable<StaffUser>
            tableId="hospital-staff-users"
            data={usersQuery.data?.data ?? []}
            totalCount={usersQuery.data?.total ?? 0}
            page={page}
            perPage={25}
            onPageChange={setPage}
            search={search}
            onSearchChange={setSearch}
            isLoading={usersQuery.isLoading}
            columns={[
              { accessorKey: 'name', header: 'Name' },
              { accessorKey: 'email', header: 'Email' },
              {
                id: 'roles',
                header: 'Assigned Roles',
                cell: ({ row }) =>
                  row.original.roles.map((r) => r.name).join(', ') || 'No role',
              },
              {
                accessorKey: 'mfa_enabled',
                header: 'MFA',
                cell: ({ row }) => (
                  <StatusBadge label={row.original.mfa_enabled ? 'Enrolled' : 'Not set'} tone={row.original.mfa_enabled ? 'success' : 'neutral'} />
                ),
              },
              {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />,
              },
              ...(canManageUsers
                ? [
                    {
                      id: 'actions',
                      header: 'Security',
                      cell: ({ row }: { row: { original: StaffUser } }) => (
                        <Button size="sm" variant="outline" onClick={() => revokeMutation.mutate(row.original.id)}>
                          <ShieldAlert className="h-3.5 w-3.5" />
                          Revoke Sessions
                        </Button>
                      ),
                    },
                  ]
                : []),
            ]}
          />
        </TabsContent>

        <TabsContent value="roles" className="pt-4">
          <DataTable<RoleDetail>
            tableId="hospital-roles"
            data={roles}
            totalCount={roles.length}
            isLoading={rolesQuery.isLoading}
            columns={[
              { accessorKey: 'code', header: 'Code' },
              { accessorKey: 'name', header: 'Role Name' },
              {
                accessorKey: 'scope',
                header: 'Scope',
                cell: ({ row }) => <span className="capitalize">{row.original.scope}</span>,
              },
              {
                accessorKey: 'is_system',
                header: 'Type',
                cell: ({ row }) => (
                  <StatusBadge label={row.original.is_system ? 'System' : 'Custom'} tone={row.original.is_system ? 'info' : 'neutral'} />
                ),
              },
              {
                id: 'perm_count',
                header: 'Permissions',
                cell: ({ row }) => <span className="tabular-nums">{row.original.permissions.length} abilities</span>,
              },
            ]}
          />
        </TabsContent>
      </Tabs>

      <Drawer
        open={drawerOpen}
        onOpenChange={setDrawerOpen}
        title="Provision Hospital Staff User"
        footer={
          <>
            <Button variant="outline" onClick={() => setDrawerOpen(false)}>Cancel</Button>
            <Button type="submit" form="user-form" loading={createMutation.isPending}>Create User</Button>
          </>
        }
      >
        <form id="user-form" onSubmit={handleSubmit((v) => createMutation.mutate(v))} className="space-y-4">
          <FormField label="Full Name" htmlFor="st-name" required error={errors.name?.message}>
            <Input id="st-name" {...register('name')} />
          </FormField>
          <FormField label="Work Email" htmlFor="st-email" required error={errors.email?.message}>
            <Input id="st-email" type="email" {...register('email')} />
          </FormField>
          <FormField label="Temporary Password (min 12 chars)" htmlFor="st-pass" required error={errors.password?.message}>
            <Input id="st-pass" type="password" {...register('password')} />
          </FormField>
          <FormField label="Primary Role" htmlFor="st-role" required error={errors.role_ids?.message}>
            <SelectNative
              id="st-role"
              value={selectedRoleId}
              onChange={(e) => setValue('role_ids', e.target.value ? [e.target.value] : [])}
            >
              <option value="">Select role...</option>
              {roles.map((r) => (
                <option key={r.id} value={r.id}>
                  {r.name} ({r.scope})
                </option>
              ))}
            </SelectNative>
          </FormField>
        </form>
      </Drawer>
    </div>
  );
}
