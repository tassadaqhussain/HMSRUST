# Shared UI Components (`@hms/ui`)

All frontend applications (`hospital-web`, `super-admin`, and future `patient-portal`) consume `@hms/ui` and `@hms/design-tokens` to guarantee consistent layout, keyboard accessibility, and zero duplicated controls.

## Component Inventory

| Component | Purpose | Accessibility & Behavior |
|---|---|---|
| `AppShell` | Persistent enterprise layout (248px/64px collapsible sidebar, 64px header, hospital/branch switcher, command palette trigger, notification bell, quick create, pinned & recent links, user menu) | Responsive drawer at `< 1024px`; `aria-current="page"`, keyboard focus skip link |
| `PageHeader` | Standard top block for every page: breadcrumbs, 24px title, short description, primary & secondary action slots | Consistent spacing and responsive wrapping |
| `DataTable` | Enterprise TanStack Table wrapper: server pagination, sorting, search, column visibility, column resizing, sticky header, row selection, bulk actions, saved filter views (`localStorage`), CSV export, permission-aware row actions | `44–48px` rows, `overflow-x-auto` wrapper for narrow screens, `aria-sort` headers |
| `StatusBadge` | Compact status indicator | Always renders colored dot/icon + explicit text label |
| `MetricCard` | Clinical/operational KPI card | Used only for real database-backed metrics |
| `FormField` | Label + required marker + input slot + helper text + inline error | Binds `htmlFor` and `aria-describedby` |
| `Drawer` | Right slide-over panel for quick edits & creation forms | Radix Dialog focus trap & Escape close |
| `ConfirmDialog` | High-risk / destructive action confirmation | Supports mandatory reason text (e.g., tenant suspension) |
| `CommandPalette` | `Cmd/Ctrl + K` quick navigation & record search | Keyboard arrow navigation & Enter selection |
| `EmptyState` / `ErrorState` | Standard zero-data and retryable API failure states | Never shows broken blank screens |
| `Toaster` / `useToast` | Non-intrusive operation feedback notifications | Accessible live region |
