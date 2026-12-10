import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { ApiError } from '../api';
import { useAuth } from '../auth';
import SetupPage from './SetupPage';

vi.mock('../auth', () => ({
  useAuth: vi.fn(),
}));

const setup = vi.fn();

function renderSetup() {
  return render(<SetupPage />);
}

function submit() {
  fireEvent.change(screen.getByLabelText('Your name'), {
    target: { value: 'Alice Example' },
  });
  fireEvent.change(screen.getByLabelText('Email address'), {
    target: { value: 'alice@example.com' },
  });
  fireEvent.change(screen.getByLabelText(/Password/), {
    target: { value: 'secure-password' },
  });
  fireEvent.click(screen.getByRole('button', { name: 'Create account' }));
}

describe('SetupPage', () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vi.mocked(useAuth).mockReset();
  });

  it('creates the first administrator account', async () => {
    vi.mocked(useAuth).mockReturnValue({
      setup,
      user: null,
      needsSetup: true,
      loading: false,
      refresh: vi.fn(),
      login: vi.fn(),
      logout: vi.fn(),
    } as ReturnType<typeof useAuth>);

    renderSetup();
    submit();

    await waitFor(() => {
      expect(setup).toHaveBeenCalledWith(
        'Alice Example',
        'alice@example.com',
        'secure-password',
      );
    });
    expect(
      screen.getByRole('button', { name: 'Create account' }),
    ).toBeEnabled();
  });

  it('surfaces an API setup failure', async () => {
    vi.mocked(useAuth).mockReturnValue({
      setup: vi.fn().mockRejectedValue(new ApiError(409, 'Already set up.')),
      user: null,
      needsSetup: true,
      loading: false,
      refresh: vi.fn(),
      login: vi.fn(),
      logout: vi.fn(),
    } as ReturnType<typeof useAuth>);

    renderSetup();
    submit();

    expect(await screen.findByText('Already set up.')).toBeInTheDocument();
  });

  it('surfaces a generic setup failure', async () => {
    vi.mocked(useAuth).mockReturnValue({
      setup: vi.fn().mockRejectedValue(new Error('down')),
      user: null,
      needsSetup: true,
      loading: false,
      refresh: vi.fn(),
      login: vi.fn(),
      logout: vi.fn(),
    } as ReturnType<typeof useAuth>);

    renderSetup();
    submit();

    expect(
      await screen.findByText('Setup failed. Please try again.'),
    ).toBeInTheDocument();
  });
});
