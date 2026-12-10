import { describe, expect, it } from 'vitest';
import {
  expiryLabel,
  lastUsedLabel,
  prefixLabel,
  validateExpiryInput,
  type ApiTokenInfo,
} from './apiTokens';

function token(overrides: Partial<ApiTokenInfo> = {}): ApiTokenInfo {
  return {
    id: 1,
    label: 'Laptop',
    prefix: 'jtk_Ab3dE',
    createdAt: '2026-11-01T10:00:00',
    lastUsedAt: null,
    expiresAt: null,
    expired: false,
    ...overrides,
  };
}

describe('expiryLabel', () => {
  it('says "No expiry" when the token never expires', () => {
    expect(expiryLabel(token())).toBe('No expiry');
  });

  it('includes the expiry date for live tokens', () => {
    const expires = expiryLabel(token({ expiresAt: '2027-03-15T23:59:59' }));
    expect(expires).toMatch(/^Expires /);
    expect(expires).toContain('2027');
  });

  it('flags expired tokens with their expiry date', () => {
    const expires = expiryLabel(
      token({ expiresAt: '2026-01-01T23:59:59', expired: true }),
    );
    expect(expires).toMatch(/^Expired /);
    expect(expires).toContain('2026');
  });
});

describe('lastUsedLabel', () => {
  it('says "Never used" without a timestamp', () => {
    expect(lastUsedLabel(token())).toBe('Never used');
  });

  it('includes the last-used date', () => {
    expect(lastUsedLabel(token({ lastUsedAt: '2026-11-20T08:30:00' }))).toMatch(
      /^Used /,
    );
  });
});

describe('prefixLabel', () => {
  it('appends an ellipsis to the stored prefix', () => {
    expect(prefixLabel(token())).toBe('jtk_Ab3dE…');
  });
});

describe('validateExpiryInput', () => {
  it('accepts empty input as no expiry', () => {
    expect(validateExpiryInput('')).toBeNull();
    expect(validateExpiryInput('   ')).toBeNull();
  });

  it('rejects malformed dates', () => {
    expect(validateExpiryInput('15/03/2027')).toBe(
      'Use the YYYY-MM-DD format.',
    );
    expect(validateExpiryInput('2027-1')).toBe('Use the YYYY-MM-DD format.');
  });

  it('rejects dates that do not exist', () => {
    expect(validateExpiryInput('2027-13-40')).toBe('That date does not exist.');
  });

  it('rejects past dates', () => {
    expect(validateExpiryInput('2020-01-01')).toBe(
      'The expiry must be today or later.',
    );
  });

  it('accepts a future date', () => {
    expect(validateExpiryInput('2030-05-01')).toBeNull();
  });
});
