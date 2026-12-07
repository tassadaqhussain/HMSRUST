import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Activity, BedDouble, CheckCircle2, Plus, Wind, Wrench } from 'lucide-react';
import type { BedStatus } from '@hms/shared-types';
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Drawer,
  EmptyState,
  ErrorState,
  FormField,
  Input,
  MetricCard,
  PageHeader,
  SelectNative,
  Skeleton,
  StatusBadge,
  statusToneFromValue,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function WardBedBoardPage({ onOpenAdmission }: { onOpenAdmission?: (admissionId: string) => void }) {
  const { user, hasPermission, branchId } = useAuth();
  const canManage = hasPermission('wards.manage');
  const canBedStatus = hasPermission('wards.beds.status');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [wardTypeFilter, setWardTypeFilter] = React.useState('');
  const [statusFilter, setStatusFilter] = React.useState('');
  const [wardDrawerOpen, setWardDrawerOpen] = React.useState(false);
  const [roomWardId, setRoomWardId] = React.useState<string | null>(null);
  const [bedRoomId, setBedRoomId] = React.useState<string | null>(null);

  const branches = user?.branches ?? [];
  const [wardForm, setWardForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    code: '',
    name: '',
    ward_type: 'general',
    floor: '',
    nursing_station_phone: '',
  });
  const [roomForm, setRoomForm] = React.useState({
    room_number: '',
    room_type: 'standard',
    daily_rate: '320.00',
    currency: 'USD',
  });
  const [bedForm, setBedForm] = React.useState({
    bed_number: '',
    bed_type: 'electric',
    has_oxygen: true,
    has_monitor: false,
  });

  const boardQuery = useQuery({
    queryKey: ['wards-board', branchId, wardTypeFilter],
    queryFn: () =>
      apiClient.wards.board({
        branch_id: branchId || undefined,
        ward_type: wardTypeFilter || undefined,
      }),
  });

  const createWardMutation = useMutation({
    mutationFn: () =>
      apiClient.wards.createWard({
        ...wardForm,
        branch_id: wardForm.branch_id || branches[0]?.id,
      }),
    onSuccess: async () => {
      setWardDrawerOpen(false);
      setWardForm((s) => ({ ...s, code: '', name: '', floor: '' }));
      await qc.invalidateQueries({ queryKey: ['wards-board'] });
      pushToast({ title: 'Ward created', tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Unable to create ward', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const createRoomMutation = useMutation({
    mutationFn: () => apiClient.wards.createRoom(roomWardId!, roomForm),
    onSuccess: async () => {
      setRoomWardId(null);
      setRoomForm({ room_number: '', room_type: 'standard', daily_rate: '320.00', currency: 'USD' });
      await qc.invalidateQueries({ queryKey: ['wards-board'] });
      pushToast({ title: 'Room added to ward', tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Unable to create room', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const createBedMutation = useMutation({
    mutationFn: () => apiClient.wards.createBed(bedRoomId!, bedForm),
    onSuccess: async () => {
      setBedRoomId(null);
      setBedForm({ bed_number: '', bed_type: 'electric', has_oxygen: true, has_monitor: false });
      await qc.invalidateQueries({ queryKey: ['wards-board'] });
      pushToast({ title: 'Bed registered', tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Unable to add bed', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const bedStatusMutation = useMutation({
    mutationFn: ({ bedId, status }: { bedId: string; status: BedStatus }) =>
      apiClient.wards.updateBedStatus(bedId, status),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['wards-board'] });
      pushToast({ title: 'Bed turnover status updated', tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Status update blocked', description: e instanceof Error ? e.message : 'Conflict', tone: 'error' }),
  });

  if (boardQuery.isLoading) return <Skeleton className="h-96 w-full" />;
  if (boardQuery.isError) return <ErrorState message="Unable to load ward and bed occupancy board." onRetry={() => void boardQuery.refetch()} />;

  const board = boardQuery.data!.data;

  return (
    <div className="space-y-6">
      <PageHeader
        breadcrumbs={[{ label: 'Inpatient & Acute Care' }, { label: 'Ward & Bed Board' }]}
        title="Ward & Bed Occupancy Board"
        description="Real-time bed allocation, room tariff configuration, cleaning turnover, and inpatient census."
        actions={
          canManage && (
            <Button
              onClick={() => {
                setWardForm((s) => ({ ...s, branch_id: branchId || branches[0]?.id || '' }));
                setWardDrawerOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              New Ward
            </Button>
          )
        }
      />

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <MetricCard label="Total Beds" value={board.metrics.total_beds} hint={`${board.metrics.total_wards} active wards`} icon={<BedDouble className="h-4 w-4" />} />
        <MetricCard label="Occupied Beds" value={board.metrics.occupied_beds} hint={`${board.metrics.occupancy_rate}% occupancy rate`} />
        <MetricCard label="Available Beds" value={board.metrics.available_beds} hint="Ready for admission" />
        <MetricCard label="Housekeeping / Cleaning" value={board.metrics.cleaning_beds} hint="Pending bed turnover" />
      </div>

      <div className="flex flex-wrap items-center gap-3 rounded-[8px] border border-[#E2E8F0] bg-white px-4 py-3">
        <SelectNative aria-label="Filter by ward type" value={wardTypeFilter} onChange={(e) => setWardTypeFilter(e.target.value)} className="w-48">
          <option value="">All Ward Types</option>
          <option value="general">General</option>
          <option value="icu">ICU</option>
          <option value="nicu">NICU</option>
          <option value="maternity">Maternity</option>
          <option value="isolation">Isolation</option>
        </SelectNative>
        <SelectNative aria-label="Filter by bed status" value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)} className="w-48">
          <option value="">All Bed Statuses</option>
          <option value="available">Available</option>
          <option value="occupied">Occupied</option>
          <option value="cleaning">Cleaning</option>
          <option value="maintenance">Maintenance</option>
        </SelectNative>
      </div>

      {board.wards.length === 0 ? (
        <EmptyState title="No wards configured" description="Create hospital wards, rooms, and beds to manage inpatient admissions." />
      ) : (
        <div className="space-y-5">
          {board.wards.map((ward) => (
            <Card key={ward.id}>
              <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-b border-[#E2E8F0]">
                <div>
                  <div className="flex flex-wrap items-center gap-2">
                    <CardTitle>{ward.name}</CardTitle>
                    <StatusBadge label={ward.code} tone="info" />
                    <StatusBadge label={ward.ward_type.toUpperCase()} tone="neutral" />
                  </div>
                  <div className="mt-1 text-[12px] text-[#64748B]">
                    {ward.branch_name || 'Main Branch'} {ward.floor ? `• ${ward.floor}` : ''} {ward.nursing_station_phone ? `• Station: ${ward.nursing_station_phone}` : ''}
                  </div>
                </div>
                {canManage && (
                  <Button size="sm" variant="outline" onClick={() => setRoomWardId(ward.id)}>
                    <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                    Add Room
                  </Button>
                )}
              </CardHeader>
              <CardContent className="p-4 space-y-4">
                {ward.rooms.length === 0 ? (
                  <p className="text-[13px] text-[#64748B]">No rooms added to this ward yet.</p>
                ) : (
                  ward.rooms.map((room) => {
                    const beds = room.beds.filter((b) => !statusFilter || b.status === statusFilter);
                    if (statusFilter && beds.length === 0) return null;
                    return (
                      <div key={room.id} className="rounded-[8px] border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                          <div className="flex items-center gap-2 text-[13px]">
                            <span className="font-semibold text-[#0F172A]">Room {room.room_number}</span>
                            <span className="capitalize text-[#475569]">({room.room_type.replace('_', ' ')})</span>
                            <span className="font-mono text-[12px] text-[#0F172A] bg-white border border-[#E2E8F0] rounded px-2 py-0.5 tabular-nums">
                              {room.currency} {room.daily_rate}/day
                            </span>
                          </div>
                          {canManage && (
                            <Button size="sm" variant="ghost" onClick={() => setBedRoomId(room.id)}>
                              <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                              Add Bed
                            </Button>
                          )}
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                          {beds.map((bed) => (
                            <div
                              key={bed.id}
                              className="rounded-[6px] border border-[#E2E8F0] bg-white p-3 flex flex-col justify-between gap-2.5"
                            >
                              <div className="space-y-1.5">
                                <div className="flex items-center justify-between gap-2">
                                  <span className="font-mono text-[14px] font-semibold text-[#0F172A]">{bed.bed_number}</span>
                                  <StatusBadge label={bed.status} tone={statusToneFromValue(bed.status)} />
                                </div>
                                <div className="flex flex-wrap items-center gap-2 text-[11px] text-[#64748B]">
                                  <span className="capitalize">{bed.bed_type.replace('_', ' ')}</span>
                                  {bed.has_oxygen && (
                                    <span className="inline-flex items-center gap-0.5 text-[#0369A1]">
                                      <Wind className="h-3 w-3" aria-hidden="true" /> O2
                                    </span>
                                  )}
                                  {bed.has_monitor && (
                                    <span className="inline-flex items-center gap-0.5 text-[#15803D]">
                                      <Activity className="h-3 w-3" aria-hidden="true" /> Monitor
                                    </span>
                                  )}
                                </div>
                                {bed.current_admission && (
                                  <div className="rounded bg-[#EFF6FF] border border-[#BFDBFE] p-2 text-[12px]">
                                    <div className="font-medium text-[#0F172A] truncate">{bed.current_admission.patient_name}</div>
                                    <div className="font-mono text-[11px] text-[#1D4ED8]">{bed.current_admission.admission_number}</div>
                                    {onOpenAdmission && (
                                      <button
                                        type="button"
                                        onClick={() => onOpenAdmission(bed.current_admission!.id)}
                                        className="mt-1 text-[11px] font-semibold text-[#2563EB] hover:underline cursor-pointer"
                                      >
                                        Open Inpatient Chart →
                                      </button>
                                    )}
                                  </div>
                                )}
                              </div>

                              {canBedStatus && bed.status !== 'occupied' && (
                                <div className="flex flex-wrap gap-1.5 pt-1 border-t border-[#F1F5F9]">
                                  {bed.status !== 'available' && (
                                    <Button
                                      size="sm"
                                      variant="outline"
                                      disabled={bedStatusMutation.isPending}
                                      onClick={() => bedStatusMutation.mutate({ bedId: bed.id, status: 'available' })}
                                    >
                                      <CheckCircle2 className="h-3.5 w-3.5 text-[#15803D]" aria-hidden="true" />
                                      Mark Available
                                    </Button>
                                  )}
                                  {bed.status === 'available' && (
                                    <Button
                                      size="sm"
                                      variant="ghost"
                                      disabled={bedStatusMutation.isPending}
                                      onClick={() => bedStatusMutation.mutate({ bedId: bed.id, status: 'maintenance' })}
                                    >
                                      <Wrench className="h-3.5 w-3.5" aria-hidden="true" />
                                      Maintenance
                                    </Button>
                                  )}
                                </div>
                              )}
                            </div>
                          ))}
                        </div>
                      </div>
                    );
                  })
                )}
              </CardContent>
            </Card>
          ))}
        </div>
      )}

      <Drawer
        open={wardDrawerOpen}
        onOpenChange={setWardDrawerOpen}
        title="Create Hospital Ward"
        footer={
          <>
            <Button variant="outline" onClick={() => setWardDrawerOpen(false)}>Cancel</Button>
            <Button disabled={!wardForm.code || !wardForm.name} loading={createWardMutation.isPending} onClick={() => createWardMutation.mutate()}>
              Save Ward
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Branch" htmlFor="wd-br" required>
            <SelectNative id="wd-br" value={wardForm.branch_id} onChange={(e) => setWardForm((s) => ({ ...s, branch_id: e.target.value }))}>
              {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </SelectNative>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Ward Code" htmlFor="wd-cd" required>
              <Input id="wd-cd" placeholder="e.g. WARD-4B" value={wardForm.code} onChange={(e) => setWardForm((s) => ({ ...s, code: e.target.value.toUpperCase() }))} />
            </FormField>
            <FormField label="Ward Type" htmlFor="wd-tp" required>
              <SelectNative id="wd-tp" value={wardForm.ward_type} onChange={(e) => setWardForm((s) => ({ ...s, ward_type: e.target.value }))}>
                <option value="general">General</option>
                <option value="semi_private">Semi Private</option>
                <option value="private">Private</option>
                <option value="icu">ICU</option>
                <option value="nicu">NICU</option>
                <option value="maternity">Maternity</option>
                <option value="isolation">Isolation</option>
              </SelectNative>
            </FormField>
          </div>
          <FormField label="Ward Name" htmlFor="wd-nm" required>
            <Input id="wd-nm" value={wardForm.name} onChange={(e) => setWardForm((s) => ({ ...s, name: e.target.value }))} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Floor / Wing" htmlFor="wd-fl">
              <Input id="wd-fl" value={wardForm.floor} onChange={(e) => setWardForm((s) => ({ ...s, floor: e.target.value }))} />
            </FormField>
            <FormField label="Station Phone" htmlFor="wd-ph">
              <Input id="wd-ph" value={wardForm.nursing_station_phone} onChange={(e) => setWardForm((s) => ({ ...s, nursing_station_phone: e.target.value }))} />
            </FormField>
          </div>
        </div>
      </Drawer>

      <Drawer
        open={Boolean(roomWardId)}
        onOpenChange={(o) => !o && setRoomWardId(null)}
        title="Add Room to Ward"
        footer={
          <>
            <Button variant="outline" onClick={() => setRoomWardId(null)}>Cancel</Button>
            <Button disabled={!roomForm.room_number} loading={createRoomMutation.isPending} onClick={() => createRoomMutation.mutate()}>
              Save Room
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Room Number" htmlFor="rm-num" required>
            <Input id="rm-num" value={roomForm.room_number} onChange={(e) => setRoomForm((s) => ({ ...s, room_number: e.target.value }))} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Room Type" htmlFor="rm-tp">
              <SelectNative id="rm-tp" value={roomForm.room_type} onChange={(e) => setRoomForm((s) => ({ ...s, room_type: e.target.value }))}>
                <option value="standard">Standard</option>
                <option value="private">Private</option>
                <option value="isolation">Isolation</option>
                <option value="icu_bay">ICU Bay</option>
                <option value="delivery_suite">Delivery Suite</option>
              </SelectNative>
            </FormField>
            <FormField label="Daily Tariff Rate" htmlFor="rm-rt" required>
              <Input id="rm-rt" value={roomForm.daily_rate} onChange={(e) => setRoomForm((s) => ({ ...s, daily_rate: e.target.value }))} />
            </FormField>
          </div>
        </div>
      </Drawer>

      <Drawer
        open={Boolean(bedRoomId)}
        onOpenChange={(o) => !o && setBedRoomId(null)}
        title="Add Bed to Room"
        footer={
          <>
            <Button variant="outline" onClick={() => setBedRoomId(null)}>Cancel</Button>
            <Button disabled={!bedForm.bed_number} loading={createBedMutation.isPending} onClick={() => createBedMutation.mutate()}>
              Save Bed
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="Bed Number" htmlFor="bd-num" required>
            <Input id="bd-num" placeholder="e.g. 302-2" value={bedForm.bed_number} onChange={(e) => setBedForm((s) => ({ ...s, bed_number: e.target.value }))} />
          </FormField>
          <FormField label="Bed Type" htmlFor="bd-tp">
            <SelectNative id="bd-tp" value={bedForm.bed_type} onChange={(e) => setBedForm((s) => ({ ...s, bed_type: e.target.value }))}>
              <option value="electric">Electric</option>
              <option value="standard">Standard</option>
              <option value="icu_ventilator">ICU Ventilator</option>
              <option value="pediatric">Pediatric</option>
              <option value="bassinet">Bassinet</option>
            </SelectNative>
          </FormField>
        </div>
      </Drawer>
    </div>
  );
}
