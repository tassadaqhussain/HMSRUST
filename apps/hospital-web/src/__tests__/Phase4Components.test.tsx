import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ToastProvider } from '@hms/ui';
import { PharmacyPage } from '../pages/PharmacyPage';
import { LaboratoryPage } from '../pages/LaboratoryPage';

const dispenseMock = vi.fn().mockResolvedValue({
  data: {
    prescription: { id: 'rx-1', status: 'dispensed' },
    dispenses: [{ id: 'disp-1', dispense_number: 'MGH-DSP-000001' }],
  },
});
const verifyLabMock = vi.fn().mockResolvedValue({ data: { id: 'lab-1', status: 'verified' } });
const ackCriticalMock = vi.fn().mockResolvedValue({ data: { id: 'lab-1', critical_acknowledged_at: '2026-12-07T12:00:00Z' } });

vi.mock('../lib/api', () => ({
  useAuth: () => ({
    user: {
      id: 'usr-clinician',
      name: 'Dr. Amir Patel',
      email: 'doctor@meridian.test',
      branches: [{ id: 'br-1', code: 'MAIN', name: 'Meridian Main Medical Center' }],
      roles: [{ id: 'r-doc', name: 'Doctor', slug: 'doctor' }],
    },
    loading: false,
    branchId: '',
    setBranchId: vi.fn(),
    logout: vi.fn(),
    hasPermission: () => true,
  }),
  apiClient: {
    pharmacy: {
      prescriptions: vi.fn().mockResolvedValue({
        data: [
          {
            id: 'rx-1',
            prescription_number: 'MGH-RX-000120',
            branch_id: 'br-1',
            branch_name: 'Meridian Main Medical Center',
            patient_id: 'pat-1',
            patient_code: 'MGH-PT-001040',
            patient_name: 'Evelyn Hartford',
            prescriber_id: 'doc-1',
            prescriber_name: 'Dr. Amir Patel, MD',
            status: 'signed',
            allergy_acknowledged: true,
            clinical_notes: 'Take with meals',
            signed_at: '2026-12-07T08:00:00Z',
            items: [
              {
                id: 'rxi-1',
                prescription_id: 'rx-1',
                medication_id: 'med-1',
                medication_name: 'Amoxicillin (500 mg)',
                dose: '500 mg',
                route: 'oral',
                frequency: 'TID',
                duration_days: 7,
                quantity_prescribed: 21,
                quantity_dispensed: 0,
                instructions: 'After meals',
              },
            ],
            dispenses: [],
            created_at: '2026-12-07T07:55:00Z',
          },
        ],
        current_page: 1,
        per_page: 25,
        total: 1,
        last_page: 1,
      }),
      medications: vi.fn().mockResolvedValue({
        data: [
          {
            id: 'med-1',
            code: 'MED-AMOX-500',
            generic_name: 'Amoxicillin',
            brand_name: 'Amoxil',
            dosage_form: 'capsule',
            strength: '500 mg',
            unit_price: '1.25',
            currency: 'USD',
            requires_prescription: true,
            is_controlled_substance: false,
            reorder_level: 30,
            available_stock: 150,
            low_stock: false,
            batches: [
              {
                id: 'b-1',
                branch_id: 'br-1',
                batch_number: 'AMOX-FEFO-01',
                expiry_date: '2027-03-01',
                quantity_received: 150,
                quantity_available: 150,
                unit_cost: '0.45',
                is_expired: false,
              },
            ],
          },
        ],
      }),
      dispense: (...args: unknown[]) => dispenseMock(...args),
    },
    lab: {
      tests: vi.fn().mockResolvedValue({
        data: [
          {
            id: 't-k',
            code: 'LAB-K',
            name: 'Serum Potassium (K+)',
            category: 'biochemistry',
            specimen_type: 'serum',
            unit: 'mEq/L',
            reference_range: '3.5 - 5.1',
            price: '18.50',
            currency: 'USD',
            turnaround_hours: 2,
            is_active: true,
          },
        ],
      }),
      orders: vi.fn().mockResolvedValue({
        data: [
          {
            id: 'lab-1',
            order_number: 'MGH-LAB-000890',
            branch_id: 'br-1',
            branch_name: 'Meridian Main Medical Center',
            patient_id: 'pat-1',
            patient_code: 'MGH-PT-001040',
            patient_name: 'Evelyn Hartford',
            doctor_name: 'Dr. Amir Patel, MD',
            lab_test_id: 't-k',
            test_code: 'LAB-K',
            test_name: 'Serum Potassium (K+)',
            specimen_type: 'serum',
            priority: 'stat',
            status: 'result_entered',
            specimen_barcode: 'BC-MGH-890',
            collected_at: '2026-12-07T08:00:00Z',
            result_value: '6.4',
            result_unit: 'mEq/L',
            reference_range: '3.5 - 5.1',
            abnormal_flag: 'critical',
            result_notes: 'Hemolysis ruled out',
            entered_by_name: 'Tech Priya Nair',
            verified_by_name: null,
            verified_at: null,
            critical_acknowledged_at: null,
            critical_acknowledged_by_name: null,
            created_at: '2026-12-07T07:50:00Z',
          },
        ],
        current_page: 1,
        per_page: 25,
        total: 1,
        last_page: 1,
      }),
      verifyResult: (...args: unknown[]) => verifyLabMock(...args),
      acknowledgeCritical: (...args: unknown[]) => ackCriticalMock(...args),
    },
  },
}));

describe('Phase 4 Diagnostics & Pharmacy Components', () => {
  it('renders PharmacyPage signed Rx and submits FEFO dispense', async () => {
    const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={qc}>
        <ToastProvider>
          <PharmacyPage />
        </ToastProvider>
      </QueryClientProvider>
    );

    expect(await screen.findByText('MGH-RX-000120')).toBeInTheDocument();
    expect(screen.getByText(/Amoxicillin \(500 mg\)/)).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /Dispense FEFO/i }));
    expect(await screen.findByText('AMOX-FEFO-01')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /Confirm FEFO Dispense/i }));
    await waitFor(() =>
      expect(dispenseMock).toHaveBeenCalledWith('rx-1', {
        prescription_item_id: 'rxi-1',
        quantity: 21,
        notes: undefined,
      })
    );
  });

  it('renders LaboratoryPage critical result and triggers verify and critical acknowledgment', async () => {
    const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={qc}>
        <ToastProvider>
          <LaboratoryPage />
        </ToastProvider>
      </QueryClientProvider>
    );

    expect(await screen.findByText('MGH-LAB-000890')).toBeInTheDocument();
    expect(screen.getByText('6.4 mEq/L')).toBeInTheDocument();
    expect(screen.getByText('critical')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /Verify Result/i }));
    await waitFor(() => expect(verifyLabMock).toHaveBeenCalledWith('lab-1'));

    fireEvent.click(screen.getByRole('button', { name: /Acknowledge Critical/i }));
    await waitFor(() => expect(ackCriticalMock).toHaveBeenCalledWith('lab-1'));
  });
});
