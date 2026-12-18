import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import type { AxiosError } from 'axios';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import type { ApiError, AuthResponse } from '@/api/types';
import { useAuthStore } from '@/stores/authStore';

import LoginPage from './LoginPage';

const loginMock = vi.fn();
const challengeTwoFactorMock = vi.fn();

vi.mock('@/api/auth', () => ({
    login: (payload: { email: string; password: string }) => loginMock(payload),
    challengeTwoFactor: (payload: { code?: string; recovery_code?: string }) =>
        challengeTwoFactorMock(payload),
}));

function createTestQueryClient() {
    return new QueryClient({
        defaultOptions: {
            queries: { retry: false },
            mutations: { retry: false },
        },
    });
}

function renderLoginPage() {
    const queryClient = createTestQueryClient();
    return render(
        <QueryClientProvider client={queryClient}>
            <MemoryRouter initialEntries={['/login']}>
                <Routes>
                    <Route path="/login" element={<LoginPage />} />
                    <Route path="/" element={<div>Logged-in home</div>} />
                </Routes>
            </MemoryRouter>
        </QueryClientProvider>,
    );
}

const successResponse: AuthResponse = {
    user: {
        id: 1,
        name: 'Test User',
        email: 'test@example.com',
        theme: 'poruko',
        color_mode: 'system',
    },
};

