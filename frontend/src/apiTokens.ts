/**
 * API-token helpers for the MCP endpoint (see ProfilePage). Pure functions
 * only — the page calls the shared `api` client itself.
 */

export interface ApiTokenInfo {
  id: number;
  label: string;
  prefix: string;
  createdAt: string | null;
  lastUsedAt: string | null;
  expiresAt: string | null;
  expired: boolean;
}

export interface CreatedApiTokenResponse {
  token: ApiTokenInfo;
  plaintext: string;
  notice: string;
}

/** Response shape of POST /api/tokens and its regenerate sibling. */
export const TOKEN_SHOWN_ONCE_NOTICE =
  'Copy this token now. It is shown only once and cannot be recovered.';

/**
 * Human label for when a token stops working: expiry date, or "no expiry".
 */
export function expiryLabel(token: ApiTokenInfo): string {
  if (!token.expiresAt) {
    return 'No expiry';
  }

  return token.expired
    ? `Expired ${shortDate(token.expiresAt)}`
    : `Expires ${shortDate(token.expiresAt)}`;
}

/**
 * Human label for the last time a token was used, or "Never used".
 */
export function lastUsedLabel(token: ApiTokenInfo): string {
  return token.lastUsedAt
    ? `Used ${shortDate(token.lastUsedAt)}`
    : 'Never used';
}

/**
 * The prefix is a partial view of the secret — display it as one, so the user
 * can match a row against what they pasted into their MCP client config.
 */
export function prefixLabel(token: ApiTokenInfo): string {
  return `${token.prefix}…`;
}

/**
 * Validates the optional expiry input. Returns an error message, or null when
 * the input is empty (no expiry) or a well-formed future date.
 */
export function validateExpiryInput(value: string): string | null {
  const trimmed = value.trim();
  if (!trimmed) {
    return null;
  }

  if (!/^\d{4}-\d{2}-\d{2}$/.test(trimmed)) {
    return 'Use the YYYY-MM-DD format.';
  }

  const date = new Date(`${trimmed}T23:59:59`);
  if (Number.isNaN(date.getTime())) {
    return 'That date does not exist.';
  }

  const today = new Date();
  today.setHours(0, 0, 0, 0);
  if (date.getTime() < today.getTime()) {
    return 'The expiry must be today or later.';
  }

  return null;
}

function shortDate(iso: string): string {
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) {
    return iso;
  }

  return date.toLocaleDateString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  });
}
