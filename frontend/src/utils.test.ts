import { describe, expect, it } from 'vitest';
import {
  formatDate,
  formatDateKey,
  formatDateTime,
  formatHours,
  toDateInputValue,
  toDateTimeInputValue,
  formatFileSize,
  hasVisibleHtmlText,
  onlyLinkHref,
} from './utils';

describe('formatDate', () => {
  it('returns an empty string for missing values', () => {
    expect(formatDate(null)).toBe('');
    expect(formatDate(undefined)).toBe('');
    expect(formatDate('')).toBe('');
  });

  it('returns the input unchanged when it is not a valid date', () => {
    expect(formatDate('not-a-date')).toBe('not-a-date');
  });

  it('formats a valid ISO date', () => {
    const iso = '2026-09-13T14:30:00Z';
    const expected = new Date(iso).toLocaleDateString(undefined, {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    });
    expect(formatDate(iso)).toBe(expected);
  });
});

describe('formatDateTime', () => {
  it('returns an empty string for missing values', () => {
    expect(formatDateTime(null)).toBe('');
    expect(formatDateTime(undefined)).toBe('');
    expect(formatDateTime('')).toBe('');
  });

  it('returns the input unchanged when it is not a valid date', () => {
    expect(formatDateTime('garbage')).toBe('garbage');
  });

  it('formats a valid ISO datetime', () => {
    const iso = '2026-09-13T14:30:00Z';
    const expected = new Date(iso).toLocaleString(undefined, {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
    expect(formatDateTime(iso)).toBe(expected);
  });
});

describe('toDateInputValue', () => {
  it('returns an empty string for missing values', () => {
    expect(toDateInputValue(null)).toBe('');
    expect(toDateInputValue(undefined)).toBe('');
    expect(toDateInputValue('')).toBe('');
  });

  it('returns the input unchanged when it is not a valid date', () => {
    expect(toDateInputValue('nope')).toBe('nope');
  });

  it('zero-pads month and day and uses local date parts', () => {
    const iso = '2026-09-13T14:30:00Z';
    const d = new Date(iso);
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    expect(toDateInputValue(iso)).toBe(`${year}-${month}-${day}`);
  });
});

describe('toDateTimeInputValue', () => {
  it('returns an empty string for missing values', () => {
    expect(toDateTimeInputValue(null)).toBe('');
    expect(toDateTimeInputValue(undefined)).toBe('');
    expect(toDateTimeInputValue('')).toBe('');
  });

  it('returns the input unchanged when it is not a valid date', () => {
    expect(toDateTimeInputValue('nope')).toBe('nope');
  });

  it('zero-pads all parts and uses local date parts', () => {
    const iso = '2026-09-13T14:30:00Z';
    const d = new Date(iso);
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    const hours = String(d.getHours()).padStart(2, '0');
    const minutes = String(d.getMinutes()).padStart(2, '0');
    expect(toDateTimeInputValue(iso)).toBe(
      `${year}-${month}-${day}T${hours}:${minutes}`,
    );
  });
});

describe('formatFileSize', () => {
  it('returns an empty string for missing values', () => {
    expect(formatFileSize(null)).toBe('');
    expect(formatFileSize(undefined)).toBe('');
  });

  it('formats bytes under 1 KB as-is', () => {
    expect(formatFileSize(0)).toBe('0 B');
    expect(formatFileSize(512)).toBe('512 B');
    expect(formatFileSize(1023)).toBe('1023 B');
  });

  it('formats kilobytes with one decimal', () => {
    expect(formatFileSize(1024)).toBe('1.0 KB');
    expect(formatFileSize(1536)).toBe('1.5 KB');
  });

  it('formats megabytes with one decimal', () => {
    expect(formatFileSize(1024 * 1024)).toBe('1.0 MB');
    expect(formatFileSize(3.5 * 1024 * 1024)).toBe('3.5 MB');
  });
});

describe('hasVisibleHtmlText', () => {
  it('treats missing or empty values as empty', () => {
    expect(hasVisibleHtmlText(null)).toBe(false);
    expect(hasVisibleHtmlText(undefined)).toBe(false);
    expect(hasVisibleHtmlText('')).toBe(false);
  });

  it('ignores markup and whitespace-only content', () => {
    expect(hasVisibleHtmlText('<p></p>')).toBe(false);
    expect(hasVisibleHtmlText('<p><br></p>')).toBe(false);
    expect(hasVisibleHtmlText('<p> &nbsp; </p>')).toBe(false);
    expect(hasVisibleHtmlText('<!-- comment -->')).toBe(false);
  });

  it('detects real text', () => {
    expect(hasVisibleHtmlText('<p>Hello</p>')).toBe(true);
    expect(hasVisibleHtmlText('Hello')).toBe(true);
  });

  it('treats embedded media as visible', () => {
    expect(hasVisibleHtmlText('<p><img src="letter.png"></p>')).toBe(true);
  });
});

describe('onlyLinkHref', () => {
  it('returns the href for a link-only value', () => {
    expect(
      onlyLinkHref(
        '<p><a href="https://example.com/letter.pdf">https://example.com/letter.pdf</a></p>',
      ),
    ).toBe('https://example.com/letter.pdf');
  });

  it('ignores surrounding whitespace and empty paragraphs', () => {
    expect(
      onlyLinkHref(
        '<p></p><p> <a href="https://example.com/letter.pdf">link</a> </p><p><br></p>',
      ),
    ).toBe('https://example.com/letter.pdf');
  });

  it('returns null when there is text outside the link', () => {
    expect(
      onlyLinkHref(
        '<p>See <a href="https://example.com/letter.pdf">my letter</a></p>',
      ),
    ).toBeNull();
  });

  it('returns null for multiple links', () => {
    expect(
      onlyLinkHref(
        '<p><a href="https://a.example">A</a> <a href="https://b.example">B</a></p>',
      ),
    ).toBeNull();
  });

  it('returns null without a usable link', () => {
    expect(onlyLinkHref(null)).toBeNull();
    expect(onlyLinkHref('<p>Just text</p>')).toBeNull();
    expect(onlyLinkHref('<p><a href=" ">blank</a></p>')).toBeNull();
    expect(onlyLinkHref('<p><img src="letter.png"></p>')).toBeNull();
  });

  it('returns null when the only link is accompanied by media', () => {
    expect(
      onlyLinkHref(
        '<p><a href="https://example.com/letter.pdf">https://example.com/letter.pdf</a><video src="clip.mp4"></video></p>',
      ),
    ).toBeNull();
  });
});

describe('formatDateKey', () => {
  it('returns an empty string for missing keys', () => {
    expect(formatDateKey(null)).toBe('');
    expect(formatDateKey(undefined)).toBe('');
    expect(formatDateKey('')).toBe('');
  });

  it('returns the input unchanged when it has no date prefix', () => {
    expect(formatDateKey('not-a-date')).toBe('not-a-date');
  });

  it('formats a YYYY-MM-DD key', () => {
    const text = formatDateKey('2026-03-07');
    expect(text).toMatch(/Mar/);
    expect(text).toContain('7');
    expect(text).toContain('2026');
  });
});

describe('formatHours', () => {
  it('returns an empty string for missing or non-finite values', () => {
    expect(formatHours(null)).toBe('');
    expect(formatHours(undefined)).toBe('');
    expect(formatHours(Number.NaN)).toBe('');
    expect(formatHours(Number.POSITIVE_INFINITY)).toBe('');
  });

  it('renders whole hours without decimals', () => {
    expect(formatHours(0)).toBe('0 h');
    expect(formatHours(2)).toBe('2 h');
  });

  it('renders decimals and trims trailing zeros', () => {
    expect(formatHours(1.5)).toBe('1.5 h');
    expect(formatHours(1.25)).toBe('1.25 h');
    expect(formatHours(1.2000000001)).toBe('1.2 h');
  });
});
