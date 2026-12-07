import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ToastProvider } from '@hms/ui';
import { WardBedBoardPage } from '../pages/WardBedBoardPage';
import { IcuWorkspacePage } from '../pages/IcuWorkspacePage';

const updateBedStatusMock = vi.fn().mockResolvedValue({ data: { id: 'bed-clean', status: 'available' } });
const acknowledgeObservationMock = vi.fn().mockResolvedValue({ data: { id: 'obs-1', acknowledged_at: '2026-12-07T10:00:00Z' } });

vi.mock('../lib/api', () => ({
  useAuth: () => ({
    user: {
      id: 'usr-nurse',
      name: 'Nurse Hannah Lin',
      email: 'nurse@meridian.test',
      branches: [{ id: 'br-1', code: 'MAIN', name: 'Meridian Main Medical Center' }],
      roles: [{ id: 'r-nurse', name: 'Nurse', slug: 'nurse' }],
    },
    loading: false,
    branchId: '',
    setBranchId: vi.fn(),
    logout: vi.fn(),
    hasPermission: () => true,
  }),
  apiClient: {
    wards: {
      board: vi.fn().mockResolvedValue({
        data: {
          metrics: {
            total_wards: 1,
            total_beds: 2,
            occupied_beds: 1,
            available_beds: 0,
            cleaning_beds: 1,
            occupancy_rate: 50,
          },
          wards: [
            {
              id: 'w-1',
              tenant_id: 't-1',
              branch_id: 'br-1',
              branch_name: 'Meridian Main Medical Center',
              department_id: null,
              department_name: 'Cardiology',
              code: 'WARD-3A',
              name: '3A General Medical & Telemetry',
              ward_type: 'general',
              floor: '3rd Floor',
              nursing_station_phone: '+1-555-3100',
              is_active: true,
              rooms: [
                {
                  id: 'r-1',
                  ward_id: 'w-1',
                  room_number: '301-A',
                  room_type: 'standard',
                  daily_rate: '320.00',
                  currency: 'USD',
                  gender_restriction: 'any',
                  is_active: true,
                  beds: [
                    {
                      id: 'bed-occ',
                      ward_id: 'w-1',
                      room_id: 'r-1',
                      bed_number: '301-1',
                      bed_type: 'electric',
                      status: 'occupied',
                      has_oxygen: true,
                      has_monitor: true,
                      current_admission_id: 'adm-1',
                      current_admission: {
                        id: 'adm-1',
                        admission_number: 'MGH-ADM-000501',
                        status: 'admitted',
                        patient_id: 'pat-2',
                        patient_code: 'MGH-PT-001041',
                        patient_name: 'Samuel Kowalski',
                        attending_doctor_name: 'Dr. Amir Patel, MD',
                      },
                    },
                    {
                      id: 'bed-clean',
                      ward_id: 'w-1',
                      room_id: 'r-1',
                      bed_number: '301-2',
                      bed_type: 'standard',
                      status: 'cleaning',
                      has_oxygen: true,
                      has_monitor: false,
                      current_admission_id: null,
                      current_admission: null,
                    },
                  ],
                },
              ],
            },
          ],
        },
      }),
      updateBedStatus: (...args: unknown[]) => updateBedStatusMock(...args),
    },
    icu: {
      overview: vi.fn().mockResolvedValue({
        data: {
          metrics: {
            active_icu_patients: 1,
            bound_devices: 1,
            unacknowledged_critical_alerts: 1,
          },
          admissions: [
            {
              id: 'adm-icu',
              admission_number: 'MGH-ADM-000502',
              patient_id: 'pat-1',
              patient_code: 'MGH-PT-001040',
              patient_name: 'Evelyn Hartford',
              attending_doctor_name: 'Dr. Amir Patel, MD',
              ward_name: 'Cardiac & Medical ICU',
              bed_id: 'bed-icu',
              bed_number: 'ICU-01-1',
              provisional_diagnosis: 'Hypertensive crisis observation',
              admitted_at: '2026-12-07T07:00:00Z',
              devices: [
                {
                  id: 'dev-1',
                  device_code: 'PHILIPS-MX800-01',
                  device_type: 'multipara_monitor',
                  connectivity_status: 'online',
                  last_heartbeat_at: '2026-12-07T11:55:00Z',
                  bound_at: '2026-12-07T07:05:00Z',
                },
              ],
            },
          ],
          observations: [
            {
              id: 'obs-1',
              admission_id: 'adm-icu',
              patient_id: 'pat-1',
              patient_name: 'Evelyn Hartford',
              device_code: 'PHILIPS-MX800-01',
              parameter_name: 'Mean Arterial Pressure (MAP)',
              parameter_value: '58',
              unit: 'mmHg',
              is_critical: true,
              measured_at: '2026-12-07T11:54:00Z',
              ingested_at: '2026-12-07T11:54:00Z',
              recorded_by_name: 'Bedside Telemetry Gateway',
              acknowledged_at: null,
              acknowledged_by_name: null,
              acknowledgment_note: null,
            },
          ],
        },
      }),
      acknowledgeObservation: (...args: unknown[]) => acknowledgeObservationMock(...args),
    },
  },
}));

describe('Phase 3 Clinical Operations Components', () => {
  it('renders WardBedBoardPage with tariff, occupancy, and cleaning turnover action', async () => {
    const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={qc}>
        <ToastProvider>
          <WardBedBoardPage onOpenAdmission={vi.fn()} />
        </ToastProvider>
      </QueryClientProvider>
    );

    expect(await screen.findByText('3A General Medical & Telemetry')).toBeInTheDocument();
    expect(screen.getByText('USD 320.00/day')).toBeInTheDocument();
    expect(screen.getByText('Samuel Kowalski')).toBeInTheDocument();

    const availBtn = screen.getByRole('button', { name: /Mark Available/i });
    fireEvent.click(availBtn);
    await waitFor(() => expect(updateBedStatusMock).toHaveBeenCalledWith('bed-clean', 'available'));
  });

  it('renders IcuWorkspacePage device provenance and acknowledges critical alert', async () => {
    const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={qc}>
        <ToastProvider>
          <IcuWorkspacePage />
        </ToastProvider>
      </QueryClientProvider>
    );

    const devices = await screen.findAllByText('PHILIPS-MX800-01');
    expect(devices.length).toBeGreaterThanOrEqual(1);
    expect(screen.getByText('Critical Alert')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /Acknowledge Alert/i }));
    const confirmBtn = await screen.findByRole('button', { name: /Confirm Acknowledgment/i });
    fireEvent.click(confirmBtn);
    await waitFor(() =>
      expect(acknowledgeObservationMock).toHaveBeenCalledWith('obs-1', {
        acknowledgment_note: 'Reviewed bedside telemetry and vital trend',
      })
    );
  });
});
