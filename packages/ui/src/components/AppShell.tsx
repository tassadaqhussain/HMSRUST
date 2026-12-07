import * as React from 'react';
import {
  Bell,
  Building2,
  ChevronDown,
  HelpCircle,
  LogOut,
  Menu,
  PanelLeftClose,
  PanelLeftOpen,
  Pin,
  Plus,
  Search,
  Shield,
  X,
} from 'lucide-react';
import { cn } from '../lib/cn';
import { Button } from './Button';
import { CommandPalette, type CommandPaletteItem } from './CommandPalette';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from './NavigationAndToast';

export interface NavItem {
  id: string;
  label: string;
  path: string;
  icon: React.ReactNode;
  permission?: string;
}

export interface NavGroup {
  title: string;
  items: NavItem[];
}

export interface BranchOption {
  id: string;
  name: string;
  code: string;
}

export interface NotificationItem {
  id: string;
  title: string;
  body: string;
  severity: 'info' | 'warning' | 'critical';
}

export interface AppShellProps {
  brandTitle: string;
  brandSubtitle?: string;
  navGroups: NavGroup[];
  activePath: string;
  onNavigate: (path: string) => void;
  user: {
    fullName: string;
    email: string;
    roleLabel: string;
  };
  onLogout: () => void;
  onOpenProfile?: () => void;
  onOpenHelp?: () => void;
  branches?: BranchOption[];
  selectedBranchId?: string | null;
  onBranchChange?: (branchId: string) => void;
  notifications?: NotificationItem[];
  quickActions?: Array<{ label: string; onClick: () => void }>;
  pinnedIds?: string[];
  onTogglePin?: (id: string) => void;
  recentPaths?: Array<{ label: string; path: string }>;
  commandItems?: CommandPaletteItem[];
  children: React.ReactNode;
}

