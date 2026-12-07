import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Activity, Plus } from 'lucide-react';
import {
  Button,
  Drawer,
  FormField,
  Input,
  PageHeader,
  SelectNative,
  Skeleton,
  StatusBadge,
  statusToneFromValue,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function DevicesGatewayPage() {
  const { user, hasPermission, branchId } = useAuth();
  const canManage = hasPermission('devices.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const branches = user?.branches ?? [];
  const [newDeviceOpen, setNewDeviceOpen] = React.useState(false);
  const [deviceForm, setDeviceForm] = React.useState({
    branch_id: branchId || branches[0]?.id || '',
    device_code: '',
    name: '',
    category: 'patient_monitor',
    protocol: 'hl7_mllp',
    manufacturer: '',
    model: '',
    endpoint_host: '',
  });

  const overviewQuery = useQuery({
    queryKey: ['devices-overview'],
    queryFn: () => apiClient.devices.overview(),
  });

  const registerMutation = useMutation({
    mutationFn: () =>
      apiClient.devices.register({
        ...deviceForm,
        branch_id: deviceForm.branch_id || branches[0]?.id,
      }),
    onSuccess: async () => {
      setNewDeviceOpen(false);
      await qc.invalidateQueries({ queryKey: ['devices-overview'] });
      pushToast({ title: 'Medical device registered with gateway', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Registration failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const heartbeatMutation = useMutation({
    mutationFn: (deviceId: string) =>
      apiClient.devices.ingestHeartbeat(deviceId, {
        message_type: 'ORU^R01',
        payload_summary: { status: 'heartbeat_ok', source: 'hospital_web_test' },
      }),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['devices-overview'] });
      pushToast({ title: 'Gateway heartbeat ingestion accepted', tone: 'success' });
    },
    onError: (e) =>
      pushToast({
        title: 'Heartbeat failed',
        description: e instanceof Error ? e.message : 'Error',
        tone: 'error',
      }),
  });

  const devices = overviewQuery.data?.data.devices ?? [];
  const ingestions = overviewQuery.data?.data.ingestions ?? [];

  return (
    <div className="space-y-5">
      <PageHeader
        breadcrumbs={[{ label: 'Diagnostics & Pharmacy' }, { label: 'Medical Device Gateway' }]}
        title="Medical Device Integration Gateway"
        description="Connected patient monitors, LIS analyzers, ventilators, and DICOM modalities reporting via HL7 MLLP, ASTM, and FHIR R4."
        actions={
          canManage && (
            <Button
              onClick={() => {
                setDeviceForm((s) => ({ ...s, branch_id: branchId || branches[0]?.id || '' }));
                setNewDeviceOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              Register Device
            </Button>
          )
        }
      />

      {overviewQuery.isLoading ? (
        <Skeleton className="h-56 w-full" />
      ) : (
        <div className="space-y-5">
          {/* Device Registry */}
          <section className="rounded-[8px] border border-[#E2E8F0] bg-white">
            <div className="border-b border-[#E2E8F0] px-4 py-3">
              <h2 className="text-[15px] font-semibold text-[#0F172A]">Registered Medical Devices ({devices.length})</h2>
              <p className="text-[12px] text-[#64748B]">Rust device gateway feeds validated observations over authenticated internal APIs</p>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr className="border-b border-[#E2E8F0] bg-[#F8FAFC] text-[12px] font-semibold uppercase tracking-wide text-[#475569]">
                    <th className="px-4 py-2.5">Device Code & Name</th>
                    <th className="px-4 py-2.5">Category / Protocol</th>
                    <th className="px-4 py-2.5">Endpoint</th>
                    <th className="px-4 py-2.5">Connectivity</th>
                    <th className="px-4 py-2.5">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#E2E8F0] text-[13px]">
                  {devices.map((d) => (
                    <tr key={d.id} className="hover:bg-[#F8FAFC]">
                      <td className="px-4 py-3">
                        <div className="font-mono font-semibold text-[#0F172A]">{d.device_code}</div>
                        <div className="text-[12px] text-[#64748B]">{d.name}</div>
                      </td>
                      <td className="px-4 py-3">
                        <div className="text-[#0F172A]">{d.category.replace(/_/g, ' ')}</div>
                        <div className="text-[12px] font-mono uppercase text-[#64748B]">{d.protocol}</div>
                      </td>
                      <td className="px-4 py-3 font-mono text-[12px] text-[#475569]">
                        {d.endpoint_host || 'Internal gateway'}
                      </td>
                      <td className="px-4 py-3">
                        <StatusBadge
                          label={d.connectivity_status}
                          tone={statusToneFromValue(d.connectivity_status)}
                        />
                      </td>
                      <td className="px-4 py-3">
                        {canManage && (
                          <Button
                            size="sm"
                            variant="secondary"
                            onClick={() => heartbeatMutation.mutate(d.id)}
                            disabled={heartbeatMutation.isPending}
                          >
                            <Activity className="h-3.5 w-3.5" aria-hidden="true" />
                            Send Test Heartbeat
                          </Button>
                        )}
                      </td>
                    </tr>
                  ))}
                  {devices.length === 0 && (
                    <tr>
                      <td colSpan={5} className="px-4 py-6 text-center text-[#64748B]">
                        No medical devices registered yet.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </section>

          {/* Ingestion Log */}
          <section className="rounded-[8px] border border-[#E2E8F0] bg-white">
            <div className="border-b border-[#E2E8F0] px-4 py-3">
              <h2 className="text-[15px] font-semibold text-[#0F172A]">Recent Gateway Ingestion Log</h2>
              <p className="text-[12px] text-[#64748B]">Latest 30 validated device messages</p>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr className="border-b border-[#E2E8F0] bg-[#F8FAFC] text-[12px] font-semibold uppercase tracking-wide text-[#475569]">
                    <th className="px-4 py-2.5">Device</th>
                    <th className="px-4 py-2.5">Protocol / Message</th>
                    <th className="px-4 py-2.5">Status</th>
                    <th className="px-4 py-2.5">Received (UTC)</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#E2E8F0] text-[13px]">
                  {ingestions.map((ing) => (
                    <tr key={ing.id} className="hover:bg-[#F8FAFC]">
                      <td className="px-4 py-2.5 font-mono text-[#0F172A]">
                        {ing.device?.device_code || ing.medical_device_id}
                      </td>
                      <td className="px-4 py-2.5">
                        <span className="font-mono text-[12px] uppercase text-[#475569]">{ing.protocol}</span> ·{' '}
                        <span className="font-medium text-[#0F172A]">{ing.message_type}</span>
                      </td>
                      <td className="px-4 py-2.5">
                        <StatusBadge
                          label={ing.validation_status}
                          tone={statusToneFromValue(ing.validation_status)}
                        />
                      </td>
                      <td className="px-4 py-2.5 text-[12px] text-[#64748B]">
                        {new Date(ing.received_at).toLocaleString()}
                      </td>
                    </tr>
                  ))}
                  {ingestions.length === 0 && (
                    <tr>
                      <td colSpan={4} className="px-4 py-6 text-center text-[#64748B]">
                        No ingestion telemetry recorded yet.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </section>
        </div>
      )}

      {/* Register Device Drawer */}
      <Drawer
        open={newDeviceOpen}
        onOpenChange={setNewDeviceOpen}
        title="Register Medical Device"
        description="Authorize a biomedical device endpoint for gateway ingestion."
      >
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            registerMutation.mutate();
          }}
        >
          <FormField label="Device Code" required>
            <Input
              value={deviceForm.device_code}
              onChange={(e) => setDeviceForm((s) => ({ ...s, device_code: e.target.value.toUpperCase() }))}
              placeholder="DRAGER-EVITA-01"
              required
            />
          </FormField>
          <FormField label="Device Name" required>
            <Input
              value={deviceForm.name}
              onChange={(e) => setDeviceForm((s) => ({ ...s, name: e.target.value }))}
              placeholder="Drager Evita V800 ICU Ventilator"
              required
            />
          </FormField>
          <div className="grid grid-cols-2 gap-3">
            <FormField label="Category" required>
              <SelectNative
                value={deviceForm.category}
                onChange={(e) => setDeviceForm((s) => ({ ...s, category: e.target.value }))}
              >
                <option value="patient_monitor">Patient Monitor</option>
                <option value="lab_analyzer">Lab Analyzer</option>
                <option value="ventilator">Ventilator</option>
                <option value="imaging_modality">Imaging Modality</option>
                <option value="infusion_pump">Infusion Pump</option>
              </SelectNative>
            </FormField>
            <FormField label="Protocol" required>
              <SelectNative
                value={deviceForm.protocol}
                onChange={(e) => setDeviceForm((s) => ({ ...s, protocol: e.target.value }))}
              >
                <option value="hl7_mllp">HL7 MLLP</option>
                <option value="astm">ASTM</option>
                <option value="fhir_r4">FHIR R4</option>
                <option value="dicom">DICOM</option>
                <option value="serial_bridge">Serial Bridge</option>
              </SelectNative>
            </FormField>
          </div>
          <FormField label="Endpoint Host">
            <Input
              value={deviceForm.endpoint_host}
              onChange={(e) => setDeviceForm((s) => ({ ...s, endpoint_host: e.target.value }))}
              placeholder="10.20.4.25:2575"
            />
          </FormField>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="secondary" onClick={() => setNewDeviceOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={registerMutation.isPending}>
              {registerMutation.isPending ? 'Registering...' : 'Register Device'}
            </Button>
          </div>
        </form>
      </Drawer>
    </div>
  );
}
