import * as React from 'react';
import { HmsApiClient } from '@hms/api-client';
import type { AuthUser } from '@hms/shared-types';

const TOKEN_KEY = 'hms_platform_token';

export const apiBaseUrl = import.meta.env.VITE_API_BASE_URL || 'http://127.0.0.1:8000/api/v1';

let unauthorizedHandler: (() => void) | null = null;

export const apiClient = new HmsApiClient({
  baseUrl: apiBaseUrl,
  getToken: () => (typeof window !== 'undefined' ? window.localStorage.getItem(TOKEN_KEY) : null),
  onUnauthorized: () => unauthorizedHandler?.(),
});

interface AuthContextValue {
  user: AuthUser | null;
  loading: boolean;
  setSession: (token: string, user: AuthUser) => void;
  logout: () => Promise<void>;
}

const AuthContext = React.createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = React.useState<AuthUser | null>(null);
  const [loading, setLoading] = React.useState<boolean>(() =>
    typeof window !== 'undefined' ? Boolean(window.localStorage.getItem(TOKEN_KEY)) : false
  );

  const clearSession = React.useCallback(() => {
    if (typeof window !== 'undefined') {
      window.localStorage.removeItem(TOKEN_KEY);
    }
    setUser(null);
  }, []);

  React.useEffect(() => {
    unauthorizedHandler = clearSession;
    return () => {
      unauthorizedHandler = null;
    };
  }, [clearSession]);

  React.useEffect(() => {
    const token = typeof window !== 'undefined' ? window.localStorage.getItem(TOKEN_KEY) : null;
    if (!token) {
      setLoading(false);
      return;
    }
    apiClient.auth
      .me()
      .then((res) => {
        if (res.data.user_type !== 'platform_admin') {
          clearSession();
          return;
        }
        setUser(res.data);
      })
      .catch(() => clearSession())
      .finally(() => setLoading(false));
  }, [clearSession]);

  const setSession = React.useCallback((token: string, nextUser: AuthUser) => {
    window.localStorage.setItem(TOKEN_KEY, token);
    setUser(nextUser);
    setLoading(false);
  }, []);

  const logout = React.useCallback(async () => {
    try {
      await apiClient.auth.logout();
    } catch {
      // ignore
    } finally {
      clearSession();
    }
  }, [clearSession]);

  return React.createElement(
    AuthContext.Provider,
    { value: { user, loading, setSession, logout } },
    children
  );
}

export function useAuth(): AuthContextValue {
  const ctx = React.useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used within AuthProvider');
  return ctx;
}