export function AppShell({
  brandTitle,
  brandSubtitle,
  navGroups,
  activePath,
  onNavigate,
  user,
  onLogout,
  onOpenProfile,
  onOpenHelp,
  branches,
  selectedBranchId,
  onBranchChange,
  notifications = [],
  quickActions = [],
  pinnedIds = [],
  onTogglePin,
  recentPaths = [],
  commandItems = [],
  children,
}: AppShellProps) {
  const [collapsed, setCollapsed] = React.useState(false);
  const [mobileOpen, setMobileOpen] = React.useState(false);
  const [cmdOpen, setCmdOpen] = React.useState(false);

  const flatItems = React.useMemo(() => navGroups.flatMap((g) => g.items), [navGroups]);
  const pinnedItems = React.useMemo(
    () => flatItems.filter((item) => pinnedIds.includes(item.id)),
    [flatItems, pinnedIds]
  );

  const renderNavContent = (isMobile: boolean) => (
    <div className="flex h-full flex-col">
      {/* Brand header */}
      <div className="flex h-16 items-center justify-between border-b border-[#E2E8F0] px-4">
        <div className="flex items-center gap-2.5 min-w-0">
          <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-[6px] bg-[var(--hms-primary,#2563EB)] text-white">
            <Building2 className="h-4 w-4" aria-hidden="true" />
          </div>
          {(!collapsed || isMobile) && (
            <div className="min-w-0">
              <div className="truncate text-[14px] font-semibold text-[#0F172A]">{brandTitle}</div>
              {brandSubtitle && <div className="truncate text-[11px] text-[#64748B]">{brandSubtitle}</div>}
            </div>
          )}
        </div>
        {isMobile ? (
          <button
            type="button"
            aria-label="Close navigation menu"
            onClick={() => setMobileOpen(false)}
            className="rounded p-1.5 text-[#475569] hover:bg-[#F1F5F9] cursor-pointer"
          >
            <X className="h-5 w-5" />
          </button>
        ) : (
          <button
            type="button"
            aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
            onClick={() => setCollapsed((c) => !c)}
            className="hidden lg:inline-flex rounded p-1.5 text-[#475569] hover:bg-[#F1F5F9] cursor-pointer"
          >
            {collapsed ? <PanelLeftOpen className="h-4 w-4" /> : <PanelLeftClose className="h-4 w-4" />}
          </button>
        )}
      </div>

      {/* Navigation groups */}
      <nav aria-label="Primary navigation" className="flex-1 overflow-y-auto px-2.5 py-3 space-y-4">
        {(!collapsed || isMobile) && pinnedItems.length > 0 && (
          <div>
            <div className="px-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-[#64748B]">
              Pinned
            </div>
            <div className="space-y-0.5">
              {pinnedItems.map((item) => (
                <button
                  key={`pin-${item.id}`}
                  type="button"
                  onClick={() => {
                    onNavigate(item.path);
                    setMobileOpen(false);
                  }}
                  className={cn(
                    'flex w-full items-center gap-2.5 rounded-[6px] px-2.5 py-2 text-[13px] font-medium cursor-pointer',
                    activePath === item.path
                      ? 'bg-[var(--hms-primary-light,#EFF6FF)] text-[var(--hms-primary,#2563EB)]'
                      : 'text-[#475569] hover:bg-[#F8FAFC] hover:text-[#0F172A]'
                  )}
                >
                  <span className="shrink-0">{item.icon}</span>
                  <span className="truncate">{item.label}</span>
                </button>
              ))}
            </div>
          </div>
        )}

        {navGroups.map((group) => (
          <div key={group.title}>
            {(!collapsed || isMobile) && (
              <div className="px-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-[#64748B]">
                {group.title}
              </div>
            )}
            <div className="space-y-0.5">
              {group.items.map((item) => {
                const isActive = activePath === item.path;
                const isPinned = pinnedIds.includes(item.id);
                return (
                  <div key={item.id} className="group flex items-center gap-1">
                    <button
                      type="button"
                      aria-current={isActive ? 'page' : undefined}
                      title={collapsed && !isMobile ? item.label : undefined}
                      onClick={() => {
                        onNavigate(item.path);
                        setMobileOpen(false);
                      }}
                      className={cn(
                        'flex flex-1 min-w-0 items-center gap-2.5 rounded-[6px] px-2.5 py-2 text-[13px] font-medium transition-colors cursor-pointer',
                        isActive
                          ? 'bg-[var(--hms-primary-light,#EFF6FF)] text-[var(--hms-primary,#2563EB)]'
                          : 'text-[#475569] hover:bg-[#F8FAFC] hover:text-[#0F172A]'
                      )}
                    >
                      <span className="shrink-0">{item.icon}</span>
                      {(!collapsed || isMobile) && <span className="truncate">{item.label}</span>}
                    </button>
                    {(!collapsed || isMobile) && onTogglePin && (
                      <button
                        type="button"
                        aria-label={isPinned ? `Unpin ${item.label}` : `Pin ${item.label}`}
                        onClick={() => onTogglePin(item.id)}
                        className={cn(
                          'rounded p-1 text-[#94A3B8] hover:text-[#0F172A] cursor-pointer',
                          isPinned ? 'opacity-100 text-[var(--hms-primary,#2563EB)]' : 'opacity-0 group-hover:opacity-100'
                        )}
                      >
                        <Pin className="h-3 w-3" />
                      </button>
                    )}
                  </div>
                );
              })}
            </div>
          </div>
        ))}

        {(!collapsed || isMobile) && recentPaths.length > 0 && (
          <div>
            <div className="px-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-[#64748B]">
              Recent
            </div>
            <div className="space-y-0.5">
              {recentPaths.slice(0, 3).map((rec) => (
                <button
                  key={rec.path}
                  type="button"
                  onClick={() => {
                    onNavigate(rec.path);
                    setMobileOpen(false);
                  }}
                  className="block w-full truncate rounded-[6px] px-2.5 py-1.5 text-left text-[12px] text-[#64748B] hover:bg-[#F8FAFC] hover:text-[#0F172A] cursor-pointer"
                >
                  {rec.label}
                </button>
              ))}
            </div>
          </div>
        )}
      </nav>
    </div>
  );

  return (
    <div className="min-h-screen bg-[#F6F8FB] text-[#0F172A] flex">
      <a
        href="#main-content"
        className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[70] focus:rounded-[6px] focus:bg-[#2563EB] focus:px-3 focus:py-2 focus:text-white"
      >
        Skip to content
      </a>

      {/* Desktop Sidebar */}
      <aside
        className={cn(
          'hidden lg:block shrink-0 border-r border-[#E2E8F0] bg-white transition-[width] duration-150',
          collapsed ? 'w-[64px]' : 'w-[248px]'
        )}
      >
        <div className="sticky top-0 h-screen">{renderNavContent(false)}</div>
      </aside>

      {/* Mobile Drawer */}
      {mobileOpen && (
        <div className="fixed inset-0 z-50 flex lg:hidden">
          <div className="fixed inset-0 bg-[#0F172A]/40" onClick={() => setMobileOpen(false)} />
          <aside className="relative z-10 w-[264px] bg-white border-r border-[#E2E8F0] h-full">
            {renderNavContent(true)}
          </aside>
        </div>
      )}

      {/* Main Column */}
      <div className="flex min-w-0 flex-1 flex-col">
        {/* Top Header */}
        <header className="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-[#E2E8F0] bg-white px-4 lg:px-6">
          <div className="flex items-center gap-3 min-w-0">
            <button
              type="button"
              aria-label="Open navigation menu"
              onClick={() => setMobileOpen(true)}
              className="rounded-[6px] p-2 text-[#475569] hover:bg-[#F1F5F9] lg:hidden cursor-pointer"
            >
              <Menu className="h-5 w-5" />
            </button>

            {branches && branches.length > 0 && onBranchChange && (
              <div className="hidden sm:flex items-center gap-1.5">
                <label htmlFor="header-branch-select" className="sr-only">
                  Active Branch
                </label>
                <select
                  id="header-branch-select"
                  value={selectedBranchId || ''}
                  onChange={(e) => onBranchChange(e.target.value)}
                  className="h-9 rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] px-2.5 text-[13px] font-medium text-[#0F172A] focus:outline-none"
                >
                  <option value="">All Branches</option>
                  {branches.map((b) => (
                    <option key={b.id} value={b.id}>
                      {b.code} — {b.name}
                    </option>
                  ))}
                </select>
              </div>
            )}

            <button
              type="button"
              onClick={() => setCmdOpen(true)}
              className="flex h-9 items-center gap-2 rounded-[6px] border border-[#E2E8F0] bg-[#F8FAFC] px-3 text-[13px] text-[#64748B] hover:border-[#CBD5E1] cursor-pointer"
            >
              <Search className="h-3.5 w-3.5" aria-hidden="true" />
              <span className="hidden md:inline">Quick search & jump...</span>
              <kbd className="hidden md:inline rounded border border-[#E2E8F0] bg-white px-1.5 py-0.5 text-[11px] text-[#64748B]">
                ⌘K
              </kbd>
            </button>
          </div>

          <div className="flex items-center gap-2">
            {quickActions.length > 0 && (
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <Button variant="outline" size="sm">
                    <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                    <span className="hidden sm:inline">Quick Create</span>
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                  {quickActions.map((qa) => (
                    <DropdownMenuItem key={qa.label} onClick={qa.onClick}>
                      {qa.label}
                    </DropdownMenuItem>
                  ))}
                </DropdownMenuContent>
              </DropdownMenu>
            )}

            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <button
                  type="button"
                  aria-label="Notifications"
                  className="relative flex h-9 w-9 items-center justify-center rounded-[6px] border border-[#E2E8F0] bg-white text-[#475569] hover:bg-[#F8FAFC] cursor-pointer"
                >
                  <Bell className="h-4 w-4" />
                  {notifications.length > 0 && (
                    <span className="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-[#2563EB]" />
                  )}
                </button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" className="w-80 p-2">
                <div className="px-2 py-1 text-[12px] font-semibold text-[#0F172A]">Announcements & Alerts</div>
                {notifications.length === 0 ? (
                  <div className="px-2 py-4 text-center text-[12px] text-[#64748B]">No active notifications</div>
                ) : (
                  notifications.slice(0, 5).map((n) => (
                    <div key={n.id} className="rounded-[6px] px-2 py-2 hover:bg-[#F8FAFC]">
                      <div className="text-[13px] font-medium text-[#0F172A]">{n.title}</div>
                      <div className="mt-0.5 text-[12px] text-[#64748B] line-clamp-2">{n.body}</div>
                    </div>
                  ))
                )}
              </DropdownMenuContent>
            </DropdownMenu>

            {onOpenHelp && (
              <button
                type="button"
                aria-label="Help and Support"
                onClick={onOpenHelp}
                className="flex h-9 w-9 items-center justify-center rounded-[6px] border border-[#E2E8F0] bg-white text-[#475569] hover:bg-[#F8FAFC] cursor-pointer"
              >
                <HelpCircle className="h-4 w-4" />
              </button>
            )}

            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <button
                  type="button"
                  className="flex h-9 items-center gap-2 rounded-[6px] border border-[#E2E8F0] bg-white px-2.5 text-left hover:bg-[#F8FAFC] cursor-pointer"
                >
                  <div className="flex h-6 w-6 items-center justify-center rounded-full bg-[#EFF6FF] text-[12px] font-semibold text-[#1D4ED8]">
                    {user.fullName.slice(0, 1).toUpperCase()}
                  </div>
                  <div className="hidden md:block leading-tight">
                    <div className="text-[12px] font-semibold text-[#0F172A]">{user.fullName}</div>
                    <div className="text-[11px] text-[#64748B]">{user.roleLabel}</div>
                  </div>
                  <ChevronDown className="h-3.5 w-3.5 text-[#64748B]" />
                </button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end">
                <div className="border-b border-[#E2E8F0] px-2.5 py-2 text-[12px] text-[#64748B]">
                  {user.email}
                </div>
                {onOpenProfile && (
                  <DropdownMenuItem onClick={onOpenProfile}>
                    <Shield className="h-3.5 w-3.5" />
                    Security & Sessions
                  </DropdownMenuItem>
                )}
                <DropdownMenuItem onClick={onLogout} className="text-[#DC2626] hover:text-[#DC2626]">
                  <LogOut className="h-3.5 w-3.5" />
                  Sign out
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </header>

        {/* Workspace content */}
        <main id="main-content" className="flex-1 p-4 lg:p-6">
          {children}
        </main>
      </div>

      <CommandPalette open={cmdOpen} onOpenChange={setCmdOpen} items={commandItems} />
    </div>
  );
}
