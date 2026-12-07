import * as React from 'react';
import { QueryClient, QueryClientProvider, useQuery } from '@tanstack/react-query';
import {
  Activity,
  Baby,
  BedDouble,
  Building2,
  Calendar,
  CalendarClock,
  ClipboardList,
  ClipboardPlus,
  Cpu,
  Droplets,
  FileText,
  FlaskConical,
  Hash,
  LayoutDashboard,
  Layers,
  Pill,
  ReceiptText,
  Scan,
  Scissors,
  Settings,
  ShieldCheck,
  Siren,
  Stethoscope,
  UserCheck,
  UserCog,
  Users,
} from 'lucide-react';
import { AppShell, Skeleton, ToastProvider, type CommandPaletteItem, type NavGroup } from '@hms/ui';
import { apiClient, AuthProvider, useAuth } from './lib/api';
import { LoginPage } from './pages/LoginPage';
import { DashboardPage } from './pages/DashboardPage';
import { HospitalProfilePage } from './pages/HospitalProfilePage';
import { BranchesPage } from './pages/BranchesPage';
import { DepartmentsPage } from './pages/DepartmentsPage';
import { SpecialtiesPage } from './pages/SpecialtiesPage';
import { SchedulesPage } from './pages/SchedulesPage';
import { ServiceCatalogPage } from './pages/ServiceCatalogPage';
import { PoliciesPage } from './pages/PoliciesPage';
import { SequencesPage } from './pages/SequencesPage';
import { UsersRolesPage } from './pages/UsersRolesPage';
import { AuditLogsPage } from './pages/AuditLogsPage';
import { SupportAndSecurityPage } from './pages/SupportAndSecurityPage';
import { PatientsPage } from './pages/PatientsPage';
import { PatientWorkspacePage } from './pages/PatientWorkspacePage';
import { DoctorsPage } from './pages/DoctorsPage';
import { AppointmentsPage } from './pages/AppointmentsPage';
import { ReceptionQueuePage } from './pages/ReceptionQueuePage';
import { OpdWorkspacePage } from './pages/OpdWorkspacePage';
import { WardBedBoardPage } from './pages/WardBedBoardPage';
import { InpatientAdtPage } from './pages/InpatientAdtPage';
import { EmergencyPage } from './pages/EmergencyPage';
import { OperationTheatrePage } from './pages/OperationTheatrePage';
import { IcuWorkspacePage } from './pages/IcuWorkspacePage';
import { MaternityPage } from './pages/MaternityPage';
import { PharmacyPage } from './pages/PharmacyPage';
import { LaboratoryPage } from './pages/LaboratoryPage';
import { RadiologyPage } from './pages/RadiologyPage';
import { BloodBankPage } from './pages/BloodBankPage';
import { DevicesGatewayPage } from './pages/DevicesGatewayPage';

const queryClient = new QueryClient({
  defaultOptions: { queries: { retry: 1, refetchOnWindowFocus: false } },
});

