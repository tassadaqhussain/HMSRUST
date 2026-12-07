export const HMS_COLORS = {
  primary: '#2563EB',
  primaryHover: '#1D4ED8',
  primaryLight: '#EFF6FF',
  secondary: '#475569',
  background: '#F6F8FB',
  surface: '#FFFFFF',
  textPrimary: '#0F172A',
  textSecondary: '#64748B',
  textSecondaryOnBg: '#475569',
  border: '#E2E8F0',
  success: '#15803D',
  successLight: '#DCFCE7',
  warning: '#B45309',
  warningLight: '#FEF3C7',
  error: '#DC2626',
  errorLight: '#FEE2E2',
  info: '#0369A1',
  infoLight: '#E0F2FE',
} as const;

export const HMS_TYPOGRAPHY = {
  fontFamily: "'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif",
  monoFamily: "'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace",
  sizes: {
    pageTitle: '24px',
    sectionTitle: '16px',
    body: '14px',
    table: '13px',
    label: '13px',
    supporting: '12px',
  },
} as const;

export const HMS_LAYOUT = {
  sidebarWidth: 248,
  sidebarCollapsedWidth: 64,
  headerHeight: 64,
  inputHeight: 40,
  buttonHeight: 38,
  cardRadius: 8,
  inputRadius: 6,
  tableRowHeight: 46,
} as const;

export interface TenantBrandingTokens {
  primary?: string;
  primaryHover?: string;
  primaryLight?: string;
  logoUrl?: string;
  hospitalShortName?: string;
}

function parseHexRgb(hex: string): [number, number, number] | null {
  const normalized = hex.trim().replace(/^#/, '');
  if (!/^[0-9a-fA-F]{6}$/.test(normalized)) {
    return null;
  }
  const r = parseInt(normalized.slice(0, 2), 16);
  const g = parseInt(normalized.slice(2, 4), 16);
  const b = parseInt(normalized.slice(4, 6), 16);
  return [r, g, b];
}

function relativeLuminance([r, g, b]: [number, number, number]): number {
  const transform = (channel: number): number => {
    const c = channel / 255;
    return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
  };
  return 0.2126 * transform(r) + 0.7152 * transform(g) + 0.0722 * transform(b);
}

export function getContrastRatio(foregroundHex: string, backgroundHex: string): number {
  const fg = parseHexRgb(foregroundHex);
  const bg = parseHexRgb(backgroundHex);
  if (!fg || !bg) return 0;
  const l1 = relativeLuminance(fg);
  const l2 = relativeLuminance(bg);
  const lighter = Math.max(l1, l2);
  const darker = Math.min(l1, l2);
  return Number(((lighter + 0.05) / (darker + 0.05)).toFixed(2));
}

export function meetsWcagAA(foregroundHex: string, backgroundHex: string, largeText = false): boolean {
  const ratio = getContrastRatio(foregroundHex, backgroundHex);
  return largeText ? ratio >= 3.0 : ratio >= 4.5;
}

export function applyTenantBrandingTokens(tokens?: TenantBrandingTokens | null): void {
  if (typeof document === 'undefined') return;
  const root = document.documentElement;
  root.style.setProperty('--hms-primary', tokens?.primary || HMS_COLORS.primary);
  root.style.setProperty('--hms-primary-hover', tokens?.primaryHover || HMS_COLORS.primaryHover);
  root.style.setProperty('--hms-primary-light', tokens?.primaryLight || HMS_COLORS.primaryLight);
}
