import { afterEach, describe, expect, it, vi } from 'vitest';
import { render, renderHook, screen, waitFor } from '@testing-library/react';
import { fireEvent } from '@testing-library/react';
import { api, getCsrfToken, setCsrfToken } from './api';
import { AuthProvider, useAuth, useCsrfToken } from './auth';
import type { User } from './types';

const user: User = {
  id: 1,
  name: 'Alice Example',
  email: 'alice@example.com',
  roles: ['ROLE_USER'],
  createdAt: '2026-01-01T00:00:00Z',
};

function Consumer() {
  const auth = useAuth();
  return (
    <div>
      <span data-testid="loading">{String(auth.loading)}</span>
      <span data-testid="user">{auth.user?.email ?? 'none'}</span>
      <span data-testid="needsSetup">{String(auth.needsSetup)}</span>
      <button
        type="button"
        onClick={() => void auth.login('alice@example.com', 'pw')}
      >
        login
      </button>
      <button
        type="button"
        onClick={() => void auth.setup('Alice', 'alice@example.com', 'pw')}
      >
        setup
      </button>
      <button type="button" onClick={() => void auth.logout()}>
        logout
      </button>
      <button type="button" onClick={() => void auth.refresh()}>
        refresh
      </button>
    </div>
  );
}

function renderProvider() {
  return render(
    <AuthProvider>
      <Consumer />
    </AuthProvider>,
  );
}

describe('AuthProvider', () => {
  afterEach(() => {
    vi.restoreAllMocks();
    setCsrfToken(null);
  });

  it('loads the session, CSRF token and needs-setup flag on mount', async () => {
    const get = vi
      .spyOn(api, 'get')
      .mockResolvedValueOnce({ needsSetup: false, csrfToken: 'csrf-setup' })
      .mockResolvedValueOnce({ user, csrfToken: 'csrf-me' });

    renderProvider();

    await waitFor(() => {
      expect(screen.getByTestId('user')).toHaveTextContent('alice@example.com');
    });
    expect(screen.getByTestId('loading')).toHaveTextContent('false');
    expect(screen.getByTestId('needsSetup')).toHaveTextContent('false');
    expect(get).toHaveBeenCalledWith('/api/setup/status');
    expect(get).toHaveBeenCalledWith('/api/auth/me');
    expect(getCsrfToken()).toBe('csrf-me');
  });

  it('treats a failed /me as signed out', async () => {
    vi.spyOn(api, 'get')
      .mockResolvedValueOnce({ needsSetup: false, csrfToken: 'csrf-setup' })
      .mockRejectedValueOnce(new Error('no session'));

    renderProvider();

    await waitFor(() => {
      expect(screen.getByTestId('loading')).toHaveTextContent('false');
    });
    expect(screen.getByTestId('user')).toHaveTextContent('none');
  });

  it('survives a failed setup-status check', async () => {
    vi.spyOn(api, 'get')
      .mockRejectedValueOnce(new Error('down'))
      .mockResolvedValueOnce({ user, csrfToken: 'csrf-me' });

    renderProvider();

    await waitFor(() => {
      expect(screen.getByTestId('user')).toHaveTextContent('alice@example.com');
    });
    expect(screen.getByTestId('needsSetup')).toHaveTextContent('null');
  });

  it('login stores the user and CSRF token', async () => {
    vi.spyOn(api, 'get').mockResolvedValue({
      needsSetup: true,
      csrfToken: 'csrf-setup',
    });
    const post = vi
      .spyOn(api, 'post')
      .mockResolvedValueOnce({ user, csrfToken: 'csrf-login' });

    renderProvider();
    await waitFor(() => {
      expect(screen.getByTestId('loading')).toHaveTextContent('false');
    });

    fireEvent.click(screen.getByRole('button', { name: 'login' }));

    await waitFor(() => {
      expect(screen.getByTestId('user')).toHaveTextContent('alice@example.com');
    });
    expect(post).toHaveBeenCalledWith('/api/auth/login', {
      email: 'alice@example.com',
      password: 'pw',
    });
    expect(screen.getByTestId('needsSetup')).toHaveTextContent('false');
    expect(getCsrfToken()).toBe('csrf-login');
  });

  it('setup posts the account and then logs in', async () => {
    vi.spyOn(api, 'get').mockResolvedValue({
      needsSetup: true,
      csrfToken: 'csrf-setup',
    });
    const post = vi
      .spyOn(api, 'post')
      .mockResolvedValueOnce({ user })
      .mockResolvedValueOnce({ user, csrfToken: 'csrf-login' });

    renderProvider();
    await waitFor(() => {
      expect(screen.getByTestId('loading')).toHaveTextContent('false');
    });

    fireEvent.click(screen.getByRole('button', { name: 'setup' }));

    await waitFor(() => {
      expect(screen.getByTestId('user')).toHaveTextContent('alice@example.com');
    });
    expect(post).toHaveBeenCalledWith('/api/setup', {
      name: 'Alice',
      email: 'alice@example.com',
      password: 'pw',
    });
    expect(post).toHaveBeenCalledWith('/api/auth/login', {
      email: 'alice@example.com',
      password: 'pw',
    });
  });

  it('logout clears the session even when the request fails', async () => {
    const get = vi
      .spyOn(api, 'get')
      .mockResolvedValueOnce({ needsSetup: false, csrfToken: 'csrf-setup' })
      .mockResolvedValueOnce({ user, csrfToken: 'csrf-me' });
    vi.spyOn(api, 'post').mockRejectedValueOnce(new Error('down'));
    setCsrfToken('stale');

    renderProvider();
    await waitFor(() => {
      expect(screen.getByTestId('user')).toHaveTextContent('alice@example.com');
    });

    fireEvent.click(screen.getByRole('button', { name: 'logout' }));

    await waitFor(() => {
      expect(get.mock.calls.length).toBeGreaterThanOrEqual(3);
    });
    expect(screen.getByTestId('user')).toHaveTextContent('none');
    expect(getCsrfToken()).toBeNull();
  });

  it('useCsrfToken returns the current module token', () => {
    setCsrfToken('abc');
    expect(useCsrfToken()).toBe('abc');
  });

  it('useAuth throws outside an AuthProvider', () => {
    const spy = vi.spyOn(console, 'error').mockImplementation(() => undefined);
    expect(() => renderHook(() => useAuth())).toThrow(
      'useAuth must be used within an AuthProvider',
    );
    spy.mockRestore();
  });
});
