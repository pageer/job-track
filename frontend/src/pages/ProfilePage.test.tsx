import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { api, ApiError } from '../api';
import type { ApiTokenInfo } from '../apiTokens';
import type { OneDriveStatus } from '../types';
import ProfilePage from './ProfilePage';

vi.mock('../auth', () => ({
  useAuth: () => ({
    user: {
      id: 1,
      name: 'Alice Example',
      email: 'alice@example.com',
      roles: ['ROLE_USER'],
      createdAt: '2026-01-01T00:00:00Z',
    },
  }),
}));

const status: OneDriveStatus = {
  clientConfigured: true,
  connected: true,
  accountEmail: 'alice@example.com',
  accountDisplayName: 'Alice',
  folderPath: 'Resumes',
  folders: ['Resumes'],
};

const token: ApiTokenInfo = {
  id: 3,
  label: 'Work laptop',
  prefix: 'jtk_Ab3dEfG',
  createdAt: '2026-11-01T10:00:00',
  lastUsedAt: '2026-11-20T08:30:00',
  expiresAt: null,
  expired: false,
};

/** The page loads OneDrive status and tokens in parallel on mount. */
function mockGet(tokens: ApiTokenInfo[] = [token]) {
  return vi.spyOn(api, 'get').mockImplementation(async (path: string) => {
    if (path === '/api/tokens') {
      return { tokens };
    }

    return status;
  });
}

