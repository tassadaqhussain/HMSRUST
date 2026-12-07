import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { CalendarClock, Plus } from 'lucide-react';
import type { DoctorProfile } from '@hms/shared-types';
import { doctorSchema } from '@hms/validation';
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
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

export function DoctorsPage() {
  const { user, hasPermission, branchId } = useAuth();
  const canManage = hasPermission('doctors.profiles.manage');
  const canSchedule = hasPermission('doctors.schedules.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [page, setPage] = React.useState(1);
  const [search, setSearch] = React.useState('');
  const [drawerOpen, setDrawerOpen] = React.useState(false);
  const [scheduleDoctor, setScheduleDoctor] = React.useState<DoctorProfile | null>(null);
  const [activeDays, setActiveDays] = React.useState<number[]>([1, 2, 3, 4, 5]);
  const [schedTimes, setSchedTimes] = React.useState({ start_time: '08:00', end_time: '16:00', slot_duration_minutes: 20 });

  const query = useQuery({
    queryKey: ['doctors', page, search, branchId],
    queryFn: () => apiClient.doctors.list({ page, per_page: 25, search, branch_id: branchId || undefined }),
  });

  const specialtiesQuery = useQuery({
    queryKey: ['specialties-all'],
    queryFn: () => apiClient.hospitalAdmin.specialties({ per_page: 100 }),
  });

  const branches = user?.branches ?? [];
  const form = useForm({
    resolver: zodResolver(doctorSchema),
    defaultValues: {
      primary_branch_id: branchId || branches[0]?.id || '',
      department_id: '',
      specialty_id: '',
      full_name: '',
      license_number: '',
      consultation_fee: '150.00',
      follow_up_fee: '90.00',
      currency: user?.tenant?.currency || 'USD',
      default_slot_minutes: 20,
    },
  });

  const createMutation = useMutation({
    mutationFn: (v: Record<string, unknown>) =>
      apiClient.doctors.create({
        ...v,
        department_id: v.department_id || null,
        specialty_id: v.specialty_id || null,
      }),
    onSuccess: async () => {
      setDrawerOpen(false);
      await qc.invalidateQueries({ queryKey: ['doctors'] });
      pushToast({ title: 'Doctor profile created', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Error', description: err instanceof Error ? err.message : 'Failed', tone: 'error' }),
  });

  const saveScheduleMutation = useMutation({
    mutationFn: () =>
      apiClient.doctors.saveSchedules(
        scheduleDoctor!.id,
        activeDays.map((dow) => ({
          branch_id: scheduleDoctor!.primary_branch_id,
          day_of_week: dow,
          start_time: schedTimes.start_time,
          end_time: schedTimes.end_time,
          slot_duration_minutes: schedTimes.slot_duration_minutes,
          is_active: true,
        }))
      ),
    onSuccess: () => {
      setScheduleDoctor(null);
      pushToast({ title: 'Doctor availability schedule updated', tone: 'success' });
    },
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Patient Services' }, { label: 'Doctors & Consultants' }]}
        title="Doctors & Consultants"
        description="Credentialed clinicians, consultation fee schedules, and outpatient slot availability."
        actions={
          canManage && (
            <Button onClick={() => { form.reset({ primary_branch_id: branchId || branches[0]?.id || '', full_name: '', license_number: '', consultation_fee: '150.00', follow_up_fee: '90.00', currency: user?.tenant?.currency || 'USD', default_slot_minutes: 20 }); setDrawerOpen(true); }}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              Add Doctor
            </Button>
          )
        }
      />

      <DataTable<DoctorProfile>
        tableId="hospital-doctors"
        data={query.data?.data ?? []}
        totalCount={query.data?.total ?? 0}
        page={page}
        perPage={25}
        onPageChange={setPage}
        search={search}
        onSearchChange={setSearch}
        exportFilename="hospital-doctors"
        isLoading={query.isLoading}
        columns={[
          { accessorKey: 'doctor_code', header: 'Code' },
          { accessorKey: 'full_name', header: 'Clinician' },
          { accessorKey: 'specialty_name', header: 'Specialty', cell: ({ row }) => row.original.specialty_name || 'General' },
          { accessorKey: 'branch_name', header: 'Primary Branch' },
          {
            accessorKey: 'consultation_fee',
            header: 'Consult Fee',
            cell: ({ row }) => <span className="font-mono tabular-nums">{row.original.currency} {row.original.consultation_fee}</span>,
          },
          {
            accessorKey: 'credential_status',
            header: 'Credentials',
            cell: ({ row }) => <StatusBadge label={row.original.credential_status} tone={statusToneFromValue(row.original.credential_status)} />,
          },
          ...(canSchedule
            ? [
                {
                  id: 'actions',
                  header: 'Schedule',
                  cell: ({ row }: { row: { original: DoctorProfile } }) => (
                    <Button size="sm" variant="outline" onClick={() => setScheduleDoctor(row.original)}>
                      <CalendarClock className="h-3.5 w-3.5" />
                      Schedule
                    </Button>
                  ),
                },
              ]
            : []),
        ]}
      />

      <Drawer
        open={drawerOpen}
        onOpenChange={setDrawerOpen}
        title="Add Doctor / Consultant"
        footer={
          <>
            <Button variant="outline" onClick={() => setDrawerOpen(false)}>Cancel</Button>
            <Button type="submit" form="doc-form" loading={createMutation.isPending}>Save Doctor</Button>
          </>
        }
      >
        <form id="doc-form" onSubmit={form.handleSubmit((v) => createMutation.mutate(v))} className="space-y-4">
          <FormField label="Full Name & Title" htmlFor="dr-fn" required error={form.formState.errors.full_name?.message}>
            <Input id="dr-fn" placeholder="Dr. Elena Brooks, MD" {...form.register('full_name')} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Primary Branch" htmlFor="dr-br" required>
              <SelectNative id="dr-br" {...form.register('primary_branch_id')}>
                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
              </SelectNative>
            </FormField>
            <FormField label="Specialty" htmlFor="dr-sp">
              <SelectNative id="dr-sp" {...form.register('specialty_id')}>
                <option value="">General Practice</option>
                {(specialtiesQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
              </SelectNative>
            </FormField>
          </div>
          <FormField label="Medical License Number" htmlFor="dr-lic" required error={form.formState.errors.license_number?.message}>
            <Input id="dr-lic" {...form.register('license_number')} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-3">
            <FormField label="Consult Fee" htmlFor="dr-cf" required><Input id="dr-cf" className="font-mono" {...form.register('consultation_fee')} /></FormField>
            <FormField label="Follow-up Fee" htmlFor="dr-ff" required><Input id="dr-ff" className="font-mono" {...form.register('follow_up_fee')} /></FormField>
            <FormField label="Slot (min)" htmlFor="dr-sl" required><Input id="dr-sl" type="number" {...form.register('default_slot_minutes')} /></FormField>
          </div>
        </form>
      </Drawer>

      <Drawer
        open={Boolean(scheduleDoctor)}
        onOpenChange={(o) => !o && setScheduleDoctor(null)}
        title={scheduleDoctor ? `Weekly Schedule — ${scheduleDoctor.full_name}` : 'Schedule'}
        footer={
          <>
            <Button variant="outline" onClick={() => setScheduleDoctor(null)}>Cancel</Button>
            <Button onClick={() => saveScheduleMutation.mutate()} loading={saveScheduleMutation.isPending}>Save Weekly Slots</Button>
          </>
        }
      >
        <div className="space-y-4">
          <div className="space-y-2">
            <div className="text-[13px] font-medium">Active Days</div>
            <div className="grid grid-cols-2 gap-2">
              {DAYS.map((day, idx) => (
                <label key={day} className="flex items-center gap-2 rounded border border-[#E2E8F0] px-3 py-2 text-[13px] cursor-pointer">
                  <input
                    type="checkbox"
                    checked={activeDays.includes(idx)}
                    onChange={(e) =>
                      setActiveDays((prev) => (e.target.checked ? [...prev, idx] : prev.filter((d) => d !== idx)))
                    }
                  />
                  <span>{day}</span>
                </label>
              ))}
            </div>
          </div>
          <div className="grid gap-4 sm:grid-cols-3">
            <FormField label="Start Time" htmlFor="sc-st"><Input id="sc-st" type="time" value={schedTimes.start_time} onChange={(e) => setSchedTimes((s) => ({ ...s, start_time: e.target.value }))} /></FormField>
            <FormField label="End Time" htmlFor="sc-en"><Input id="sc-en" type="time" value={schedTimes.end_time} onChange={(e) => setSchedTimes((s) => ({ ...s, end_time: e.target.value }))} /></FormField>
            <FormField label="Slot Duration (min)" htmlFor="sc-dur"><Input id="sc-dur" type="number" value={schedTimes.slot_duration_minutes} onChange={(e) => setSchedTimes((s) => ({ ...s, slot_duration_minutes: Number(e.target.value) }))} /></FormField>
          </div>
        </div>
      </Drawer>
    </div>
  );
}
