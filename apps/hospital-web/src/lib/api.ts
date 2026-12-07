import * as React from 'react';
import { HmsApiClient } from '@hms/api-client';
import { applyTenantBrandingTokens } from '@hms/design-tokens';
import type { AuthUser } from '@hms/shared-types';

const TOKEN_KEY = 'hms_hospital_token';
const BRANCH_KEY = 'hms_hospital_branch';

export const apiBaseUrl = import.meta.env.VITE_API_BASE_URL || 'http://127.0.0.1:8000/api/v1';

let unauthorizedHandler: (() => void) | null = null;

export const apiClient = new HmsApiClient({
  baseUrl: apiBaseUrl,
  getToken: () => (typeof window !== 'undefined' ? window.localStorage.getItem(TOKEN_KEY) : null),
  getBranchId: () => (typeof window !== 'undefined' ? window.localStorage.getItem(BRANCH_KEY) : null),
  onUnauthorized: () => unauthorizedHandler?.(),
});

interface AuthContextValue {
  user: AuthUser | null;
  loading: boolean;
  branchId: string;
  setBranchId: (id: string) => void;
  setSession: (token: string, user: AuthUser) => void;
  refreshUser: () => Promise<void>;
  logout: () => Promise<void>;
  hasPermission: (code: string) => boolean;
}

const AuthContext = React.createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = React.useState<AuthUser | null>(null);
  const [loading, setLoading] = React.useState<boolean>(() =>
    typeof window !== 'undefined' ? Boolean(window.localStorage.getItem(TOKEN_KEY)) : false
  );
  const [branchId, setBranchIdState] = React.useState<string>(() =>
    typeof window !== 'undefined' ? window.localStorage.getItem(BRANCH_KEY) || '' : ''
  );

  const clearSession = React.useCallback(() => {
    if (typeof window !== 'undefined') {
      window.localStorage.removeItem(TOKEN_KEY);
      window.localStorage.removeItem(BRANCH_KEY);
    }
    applyTenantBrandingTokens(null);
    setUser(null);
    setBranchIdState('');
  }, []);

  React.useEffect(() => {
    unauthorizedHandler = clearSession;
    return () => {
      unauthorizedHandler = null;
    };
  }, [clearSession]);

  const refreshUser = React.useCallback(async () => {
    const token = typeof window !== 'undefined' ? window.localStorage.getItem(TOKEN_KEY) : null;
    if (!token) {
      setLoading(false);
      return;
    }
    try {
      const res = await apiClient.auth.me();
      if (res.data.user_type === 'platform_admin') {
        clearSession();
        return;
      }
      setUser(res.data);
      applyTenantBrandingTokens(res.data.tenant?.branding);
    } catch {
      clearSession();
    } finally {
      setLoading(false);
    }
  }, [clearSession]);

  React.useEffect(() => {
    void refreshUser();
  }, [refreshUser]);

  const setSession = React.useCallback((token: string, nextUser: AuthUser) => {
    window.localStorage.setItem(TOKEN_KEY, token);
    setUser(nextUser);
    applyTenantBrandingTokens(nextUser.tenant?.branding);
    setLoading(false);
  }, []);

  const setBranchId = React.useCallback((id: string) => {
    setBranchIdState(id);
    if (id) {
      window.localStorage.setItem(BRANCH_KEY, id);
    } else {
      window.localStorage.removeItem(BRANCH_KEY);
    }
  }, []);

  const logout = React.useCallback(async () => {
    try {
      await apiClient.auth.logout();
    } catch {
      // ignore network error during signout
    } finally {
      clearSession();
    }
  }, [clearSession]);

  const hasPermission = React.useCallback(
    (code: string) => Boolean(user?.permissions?.includes(code)),
    [user]
  );

  return React.createElement(
    AuthContext.Provider,
    { value: { user, loading, branchId, setBranchId, setSession, refreshUser, logout, hasPermission } },
    children
  );
}

export function useAuth(): AuthContextValue {
  const ctx = React.useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used within AuthProvider');
  return ctx;
}
