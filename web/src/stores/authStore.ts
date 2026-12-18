import { create } from 'zustand';
import { persist } from 'zustand/middleware';

import type { User } from '@/api/types';
import { queryClient } from '@/lib/queryClient';
import { useLedgerStore } from '@/stores/ledgerStore';
import { useThemeStore } from '@/stores/themeStore';

export type AuthStatus = 'anonymous' | 'hydrating' | 'ready';

interface AuthState {
    user: User | null;
    /**
     * Whether this browser has a signed-in session. The session itself is an HttpOnly
     * cookie that scripts cannot read; this flag only says whether to restore it on reload.
     */
    authenticated: boolean;
    /** Session readiness for gating the protected shell after reload. */
    authStatus: AuthStatus;
    setAuth: (user: User) => void;
    setUser: (user: User) => void;
    setAuthStatus: (status: AuthStatus) => void;
    logout: () => void;
}

function clearLedgerSession(): void {
    useLedgerStore.getState().setActiveLedgerId(null);
    try {
        localStorage.removeItem('poruko-ledger-storage');
    } catch {
        // Ignore storage errors
    }
    queryClient.clear();
}

export const useAuthStore = create<AuthState>()(
    persist(
        (set) => ({
            user: null,
            authenticated: false,
            authStatus: 'anonymous',
            setAuth: (user) => {
                clearLedgerSession();
                set({ user, authenticated: true, authStatus: 'ready' });
                useThemeStore.getState().hydrateFromUser(user);
            },
            setUser: (user) => {
                set({ user, authStatus: 'ready' });
                useThemeStore.getState().hydrateFromUser(user);
            },
            setAuthStatus: (status) => set({ authStatus: status }),
            logout: () => {
                clearLedgerSession();
                set({ user: null, authenticated: false, authStatus: 'anonymous' });
            },
        }),
        {
            name: 'poruko-auth',
            // Only a flag is persisted: no credential ever goes to localStorage.
            partialize: (state) => ({ authenticated: state.authenticated }),
            onRehydrateStorage: () => (state) => {
                // After persist rehydrate: if signed in, mark hydrating until /auth/me completes
                if (state?.authenticated) {
                    state.authStatus = 'hydrating';
                } else if (state) {
                    state.authStatus = 'anonymous';
                }
            },
        },
    ),
);
