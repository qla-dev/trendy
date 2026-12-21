import { removeAccountConversationData, setConversationUser } from '@/stores/conversationStorage';
import { apiRequest, setAccessToken, setApiAuthToken, setUnauthorizedHandler } from '@/lib/api';
import { useQueryClient } from '@tanstack/react-query';
import { authStorage } from '@/lib/authStorage';
import { createContext, ReactNode, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { resetAll } from '@/services/storage';
import { clearPurchaseSession } from '@/lib/purchases';

export type User = {
  id: number;
  name: string;
  email: string | null;
};

type AuthContextValue = {
  user: User | null;
  token: string | null;
  /** False until the stored token has been read, so screens do not flash a signed-out state. */
  ready: boolean;
  authenticated: boolean;
  signIn: (token: string, user: User) => Promise<void>;
  signOut: () => Promise<void>;
  deleteAccount: () => Promise<{ apple_revoke_manually: boolean }>;
};

const AuthContext = createContext<AuthContextValue | null>(null);

const TOKEN_KEY = 'abc_doctor_token';
const USER_KEY = 'abc_doctor_user';

/**
 * Holds the Sanctum session: device keychain on native, tab session storage on web.
 */
export function AuthProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient();
  const [user, setUser] = useState<User | null>(null);
  const [token, setToken] = useState<string | null>(null);
  const [ready, setReady] = useState(false);

  const clearSession = useCallback(async () => {
    setConversationUser(null);
    setAccessToken(null);
    setApiAuthToken(null);
    queryClient.clear();
    setToken(null);
    setUser(null);
    await Promise.allSettled([authStorage.remove(TOKEN_KEY), authStorage.remove(USER_KEY), clearPurchaseSession()]);
  }, [queryClient]);

  useEffect(() => {
    setUnauthorizedHandler(() => { void clearSession(); });
    return () => setUnauthorizedHandler(null);
  }, [clearSession]);

  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const [storedToken, storedUser] = await Promise.all([
          authStorage.get(TOKEN_KEY),
          authStorage.get(USER_KEY),
        ]);
        if (!active) return;
        if (storedToken) {
          setAccessToken(storedToken);
          setToken(storedToken);
          setApiAuthToken(storedToken);
        }
        if (storedUser) { const restored = JSON.parse(storedUser) as User; setConversationUser(restored.id); setUser(restored); }

        // Dev-only preview (EXPO_PUBLIC_PREVIEW=1): seed a demo session so the app opens past the
        // login when the hosted auth DB is unreachable. Logging out clears it and shows the login.
        if (!storedToken && process.env.EXPO_PUBLIC_PREVIEW === '1') {
          const demo: User = { id: 0, name: 'Demo korisnik', email: 'demo@enalog.app' };
          setAccessToken('preview'); setApiAuthToken('preview'); setToken('preview');
          setConversationUser(demo.id); setUser(demo);
        }
      } catch {
        // A keychain read can fail on a restored device; treat it as signed out rather than
        // blocking the app behind an error it cannot resolve.
      } finally {
        if (active) setReady(true);
      }
    })();
    return () => { active = false; };
  }, []);

  const signIn = useCallback(async (nextToken: string, nextUser: User) => {
    await Promise.all([
      authStorage.set(TOKEN_KEY, nextToken),
      authStorage.set(USER_KEY, JSON.stringify(nextUser)),
    ]);
    setConversationUser(nextUser.id);
    setAccessToken(nextToken);
    setToken(nextToken);
    setUser(nextUser);
    setApiAuthToken(nextToken);
  }, []);

  const signOut = useCallback(async () => {
    // Tell the server if we can, but log out locally no matter what it says — a failed or
    // unreachable logout request must still sign the user out on the device.
    try {
      await apiRequest('/auth/logout', { method: 'POST' });
    } catch {
      /* ignore: network/401/500 — we still clear the local session below */
    }
    await clearSession();
  }, [clearSession]);

  const deleteAccount = useCallback(async () => {
    const result = await apiRequest<{ apple_revoke_manually: boolean }>('/auth/account', {
      method: 'DELETE', body: JSON.stringify({ confirm: true }),
    });
    try {
      resetAll();
      if (user) removeAccountConversationData(user.id);
    } finally {
      await clearSession();
    }
    return result;
  }, [clearSession, user]);

  const value = useMemo(
    () => ({ user, token, ready, authenticated: Boolean(token), signIn, signOut, deleteAccount }),
    [user, token, ready, signIn, signOut, deleteAccount]
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const value = useContext(AuthContext);
  if (!value) throw new Error('useAuth must be used inside AuthProvider');
  return value;
}
