import { describe, expect, it } from 'vitest';
import { renderMarkdown } from './markdown';

describe('renderMarkdown', () => {
  it('renders GitHub-flavored markdown headings and emphasis', () => {
    const html = renderMarkdown('# Title\n\n**bold**');

    expect(html).toContain('<h1>Title</h1>');
    expect(html).toContain('<strong>bold</strong>');
  });

  it('converts line breaks without requiring blank lines', () => {
    expect(renderMarkdown('one\ntwo')).toContain('<br');
  });

  it('returns an empty string when the parser does not produce text', () => {
    expect(renderMarkdown('')).toBe('');
  });
});
