import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { AlertTriangle, GitMerge, Plus, UserRound } from 'lucide-react';
import type { DuplicateMatch, PatientSummary } from '@hms/shared-types';
import { patientRegistrationSchema } from '@hms/validation';
import {
  Alert,
  Button,
  DataTable,
  Dialog,
  DialogContent,
  Drawer,
  FormField,
  Input,
  PageHeader,
  SelectNative,
  StatusBadge,
  statusToneFromValue,
  Textarea,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

export function PatientsPage({ onOpenPatient }: { onOpenPatient: (id: string) => void }) {
  const { user, hasPermission, branchId } = useAuth();
  const canCreate = hasPermission('patients.records.create');
  const canMerge = hasPermission('patients.records.merge');
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const [page, setPage] = React.useState(1);
  const [search, setSearch] = React.useState('');
  const [wizardOpen, setWizardOpen] = React.useState(false);
  const [step, setStep] = React.useState<1 | 2 | 3>(1);
  const [duplicates, setDuplicates] = React.useState<DuplicateMatch[]>([]);
  const [mergeOpen, setMergeOpen] = React.useState(false);
  const [mergeState, setMergeState] = React.useState({ source_patient_id: '', target_patient_id: '', reason: '' });

  const query = useQuery({
    queryKey: ['patients', page, search],
    queryFn: () => apiClient.patients.list({ page, per_page: 25, search }),
  });

  const branches = user?.branches ?? [];

  const form = useForm({
    resolver: zodResolver(patientRegistrationSchema),
    defaultValues: {
      home_branch_id: branchId || branches[0]?.id || '',
      first_name: '',
      middle_name: '',
      last_name: '',
      date_of_birth: '1988-01-15',
      sex: 'female' as const,
      blood_group: '' as const,
      phone: '',
      email: '',
      national_id_number: '',
      emergency_contact_name: '',
      emergency_contact_relationship: '',
      emergency_contact_phone: '',
      insurance_payer: '',
      insurance_policy: '',
      treatment_consent_granted: true,
    },
  });

  const checkDuplicates = async () => {
    const vals = form.getValues();
    if (!vals.phone && !vals.national_id_number && !vals.first_name) return;
    try {
      const res = await apiClient.patients.checkDuplicates({
        first_name: vals.first_name,
        last_name: vals.last_name,
        date_of_birth: vals.date_of_birth,
        phone: vals.phone,
        national_id_number: vals.national_id_number || undefined,
      });
      setDuplicates(res.data);
    } catch {
      // non-blocking hint
    }
  };

  const registerMutation = useMutation({
    mutationFn: (v: Record<string, unknown>) =>
      apiClient.patients.create({
        home_branch_id: v.home_branch_id || null,
        first_name: v.first_name,
        middle_name: v.middle_name || null,
        last_name: v.last_name,
        date_of_birth: v.date_of_birth,
        sex: v.sex,
        blood_group: v.blood_group || null,
        phone: v.phone,
        email: v.email || null,
        national_id_number: v.national_id_number || null,
        emergency_contact: v.emergency_contact_name
          ? {
              name: v.emergency_contact_name,
              relationship: v.emergency_contact_relationship || 'Family',
              phone: v.emergency_contact_phone || v.phone,
            }
          : undefined,
        insurance: v.insurance_payer
          ? {
              payer_name: v.insurance_payer,
              policy_number: v.insurance_policy || 'PENDING',
            }
          : undefined,
        treatment_consent_granted: Boolean(v.treatment_consent_granted),
      }),
    onSuccess: async (res) => {
      setWizardOpen(false);
      await qc.invalidateQueries({ queryKey: ['patients'] });
      pushToast({ title: `Registered ${res.data.full_name} (${res.data.patient_code})`, tone: 'success' });
      onOpenPatient(res.data.id);
    },
    onError: (err) => pushToast({ title: 'Registration failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  const mergeMutation = useMutation({
    mutationFn: () => apiClient.patients.merge(mergeState),
    onSuccess: async (res) => {
      setMergeOpen(false);
      await qc.invalidateQueries({ queryKey: ['patients'] });
      pushToast({ title: `Merged into ${res.data.patient_code}`, tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Merge failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' }),
  });

  const patients = query.data?.data ?? [];

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Patient Services' }, { label: 'Master Patient Index' }]}
        title="Master Patient Index (MPI)"
        description="Search patient records, register new patients with duplicate detection, and manage controlled record merges."
        actions={
          <div className="flex flex-wrap gap-2">
            {canMerge && patients.length >= 2 && (
              <Button variant="outline" onClick={() => setMergeOpen(true)}>
                <GitMerge className="h-4 w-4" aria-hidden="true" />
                Merge Duplicates
              </Button>
            )}
            {canCreate && (
              <Button
                onClick={() => {
                  form.reset({
                    home_branch_id: branchId || branches[0]?.id || '',
                    first_name: '',
                    middle_name: '',
                    last_name: '',
                    date_of_birth: '1988-01-15',
                    sex: 'female',
                    blood_group: '',
                    phone: '',
                    email: '',
                    national_id_number: '',
                    emergency_contact_name: '',
                    emergency_contact_relationship: '',
                    emergency_contact_phone: '',
                    insurance_payer: '',
                    insurance_policy: '',
                    treatment_consent_granted: true,
                  });
                  setDuplicates([]);
                  setStep(1);
                  setWizardOpen(true);
                }}
              >
                <Plus className="h-4 w-4" aria-hidden="true" />
                Register Patient
              </Button>
            )}
          </div>
        }
      />

      <DataTable<PatientSummary>
        tableId="mpi-patients"
        data={patients}
        totalCount={query.data?.total ?? 0}
        page={page}
        perPage={25}
        onPageChange={setPage}
        search={search}
        onSearchChange={(v) => {
          setSearch(v);
          setPage(1);
        }}
        searchPlaceholder="Search by patient code, MRN, name, or phone..."
        exportFilename="patient-directory"
        isLoading={query.isLoading}
        errorMessage={query.isError ? 'Unable to load Master Patient Index.' : null}
        columns={[
          {
            accessorKey: 'patient_code',
            header: 'Patient Code',
            cell: ({ row }) => (
              <button
                type="button"
                onClick={() => onOpenPatient(row.original.id)}
                className="font-mono font-semibold text-[#2563EB] hover:underline cursor-pointer"
              >
                {row.original.patient_code}
              </button>
            ),
          },
          {
            accessorKey: 'mrn',
            header: 'MRN',
            cell: ({ row }) => <span className="font-mono text-[12px] text-[#475569]">{row.original.mrn}</span>,
          },
          { accessorKey: 'full_name', header: 'Patient Name' },
          {
            accessorKey: 'date_of_birth',
            header: 'DOB / Sex',
            cell: ({ row }) => (
              <span className="tabular-nums text-[13px]">
                {row.original.date_of_birth} ({row.original.sex})
              </span>
            ),
          },
          { accessorKey: 'phone', header: 'Phone' },
          {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => <StatusBadge label={row.original.status} tone={statusToneFromValue(row.original.status)} />,
          },
          {
            id: 'actions',
            header: 'Workspace',
            cell: ({ row }) => (
              <Button size="sm" variant="outline" onClick={() => onOpenPatient(row.original.id)}>
                <UserRound className="h-3.5 w-3.5" aria-hidden="true" />
                Open Chart
              </Button>
            ),
          },
        ]}
      />

      {/* Multi-step Patient Registration Wizard */}
      <Drawer
        open={wizardOpen}
        onOpenChange={setWizardOpen}
        title={`Register New Patient — Step ${step} of 3`}
        description="Generates collision-safe UUIDv7 MPI identity, Patient Code, and MRN."
        footer={
          <div className="flex w-full items-center justify-between">
            <div>
              {step > 1 && (
                <Button variant="outline" onClick={() => setStep((s) => (s - 1) as 1 | 2 | 3)}>
                  Back
                </Button>
              )}
            </div>
            <div className="flex gap-2">
              <Button variant="outline" onClick={() => setWizardOpen(false)}>Cancel</Button>
              {step < 3 ? (
                <Button
                  key="wizard-continue"
                  type="button"
                  onClick={async () => {
                    if (step === 1) await checkDuplicates();
                    setStep((s) => (s + 1) as 1 | 2 | 3);
                  }}
                >
                  Continue
                </Button>
              ) : (
                <Button key="wizard-submit" type="submit" form="patient-reg-form" loading={registerMutation.isPending}>
                  Complete Registration
                </Button>
              )}
            </div>
          </div>
        }
      >
        <form id="patient-reg-form" onSubmit={form.handleSubmit((v) => registerMutation.mutate(v))} className="space-y-4">
          {duplicates.length > 0 && (
            <Alert variant="warning" title="Potential Duplicate Patient Found">
              <div className="space-y-1.5 mt-1">
                {duplicates.slice(0, 3).map((d) => (
                  <div key={d.patient.id} className="flex items-center justify-between gap-2 text-[12px]">
                    <span>
                      <AlertTriangle className="inline h-3.5 w-3.5 mr-1" />
                      {d.patient.full_name} ({d.patient.patient_code}) — {d.score}% ({d.reasons.join(', ')})
                    </span>
                    <button
                      type="button"
                      onClick={() => {
                        setWizardOpen(false);
                        onOpenPatient(d.patient.id);
                      }}
                      className="font-semibold underline cursor-pointer"
                    >
                      Open
                    </button>
                  </div>
                ))}
              </div>
            </Alert>
          )}

          {step === 1 && (
            <div className="space-y-4">
              <div className="grid gap-4 sm:grid-cols-2">
                <FormField label="First Name" htmlFor="pt-fn" required error={form.formState.errors.first_name?.message}>
                  <Input id="pt-fn" {...form.register('first_name')} />
                </FormField>
                <FormField label="Last Name" htmlFor="pt-ln" required error={form.formState.errors.last_name?.message}>
                  <Input id="pt-ln" {...form.register('last_name')} />
                </FormField>
              </div>
              <div className="grid gap-4 sm:grid-cols-3">
                <FormField label="Date of Birth" htmlFor="pt-dob" required error={form.formState.errors.date_of_birth?.message}>
                  <Input id="pt-dob" type="date" {...form.register('date_of_birth')} />
                </FormField>
                <FormField label="Biological Sex" htmlFor="pt-sex" required>
                  <SelectNative id="pt-sex" {...form.register('sex')}>
                    <option value="female">Female</option>
                    <option value="male">Male</option>
                    <option value="intersex">Intersex</option>
                    <option value="unknown">Unknown</option>
                  </SelectNative>
                </FormField>
                <FormField label="Blood Group" htmlFor="pt-bg">
                  <SelectNative id="pt-bg" {...form.register('blood_group')}>
                    <option value="">Not specified</option>
                    {['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'unknown'].map((bg) => (
                      <option key={bg} value={bg}>{bg}</option>
                    ))}
                  </SelectNative>
                </FormField>
              </div>
              <div className="grid gap-4 sm:grid-cols-2">
                <FormField label="Primary Phone" htmlFor="pt-ph" required error={form.formState.errors.phone?.message}>
                  <Input id="pt-ph" placeholder="+1-555-0190" {...form.register('phone')} onBlur={() => void checkDuplicates()} />
                </FormField>
                <FormField label="Email" htmlFor="pt-em" error={form.formState.errors.email?.message}>
                  <Input id="pt-em" type="email" {...form.register('email')} />
                </FormField>
              </div>
              <div className="grid gap-4 sm:grid-cols-2">
                <FormField label="Home Branch" htmlFor="pt-br">
                  <SelectNative id="pt-br" {...form.register('home_branch_id')}>
                    {branches.map((b) => (
                      <option key={b.id} value={b.id}>{b.code} — {b.name}</option>
                    ))}
                  </SelectNative>
                </FormField>
                <FormField label="National ID Number" htmlFor="pt-nid">
                  <Input id="pt-nid" {...form.register('national_id_number')} onBlur={() => void checkDuplicates()} />
                </FormField>
              </div>
            </div>
          )}

          {step === 2 && (
            <div className="space-y-4">
              <FormField label="Emergency Contact Name" htmlFor="pt-ec-n">
                <Input id="pt-ec-n" placeholder="Next of kin or guardian" {...form.register('emergency_contact_name')} />
              </FormField>
              <div className="grid gap-4 sm:grid-cols-2">
                <FormField label="Relationship" htmlFor="pt-ec-r">
                  <Input id="pt-ec-r" placeholder="Spouse / Parent" {...form.register('emergency_contact_relationship')} />
                </FormField>
                <FormField label="Emergency Phone" htmlFor="pt-ec-p">
                  <Input id="pt-ec-p" {...form.register('emergency_contact_phone')} />
                </FormField>
              </div>
            </div>
          )}

          {step === 3 && (
            <div className="space-y-4">
              <div className="grid gap-4 sm:grid-cols-2">
                <FormField label="Insurance Payer (Optional)" htmlFor="pt-ins-p">
                  <Input id="pt-ins-p" placeholder="e.g. BlueCross Health" {...form.register('insurance_payer')} />
                </FormField>
                <FormField label="Policy Number" htmlFor="pt-ins-num">
                  <Input id="pt-ins-num" {...form.register('insurance_policy')} />
                </FormField>
              </div>
              <label className="flex items-center gap-2 rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] p-3 text-[13px] cursor-pointer">
                <input type="checkbox" {...form.register('treatment_consent_granted')} />
                <span>General outpatient treatment & privacy consent acknowledged</span>
              </label>
            </div>
          )}
        </form>
      </Drawer>

      {/* Controlled Patient Record Merge Dialog */}
      <Dialog open={mergeOpen} onOpenChange={setMergeOpen}>
        <DialogContent
          title="Controlled Patient Record Merge"
          description="Re-links contacts, appointments, and clinical history from the duplicate record into the surviving primary record."
        >
          <div className="space-y-4">
            <FormField label="Duplicate Source Patient (Will be marked Merged)" htmlFor="mg-src" required>
              <SelectNative
                id="mg-src"
                value={mergeState.source_patient_id}
                onChange={(e) => setMergeState((s) => ({ ...s, source_patient_id: e.target.value }))}
              >
                <option value="">Select duplicate patient...</option>
                {patients.map((p) => (
                  <option key={p.id} value={p.id}>{p.patient_code} — {p.full_name}</option>
                ))}
              </SelectNative>
            </FormField>
            <FormField label="Surviving Target Patient" htmlFor="mg-tgt" required>
              <SelectNative
                id="mg-tgt"
                value={mergeState.target_patient_id}
                onChange={(e) => setMergeState((s) => ({ ...s, target_patient_id: e.target.value }))}
              >
                <option value="">Select primary patient...</option>
                {patients.map((p) => (
                  <option key={p.id} value={p.id}>{p.patient_code} — {p.full_name}</option>
                ))}
              </SelectNative>
            </FormField>
            <FormField label="Audit Justification" htmlFor="mg-rsn" required>
              <Textarea
                id="mg-rsn"
                value={mergeState.reason}
                onChange={(e) => setMergeState((s) => ({ ...s, reason: e.target.value }))}
                placeholder="Explain verification of identity match..."
              />
            </FormField>
            <div className="flex justify-end gap-2">
              <Button variant="outline" onClick={() => setMergeOpen(false)}>Cancel</Button>
              <Button
                variant="danger"
                disabled={!mergeState.source_patient_id || !mergeState.target_patient_id || mergeState.reason.trim().length < 5}
                loading={mergeMutation.isPending}
                onClick={() => mergeMutation.mutate()}
              >
                Confirm Merge
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
