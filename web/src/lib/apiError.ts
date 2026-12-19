import axios from 'axios';

/** The API's own message (such as a validation error) instead of Axios's generic one. */
export function apiErrorMessage(error: unknown, fallback: string): string {
    if (axios.isAxiosError<{ message?: string; errors?: Record<string, string[]> }>(error)) {
        const data = error.response?.data;
        const firstFieldError = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined;

        return firstFieldError ?? data?.message ?? fallback;
    }

    return (error as Error | null)?.message || fallback;
}
