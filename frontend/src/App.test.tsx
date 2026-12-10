import { afterEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { MemoryRouter } from 'react-router-dom';
import { api } from './api';
import type { User } from './types';
import App from './App';

vi.mock('./jobSearches', () => ({
  JobSearchesProvider: ({ children }: { children: ReactNode }) => (
    <>{children}</>
  ),
  useJobSearches: () => ({ searches: [], refresh: vi.fn() }),
  activeJobSearch: () => null,
  jobsNavTarget: () => ({ to: '/searches', label: 'Job Searches', end: true }),
}));

const authState = vi.hoisted(() => ({
  user: null as User | null,
  needsSetup: null as boolean | null,
  loading: true,
}));

vi.mock('./auth', () => ({
  AuthProvider: ({ children }: { children: ReactNode }) => <>{children}</>,
  useAuth: () => ({
    user: authState.user,
    needsSetup: authState.needsSetup,
    loading: authState.loading,
    refresh: vi.fn(),
    login: vi.fn(),
    setup: vi.fn(),
    logout: vi.fn(),
  }),
}));

function renderApp(initialEntry = '/') {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <App />
    </MemoryRouter>,
  );
}

describe('App', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('renders a full-page loader while the session is checked', () => {
    authState.user = null;
    authState.needsSetup = null;
    authState.loading = true;

    renderApp();

    expect(screen.getByLabelText('Loading')).toBeInTheDocument();
    expect(
      screen.queryByText('Sign in to your account.'),
    ).not.toBeInTheDocument();
  });

  it('sends first-run visitors to setup', () => {
    authState.user = null;
    authState.needsSetup = true;
    authState.loading = false;

    renderApp();

    expect(screen.getByText('Welcome to Job Track')).toBeInTheDocument();
  });

  it('shows the login page for signed-out visitors', () => {
    authState.user = null;
    authState.needsSetup = false;
    authState.loading = false;

    renderApp();

    expect(screen.getByText('Sign in to your account.')).toBeInTheDocument();
  });

  it('routes unknown signed-in paths to the dashboard', async () => {
    authState.user = {
      id: 1,
      name: 'Alice Example',
      email: 'alice@example.com',
      roles: ['ROLE_USER'],
      createdAt: '2026-01-01T00:00:00Z',
    };
    authState.needsSetup = false;
    authState.loading = false;
    vi.spyOn(api, 'get').mockResolvedValue([]);

    renderApp('/unknown');

    expect(
      await screen.findByRole('button', { name: 'New job search' }),
    ).toBeInTheDocument();
  });
});
