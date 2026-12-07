import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ToastProvider } from '@hms/ui';
import { PatientWorkspacePage } from '../pages/PatientWorkspacePage';

vi.mock('../lib/api', () => {
  const samplePatient = {
    id: 'pat-1',
    tenant_id: 'ten-1',
    branch_id: 'br-1',
    patient_code: 'MGH-PT-001040',
    mrn: 'MRN-1040',
    first_name: 'Nadia',
    last_name: 'Rahman',
    full_name: 'Nadia Rahman',
    date_of_birth: '1991-04-12',
    age_years: 35,
    sex: 'female',
    blood_group: 'O+',
    phone: '+1-555-0140',
    email: 'nadia.rahman@example.test',
    status: 'active',
    is_vip: false,
    address: { line1: '42 Harbor Way', city: 'Boston', country: 'US' },
    contacts: [],
    insurances: [],
    consents: [],
    active_allergies: [
      {
        id: 'all-1',
        patient_id: 'pat-1',
        allergen: 'Penicillin',
        category: 'medication',
        severity: 'severe',
        reaction: 'Urticaria and airway tightness',
        status: 'active',
      },
    ],
    created_at: '2026-12-01T08:00:00Z',
  };

  return {
    useAuth: () => ({
      user: {
        id: 'usr-doc',
        name: 'Dr. Elena Rostova',
        email: 'doctor@meridian.test',
        roles: [{ id: 'role-doc', name: 'Doctor', slug: 'doctor' }],
        permissions: [
          'patients.records.view',
          'patients.access_logs.view',
          'appointments.create',
          'clinical.emr.view',
          'clinical.emr.manage',
          'clinical.encounters.manage',
        ],
      },
      loading: false,
      branchId: 'br-1',
      setBranchId: vi.fn(),
      logout: vi.fn(),
      hasPermission: () => true,
    }),
    apiClient: {
      patients: {
        get: vi.fn().mockResolvedValue({ data: samplePatient }),
        timeline: vi.fn().mockResolvedValue({
          data: [
            {
              id: 'tl-1',
              category: 'encounter',
              title: 'OPD Consultation · Dr. Elena Rostova',
              summary: 'Chief complaint: Persistent seasonal dyspnea',
              occurred_at: '2026-12-06T10:30:00Z',
            },
          ],
        }),
        accessLogs: vi.fn().mockResolvedValue({
          data: [
            {
              id: 'log-1',
              action: 'view',
              actor_name: 'Dr. Elena Rostova',
              actor_role: 'doctor',
              accessed_at: '2026-12-06T10:30:00Z',
            },
          ],
        }),
      },
      clinical: {
        emrSummary: vi.fn().mockResolvedValue({
          data: {
            patient: samplePatient,
            allergies: samplePatient.active_allergies,
            problems: [
              {
                id: 'prob-1',
                coding_system: 'ICD-10',
                code: 'J45.909',
                description: 'Mild persistent asthma, uncomplicated',
                diagnosis_type: 'primary',
                clinical_status: 'active',
              },
            ],
            vitals: [],
            medical_histories: [],
            encounters: [],
            notes: [],
          },
        }),
        addAllergy: vi.fn(),
        addVital: vi.fn(),
        addProblem: vi.fn(),
      },
    },
  };
});

describe('Phase 2 PatientWorkspacePage', () => {
  function renderWorkspace() {
    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    });

    return render(
      <QueryClientProvider client={queryClient}>
        <ToastProvider>
          <PatientWorkspacePage
            patientId="pat-1"
            onBack={vi.fn()}
            onNavigate={vi.fn()}
            onOpenEncounter={vi.fn()}
          />
        </ToastProvider>
      </QueryClientProvider>
    );
  }

  it('renders persistent Patient Identity Header with allergy alert badge and clinical tabs', async () => {
    renderWorkspace();

    expect(await screen.findByRole('heading', { name: 'Nadia Rahman' })).toBeInTheDocument();
    expect(screen.getByText('MGH-PT-001040')).toBeInTheDocument();
    expect(screen.getByText('MRN-1040')).toBeInTheDocument();
    expect(screen.getByText('Blood: O+')).toBeInTheDocument();
    expect(screen.getByText(/Allergy: Penicillin \(severe\)/i)).toBeInTheDocument();

    expect(screen.getByRole('tab', { name: /Overview & Timeline/i })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: /Allergies, Problems & History/i })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: /Vital Signs/i })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: /Encounters & Notes/i })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: /Access History/i })).toBeInTheDocument();

    expect(await screen.findByText(/OPD Consultation/i)).toBeInTheDocument();

    const emrTab = screen.getByRole('tab', { name: /Allergies, Problems & History/i });
    fireEvent.mouseDown(emrTab, { button: 0, ctrlKey: false });
    fireEvent.click(emrTab);
    expect(await screen.findByText(/Mild persistent asthma, uncomplicated/i)).toBeInTheDocument();
  });

  it('opens Patient ID Card modal with barcode and QR code SVGs', async () => {
    renderWorkspace();

    const idCardButton = await screen.findByRole('button', { name: /Patient ID Card/i });
    fireEvent.click(idCardButton);

    expect(await screen.findByRole('img', { name: 'Barcode MGH-PT-001040' })).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'QR code MGH-PT-001040' })).toBeInTheDocument();
  });
});