describe('LoginPage', () => {
    beforeEach(() => {
        loginMock.mockReset();
        challengeTwoFactorMock.mockReset();
        localStorage.clear();
        useAuthStore.setState({ user: null, authenticated: false, authStatus: 'anonymous' });
    });

    afterEach(() => {
        cleanup();
        loginMock.mockReset();
        challengeTwoFactorMock.mockReset();
        localStorage.clear();
        useAuthStore.setState({ user: null, authenticated: false, authStatus: 'anonymous' });
    });

    it('renders sign-in copy and register link', () => {
        renderLoginPage();

        expect(screen.getByText('Welcome back')).toBeInTheDocument();
        expect(screen.getByText(/sign in to your poruko account/i)).toBeInTheDocument();
        const registerLink = screen.getByRole('link', { name: /^register$/i });
        expect(registerLink).toHaveAttribute('href', '/register');
    });

    it('shows validation errors when fields are empty', async () => {
        const user = userEvent.setup();
        renderLoginPage();

        await user.click(screen.getByRole('button', { name: /sign in$/i }));

        expect(await screen.findByText('Enter a valid email address')).toBeInTheDocument();
        expect(screen.getByText('Password is required')).toBeInTheDocument();
        expect(loginMock).not.toHaveBeenCalled();
    });

    it('shows validation error for an invalid email', async () => {
        const user = userEvent.setup();
        renderLoginPage();

        const emailInput = screen.getByLabelText(/^email$/i);
        await user.type(emailInput, 'not-an-email');
        await user.type(screen.getByLabelText(/^password$/i), 'secret');
        // Native `type="email"` constraint blocks click-submit before RHF+Zod run.
        const form = emailInput.closest('form');
        expect(form).toBeTruthy();
        fireEvent.submit(form!);

        expect(await screen.findByText('Enter a valid email address')).toBeInTheDocument();
        expect(loginMock).not.toHaveBeenCalled();
    });

    it('submits credentials, stores auth, and navigates home on success', async () => {
        const user = userEvent.setup();
        loginMock.mockResolvedValueOnce({ ...successResponse, two_factor: false });

        renderLoginPage();

        await user.type(screen.getByLabelText(/^email$/i), 'hello@example.com');
        await user.type(screen.getByLabelText(/^password$/i), 'password123');
        await user.click(screen.getByRole('button', { name: /sign in$/i }));

        await waitFor(() => {
            expect(loginMock).toHaveBeenCalledWith({
                email: 'hello@example.com',
                password: 'password123',
            });
        });

        await waitFor(() => {
            expect(screen.getByText('Logged-in home')).toBeInTheDocument();
        });

        expect(useAuthStore.getState().authenticated).toBe(true);
        expect(useAuthStore.getState().user).toEqual(successResponse.user);
        expect(JSON.stringify(localStorage)).not.toMatch(/token/i);
    });

    it('shows the API error message when login fails with a message', async () => {
        const user = userEvent.setup();
        const error = {
            response: { data: { message: 'Invalid credentials' } },
        } as AxiosError<ApiError>;
        loginMock.mockRejectedValueOnce(error);

        renderLoginPage();

        await user.type(screen.getByLabelText(/^email$/i), 'a@b.co');
        await user.type(screen.getByLabelText(/^password$/i), 'wrong');
        await user.click(screen.getByRole('button', { name: /sign in$/i }));

        expect(await screen.findByText('Invalid credentials')).toBeInTheDocument();
    });

    it('shows a generic message when login fails without a message', async () => {
        const user = userEvent.setup();
        loginMock.mockRejectedValueOnce(new Error('network'));

        renderLoginPage();

        await user.type(screen.getByLabelText(/^email$/i), 'a@b.co');
        await user.type(screen.getByLabelText(/^password$/i), 'wrong');
        await user.click(screen.getByRole('button', { name: /sign in$/i }));

        expect(await screen.findByText('Login failed. Please try again.')).toBeInTheDocument();
    });

    it('shows signing-in state while the request is in flight', async () => {
        const user = userEvent.setup();
        let resolveLogin!: (value: AuthResponse) => void;
        const loginPromise = new Promise<AuthResponse>((resolve) => {
            resolveLogin = resolve;
        });
        loginMock.mockReturnValueOnce(loginPromise);

        renderLoginPage();

        await user.type(screen.getByLabelText(/^email$/i), 'hello@example.com');
        await user.type(screen.getByLabelText(/^password$/i), 'password123');
        await user.click(screen.getByRole('button', { name: /sign in$/i }));

        expect(await screen.findByRole('button', { name: /signing in/i })).toBeDisabled();

        resolveLogin(successResponse);

        await waitFor(() => {
            expect(screen.getByText('Logged-in home')).toBeInTheDocument();
        });
    });

    it('keeps user on login and signed out when two_factor is required', async () => {
        const user = userEvent.setup();
        loginMock.mockResolvedValueOnce({ two_factor: true });

        renderLoginPage();

        await user.type(screen.getByLabelText(/^email$/i), 'hello@example.com');
        await user.type(screen.getByLabelText(/^password$/i), 'password123');
        await user.click(screen.getByRole('button', { name: /sign in$/i }));

        expect(await screen.findByText('Two-Factor Authentication')).toBeInTheDocument();
        expect(screen.queryByText('Logged-in home')).not.toBeInTheDocument();
        expect(useAuthStore.getState().authenticated).toBe(false);
        expect(useAuthStore.getState().user).toBeNull();
    });

    it('signs in after a successful 2FA challenge', async () => {
        const user = userEvent.setup();
        loginMock.mockResolvedValueOnce({ two_factor: true });
        challengeTwoFactorMock.mockResolvedValueOnce({ user: successResponse.user });

        renderLoginPage();

        await user.type(screen.getByLabelText(/^email$/i), 'hello@example.com');
        await user.type(screen.getByLabelText(/^password$/i), 'password123');
        await user.click(screen.getByRole('button', { name: /sign in$/i }));

        expect(await screen.findByText('Two-Factor Authentication')).toBeInTheDocument();

        await user.type(screen.getByLabelText(/authentication code/i), '123456');
        await user.click(screen.getByRole('button', { name: /^verify$/i }));

        await waitFor(() => {
            expect(challengeTwoFactorMock).toHaveBeenCalledWith({ code: '123456' });
        });

        await waitFor(() => {
            expect(screen.getByText('Logged-in home')).toBeInTheDocument();
        });

        expect(useAuthStore.getState().authenticated).toBe(true);
        expect(useAuthStore.getState().user).toEqual(successResponse.user);
    });
});
