import { afterEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import type { User } from './types';

vi.mock('./jobSearches', () => ({
  JobSearchesProvider: ({ children }: { children: ReactNode }) => (
    <>{children}</>
  ),
}));

vi.mock('./components/Layout', () => ({
  default: ({ children }: { children: ReactNode }) => (
    <div>app-shell{children}</div>
  ),
}));

function authMock(overrides: {
  user?: User | null;
  needsSetup?: boolean | null;
  loading?: boolean;
}) {
  return {
    user: overrides.user ?? null,
    needsSetup: overrides.needsSetup ?? null,
    loading: overrides.loading ?? false,
    refresh: vi.fn(),
    login: vi.fn(),
    setup: vi.fn(),
    logout: vi.fn(),
  };
}

function mockAuth(overrides: Parameters<typeof authMock>[0]) {
  const auth = authMock(overrides);
  vi.doMock('./auth', () => ({
    AuthProvider: ({ children }: { children: ReactNode }) => <>{children}</>,
    useAuth: () => auth,
  }));
}

async function renderApp() {
  const module = await import('./App');
  const { MemoryRouter } = await import('react-router-dom');
  render(
    <MemoryRouter>
      <module.default />
    </MemoryRouter>,
  );
}

describe('App', () => {
  afterEach(() => {
    vi.resetModules();
    vi.restoreAllMocks();
  });

  it('renders a full-page loader while the session is checked', async () => {
    mockAuth({ loading: true });

    await renderApp();

    expect(screen.getByLabelText('Loading')).toBeInTheDocument();
    expect(
      screen.queryByText('Sign in to your account.'),
    ).not.toBeInTheDocument();
  });

  it('sends first-run visitors to setup', async () => {
    mockAuth({ needsSetup: true });

    await renderApp();

    expect(await screen.findByText('Welcome to Job Track')).toBeInTheDocument();
  });

  it('shows the login page for signed-out visitors', async () => {
    mockAuth({ user: null, needsSetup: false });

    await renderApp();

    expect(
      await screen.findByText('Sign in to your account.'),
    ).toBeInTheDocument();
  });
});
