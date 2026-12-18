import axios from 'axios';

import { useAuthStore } from '@/stores/authStore';

/**
 * Signed-in requests use Laravel's HttpOnly session cookie (Sanctum SPA auth), so no
 * credential is ever readable from JavaScript. Axios sends the XSRF-TOKEN cookie back as
 * the X-XSRF-TOKEN header for CSRF protection.
 */
const client = axios.create({
    baseURL: '/api',
    withCredentials: true,
    withXSRFToken: true,
    headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
    },
});

/** Fetches a fresh CSRF cookie. Call before signing in, registering or after a 419. */
export async function ensureCsrfCookie(): Promise<void> {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
}

function getErrorMessage(error: unknown): string | undefined {
    if (!axios.isAxiosError(error)) return undefined;
    const data = error.response?.data;
    if (data && typeof data === 'object' && 'message' in data && typeof data.message === 'string') {
        return data.message;
    }
    return undefined;
}

client.interceptors.response.use(
    (response) => response,
    async (error: unknown) => {
        const status = axios.isAxiosError(error) ? error.response?.status : undefined;

        // 419: the CSRF token or session expired. Refresh the CSRF cookie and retry once.
        const config = axios.isAxiosError(error) ? (error.config as (typeof error.config & { _csrfRetried?: boolean }) | undefined) : undefined;
        if (status === 419 && config && !config._csrfRetried) {
            config._csrfRetried = true;
            await ensureCsrfCookie();
            return client.request(config);
        }

        const url = axios.isAxiosError(error) ? (error.config?.url ?? '') : '';

        // Only redirect on 401 for authenticated requests, not for login/register attempts.
        const isAuthEndpoint = url.startsWith('/auth/');
        if (status === 401 && !isAuthEndpoint) {
            useAuthStore.getState().logout();
            window.location.href = '/login';
        }

        // Redirect to /account if 2FA is enforced but not set up
        const message = getErrorMessage(error);
        if (status === 403 && message === 'Two-factor authentication must be enabled.') {
            if (window.location.pathname !== '/account') {
                window.location.href = '/account';
            }
        }

        return Promise.reject(error);
    },
);

export default client;
