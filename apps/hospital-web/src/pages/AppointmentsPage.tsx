import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarCheck2, Plus, UserCheck } from 'lucide-react';
import type { Appointment, AppointmentWaitlist } from '@hms/shared-types';
import {
  Button,
  ConfirmDialog,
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

export function AppointmentsPage() {
  const { user, hasPermission, branchId } = useAuth();
  const canCreate = hasPermission('appointments.create');
  const canManage = hasPermission('appointments.manage');
  const canCheckIn = hasPermission('reception.queue.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [page, setPage] = React.useState(1);
  const [dateFilter, setDateFilter] = React.useState('');
  const [statusFilter, setStatusFilter] = React.useState('');
  const [bookOpen, setBookOpen] = React.useState(false);
  const [cancelling, setCancelling] = React.useState<Appointment | null>(null);

  const branches = user?.branches ?? [];
  const [form, setForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    patient_id: '',
    doctor_id: '',
    date: new Date().toISOString().slice(0, 10),
    scheduled_start: '',
    appointment_type: 'consultation',
    reason: '',
  });

  const apptsQuery = useQuery({
    queryKey: ['appointments', page, dateFilter, statusFilter, branchId],
    queryFn: () =>
      apiClient.appointments.list({
        page,
        per_page: 25,
        date: dateFilter || undefined,
        status: statusFilter || undefined,
        branch_id: branchId || undefined,
      }),
  });

  const waitlistQuery = useQuery({
    queryKey: ['waitlists'],
    queryFn: () => apiClient.appointments.waitlists(),
  });

  const patientsQuery = useQuery({
    queryKey: ['patients-dropdown'],
    queryFn: () => apiClient.patients.list({ per_page: 100 }),
  });

  const doctorsQuery = useQuery({
    queryKey: ['doctors-dropdown'],
    queryFn: () => apiClient.doctors.list({ per_page: 100 }),
  });

  const availabilityQuery = useQuery({
    queryKey: ['doctor-availability', form.doctor_id, form.date],
    queryFn: () => apiClient.doctors.availability(form.doctor_id, form.date),
    enabled: Boolean(bookOpen && form.doctor_id && form.date),
  });

  const bookMutation = useMutation({
    mutationFn: () =>
      apiClient.appointments.book({
        branch_id: form.branch_id || branches[0]?.id,
        patient_id: form.patient_id,
        doctor_id: form.doctor_id,
        scheduled_start: form.scheduled_start,
        appointment_type: form.appointment_type,
        reason: form.reason || null,
      }),
    onSuccess: async () => {
      setBookOpen(false);
      await qc.invalidateQueries({ queryKey: ['appointments'] });
      await qc.invalidateQueries({ queryKey: ['doctor-availability'] });
      pushToast({ title: 'Appointment booked cleanly', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Booking rejected', description: err instanceof Error ? err.message : 'Conflict', tone: 'error' }),
  });

  const confirmMutation = useMutation({
    mutationFn: (id: string) => apiClient.appointments.confirm(id),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['appointments'] });
      pushToast({ title: 'Appointment confirmed', tone: 'success' });
    },
  });

  const cancelMutation = useMutation({
    mutationFn: ({ id, reason }: { id: string; reason: string }) => apiClient.appointments.cancel(id, reason),
    onSuccess: async () => {
      setCancelling(null);
      await qc.invalidateQueries({ queryKey: ['appointments'] });
      pushToast({ title: 'Appointment cancelled', tone: 'info' });
    },
  });

  const checkInMutation = useMutation({
    mutationFn: (id: string) => apiClient.appointments.checkIn(id),
    onSuccess: async (res) => {
      await qc.invalidateQueries({ queryKey: ['appointments'] });
      await qc.invalidateQueries({ queryKey: ['reception-queue'] });
      pushToast({ title: `Checked in — Token ${res.data.token_number}`, tone: 'success' });
    },
  });

  const slots = availabilityQuery.data?.data ?? [];

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Patient Services' }, { label: 'Appointments' }]}
        title="Appointment Scheduling"
        description="Book conflict-free doctor slots, manage confirmations, waiting lists, and front-desk check-ins."
        actions={
          canCreate && (
            <Button
              onClick={() => {
                const docs = doctorsQuery.data?.data ?? [];
                const pts = patientsQuery.data?.data ?? [];
                setForm({
                  branch_id: branchId || branches[0]?.id || '',
                  patient_id: pts[0]?.id || '',
                  doctor_id: docs[0]?.id || '',
                  date: new Date().toISOString().slice(0, 10),
                  scheduled_start: '',
                  appointment_type: 'consultation',
                  reason: '',
                });
                setBookOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              Book Appointment
            </Button>
          )
        }
      />

      <Tabs defaultValue="schedule">
        <TabsList>
          <TabsTrigger value="schedule">Appointment Schedule</TabsTrigger>
          <TabsTrigger value="waitlist">Waiting List</TabsTrigger>
        </TabsList>

        <TabsContent value="schedule" className="pt-4">
          <DataTable<Appointment>
            tableId="hospital-appointments"
            data={apptsQuery.data?.data ?? []}
            totalCount={apptsQuery.data?.total ?? 0}
            page={page}
            perPage={25}
            onPageChange={setPage}
            isLoading={apptsQuery.isLoading}
            toolbarExtra={
              <div className="flex flex-wrap items-center gap-2">
                <Input
                  type="date"
                  aria-label="Filter by date"
                  value={dateFilter}
                  onChange={(e) => setDateFilter(e.target.value)}
                  className="w-40"
                />
                <SelectNative
                  aria-label="Filter by status"
                  value={statusFilter}
                  onChange={(e) => setStatusFilter(e.target.value)}
                  className="w-40"
                >
                  <option value="">All Statuses</option>
                  <option value="scheduled">Scheduled</option>
                  <option value="confirmed">Confirmed</option>
                  <option value="checked_in">Checked In</option>
                  <option value="in_progress">In Progress</option>
                  <option value="completed">Completed</option>
                  <option value="cancelled">Cancelled</option>
                </SelectNative>
              </div>
            }
            columns={[
              { accessorKey: 'appointment_number', header: 'Appt #' },
              {
                accessorKey: 'scheduled_start',
                header: 'Date & Time (UTC)',
                cell: ({ row }) => (
                  <span className="tabular-nums text-[12px]">
                    {new Date(row.original.scheduled_start).toLocaleString()}
                  </span>
                ),
              },
              {
                accessorKey: 'patient_name',
                header: 'Patient',
                cell: ({ row }) => (
                  <div>
                    <div className="font-medium">{row.original.patient_name}</div>
                    <div className="font-mono text-[11px] text-[#64748B]">{row.original.patient_code}</div>
                  </div>
                ),
              },
              { accessorKey: 'doctor_name', header: 'Doctor' },
              {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />,
              },
              {
                id: 'actions',
                header: 'Workflow Actions',
                cell: ({ row }) => {
                  const a = row.original;
                  return (
                    <div className="flex flex-wrap gap-1.5">
                      {canManage && a.status === 'scheduled' && (
                        <Button size="sm" variant="outline" onClick={() => confirmMutation.mutate(a.id)}>
                          <CalendarCheck2 className="h-3.5 w-3.5" />
                          Confirm
                        </Button>
                      )}
                      {canCheckIn && (a.status === 'scheduled' || a.status === 'confirmed') && (
                        <Button size="sm" onClick={() => checkInMutation.mutate(a.id)}>
                          <UserCheck className="h-3.5 w-3.5" />
                          Check In
                        </Button>
                      )}
                      {canManage && !['completed', 'cancelled'].includes(a.status) && (
                        <Button size="sm" variant="ghost" onClick={() => setCancelling(a)}>
                          Cancel
                        </Button>
                      )}
                    </div>
                  );
                },
              },
            ]}
          />
        </TabsContent>

        <TabsContent value="waitlist" className="pt-4">
          <DataTable<AppointmentWaitlist>
            tableId="hospital-waitlists"
            data={waitlistQuery.data?.data ?? []}
            totalCount={waitlistQuery.data?.data?.length ?? 0}
            isLoading={waitlistQuery.isLoading}
            columns={[
              { accessorKey: 'preferred_date', header: 'Preferred Date' },
              {
                id: 'patient',
                header: 'Patient',
                cell: ({ row }) => `${row.original.patient?.first_name ?? ''} ${row.original.patient?.last_name ?? ''}`,
              },
              {
                id: 'doctor',
                header: 'Requested Doctor',
                cell: ({ row }) => row.original.doctor?.full_name || 'Any Available',
              },
              {
                accessorKey: 'priority',
                header: 'Priority',
                cell: ({ row }) => <StatusBadge label={row.original.priority} tone={statusToneFromValue(row.original.priority)} />,
              },
            ]}
          />
        </TabsContent>
      </Tabs>

      {/* Booking Drawer with live availability slots */}
      <Drawer
        open={bookOpen}
        onOpenChange={setBookOpen}
        title="Book Appointment"
        description="Real-time doctor schedule slots prevent double-booking."
        footer={
          <>
            <Button variant="outline" onClick={() => setBookOpen(false)}>Cancel</Button>
            <Button
              disabled={!form.patient_id || !form.doctor_id || !form.scheduled_start}
              loading={bookMutation.isPending}
              onClick={() => bookMutation.mutate()}
            >
              Confirm Booking
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Branch" htmlFor="bk-br" required>
            <SelectNative id="bk-br" value={form.branch_id} onChange={(e) => setForm((f) => ({ ...f, branch_id: e.target.value }))}>
              {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </SelectNative>
          </FormField>

          <FormField label="Patient" htmlFor="bk-pt" required>
            <SelectNative id="bk-pt" value={form.patient_id} onChange={(e) => setForm((f) => ({ ...f, patient_id: e.target.value }))}>
              <option value="">Select patient...</option>
              {(patientsQuery.data?.data ?? []).map((p) => (
                <option key={p.id} value={p.id}>{p.patient_code} — {p.full_name}</option>
              ))}
            </SelectNative>
          </FormField>

          <FormField label="Doctor" htmlFor="bk-dr" required>
            <SelectNative id="bk-dr" value={form.doctor_id} onChange={(e) => setForm((f) => ({ ...f, doctor_id: e.target.value, scheduled_start: '' }))}>
              <option value="">Select doctor...</option>
              {(doctorsQuery.data?.data ?? []).map((d) => (
                <option key={d.id} value={d.id}>{d.full_name} ({d.specialty_name || 'General'})</option>
              ))}
            </SelectNative>
          </FormField>

          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Appointment Date" htmlFor="bk-dt" required>
              <Input id="bk-dt" type="date" value={form.date} onChange={(e) => setForm((f) => ({ ...f, date: e.target.value, scheduled_start: '' }))} />
            </FormField>
            <FormField label="Visit Type" htmlFor="bk-tp">
              <SelectNative id="bk-tp" value={form.appointment_type} onChange={(e) => setForm((f) => ({ ...f, appointment_type: e.target.value }))}>
                <option value="consultation">Consultation</option>
                <option value="follow_up">Follow Up</option>
                <option value="procedure">Procedure</option>
                <option value="walk_in">Walk In</option>
              </SelectNative>
            </FormField>
          </div>

          <div className="space-y-1.5">
            <div className="text-[13px] font-medium text-[#0F172A]">Available Time Slots (UTC)</div>
            {availabilityQuery.isLoading ? (
              <div className="text-[12px] text-[#64748B]">Loading doctor availability...</div>
            ) : slots.length === 0 ? (
              <div className="space-y-2">
                <div className="text-[12px] text-[#B45309]">No recurring schedule configured for this weekday; enter custom start time below.</div>
                <Input
                  type="datetime-local"
                  aria-label="Custom start time"
                  onChange={(e) => setForm((f) => ({ ...f, scheduled_start: e.target.value ? new Date(e.target.value).toISOString() : '' }))}
                />
              </div>
            ) : (
              <div className="grid grid-cols-3 gap-2 max-h-48 overflow-y-auto p-1">
                {slots.map((slot) => {
                  const selected = form.scheduled_start === slot.start;
                  const timeLabel = slot.start.slice(11, 16);
                  return (
                    <button
                      key={slot.start}
                      type="button"
                      disabled={!slot.available}
                      onClick={() => setForm((f) => ({ ...f, scheduled_start: slot.start }))}
                      className={`rounded-[6px] border px-2 py-1.5 text-[12px] font-mono cursor-pointer ${
                        !slot.available
                          ? 'border-[#E2E8F0] bg-[#F1F5F9] text-[#94A3B8] line-through cursor-not-allowed'
                          : selected
                          ? 'border-[#2563EB] bg-[#2563EB] text-white'
                          : 'border-[#E2E8F0] bg-white text-[#0F172A] hover:border-[#2563EB]'
                      }`}
                    >
                      {timeLabel}
                    </button>
                  );
                })}
              </div>
            )}
          </div>

          <FormField label="Reason for Visit" htmlFor="bk-rsn">
            <Input id="bk-rsn" value={form.reason} onChange={(e) => setForm((f) => ({ ...f, reason: e.target.value }))} />
          </FormField>
        </div>
      </Drawer>

      <ConfirmDialog
        open={Boolean(cancelling)}
        onOpenChange={(o) => !o && setCancelling(null)}
        title="Cancel Appointment"
        description={`Cancel appointment ${cancelling?.appointment_number} for ${cancelling?.patient_name}?`}
        confirmLabel="Cancel Appointment"
        requireReason={true}
        reasonLabel="Cancellation Reason"
        loading={cancelMutation.isPending}
        onConfirm={(reason) => {
          if (cancelling && reason) cancelMutation.mutate({ id: cancelling.id, reason });
        }}
      />
    </div>
  );
}