describe('ProfilePage', () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  it('loads, edits, and saves OneDrive folders', async () => {
    mockGet();
    const put = vi
      .spyOn(api, 'put')
      .mockResolvedValue({ folders: ['Old Resumes'] });

    render(<ProfilePage />);

    expect(await screen.findByText('Resumes')).toBeInTheDocument();
    expect(screen.getByText('Alice Example')).toBeInTheDocument();
    expect(screen.getByText('Connected as Alice.')).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText('Add a folder'), {
      target: { value: 'Old Resumes' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));
    expect(screen.getByText('Old Resumes')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Remove Resumes' }));
    expect(screen.queryByText('Resumes')).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Save folders' }));

    await waitFor(() => {
      expect(put).toHaveBeenCalledWith('/api/onedrive/settings', {
        folders: ['Old Resumes'],
      });
    });
    expect(await screen.findByText('Saved.')).toBeInTheDocument();
  });

  it('rejects duplicate folders before saving', async () => {
    mockGet();

    render(<ProfilePage />);

    const input = await screen.findByLabelText('Add a folder');
    fireEvent.change(input, { target: { value: 'resumes' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    expect(
      screen.getByText('That folder is already configured.'),
    ).toBeInTheDocument();
  });

  it('requires a non-empty folder name', async () => {
    mockGet();

    render(<ProfilePage />);

    const input = await screen.findByLabelText('Add a folder');
    fireEvent.change(input, { target: { value: '   ' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    expect(screen.getByText('Enter a folder name.')).toBeInTheDocument();
  });

  it('rejects overly long folder names before saving', async () => {
    mockGet();

    render(<ProfilePage />);

    const input = await screen.findByLabelText('Add a folder');
    fireEvent.change(input, { target: { value: 'x'.repeat(256) } });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    expect(
      screen.getByText('Folder paths must be 255 characters or fewer.'),
    ).toBeInTheDocument();
  });

  it('surfaces an API load failure for OneDrive status', async () => {
    vi.spyOn(api, 'get').mockImplementation(async (path: string) => {
      if (path === '/api/tokens') {
        return { tokens: [] };
      }
      throw new ApiError(503, 'OneDrive is offline.');
    });

    render(<ProfilePage />);

    expect(await screen.findByText('OneDrive is offline.')).toBeInTheDocument();
  });

  it('surfaces a generic load failure for OneDrive status', async () => {
    vi.spyOn(api, 'get').mockImplementation(async (path: string) => {
      if (path === '/api/tokens') {
        return { tokens: [] };
      }
      throw new Error('down');
    });

    render(<ProfilePage />);

    expect(
      await screen.findByText('Failed to load your profile settings.'),
    ).toBeInTheDocument();
  });

  it('surfaces an API save failure for OneDrive folders', async () => {
    mockGet();
    vi.spyOn(api, 'put').mockRejectedValue(
      new ApiError(503, 'OneDrive is offline.'),
    );

    render(<ProfilePage />);

    await screen.findByText('Resumes');
    fireEvent.click(screen.getByRole('button', { name: 'Save folders' }));

    expect(await screen.findByText('OneDrive is offline.')).toBeInTheDocument();
  });

  it('surfaces a generic save failure for OneDrive folders', async () => {
    mockGet();
    vi.spyOn(api, 'put').mockRejectedValue(new Error('down'));

    render(<ProfilePage />);

    await screen.findByText('Resumes');
    fireEvent.click(screen.getByRole('button', { name: 'Save folders' }));

    expect(
      await screen.findByText('Failed to save your OneDrive folders.'),
    ).toBeInTheDocument();
  });
});

describe('ProfilePage API tokens', () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  function stubClipboard(writeText: (text: string) => Promise<void>): void {
    vi.stubGlobal('navigator', {
      ...navigator,
      clipboard: { writeText },
    });
  }

  it('lists tokens with prefix, expiry and last-used labels', async () => {
    mockGet();

    render(<ProfilePage />);

    expect(await screen.findByText('Work laptop')).toBeInTheDocument();
    expect(screen.getByText('jtk_Ab3dEfG…')).toBeInTheDocument();
    expect(screen.getByText(/No expiry/)).toBeInTheDocument();
    expect(screen.getByText(/Used /)).toBeInTheDocument();
  });

  it('shows the plaintext exactly once after creating a token', async () => {
    const get = mockGet();
    const post = vi.spyOn(api, 'post').mockResolvedValue({
      token: { ...token, id: 9, label: 'Desktop', prefix: 'jtk_Xy7zKwM' },
      plaintext: 'jtk_new-secret-plaintext',
      notice:
        'Copy this token now. It is shown only once and cannot be recovered.',
    });

    render(<ProfilePage />);

    fireEvent.click(await screen.findByRole('button', { name: 'New token' }));
    fireEvent.change(screen.getByLabelText('Token label'), {
      target: { value: 'Desktop' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Create token' }));

    expect(
      await screen.findByText('jtk_new-secret-plaintext'),
    ).toBeInTheDocument();
    expect(
      screen.getByText(
        'Copy this token now. It is shown only once and cannot be recovered.',
      ),
    ).toBeInTheDocument();

    await waitFor(() => {
      expect(post).toHaveBeenCalledWith('/api/tokens', {
        label: 'Desktop',
        expiresAt: null,
      });
    });

    fireEvent.click(screen.getByRole('button', { name: 'Done' }));
    expect(
      screen.queryByText('jtk_new-secret-plaintext'),
    ).not.toBeInTheDocument();

    // Reloading the list must never expose the plaintext again.
    expect(get).toHaveBeenCalledWith('/api/tokens');
    expect(
      screen.queryByText('jtk_new-secret-plaintext'),
    ).not.toBeInTheDocument();
  });

  it('validates the label and expiry before creating', async () => {
    mockGet();

    render(<ProfilePage />);

    fireEvent.click(await screen.findByRole('button', { name: 'New token' }));

    fireEvent.click(screen.getByRole('button', { name: 'Create token' }));
    expect(
      screen.getByText('Enter a label for the token.'),
    ).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText('Token label'), {
      target: { value: 'Desktop' },
    });
    fireEvent.change(screen.getByLabelText('Expires on (optional)'), {
      target: { value: '2020-01-01' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Create token' }));
    expect(
      screen.getByText('The expiry must be today or later.'),
    ).toBeInTheDocument();
  });

  it('rejects overly long token labels', async () => {
    mockGet();

    render(<ProfilePage />);

    fireEvent.click(await screen.findByRole('button', { name: 'New token' }));
    fireEvent.change(screen.getByLabelText('Token label'), {
      target: { value: 'x'.repeat(65) },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Create token' }));

    expect(
      screen.getByText('Labels must be 64 characters or fewer.'),
    ).toBeInTheDocument();
  });

  it('copies a newly created token to the clipboard', async () => {
    mockGet();
    vi.spyOn(api, 'post').mockResolvedValue({
      token: { ...token, id: 9, label: 'Desktop', prefix: 'jtk_Xy7zKwM' },
      plaintext: 'jtk_new-secret-plaintext',
      notice:
        'Copy this token now. It is shown only once and cannot be recovered.',
    });
    const writeText = vi.fn().mockResolvedValue(undefined);
    stubClipboard(writeText);

    render(<ProfilePage />);

    fireEvent.click(await screen.findByRole('button', { name: 'New token' }));
    fireEvent.change(screen.getByLabelText('Token label'), {
      target: { value: 'Desktop' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Create token' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Copy' }));

    await waitFor(() => {
      expect(writeText).toHaveBeenCalledWith('jtk_new-secret-plaintext');
      expect(
        screen.getByRole('button', { name: 'Copied!' }),
      ).toBeInTheDocument();
    });
  });

  it('keeps the copy prompt when clipboard access fails', async () => {
    mockGet();
    vi.spyOn(api, 'post').mockResolvedValue({
      token: { ...token, id: 9, label: 'Desktop', prefix: 'jtk_Xy7zKwM' },
      plaintext: 'jtk_new-secret-plaintext',
      notice:
        'Copy this token now. It is shown only once and cannot be recovered.',
    });
    stubClipboard(vi.fn().mockRejectedValue(new Error('clipboard blocked')));

    render(<ProfilePage />);

    fireEvent.click(await screen.findByRole('button', { name: 'New token' }));
    fireEvent.change(screen.getByLabelText('Token label'), {
      target: { value: 'Desktop' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Create token' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Copy' }));

    expect(
      screen.queryByRole('button', { name: 'Copied!' }),
    ).not.toBeInTheDocument();
  });

  it('surfaces a generic token creation failure', async () => {
    mockGet();
    vi.spyOn(api, 'post').mockRejectedValue(new Error('down'));

    render(<ProfilePage />);

    fireEvent.click(await screen.findByRole('button', { name: 'New token' }));
    fireEvent.change(screen.getByLabelText('Token label'), {
      target: { value: 'Desktop' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Create token' }));

    expect(
      await screen.findByText('Failed to create the token.'),
    ).toBeInTheDocument();
  });

  it('surfaces a generic regeneration failure', async () => {
    mockGet();
    vi.spyOn(window, 'confirm').mockImplementation(() => true);
    vi.spyOn(api, 'post').mockRejectedValue(new Error('down'));

    render(<ProfilePage />);

    fireEvent.click(
      await screen.findByRole('button', { name: 'Regenerate Work laptop' }),
    );

    expect(
      await screen.findByText('Failed to regenerate the token.'),
    ).toBeInTheDocument();
  });

  it('regenerates a token and shows the new plaintext once', async () => {
    mockGet();
    const confirm = vi.spyOn(window, 'confirm').mockImplementation(() => true);
    const post = vi.spyOn(api, 'post').mockResolvedValue({
      token: { ...token, prefix: 'jtk_Regenerated' },
      plaintext: 'jtk_regenerated-plaintext',
      notice: 'Copy this token now.',
    });

    render(<ProfilePage />);

    fireEvent.click(
      await screen.findByRole('button', { name: 'Regenerate Work laptop' }),
    );

    expect(
      await screen.findByText('jtk_regenerated-plaintext'),
    ).toBeInTheDocument();
    expect(confirm).toHaveBeenCalledWith(
      expect.stringContaining('Regenerate token "Work laptop"'),
    );
    await waitFor(() => {
      expect(post).toHaveBeenCalledWith('/api/tokens/3/regenerate', {});
    });
  });

  it('deletes a token after confirmation', async () => {
    const get = mockGet();
    vi.spyOn(window, 'confirm').mockImplementation(() => true);
    const remove = vi.spyOn(api, 'delete').mockResolvedValue({ success: true });

    render(<ProfilePage />);

    fireEvent.click(
      await screen.findByRole('button', { name: 'Delete Work laptop' }),
    );

    await waitFor(() => {
      expect(remove).toHaveBeenCalledWith('/api/tokens/3');
    });
    await waitFor(() => {
      expect(get).toHaveBeenCalledTimes(3); // 2 initial loads + list refresh
    });
  });

  it('does not delete when confirmation is cancelled', async () => {
    mockGet();
    vi.spyOn(window, 'confirm').mockImplementation(() => false);
    const remove = vi.spyOn(api, 'delete');

    render(<ProfilePage />);

    fireEvent.click(
      await screen.findByRole('button', { name: 'Delete Work laptop' }),
    );

    expect(remove).not.toHaveBeenCalled();
  });

  it('surfaces a generic token deletion failure', async () => {
    mockGet();
    vi.spyOn(window, 'confirm').mockImplementation(() => true);
    vi.spyOn(api, 'delete').mockRejectedValue(new Error('down'));

    render(<ProfilePage />);

    fireEvent.click(
      await screen.findByRole('button', { name: 'Delete Work laptop' }),
    );

    expect(
      await screen.findByText('Failed to delete the token.'),
    ).toBeInTheDocument();
  });

  it('flags an expired token', async () => {
    mockGet([
      {
        ...token,
        expired: true,
        expiresAt: '2026-01-01T23:59:59',
        lastUsedAt: null,
      },
    ]);

    render(<ProfilePage />);

    expect(await screen.findByText('expired')).toBeInTheDocument();
    expect(screen.getByText(/Expired /)).toBeInTheDocument();
    expect(screen.getByText(/Never used/)).toBeInTheDocument();
  });

  it('shows OneDrive status variants', async () => {
    vi.spyOn(api, 'get').mockImplementation(async (path: string) => {
      if (path === '/api/tokens') {
        return { tokens: [] };
      }
      return {
        ...status,
        clientConfigured: false,
        connected: false,
        accountEmail: null,
        accountDisplayName: null,
        folders: [],
        folderPath: null,
      };
    });

    render(<ProfilePage />);

    expect(
      await screen.findByText('OneDrive is not configured on the server.'),
    ).toBeInTheDocument();
    expect(
      screen.getByText('No OneDrive folders configured yet.'),
    ).toBeInTheDocument();
    expect(screen.getByText('No API tokens yet.')).toBeInTheDocument();
  });

  it('shows the not-connected OneDrive state and falls back to folderPath', async () => {
    vi.spyOn(api, 'get').mockImplementation(async (path: string) => {
      if (path === '/api/tokens') {
        return { tokens: [] };
      }
      return {
        ...status,
        clientConfigured: true,
        connected: false,
        accountEmail: null,
        accountDisplayName: null,
        folders: null,
        folderPath: 'Resumes',
      };
    });

    render(<ProfilePage />);

    expect(
      await screen.findByText(
        'OneDrive is not connected yet. You can connect from the file picker.',
      ),
    ).toBeInTheDocument();
    expect(screen.getByText('Resumes')).toBeInTheDocument();
  });

  it('surfaces a token-list load failure', async () => {
    vi.spyOn(api, 'get').mockImplementation(async (path: string) => {
      if (path === '/api/tokens') {
        throw new Error('down');
      }
      return status;
    });

    render(<ProfilePage />);

    expect(
      await screen.findByText('Failed to load your API tokens.'),
    ).toBeInTheDocument();
  });

  it('rejects overly long folder names before saving', async () => {
    mockGet();

    render(<ProfilePage />);

    const input = await screen.findByLabelText('Add a folder');
    fireEvent.change(input, { target: { value: 'x'.repeat(256) } });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    expect(
      screen.getByText('Folder paths must be 255 characters or fewer.'),
    ).toBeInTheDocument();
  });

  it('surfaces a token creation failure', async () => {
    mockGet();
    vi.spyOn(api, 'post').mockRejectedValueOnce(
      new ApiError(422, 'A label of 1-64 characters is required.'),
    );

    render(<ProfilePage />);

    fireEvent.click(await screen.findByRole('button', { name: 'New token' }));
    fireEvent.change(screen.getByLabelText('Token label'), {
      target: { value: 'Desktop' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Create token' }));

    await waitFor(() => {
      expect(
        screen.getByText('A label of 1-64 characters is required.'),
      ).toBeInTheDocument();
    });
  });

  it('does not regenerate when confirmation is cancelled', async () => {
    mockGet();
    vi.spyOn(window, 'confirm').mockImplementation(() => false);
    const post = vi.spyOn(api, 'post');

    render(<ProfilePage />);

    fireEvent.click(
      await screen.findByRole('button', { name: 'Regenerate Work laptop' }),
    );

    expect(post).not.toHaveBeenCalled();
  });

  it('surfaces a token deletion failure', async () => {
    mockGet();
    vi.spyOn(window, 'confirm').mockImplementation(() => true);
    vi.spyOn(api, 'delete').mockRejectedValueOnce(
      new ApiError(500, 'Server error.'),
    );

    render(<ProfilePage />);

    fireEvent.click(
      await screen.findByRole('button', { name: 'Delete Work laptop' }),
    );

    await waitFor(() => {
      expect(screen.getByText('Server error.')).toBeInTheDocument();
    });
  });
});
