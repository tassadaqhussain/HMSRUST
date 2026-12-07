import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Activity, AlertTriangle, CheckCircle2, Cpu, Plus, Unplug } from 'lucide-react';
import {
  Alert,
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

export function IcuWorkspacePage() {
  const { hasPermission } = useAuth();
  const canBind = hasPermission('icu.devices.manage');
  const canObserve = hasPermission('icu.observations.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [bindDrawer, setBindDrawer] = React.useState(false);
  const [bindForm, setBindForm] = React.useState({
    admission_id: '',
    device_code: '',
    device_type: 'multipara_monitor',
  });

  const [obsDrawer, setObsDrawer] = React.useState(false);
  const [obsForm, setObsForm] = React.useState({
    admission_id: '',
    parameter_name: 'Mean Arterial Pressure (MAP)',
    parameter_value: '72',
    unit: 'mmHg',
    is_critical: false,
  });

  const [ackId, setAckId] = React.useState<string | null>(null);
  const [ackNote, setAckNote] = React.useState('Reviewed bedside telemetry and vital trend');

  const overviewQuery = useQuery({
    queryKey: ['icu-overview'],
    queryFn: () => apiClient.icu.overview(),
  });

  const refreshIcu = () => qc.invalidateQueries({ queryKey: ['icu-overview'] });

  const bindMutation = useMutation({
    mutationFn: () => apiClient.icu.bindDevice(bindForm),
    onSuccess: async () => {
      setBindDrawer(false);
      setBindForm((s) => ({ ...s, device_code: '' }));
      await refreshIcu();
      pushToast({ title: 'ICU device bound to patient bed', tone: 'success' });
    },
    onError: (e) => pushToast({ title: 'Binding conflict', description: e instanceof Error ? e.message : 'Error', tone: 'error' }),
  });

  const unbindMutation = useMutation({
    mutationFn: (id: string) => apiClient.icu.unbindDevice(id),
    onSuccess: async () => {
      await refreshIcu();
      pushToast({ title: 'ICU device unbound cleanly', tone: 'info' });
    },
  });

  const obsMutation = useMutation({
    mutationFn: () => apiClient.icu.recordObservation(obsForm),
    onSuccess: async () => {
      setObsDrawer(false);
      await refreshIcu();
      pushToast({ title: 'ICU flowsheet observation recorded', tone: 'success' });
    },
  });

  const ackMutation = useMutation({
    mutationFn: () => apiClient.icu.acknowledgeObservation(ackId!, { acknowledgment_note: ackNote }),
    onSuccess: async () => {
      setAckId(null);
      await refreshIcu();
      pushToast({ title: 'Critical ICU alert acknowledged', tone: 'success' });
    },
  });

  if (overviewQuery.isLoading) return <Skeleton className="h-96 w-full" />;
  if (overviewQuery.isError) return <ErrorState message="Unable to load ICU telemetry & flowsheet." onRetry={() => void overviewQuery.refetch()} />;

  const icu = overviewQuery.data!.data;

  return (
    <div className="space-y-6">
      <PageHeader
        breadcrumbs={[{ label: 'Inpatient & Acute Care' }, { label: 'ICU & Telemetry' }]}
        title="Intensive Care Unit (ICU) Monitoring & Flowsheet"
        description="Patient-device provenance tracking, live connectivity freshness, clinical telemetry flowsheet, and critical alert acknowledgment."
        actions={
          <div className="flex flex-wrap gap-2">
            {canBind && icu.admissions.length > 0 && (
              <Button
                variant="outline"
                onClick={() => {
                  setBindForm((s) => ({ ...s, admission_id: icu.admissions[0].id }));
                  setBindDrawer(true);
                }}
              >
                <Cpu className="h-4 w-4" aria-hidden="true" />
                Bind Bedside Device
              </Button>
            )}
            {canObserve && icu.admissions.length > 0 && (
              <Button
                onClick={() => {
                  setObsForm((s) => ({ ...s, admission_id: icu.admissions[0].id }));
                  setObsDrawer(true);
                }}
              >
                <Plus className="h-4 w-4" aria-hidden="true" />
                Log Observation
              </Button>
            )}
          </div>
        }
      />

      <div className="grid gap-4 sm:grid-cols-3">
        <MetricCard label="Active ICU Patients" value={icu.metrics.active_icu_patients} hint="Admitted to ICU / NICU bays" icon={<Activity className="h-4 w-4" />} />
        <MetricCard label="Bound Monitoring Devices" value={icu.metrics.bound_devices} hint="Active patient-device links" icon={<Cpu className="h-4 w-4" />} />
        <MetricCard label="Unacknowledged Critical Alerts" value={icu.metrics.unacknowledged_critical_alerts} hint="Requires clinician review" icon={<AlertTriangle className="h-4 w-4" />} />
      </div>

      {icu.admissions.length === 0 ? (
        <EmptyState title="No active ICU admissions" description="Admit a patient to an ICU bed to bind monitors and record ICU observations." />
      ) : (
        <div className="grid gap-4 lg:grid-cols-2">
          {icu.admissions.map((adm) => (
            <Card key={adm.id}>
              <CardHeader className="flex flex-row items-center justify-between border-b border-[#E2E8F0]">
                <div>
                  <CardTitle>{adm.patient_name}</CardTitle>
                  <div className="text-[12px] text-[#64748B]">
                    <span className="font-mono">{adm.admission_number}</span> • {adm.ward_name} · Bed {adm.bed_number}
                  </div>
                </div>
                <StatusBadge label="ICU Active" tone="info" />
              </CardHeader>
              <CardContent className="p-4 space-y-3 text-[13px]">
                <div className="text-[#475569]">{adm.provisional_diagnosis || 'Continuous ICU observation'}</div>
                <div className="space-y-2">
                  <div className="text-[12px] font-semibold uppercase text-[#64748B]">Bound Devices</div>
                  {adm.devices.length === 0 ? (
                    <p className="text-[12px] text-[#64748B]">No bedside monitor currently bound.</p>
                  ) : (
                    adm.devices.map((dev) => (
                      <div key={dev.id} className="flex items-center justify-between rounded border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2">
                        <div>
                          <div className="font-mono font-semibold text-[#0F172A]">{dev.device_code}</div>
                          <div className="text-[11px] text-[#64748B]">
                            {dev.device_type.replace('_', ' ')} • Heartbeat:{' '}
                            {dev.last_heartbeat_at ? new Date(dev.last_heartbeat_at).toLocaleString() : 'N/A'}
                          </div>
                        </div>
                        <div className="flex items-center gap-2">
                          <StatusBadge label={dev.connectivity_status} tone={statusToneFromValue(dev.connectivity_status)} />
                          {canBind && (
                            <Button size="sm" variant="ghost" onClick={() => unbindMutation.mutate(dev.id)} aria-label={`Unbind ${dev.device_code}`}>
                              <Unplug className="h-3.5 w-3.5" aria-hidden="true" />
                            </Button>
                          )}
                        </div>
                      </div>
                    ))
                  )}
                </div>
              </CardContent>
            </Card>
          ))}
        </div>
      )}

      <Card>
        <CardHeader><CardTitle>ICU Critical Alerts & Telemetry Flowsheet</CardTitle></CardHeader>
        <CardContent className="p-0 overflow-x-auto">
          <table className="w-full text-left text-[13px]">
            <thead className="border-b border-[#E2E8F0] bg-[#F8FAFC] text-[12px] font-semibold uppercase text-[#475569]">
              <tr>
                <th className="px-4 py-2.5">Measured (UTC)</th>
                <th className="px-4 py-2.5">Patient & Source</th>
                <th className="px-4 py-2.5">Parameter</th>
                <th className="px-4 py-2.5">Alert / Ack</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#E2E8F0]">
              {icu.observations.map((obs) => (
                <tr key={obs.id}>
                  <td className="px-4 py-3 tabular-nums text-[12px]">{new Date(obs.measured_at).toLocaleString()}</td>
                  <td className="px-4 py-3">
                    <div className="font-medium text-[#0F172A]">{obs.patient_name}</div>
                    <div className="font-mono text-[11px] text-[#64748B]">{obs.device_code || obs.recorded_by_name}</div>
                  </td>
                  <td className="px-4 py-3 font-medium tabular-nums">
                    {obs.parameter_name}: <strong className={obs.is_critical ? 'text-[#DC2626]' : 'text-[#0F172A]'}>{obs.parameter_value} {obs.unit}</strong>
                  </td>
                  <td className="px-4 py-3">
                    {obs.acknowledged_at ? (
                      <StatusBadge label={`Ack: ${obs.acknowledged_by_name}`} tone="success" />
                    ) : obs.is_critical ? (
                      <div className="flex items-center gap-2">
                        <StatusBadge label="Critical Alert" tone="error" />
                        {canObserve && (
                          <Button size="sm" variant="outline" onClick={() => setAckId(obs.id)}>
                            <CheckCircle2 className="h-3.5 w-3.5 text-[#15803D]" aria-hidden="true" />
                            Acknowledge Alert
                          </Button>
                        )}
                      </div>
                    ) : (
                      <StatusBadge label="Normal" tone="neutral" />
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </CardContent>
      </Card>

      <Drawer
        open={bindDrawer}
        onOpenChange={setBindDrawer}
        title="Bind Bedside ICU Device"
        footer={
          <>
            <Button variant="outline" onClick={() => setBindDrawer(false)}>Cancel</Button>
            <Button disabled={!bindForm.admission_id || !bindForm.device_code} loading={bindMutation.isPending} onClick={() => bindMutation.mutate()}>
              Bind Device
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="ICU Admission" htmlFor="bd-adm" required>
            <SelectNative id="bd-adm" value={bindForm.admission_id} onChange={(e) => setBindForm((s) => ({ ...s, admission_id: e.target.value }))}>
              {icu.admissions.map((a) => <option key={a.id} value={a.id}>{a.admission_number} — {a.patient_name} (Bed {a.bed_number})</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Device Serial / Code" htmlFor="bd-cd" required>
            <Input id="bd-cd" placeholder="e.g. DRAEGER-VENT-04" value={bindForm.device_code} onChange={(e) => setBindForm((s) => ({ ...s, device_code: e.target.value }))} />
          </FormField>
          <FormField label="Device Type" htmlFor="bd-tp">
            <SelectNative id="bd-tp" value={bindForm.device_type} onChange={(e) => setBindForm((s) => ({ ...s, device_type: e.target.value }))}>
              <option value="multipara_monitor">Multiparameter Monitor</option>
              <option value="ventilator">Mechanical Ventilator</option>
              <option value="infusion_pump">Smart Infusion Pump</option>
              <option value="arterial_line">Arterial Line Transducer</option>
            </SelectNative>
          </FormField>
        </div>
      </Drawer>

      <Drawer
        open={obsDrawer}
        onOpenChange={setObsDrawer}
        title="Log ICU Flowsheet Observation"
        footer={
          <>
            <Button variant="outline" onClick={() => setObsDrawer(false)}>Cancel</Button>
            <Button disabled={!obsForm.admission_id || !obsForm.parameter_value} loading={obsMutation.isPending} onClick={() => obsMutation.mutate()}>
              Save Observation
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <FormField label="ICU Admission" htmlFor="ob-adm" required>
            <SelectNative id="ob-adm" value={obsForm.admission_id} onChange={(e) => setObsForm((s) => ({ ...s, admission_id: e.target.value }))}>
              {icu.admissions.map((a) => <option key={a.id} value={a.id}>{a.admission_number} — {a.patient_name}</option>)}
            </SelectNative>
          </FormField>
          <FormField label="Parameter" htmlFor="ob-pm" required>
            <Input id="ob-pm" value={obsForm.parameter_name} onChange={(e) => setObsForm((s) => ({ ...s, parameter_name: e.target.value }))} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Value" htmlFor="ob-val" required><Input id="ob-val" value={obsForm.parameter_value} onChange={(e) => setObsForm((s) => ({ ...s, parameter_value: e.target.value }))} /></FormField>
            <FormField label="Unit" htmlFor="ob-un" required><Input id="ob-un" value={obsForm.unit} onChange={(e) => setObsForm((s) => ({ ...s, unit: e.target.value }))} /></FormField>
          </div>
          <label className="flex items-center gap-2 text-[13px] cursor-pointer">
            <input type="checkbox" checked={obsForm.is_critical} onChange={(e) => setObsForm((s) => ({ ...s, is_critical: e.target.checked }))} />
            <span>Flag as critical clinical alert</span>
          </label>
        </div>
      </Drawer>

      <Drawer
        open={Boolean(ackId)}
        onOpenChange={(o) => !o && setAckId(null)}
        title="Acknowledge Critical ICU Alert"
        footer={
          <>
            <Button variant="outline" onClick={() => setAckId(null)}>Cancel</Button>
            <Button loading={ackMutation.isPending} onClick={() => ackMutation.mutate()}>Confirm Acknowledgment</Button>
          </>
        }
      >
        <div className="space-y-4">
          <Alert variant="warning">Acknowledgment records clinician identity and timestamp on the permanent ICU flowsheet.</Alert>
          <FormField label="Clinical Assessment / Action Note" htmlFor="ack-nt">
            <Input id="ack-nt" value={ackNote} onChange={(e) => setAckNote(e.target.value)} />
          </FormField>
        </div>
      </Drawer>
    </div>
  );
}
