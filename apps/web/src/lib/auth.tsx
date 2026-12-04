import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useState,
  type ReactNode,
} from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { fetchMe, logoutRequest } from './api';
import { useTheme } from './theme';

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  phone?: string | null;
  nip?: string | null;
  must_change_password: boolean;
  theme_preference?: string | null;
  assigned_district_id?: number | null;
  assigned_district?: { id: number; code: string; name: string } | null;
  roles: string[];
  permissions: string[];
}

interface AuthContextType {
  user: AuthUser | null;
  isAuthenticated: boolean;
  login: (user: AuthUser) => void;
  logout: () => void;
  hasRole: (role: string) => boolean;
  hasPermission: (permission: string) => boolean;
}

const AuthContext = createContext<AuthContextType | undefined>(undefined);
const USER_KEY = 'jagapadi_user';

export function AuthProvider({ children }: { children: ReactNode }) {
  const { applyProfileTheme } = useTheme();
  const queryClient = useQueryClient();
  const [user, setUser] = useState<AuthUser | null>(() => {
    const saved = localStorage.getItem(USER_KEY);
    try {
      return saved ? (JSON.parse(saved) as AuthUser) : null;
    } catch {
      localStorage.removeItem(USER_KEY);
      return null;
    }
  });

  // Revalidasi sesi cookie ke server saat aplikasi dibuka (sesi bisa dicabut oleh admin).
  // Bila kedaluwarsa di tengah penggunaan, apiFetch memancarkan event session-expired
  // dan AppShell mengalihkan ke /login lewat router (tanpa reload penuh).
  useEffect(() => {
    let cancelled = false;
    fetchMe()
      .then((me) => {
        if (cancelled) return;
        setUser(me);
        localStorage.setItem(USER_KEY, JSON.stringify(me));
        applyProfileTheme(me.theme_preference);
      })
      .catch(() => {
        // 401 sudah ditangani apiFetch (bersihkan sesi lokal)
      });

    const onExpired = () => {
      queryClient.clear();
      setUser(null);
      localStorage.removeItem(USER_KEY);
    };
    const onPasswordChangeRequired = () => {
      setUser((current) => {
        if (!current || current.must_change_password) return current;
        const next = { ...current, must_change_password: true };
        localStorage.setItem(USER_KEY, JSON.stringify(next));
        return next;
      });
    };
    window.addEventListener('jagapadi:session-expired', onExpired);
    window.addEventListener('jagapadi:password-change-required', onPasswordChangeRequired);
    return () => {
      cancelled = true;
      window.removeEventListener('jagapadi:session-expired', onExpired);
      window.removeEventListener('jagapadi:password-change-required', onPasswordChangeRequired);
    };
  }, [applyProfileTheme, queryClient]);

  const login = useCallback((newUser: AuthUser) => {
    setUser(newUser);
    localStorage.setItem(USER_KEY, JSON.stringify(newUser));
  }, []);

  const logout = useCallback(() => {
    void logoutRequest(); // cabut sesi di server (best effort)
    queryClient.clear();
    setUser(null);
    localStorage.removeItem(USER_KEY);
  }, [queryClient]);

  const hasRole = useCallback((role: string) => user?.roles.includes(role) ?? false, [user]);
  const hasPermission = useCallback(
    (permission: string) => user?.permissions.includes(permission) ?? false,
    [user],
  );

  return (
    <AuthContext.Provider
      value={{
        user,
        isAuthenticated: !!user,
        login,
        logout,
        hasRole,
        hasPermission,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error('useAuth must be used within an AuthProvider');
  }
  return context;
}
