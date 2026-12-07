import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Plus, Trash2 } from 'lucide-react';
import type { Holiday, OperatingHour } from '@hms/shared-types';
import { holidaySchema } from '@hms/validation';
import {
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
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

export function SchedulesPage() {
  const { user, hasPermission } = useAuth();
  const branches = user?.branches ?? [];
  const [selectedBranch, setSelectedBranch] = React.useState(branches[0]?.id || '');
  const [holidayDrawer, setHolidayDrawer] = React.useState(false);
  const { pushToast } = useToast();
  const qc = useQueryClient();

  React.useEffect(() => {
    if (!selectedBranch && branches[0]?.id) {
      setSelectedBranch(branches[0].id);
    }
  }, [branches, selectedBranch]);

  const hoursQuery = useQuery({
    queryKey: ['operating-hours', selectedBranch],
    queryFn: () => apiClient.hospitalAdmin.operatingHours(selectedBranch),
    enabled: Boolean(selectedBranch),
  });

  const [hoursState, setHoursState] = React.useState<OperatingHour[]>(
    DAYS.map((_, idx) => ({ day_of_week: idx, opens_at: '08:00', closes_at: '17:00', is_closed: idx === 0 }))
  );

  React.useEffect(() => {
    const serverRows = hoursQuery.data?.data;
    if (serverRows && serverRows.length === 7) {
      setHoursState(serverRows);
    } else if (selectedBranch) {
      setHoursState(
        DAYS.map((_, idx) => ({ day_of_week: idx, opens_at: idx === 0 ? null : '08:00', closes_at: idx === 0 ? null : '17:00', is_closed: idx === 0 }))
      );
    }
  }, [hoursQuery.data, selectedBranch]);

  const saveHoursMutation = useMutation({
    mutationFn: () => apiClient.hospitalAdmin.saveOperatingHours({ branch_id: selectedBranch, hours: hoursState }),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['operating-hours', selectedBranch] });
      pushToast({ title: 'Operating hours saved', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Save failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  const holidaysQuery = useQuery({
    queryKey: ['holidays'],
    queryFn: () => apiClient.hospitalAdmin.holidays({ per_page: 50 }),
  });

  const holidayForm = useForm({
    resolver: zodResolver(holidaySchema),
    defaultValues: { branch_id: '', name: '', holiday_date: '2026-12-25', is_recurring: true, description: '' },
  });

  const createHolidayMutation = useMutation({
    mutationFn: (v: Record<string, unknown>) =>
      apiClient.hospitalAdmin.createHoliday({ ...v, branch_id: v.branch_id || null }),
    onSuccess: async () => {
      setHolidayDrawer(false);
      await qc.invalidateQueries({ queryKey: ['holidays'] });
      pushToast({ title: 'Holiday added', tone: 'success' });
    },
  });

  const deleteHolidayMutation = useMutation({
    mutationFn: (id: string) => apiClient.hospitalAdmin.deleteHoliday(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['holidays'] });
      pushToast({ title: 'Holiday removed', tone: 'info' });
    },
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Hospital Admin' }, { label: 'Operating Hours & Holidays' }]}
        title="Operating Hours & Holidays"
        description="Configure weekly branch service hours and hospital holiday closures."
      />

      <Tabs defaultValue="hours">
        <TabsList>
          <TabsTrigger value="hours">Weekly Operating Hours</TabsTrigger>
          <TabsTrigger value="holidays">Holiday Calendar</TabsTrigger>
        </TabsList>

        <TabsContent value="hours" className="pt-4">
          <Card>
            <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <CardTitle>Branch Schedule</CardTitle>
              <div className="flex items-center gap-2">
                <SelectNative
                  aria-label="Branch"
                  value={selectedBranch}
                  onChange={(e) => setSelectedBranch(e.target.value)}
                  className="w-60"
                >
                  {branches.map((b) => (
                    <option key={b.id} value={b.id}>{b.code} — {b.name}</option>
                  ))}
                </SelectNative>
                {hasPermission('hospital.hours.manage') && (
                  <Button onClick={() => saveHoursMutation.mutate()} loading={saveHoursMutation.isPending}>
                    Save Schedule
                  </Button>
                )}
              </div>
            </CardHeader>
            <CardContent className="p-0">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-[13px]">
                  <thead className="border-b border-[#E2E8F0] bg-[#F8FAFC] text-[12px] font-semibold uppercase text-[#475569]">
                    <tr>
                      <th className="px-4 py-2.5">Day</th>
                      <th className="px-4 py-2.5">Closed</th>
                      <th className="px-4 py-2.5">Opens At</th>
                      <th className="px-4 py-2.5">Closes At</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#E2E8F0]">
                    {hoursState.map((row, idx) => (
                      <tr key={row.day_of_week}>
                        <td className="px-4 py-3 font-medium">{DAYS[row.day_of_week]}</td>
                        <td className="px-4 py-3">
                          <input
                            type="checkbox"
                            aria-label={`Closed on ${DAYS[row.day_of_week]}`}
                            checked={row.is_closed}
                            onChange={(e) =>
                              setHoursState((prev) =>
                                prev.map((r, i) => (i === idx ? { ...r, is_closed: e.target.checked } : r))
                              )
                            }
                          />
                        </td>
                        <td className="px-4 py-3">
                          <Input
                            type="time"
                            disabled={row.is_closed}
                            value={row.opens_at || '08:00'}
                            onChange={(e) =>
                              setHoursState((prev) =>
                                prev.map((r, i) => (i === idx ? { ...r, opens_at: e.target.value } : r))
                              )
                            }
                            className="w-36"
                          />
                        </td>
                        <td className="px-4 py-3">
                          <Input
                            type="time"
                            disabled={row.is_closed}
                            value={row.closes_at || '17:00'}
                            onChange={(e) =>
                              setHoursState((prev) =>
                                prev.map((r, i) => (i === idx ? { ...r, closes_at: e.target.value } : r))
                              )
                            }
                            className="w-36"
                          />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="holidays" className="pt-4 space-y-3">
          {hasPermission('hospital.holidays.manage') && (
            <div className="flex justify-end">
              <Button onClick={() => setHolidayDrawer(true)}>
                <Plus className="h-4 w-4" aria-hidden="true" />
                Add Holiday
              </Button>
            </div>
          )}
          <DataTable<Holiday>
            tableId="hospital-holidays"
            data={holidaysQuery.data?.data ?? []}
            totalCount={holidaysQuery.data?.total ?? 0}
            isLoading={holidaysQuery.isLoading}
            columns={[
              { accessorKey: 'holiday_date', header: 'Date' },
              { accessorKey: 'name', header: 'Holiday Name' },
              {
                accessorKey: 'branch_name',
                header: 'Scope',
                cell: ({ row }) => row.original.branch_name || 'All Branches',
              },
              {
                accessorKey: 'is_recurring',
                header: 'Recurring',
                cell: ({ row }) => (row.original.is_recurring ? 'Annual' : 'One-time'),
              },
              ...(hasPermission('hospital.holidays.manage')
                ? [
                    {
                      id: 'actions',
                      header: 'Actions',
                      cell: ({ row }: { row: { original: Holiday } }) => (
                        <Button variant="ghost" size="sm" onClick={() => deleteHolidayMutation.mutate(row.original.id)}>
                          <Trash2 className="h-4 w-4 text-[#DC2626]" />
                          Remove
                        </Button>
                      ),
                    },
                  ]
                : []),
            ]}
          />
        </TabsContent>
      </Tabs>

      <Drawer
        open={holidayDrawer}
        onOpenChange={setHolidayDrawer}
        title="Add Hospital Holiday"
        footer={
          <>
            <Button variant="outline" onClick={() => setHolidayDrawer(false)}>Cancel</Button>
            <Button type="submit" form="holiday-form" loading={createHolidayMutation.isPending}>Save Holiday</Button>
          </>
        }
      >
        <form id="holiday-form" onSubmit={holidayForm.handleSubmit((v) => createHolidayMutation.mutate(v))} className="space-y-4">
          <FormField label="Holiday Name" htmlFor="hl-name" required error={holidayForm.formState.errors.name?.message}>
            <Input id="hl-name" {...holidayForm.register('name')} />
          </FormField>
          <FormField label="Date" htmlFor="hl-date" required error={holidayForm.formState.errors.holiday_date?.message}>
            <Input id="hl-date" type="date" {...holidayForm.register('holiday_date')} />
          </FormField>
          <FormField label="Branch (Optional)" htmlFor="hl-br">
            <SelectNative id="hl-br" {...holidayForm.register('branch_id')}>
              <option value="">All Branches</option>
              {branches.map((b) => (
                <option key={b.id} value={b.id}>{b.name}</option>
              ))}
            </SelectNative>
          </FormField>
        </form>
      </Drawer>
    </div>
  );
}
