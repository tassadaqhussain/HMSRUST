import * as React from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import {
  Activity,
  Building2,
  CreditCard,
  LayoutDashboard,
  LifeBuoy,
  Megaphone,
  Plug,
} from 'lucide-react';
import { AppShell, Skeleton, ToastProvider, type CommandPaletteItem, type NavGroup } from '@hms/ui';
import { AuthProvider, useAuth } from './lib/api';
import { LoginPage } from './pages/LoginPage';
import { DashboardPage } from './pages/DashboardPage';
import { TenantsPage } from './pages/TenantsPage';
import { PlansAndFlagsPage } from './pages/PlansAndFlagsPage';
import { AnnouncementsPage } from './pages/AnnouncementsPage';
import { SupportTicketsPage } from './pages/SupportTicketsPage';
import { ProvidersPage } from './pages/ProvidersPage';
import { HealthAndAuditPage } from './pages/HealthAndAuditPage';

const queryClient = new QueryClient({
  defaultOptions: { queries: { retry: 1, refetchOnWindowFocus: false } },
});

const navGroups: NavGroup[] = [
  {
    title: 'Control Plane',
    items: [
      { id: 'overview', label: 'Platform Overview', path: '/', icon: <LayoutDashboard className="h-4 w-4" /> },
      { id: 'tenants', label: 'Hospitals (Tenants)', path: '/tenants', icon: <Building2 className="h-4 w-4" /> },
      { id: 'plans', label: 'Plans & Feature Flags', path: '/plans', icon: <CreditCard className="h-4 w-4" /> },
    ],
  },
  {
    title: 'Operations & Integrations',
    items: [
      { id: 'announcements', label: 'Announcements', path: '/announcements', icon: <Megaphone className="h-4 w-4" /> },
      { id: 'tickets', label: 'Support Tickets', path: '/tickets', icon: <LifeBuoy className="h-4 w-4" /> },
      { id: 'providers', label: 'Integration Providers', path: '/providers', icon: <Plug className="h-4 w-4" /> },
      { id: 'health-audit', label: 'Health & Audit Trail', path: '/health-audit', icon: <Activity className="h-4 w-4" /> },
    ],
  },
];

function SuperAdminShell() {
  const { user, loading, logout } = useAuth();
  const [path, setPath] = React.useState<string>(() => (typeof window !== 'undefined' ? window.location.pathname || '/' : '/'));

  const navigate = React.useCallback((nextPath: string) => {
    setPath(nextPath);
    if (typeof window !== 'undefined') {
      window.history.pushState({}, '', nextPath);
    }
  }, []);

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
    switch (path) {
      case '/tenants':
        return <TenantsPage />;
      case '/plans':
        return <PlansAndFlagsPage />;
      case '/announcements':
        return <AnnouncementsPage />;
      case '/tickets':
        return <SupportTicketsPage />;
      case '/providers':
        return <ProvidersPage />;
      case '/health-audit':
        return <HealthAndAuditPage />;
      default:
        return <DashboardPage onNavigate={navigate} />;
    }
  };

  return (
    <AppShell
      brandTitle="HMS Super Admin"
      brandSubtitle="Platform Control Plane"
      navGroups={navGroups}
      activePath={path}
      onNavigate={navigate}
      user={{
        fullName: user.name,
        email: user.email,
        roleLabel: 'Platform Administrator',
      }}
      onLogout={() => void logout()}
      quickActions={[
        { label: 'Onboard Hospital', onClick: () => navigate('/tenants') },
        { label: 'New Announcement', onClick: () => navigate('/announcements') },
        { label: 'Add Provider Adapter', onClick: () => navigate('/providers') },
      ]}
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
          <SuperAdminShell />
        </AuthProvider>
      </ToastProvider>
    </QueryClientProvider>
  );
}
