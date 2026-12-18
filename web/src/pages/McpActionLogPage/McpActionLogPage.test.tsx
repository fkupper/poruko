import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';

import McpActionLogPage from '@/pages/McpActionLogPage/McpActionLogPage';

vi.mock('@/features/mcp/McpActionLogTable/McpActionLogTable', () => ({
    McpActionLogTable: () => <div data-testid="mcp-log">Action log</div>,
}));

describe('McpActionLogPage', () => {
    it('shows the observability log and keeps it separate from the approval queue', () => {
        render(
            <MemoryRouter>
                <McpActionLogPage />
            </MemoryRouter>,
        );

        expect(screen.getByTestId('mcp-log')).toHaveTextContent('Action log');
        expect(screen.getByText(/This is not the pending-transaction approval queue/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Back to settings/ })).toHaveAttribute('href', '/settings');
    });
});
