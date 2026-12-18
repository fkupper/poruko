import { useEffect } from 'react';
import { BrowserRouter, Navigate, Outlet, Route, Routes } from 'react-router-dom';
import { QueryClientProvider } from '@tanstack/react-query';

import { TooltipProvider } from '@/components/ui/tooltip';
import { Spinner } from '@/components/ui/spinner';
import { me } from '@/api/auth';
import { queryClient } from '@/lib/queryClient';
import { useAuthStore } from '@/stores/authStore';
import { ThemeSync } from '@/components/ThemeSync/ThemeSync';
import LoginPage from '@/features/auth/LoginPage/LoginPage';
import RegisterPage from '@/features/auth/RegisterPage/RegisterPage';
import DashboardLayout from '@/layouts/DashboardLayout/DashboardLayout';
import DashboardPage from '@/pages/DashboardPage/DashboardPage';
import TransactionsPage from '@/pages/TransactionsPage/TransactionsPage';
import SettlementPage from '@/pages/SettlementPage/SettlementPage';
import AccountsPage from '@/pages/AccountsPage/AccountsPage';
import RecurringPage from '@/pages/RecurringPage/RecurringPage';
import MyFinancePage from '@/pages/MyFinancePage/MyFinancePage';
import SettingsPage from '@/pages/SettingsPage/SettingsPage';
import McpActionLogPage from '@/pages/McpActionLogPage/McpActionLogPage';
import AccountSettingsPage from '@/pages/AccountSettingsPage/AccountSettingsPage';
import MembersPage from '@/pages/MembersPage/MembersPage';
import AiImportPage from '@/pages/AiImportPage/AiImportPage';
import SetupPage from '@/pages/SetupPage/SetupPage';
import { SpaceGuard } from '@/routes/SpaceGuard';

/**
 * Redirects to /login when the user is not authenticated.
 * Only a completed sign-in counts — a pending 2FA challenge stays on /login.
 * While a persisted session is being restored via /auth/me, show a spinner.
 */
function ProtectedRoute() {
    const authenticated = useAuthStore((s) => s.authenticated);
    const authStatus = useAuthStore((s) => s.authStatus);

    if (!authenticated) return <Navigate to="/login" replace />;

    if (authStatus === 'hydrating') {
        return (
            <div className="flex min-h-svh items-center justify-center bg-background p-4">
                <div className="flex flex-col items-center gap-3 text-center">
                    <Spinner className="size-6 text-primary" />
                    <p className="text-sm font-medium text-muted-foreground">Loading session…</p>
                </div>
            </div>
        );
    }

    return <Outlet />;
}

/**
 * Redirects authenticated users away from public-only routes (login, register).
 * Only a completed sign-in counts — a pending 2FA challenge stays on /login.
 */
function PublicOnlyRoute() {
    const authenticated = useAuthStore((s) => s.authenticated);
    if (authenticated) return <Navigate to="/" replace />;
    return <Outlet />;
}

/**
 * Runs once on mount to restore the user from the session cookie.
 * Never runs mid-challenge: a pending 2FA login is not marked as authenticated.
 */
function AuthHydration() {
    const setUser = useAuthStore((s) => s.setUser);
    const setAuthStatus = useAuthStore((s) => s.setAuthStatus);

    useEffect(() => {
        if (!useAuthStore.getState().authenticated) {
            setAuthStatus('anonymous');
            return;
        }

        setAuthStatus('hydrating');
        me()
            .then(({ user }) => setUser(user))
            .catch((error: unknown) => {
                const status = (error as { response?: { status?: number } }).response?.status;
                if (status === 401) {
                    // The session cookie expired or was revoked.
                    useAuthStore.getState().logout();
                    return;
                }
                // Other failures: unblock the shell; later requests surface the error.
                if (useAuthStore.getState().authenticated) {
                    setAuthStatus('ready');
                }
            });
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return null;
}

export default function App() {
    return (
        <QueryClientProvider client={queryClient}>
            <TooltipProvider>
                <BrowserRouter>
                <AuthHydration />
                <ThemeSync />
                <Routes>
                    <Route element={<PublicOnlyRoute />}>
                        <Route path="/login" element={<LoginPage />} />
                        <Route path="/register" element={<RegisterPage />} />
                    </Route>
                    <Route element={<ProtectedRoute />}>
                        <Route element={<SpaceGuard />}>
                            <Route path="/setup" element={<SetupPage />} />
                            <Route element={<DashboardLayout />}>
                                <Route path="/" element={<DashboardPage />} />
                                <Route path="/transactions" element={<TransactionsPage />} />
                                <Route path="/settlement" element={<SettlementPage />} />
                                <Route path="/accounts" element={<AccountsPage />} />
                                <Route path="/recurring" element={<RecurringPage />} />
                                <Route path="/my-finance" element={<MyFinancePage />} />
                                <Route path="/ai-import" element={<AiImportPage />} />
                                <Route path="/account" element={<AccountSettingsPage />} />
                                <Route path="/settings" element={<SettingsPage />} />
                                <Route path="/settings/mcp-log" element={<McpActionLogPage />} />
                                <Route path="/members" element={<MembersPage />} />
                            </Route>
                        </Route>
                    </Route>
                    <Route path="*" element={<Navigate to="/" replace />} />
                </Routes>
                </BrowserRouter>
            </TooltipProvider>
        </QueryClientProvider>
    );
}