function AuthenticatedWorkspace() {
  const { user, loading, branchId, setBranchId, logout, hasPermission } = useAuth();
  const [path, setPath] = React.useState<string>(() => (typeof window !== 'undefined' ? window.location.pathname || '/' : '/'));
  const [selectedPatientId, setSelectedPatientId] = React.useState<string | null>(null);
  const [selectedEncounterId, setSelectedEncounterId] = React.useState<string | null>(null);
  const [selectedAdmissionId, setSelectedAdmissionId] = React.useState<string | null>(null);
  const [pinnedIds, setPinnedIds] = React.useState<string[]>(['dashboard', 'patients', 'appointments', 'queue']);
  const [recentPaths, setRecentPaths] = React.useState<Array<{ label: string; path: string }>>([]);

  const announcementsQuery = useQuery({
    queryKey: ['hospital-announcements'],
    queryFn: () => apiClient.hospitalAdmin.announcements(),
    enabled: Boolean(user),
  });

  const navGroups = React.useMemo<NavGroup[]>(() => {
    const groups: NavGroup[] = [
      {
        title: 'Overview',
        items: [
          { id: 'dashboard', label: 'Dashboard', path: '/', icon: <LayoutDashboard className="h-4 w-4" /> },
        ],
      },
      {
        title: 'Patient Services',
        items: [
          { id: 'patients', label: 'Patients & MPI', path: '/patients', icon: <UserCheck className="h-4 w-4" />, permission: 'patients.records.view' },
          { id: 'appointments', label: 'Appointments', path: '/appointments', icon: <Calendar className="h-4 w-4" />, permission: 'appointments.view' },
          { id: 'queue', label: 'Reception Queue', path: '/queue', icon: <ClipboardList className="h-4 w-4" />, permission: 'reception.queue.view' },
          { id: 'doctors', label: 'Doctors & Schedules', path: '/doctors', icon: <UserCog className="h-4 w-4" />, permission: 'doctors.profiles.view' },
        ],
      },
      {
        title: 'Clinical & OPD',
        items: [
          { id: 'opd', label: 'OPD & EMR Workspace', path: '/opd', icon: <Stethoscope className="h-4 w-4" />, permission: 'clinical.encounters.view' },
        ],
      },
      {
        title: 'Inpatient & Acute Care',
        items: [
          { id: 'wards', label: 'Ward & Bed Board', path: '/wards', icon: <BedDouble className="h-4 w-4" />, permission: 'wards.view' },
          { id: 'ipd', label: 'Inpatient & ADT', path: '/ipd', icon: <ClipboardPlus className="h-4 w-4" />, permission: 'ipd.admissions.view' },
          { id: 'emergency', label: 'Emergency Dept', path: '/emergency', icon: <Siren className="h-4 w-4" />, permission: 'emergency.visits.view' },
          { id: 'ot', label: 'Operation Theatre', path: '/ot', icon: <Scissors className="h-4 w-4" />, permission: 'ot.surgeries.view' },
          { id: 'icu', label: 'ICU & Telemetry', path: '/icu', icon: <Activity className="h-4 w-4" />, permission: 'icu.view' },
          { id: 'maternity', label: 'Maternity & Newborn', path: '/maternity', icon: <Baby className="h-4 w-4" />, permission: 'maternity.records.view' },
        ],
      },
      {
        title: 'Diagnostics & Pharmacy',
        items: [
          { id: 'pharmacy', label: 'Pharmacy & Rx', path: '/pharmacy', icon: <Pill className="h-4 w-4" />, permission: 'prescriptions.view' },
          { id: 'lab', label: 'Laboratory (LIS)', path: '/lab', icon: <FlaskConical className="h-4 w-4" />, permission: 'lab.orders.view' },
          { id: 'radiology', label: 'Radiology (RIS)', path: '/radiology', icon: <Scan className="h-4 w-4" />, permission: 'radiology.orders.view' },
          { id: 'blood-bank', label: 'Blood Bank', path: '/blood-bank', icon: <Droplets className="h-4 w-4" />, permission: 'bloodbank.inventory.view' },
          { id: 'devices', label: 'Device Gateway', path: '/devices', icon: <Cpu className="h-4 w-4" />, permission: 'devices.view' },
        ],
      },
      {
        title: 'Hospital Admin',
        items: [
          { id: 'profile', label: 'Profile & Branding', path: '/profile', icon: <Settings className="h-4 w-4" />, permission: 'hospital.profile.view' },
          { id: 'branches', label: 'Branches', path: '/branches', icon: <Building2 className="h-4 w-4" />, permission: 'hospital.branches.view' },
          { id: 'departments', label: 'Departments', path: '/departments', icon: <Layers className="h-4 w-4" />, permission: 'hospital.departments.view' },
          { id: 'specialties', label: 'Specialties', path: '/specialties', icon: <Stethoscope className="h-4 w-4" />, permission: 'hospital.specialties.view' },
          { id: 'schedules', label: 'Hours & Holidays', path: '/schedules', icon: <CalendarClock className="h-4 w-4" />, permission: 'hospital.hours.view' },
          { id: 'services', label: 'Service Catalog', path: '/services', icon: <ReceiptText className="h-4 w-4" />, permission: 'hospital.services.view' },
          { id: 'policies', label: 'Hospital Policies', path: '/policies', icon: <FileText className="h-4 w-4" />, permission: 'hospital.policies.view' },
          { id: 'sequences', label: 'Numbering Sequences', path: '/sequences', icon: <Hash className="h-4 w-4" />, permission: 'hospital.sequences.view' },
        ],
      },
      {
        title: 'Security & Governance',
        items: [
          { id: 'users', label: 'Users & RBAC Roles', path: '/users', icon: <Users className="h-4 w-4" />, permission: 'access.users.view' },
          { id: 'audit', label: 'Audit Trail', path: '/audit', icon: <ShieldCheck className="h-4 w-4" />, permission: 'audit.logs.view' },
        ],
      },
    ];

    return groups
      .map((g) => ({
        ...g,
        items: g.items.filter((i) => !i.permission || hasPermission(i.permission)),
      }))
      .filter((g) => g.items.length > 0);
  }, [hasPermission]);

  const navigate = React.useCallback(
    (nextPath: string) => {
      setPath(nextPath);
      if (typeof window !== 'undefined') {
        window.history.pushState({}, '', nextPath);
      }
      const matched = navGroups.flatMap((g) => g.items).find((i) => i.path === nextPath);
      if (matched) {
        setRecentPaths((prev) => [{ label: matched.label, path: matched.path }, ...prev.filter((p) => p.path !== matched.path)].slice(0, 5));
      }
    },
    [navGroups]
  );

  React.useEffect(() => {
    const onPop = () => setPath(window.location.pathname || '/');
    window.addEventListener('popstate', onPop);
    return () => window.removeEventListener('popstate', onPop);
  }, []);

  if (loading) {
    return (
      <div className="min-h-screen bg-[#F6F8FB] p-8 space-y-4">
        <Skeleton className="h-12 w-72" />
        <Skeleton className="h-64 w-full" />
      </div>
    );
  }

  if (!user) {
    return <LoginPage />;
  }

  const commandItems: CommandPaletteItem[] = navGroups.flatMap((g) =>
    g.items.map((item) => ({
      id: item.id,
      label: item.label,
      group: g.title,
      onSelect: () => navigate(item.path),
    }))
  );

  const renderPage = () => {
    const patientMatch = path.match(/^\/patients\/([^/]+)$/);
    const activePatientId = patientMatch?.[1] ?? (path === '/patient-workspace' ? selectedPatientId : null);
    if (activePatientId) {
      return (
        <PatientWorkspacePage
          patientId={activePatientId}
          onBack={() => {
            setSelectedPatientId(null);
            navigate('/patients');
          }}
          onNavigate={navigate}
          onOpenEncounter={(encounterId) => {
            setSelectedEncounterId(encounterId);
            navigate('/opd');
          }}
        />
      );
    }

    switch (path) {
      case '/patients':
        return (
          <PatientsPage
            onOpenPatient={(id) => {
              setSelectedPatientId(id);
              navigate(`/patients/${id}`);
            }}
          />
        );
      case '/doctors':
        return <DoctorsPage />;
      case '/appointments':
        return <AppointmentsPage />;
      case '/queue':
        return <ReceptionQueuePage />;
      case '/opd':
        return (
          <OpdWorkspacePage
            initialEncounterId={selectedEncounterId}
            onSelectPatient={(patientId) => {
              setSelectedPatientId(patientId);
              navigate(`/patients/${patientId}`);
            }}
          />
        );
      case '/wards':
        return (
          <WardBedBoardPage
            onOpenAdmission={(admId) => {
              setSelectedAdmissionId(admId);
              navigate('/ipd');
            }}
          />
        );
      case '/ipd':
        return <InpatientAdtPage initialAdmissionId={selectedAdmissionId} />;
      case '/emergency':
        return (
          <EmergencyPage
            onOpenAdmission={(admId) => {
              setSelectedAdmissionId(admId);
              navigate('/ipd');
            }}
          />
        );
      case '/ot':
        return <OperationTheatrePage />;
      case '/icu':
        return <IcuWorkspacePage />;
      case '/maternity':
        return <MaternityPage />;
      case '/pharmacy':
        return <PharmacyPage />;
      case '/lab':
        return <LaboratoryPage />;
      case '/radiology':
        return <RadiologyPage />;
      case '/blood-bank':
        return <BloodBankPage />;
      case '/devices':
        return <DevicesGatewayPage />;
      case '/profile':
        return <HospitalProfilePage />;
      case '/branches':
        return <BranchesPage />;
      case '/departments':
        return <DepartmentsPage />;
      case '/specialties':
        return <SpecialtiesPage />;
      case '/schedules':
        return <SchedulesPage />;
      case '/services':
        return <ServiceCatalogPage />;
      case '/policies':
        return <PoliciesPage />;
      case '/sequences':
        return <SequencesPage />;
      case '/users':
        return <UsersRolesPage />;
      case '/audit':
        return <AuditLogsPage />;
      case '/security':
        return <SupportAndSecurityPage defaultTab="security" />;
      case '/support':
        return <SupportAndSecurityPage defaultTab="support" />;
      default:
        return <DashboardPage onNavigate={navigate} />;
    }
  };

  return (
    <AppShell
      brandTitle={user.tenant?.branding?.hospitalShortName || user.tenant?.name || 'Enterprise HMS'}
      brandSubtitle={user.tenant?.code ? `Tenant ${user.tenant.code}` : 'Hospital Workspace'}
      navGroups={navGroups}
      activePath={path.startsWith('/patients/') ? '/patients' : path}
      onNavigate={navigate}
      user={{
        fullName: user.name,
        email: user.email,
        roleLabel: user.roles?.[0]?.name || 'Hospital Staff',
      }}
      onLogout={() => void logout()}
      onOpenProfile={() => navigate('/security')}
      onOpenHelp={() => navigate('/support')}
      branches={(user.branches ?? []).map((b) => ({ id: b.id, code: b.code, name: b.name }))}
      selectedBranchId={branchId}
      onBranchChange={setBranchId}
      notifications={(announcementsQuery.data?.data ?? []).map((a) => ({
        id: a.id,
        title: a.title,
        body: a.body,
        severity: a.severity,
      }))}
      quickActions={[
        ...(hasPermission('patients.records.create') ? [{ label: 'Register Patient', onClick: () => navigate('/patients') }] : []),
        ...(hasPermission('appointments.create') ? [{ label: 'Book Appointment', onClick: () => navigate('/appointments') }] : []),
        ...(hasPermission('reception.queue.manage') ? [{ label: 'Walk-In Check-In', onClick: () => navigate('/queue') }] : []),
        ...(hasPermission('emergency.visits.triage') ? [{ label: 'ED Triage Arrival', onClick: () => navigate('/emergency') }] : []),
        ...(hasPermission('ipd.admissions.manage') ? [{ label: 'Inpatient Admission', onClick: () => navigate('/ipd') }] : []),
        ...(hasPermission('pharmacy.dispense') ? [{ label: 'FEFO Pharmacy Dispense', onClick: () => navigate('/pharmacy') }] : []),
        ...(hasPermission('lab.orders.manage') ? [{ label: 'Order Lab Test', onClick: () => navigate('/lab') }] : []),
        ...(hasPermission('radiology.orders.manage') ? [{ label: 'Order Imaging Study', onClick: () => navigate('/radiology') }] : []),
        ...(hasPermission('hospital.branches.manage') ? [{ label: 'Manage Branches', onClick: () => navigate('/branches') }] : []),
        ...(hasPermission('hospital.services.manage') ? [{ label: 'Add Service Item', onClick: () => navigate('/services') }] : []),
        ...(hasPermission('access.users.manage') ? [{ label: 'Provision Staff User', onClick: () => navigate('/users') }] : []),
      ]}
      pinnedIds={pinnedIds}
      onTogglePin={(id) =>
        setPinnedIds((prev) => (prev.includes(id) ? prev.filter((p) => p !== id) : [...prev, id]))
      }
      recentPaths={recentPaths}
      commandItems={commandItems}
    >
      {renderPage()}
    </AppShell>
  );
}

export function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <ToastProvider>
        <AuthProvider>
          <AuthenticatedWorkspace />
        </AuthProvider>
      </ToastProvider>
    </QueryClientProvider>
  );
}
