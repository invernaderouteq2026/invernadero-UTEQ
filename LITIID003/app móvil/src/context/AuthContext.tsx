import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { AppState } from 'react-native';
import {
  getTokenExpMs,
  isTokenExpired,
  login as loginRequest,
  setAuthToken,
  setOnUnauthorized,
} from '../services/api';
import type { UserProfile } from '../types/profile';

const MAX_TIMEOUT_MS = 2_147_483_647;
const EXPIRY_SKEW_MS = 10_000;

interface AuthState {
  user: UserProfile | null;
  sessionMessage: string | null;
  login: (email: string, password: string) => Promise<void>;
  logout: () => void;
  clearSessionMessage: () => void;
}

const AuthContext = createContext<AuthState | undefined>(undefined);

/**
 * Sesión en memoria con cierre automático al caducar el token JWT
 * (temporizador por claim `exp`, validación al volver a primer plano e
 * interceptor global de respuestas HTTP 401).
 */
export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<UserProfile | null>(null);
  const [sessionMessage, setSessionMessage] = useState<string | null>(null);

  const expireSession = useCallback(() => {
    setAuthToken(null);
    setUser(null);
    setSessionMessage('Tu sesión expiró por seguridad. Inicia sesión nuevamente.');
  }, []);

  // Registrar el manejador global de HTTP 401 en la capa de servicios.
  useEffect(() => {
    setOnUnauthorized(expireSession);
    return () => setOnUnauthorized(null);
  }, [expireSession]);

  // Programar cierre automático por `exp` y revalidar al volver a primer plano.
  useEffect(() => {
    const token = user?.token;
    if (!token) return;

    const expMs = getTokenExpMs(token);
    if (expMs === null) return;

    let timer: ReturnType<typeof setTimeout> | null = null;

    const schedule = () => {
      if (timer) clearTimeout(timer);
      const remaining = expMs - Date.now() - EXPIRY_SKEW_MS;
      if (remaining <= 0) {
        expireSession();
        return;
      }
      timer = setTimeout(() => {
        if (isTokenExpired(token)) expireSession();
        else schedule();
      }, Math.min(remaining, MAX_TIMEOUT_MS));
    };

    schedule();

    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'active' && isTokenExpired(token)) {
        expireSession();
      }
    });

    return () => {
      if (timer) clearTimeout(timer);
      sub.remove();
    };
  }, [user?.token, expireSession]);

  const login = useCallback(async (email: string, password: string) => {
    const u = await loginRequest(email, password);
    setAuthToken(u.token ?? null);
    setSessionMessage(null);
    setUser(u);
  }, []);

  const logout = useCallback(() => {
    setAuthToken(null);
    setSessionMessage(null);
    setUser(null);
  }, []);

  const clearSessionMessage = useCallback(() => setSessionMessage(null), []);

  const value = useMemo(
    () => ({ user, sessionMessage, login, logout, clearSessionMessage }),
    [user, sessionMessage, login, logout, clearSessionMessage],
  );
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth debe usarse dentro de <AuthProvider>');
  return ctx;
}
