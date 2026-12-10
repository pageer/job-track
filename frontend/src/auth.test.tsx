import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, renderHook, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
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

function renderAuth() {
  return renderHook(() => useAuth(), {
    wrapper: ({ children }: { children: ReactNode }) => (
      <AuthProvider>{children}</AuthProvider>
    ),
  });
}

async function waitForReady() {
  const { result } = renderAuth();

  await waitFor(() => {
    expect(result.current.loading).toBe(false);
  });

  return result;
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

    const { result } = renderAuth();

    await waitFor(() => {
      expect(result.current.user?.email).toBe('alice@example.com');
    });
    expect(result.current.loading).toBe(false);
    expect(result.current.needsSetup).toBe(false);
    expect(get).toHaveBeenCalledWith('/api/setup/status');
    expect(get).toHaveBeenCalledWith('/api/auth/me');
    expect(getCsrfToken()).toBe('csrf-me');
  });

  it('treats a failed /me as signed out', async () => {
    vi.spyOn(api, 'get')
      .mockResolvedValueOnce({ needsSetup: false, csrfToken: 'csrf-setup' })
      .mockRejectedValueOnce(new Error('no session'));

    const { result } = renderAuth();

    await waitFor(() => {
      expect(result.current.loading).toBe(false);
    });
    expect(result.current.user).toBeNull();
  });

  it('loads a user even when responses omit CSRF tokens', async () => {
    vi.spyOn(api, 'get')
      .mockResolvedValueOnce({ needsSetup: false })
      .mockResolvedValueOnce({ user });

    const { result } = renderAuth();

    await waitFor(() => {
      expect(result.current.user?.email).toBe('alice@example.com');
    });
    expect(getCsrfToken()).toBeNull();
  });

  it('survives a failed setup-status check', async () => {
    vi.spyOn(api, 'get')
      .mockRejectedValueOnce(new Error('down'))
      .mockResolvedValueOnce({ user, csrfToken: 'csrf-me' });

    const { result } = renderAuth();

    await waitFor(() => {
      expect(result.current.user?.email).toBe('alice@example.com');
    });
    expect(result.current.needsSetup).toBeNull();
  });

  it('login stores the user and CSRF token', async () => {
    vi.spyOn(api, 'get').mockResolvedValue({
      needsSetup: true,
      csrfToken: 'csrf-setup',
    });
    const post = vi
      .spyOn(api, 'post')
      .mockResolvedValueOnce({ user, csrfToken: 'csrf-login' });

    const result = await waitForReady();
    await act(async () => {
      await result.current.login('alice@example.com', 'pw');
    });

    expect(result.current.user?.email).toBe('alice@example.com');
    expect(post).toHaveBeenCalledWith('/api/auth/login', {
      email: 'alice@example.com',
      password: 'pw',
    });
    expect(result.current.needsSetup).toBe(false);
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

    const result = await waitForReady();
    await act(async () => {
      await result.current.setup('Alice', 'alice@example.com', 'pw');
    });

    expect(result.current.user?.email).toBe('alice@example.com');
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

    const result = await waitForReady();
    await act(async () => {
      await result.current.logout();
    });

    await waitFor(() => {
      expect(get.mock.calls.length).toBeGreaterThanOrEqual(3);
    });
    expect(result.current.user).toBeNull();
    expect(getCsrfToken()).toBeNull();
  });

  it('useCsrfToken returns the current module token', () => {
    setCsrfToken('abc');
    expect(renderHook(() => useCsrfToken()).result.current).toBe('abc');
  });

  it('useAuth throws outside an AuthProvider', () => {
    const spy = vi.spyOn(console, 'error').mockImplementation(() => undefined);
    expect(() => renderHook(() => useAuth())).toThrow(
      'useAuth must be used within an AuthProvider',
    );
    spy.mockRestore();
  });
});
