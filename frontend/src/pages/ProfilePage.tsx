import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { useAuth } from '../auth';
import { api, ApiError } from '../api';
import {
  expiryLabel,
  lastUsedLabel,
  prefixLabel,
  TOKEN_SHOWN_ONCE_NOTICE,
  validateExpiryInput,
  type ApiTokenInfo,
  type CreatedApiTokenResponse,
} from '../apiTokens';
import type { OneDriveStatus } from '../types';
import ErrorBanner from '../components/ErrorBanner';

export default function ProfilePage() {
  const { user } = useAuth();
  const [status, setStatus] = useState<OneDriveStatus | null>(null);
  const [folders, setFolders] = useState<string[]>([]);
  const [newFolder, setNewFolder] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [folderError, setFolderError] = useState<string | null>(null);

  const [tokens, setTokens] = useState<ApiTokenInfo[] | null>(null);
  const [tokensError, setTokensError] = useState<string | null>(null);
  const [revealed, setRevealed] = useState<CreatedApiTokenResponse | null>(
    null,
  );
  const [tokenFormOpen, setTokenFormOpen] = useState(false);
  const [tokenLabel, setTokenLabel] = useState('');
  const [tokenExpiry, setTokenExpiry] = useState('');
  const [tokenFormError, setTokenFormError] = useState<string | null>(null);
  const [tokenBusy, setTokenBusy] = useState(false);
  const [copied, setCopied] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const data = await api.get<OneDriveStatus>('/api/onedrive/status');
      setStatus(data);
      setFolders(data.folders ?? (data.folderPath ? [data.folderPath] : []));
    } catch (err) {
      setError(
        err instanceof ApiError
          ? err.message
          : 'Failed to load your profile settings.',
      );
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const loadTokens = useCallback(async () => {
    setTokensError(null);
    try {
      const data = await api.get<{ tokens: ApiTokenInfo[] }>('/api/tokens');
      setTokens(data.tokens);
    } catch (err) {
      setTokensError(
        err instanceof ApiError
          ? err.message
          : 'Failed to load your API tokens.',
      );
    }
  }, []);

  useEffect(() => {
    void loadTokens();
  }, [loadTokens]);

  function handleAdd(event: FormEvent) {
    event.preventDefault();
    const folder = newFolder
      .trim()
      .replace(/^\/+/, '')
      .replace(/\/+$/, '')
      .trim();

    if (!folder) {
      setFolderError('Enter a folder name.');
      return;
    }
    if (folder.length > 255) {
      setFolderError('Folder paths must be 255 characters or fewer.');
      return;
    }
    if (
      folders.some(
        (existing) => existing.toLowerCase() === folder.toLowerCase(),
      )
    ) {
      setFolderError('That folder is already configured.');
      return;
    }

    setFolders([...folders, folder]);
    setNewFolder('');
    setFolderError(null);
    setSaved(false);
  }

  function handleRemove(folder: string) {
    setFolders(folders.filter((existing) => existing !== folder));
    setFolderError(null);
    setSaved(false);
  }

  function openTokenForm() {
    setTokenFormOpen(true);
    setTokenLabel('');
    setTokenExpiry('');
    setTokenFormError(null);
    setRevealed(null);
  }

  async function handleCreateToken(event: FormEvent) {
    event.preventDefault();

    const expiryError = validateExpiryInput(tokenExpiry);
    if (expiryError) {
      setTokenFormError(expiryError);
      return;
    }

    const label = tokenLabel.trim();
    if (!label) {
      setTokenFormError('Enter a label for the token.');
      return;
    }
    if (label.length > 64) {
      setTokenFormError('Labels must be 64 characters or fewer.');
      return;
    }

    setTokenBusy(true);
    setTokenFormError(null);
    try {
      const created = await api.post<CreatedApiTokenResponse>('/api/tokens', {
        label,
        expiresAt: tokenExpiry.trim() || null,
      });
      setRevealed(created);
      setTokenFormOpen(false);
      setCopied(false);
      await loadTokens();
    } catch (err) {
      setTokenFormError(
        err instanceof ApiError ? err.message : 'Failed to create the token.',
      );
    } finally {
      setTokenBusy(false);
    }
  }

  async function handleRegenerateToken(token: ApiTokenInfo) {
    if (
      !window.confirm(
        `Regenerate token "${token.label}"? The old value stops working immediately.`,
      )
    ) {
      return;
    }

    setTokenBusy(true);
    setTokensError(null);
    try {
      const regenerated = await api.post<CreatedApiTokenResponse>(
        `/api/tokens/${token.id}/regenerate`,
        {},
      );
      setRevealed(regenerated);
      setTokenFormOpen(false);
      setCopied(false);
      await loadTokens();
    } catch (err) {
      setTokensError(
        err instanceof ApiError
          ? err.message
          : 'Failed to regenerate the token.',
      );
    } finally {
      setTokenBusy(false);
    }
  }

  async function handleDeleteToken(token: ApiTokenInfo) {
    if (
      !window.confirm(
        `Delete token "${token.label}"? Clients using it will stop working.`,
      )
    ) {
      return;
    }

    setTokenBusy(true);
    setTokensError(null);
    try {
      await api.delete(`/api/tokens/${token.id}`);
      setRevealed((current) =>
        current && current.token.id === token.id ? null : current,
      );
      await loadTokens();
    } catch (err) {
      setTokensError(
        err instanceof ApiError ? err.message : 'Failed to delete the token.',
      );
    } finally {
      setTokenBusy(false);
    }
  }

  async function handleCopyToken() {
    if (!revealed) {
      return;
    }

    try {
      await navigator.clipboard.writeText(revealed.plaintext);
      setCopied(true);
    } catch {
      setCopied(false);
    }
  }

  async function handleSave() {
    setSaving(true);
    setError(null);
    setFolderError(null);
    setSaved(false);
    try {
      const data = await api.put<{ folders: string[] }>(
        '/api/onedrive/settings',
        { folders },
      );
      setFolders(data.folders);
      setStatus((current) =>
        current
          ? {
              ...current,
              folders: data.folders,
              folderPath: data.folders[0] ?? null,
            }
          : current,
      );
      setSaved(true);
    } catch (err) {
      setError(
        err instanceof ApiError
          ? err.message
          : 'Failed to save your OneDrive folders.',
      );
    } finally {
      setSaving(false);
    }
  }

  const account = status?.accountDisplayName ?? status?.accountEmail;

  return (
    <div className="page">
      <div className="page-header">
        <div>
          <h1>Profile</h1>
          <p className="page-subtitle">
            Manage your account, OneDrive, and API tokens.
          </p>
        </div>
      </div>
      <ErrorBanner message={error} />

      {loading ? (
        <div className="spinner" aria-label="Loading profile" />
      ) : (
        <>
          <section className="card profile-card">
            <h2>Account</h2>
            <dl className="profile-details">
              <dt className="profile-label">Name</dt>
              <dd>{user?.name}</dd>
              <dt className="profile-label">Email</dt>
              <dd>{user?.email}</dd>
            </dl>
          </section>

          <section className="card profile-card">
            <h2>OneDrive folders</h2>
            <p className="muted">
              Choose the folders whose files appear in the OneDrive picker. The
              first folder is selected by default.
            </p>
            {status !== null &&
              (!status.clientConfigured ? (
                <p className="muted">
                  OneDrive is not configured on the server.
                </p>
              ) : (
                <p className="muted">
                  {status.connected
                    ? `Connected${account ? ` as ${account}` : ''}.`
                    : 'OneDrive is not connected yet. You can connect from the file picker.'}
                </p>
              ))}

            {folders.length === 0 ? (
              <p className="muted">No OneDrive folders configured yet.</p>
            ) : (
              <ul className="folder-list">
                {folders.map((folder) => (
                  <li key={folder} className="folder-row">
                    <span className="folder-path">{folder}</span>
                    <button
                      type="button"
                      className="btn btn-sm btn-danger-ghost"
                      aria-label={`Remove ${folder}`}
                      onClick={() => handleRemove(folder)}
                    >
                      Remove
                    </button>
                  </li>
                ))}
              </ul>
            )}

            <form className="form" onSubmit={handleAdd}>
              <div className="field">
                <label htmlFor="new-onedrive-folder">Add a folder</label>
                <div className="field-row">
                  <input
                    id="new-onedrive-folder"
                    value={newFolder}
                    onChange={(event) => setNewFolder(event.target.value)}
                    placeholder="e.g. Resumes"
                  />
                  <button type="submit" className="btn btn-primary">
                    Add
                  </button>
                </div>
                <small>
                  Use a path relative to your OneDrive root, such as &quot;Job
                  Search/Resumes&quot;.
                </small>
              </div>
              <ErrorBanner message={folderError} />
            </form>

            <div className="form-actions">
              {saved && (
                <span className="muted" role="status">
                  Saved.
                </span>
              )}
              <button
                type="button"
                className="btn btn-primary"
                onClick={() => void handleSave()}
                disabled={saving}
              >
                {saving ? 'Saving…' : 'Save folders'}
              </button>
            </div>
          </section>

          <section className="card profile-card">
            <h2>API tokens</h2>
            <p className="muted">
              Bearer tokens for the MCP endpoint (<code>/mcp</code>). Paste one
              into your agent&apos;s MCP server config as an
              <code>Authorization: Bearer</code> header.
            </p>
            <ErrorBanner message={tokensError} />

            {revealed && (
              <div className="token-reveal">
                <p className="token-notice">{TOKEN_SHOWN_ONCE_NOTICE}</p>
                <div className="field-row">
                  <code className="token-plaintext">{revealed.plaintext}</code>
                  <button
                    type="button"
                    className="btn btn-sm"
                    onClick={() => void handleCopyToken()}
                  >
                    {copied ? 'Copied!' : 'Copy'}
                  </button>
                  <button
                    type="button"
                    className="btn btn-sm"
                    onClick={() => setRevealed(null)}
                  >
                    Done
                  </button>
                </div>
              </div>
            )}

            {tokenFormOpen && (
              <form
                className="form"
                onSubmit={(event) => void handleCreateToken(event)}
              >
                <div className="field">
                  <label htmlFor="new-token-label">Token label</label>
                  <div className="field-row">
                    <input
                      id="new-token-label"
                      value={tokenLabel}
                      onChange={(event) => setTokenLabel(event.target.value)}
                      placeholder="e.g. Work laptop"
                      maxLength={64}
                    />
                    <button
                      type="submit"
                      className="btn btn-primary"
                      disabled={tokenBusy}
                    >
                      {tokenBusy ? 'Creating…' : 'Create token'}
                    </button>
                  </div>
                </div>
                <div className="field">
                  <label htmlFor="new-token-expiry">
                    Expires on (optional)
                  </label>
                  <input
                    id="new-token-expiry"
                    type="date"
                    value={tokenExpiry}
                    onChange={(event) => setTokenExpiry(event.target.value)}
                  />
                  <small>Leave empty for a token that never expires.</small>
                </div>
                <ErrorBanner message={tokenFormError} />
              </form>
            )}

            {tokens === null ? null : tokens.length === 0 ? (
              <p className="muted">No API tokens yet.</p>
            ) : (
              <ul className="token-list">
                {tokens.map((token) => (
                  <li key={token.id} className="token-row">
                    <div className="token-info">
                      <span className="token-label">
                        {token.label}
                        {token.expired && (
                          <span className="token-expired" role="status">
                            expired
                          </span>
                        )}
                      </span>
                      <span className="token-meta">
                        <code>{prefixLabel(token)}</code> · {expiryLabel(token)}{' '}
                        · {lastUsedLabel(token)}
                      </span>
                    </div>
                    <div className="token-actions">
                      <button
                        type="button"
                        className="btn btn-sm"
                        aria-label={`Regenerate ${token.label}`}
                        onClick={() => void handleRegenerateToken(token)}
                        disabled={tokenBusy}
                      >
                        Regenerate
                      </button>
                      <button
                        type="button"
                        className="btn btn-sm btn-danger-ghost"
                        aria-label={`Delete ${token.label}`}
                        onClick={() => void handleDeleteToken(token)}
                        disabled={tokenBusy}
                      >
                        Delete
                      </button>
                    </div>
                  </li>
                ))}
              </ul>
            )}

            {!tokenFormOpen && (
              <div className="form-actions">
                <button
                  type="button"
                  className="btn btn-primary"
                  onClick={openTokenForm}
                >
                  New token
                </button>
              </div>
            )}
          </section>
        </>
      )}
    </div>
  );
}
