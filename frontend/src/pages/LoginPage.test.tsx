import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import type { JobSearch } from '../types';
import LoginPage from './LoginPage';

vi.mock('../auth', () => ({
  useAuth: vi.fn(),
}));

const login = vi.fn();

function search(overrides: Partial<JobSearch>): JobSearch {
  return {
    id: 1,
    name: 'Summer 2026',
    startDate: '2026-06-01',
    endDate: null,
    createdAt: '2026-06-01T00:00:00Z',
    jobCount: 3,
    ...overrides,
  };
}

function authValue(
  overrides: Partial<ReturnType<typeof useAuth>> = {},
): ReturnType<typeof useAuth> {
  return {
    login,
    user: null,
    needsSetup: null,
    loading: false,
    refresh: vi.fn(),
    setup: vi.fn(),
    logout: vi.fn(),
    ...overrides,
  };
}

function renderPage() {
  return render(
    <MemoryRouter initialEntries={['/login']}>
      <Routes>
        <Route path="/login" element={<LoginPage />} />
        <Route path="/" element={<div>dashboard</div>} />
        <Route path="/searches/:searchId" element={<div>job list</div>} />
      </Routes>
    </MemoryRouter>,
  );
}

function submitLogin(email = 'alice@example.com', password = 'pw'): void {
  fireEvent.change(screen.getByLabelText('Email address'), {
    target: { value: email },
  });
  fireEvent.change(screen.getByLabelText('Password'), {
    target: { value: password },
  });
  fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));
}

describe('LoginPage', () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vi.mocked(useAuth).mockReset();
  });

  it('navigates to the active search after signing in', async () => {
    vi.mocked(useAuth).mockReturnValue(authValue());
    const get = vi.spyOn(api, 'get').mockResolvedValueOnce([search({ id: 5 })]);

    renderPage();
    submitLogin();

    expect(await screen.findByText('job list')).toBeInTheDocument();
    expect(login).toHaveBeenCalledWith('alice@example.com', 'pw');
    await waitFor(() => {
      expect(get).toHaveBeenCalledWith('/api/job-searches');
    });
  });

  it('falls back to the dashboard without an active search', async () => {
    vi.mocked(useAuth).mockReturnValue(authValue());
    vi.spyOn(api, 'get').mockResolvedValueOnce([
      search({ id: 5, endDate: '2026-09-01' }),
    ]);

    renderPage();
    submitLogin();

    expect(await screen.findByText('dashboard')).toBeInTheDocument();
  });

  it('surfaces login failures', async () => {
    vi.mocked(useAuth).mockReturnValue(
      authValue({
        login: vi
          .fn()
          .mockRejectedValue(new ApiError(401, 'Invalid credentials.')),
      }),
    );

    renderPage();
    submitLogin('alice@example.com', 'wrong');

    await waitFor(() => {
      expect(screen.getByText('Invalid credentials.')).toBeInTheDocument();
    });
    expect(screen.getByRole('button', { name: 'Sign in' })).toBeEnabled();
  });
});
