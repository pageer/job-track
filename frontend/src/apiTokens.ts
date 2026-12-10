/**
 * API-token helpers for the MCP endpoint (see ProfilePage). Pure functions
 * only — the page calls the shared `api` client itself.
 */

import { formatDate } from './utils';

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

/**
 * Human label for when a token stops working: expiry date, or "no expiry".
 */
export function expiryLabel(token: ApiTokenInfo): string {
  if (!token.expiresAt) {
    return 'No expiry';
  }

  return token.expired
    ? `Expired ${formatDate(token.expiresAt)}`
    : `Expires ${formatDate(token.expiresAt)}`;
}

/**
 * Human label for the last time a token was used, or "Never used".
 */
export function lastUsedLabel(token: ApiTokenInfo): string {
  return token.lastUsedAt
    ? `Used ${formatDate(token.lastUsedAt)}`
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
