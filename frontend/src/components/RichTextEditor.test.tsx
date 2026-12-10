import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { useEditor } from '@tiptap/react';
import RichTextEditor from './RichTextEditor';

const editor = vi.hoisted(() => ({
  isActive: vi.fn(),
  chain: vi.fn(),
}));

const chain = vi.hoisted(() => ({
  focus: vi.fn(),
  extendMarkRange: vi.fn(),
  toggleBold: vi.fn(),
  toggleItalic: vi.fn(),
  toggleUnderline: vi.fn(),
  toggleStrike: vi.fn(),
  toggleHeading: vi.fn(),
  toggleBulletList: vi.fn(),
  toggleOrderedList: vi.fn(),
  toggleBlockquote: vi.fn(),
  setLink: vi.fn(),
  setImage: vi.fn(),
  run: vi.fn(),
}));

function configureChain(): void {
  for (const command of [
    chain.focus,
    chain.extendMarkRange,
    chain.toggleBold,
    chain.toggleItalic,
    chain.toggleUnderline,
    chain.toggleStrike,
    chain.toggleHeading,
    chain.toggleBulletList,
    chain.toggleOrderedList,
    chain.toggleBlockquote,
    chain.setLink,
    chain.setImage,
  ]) {
    command.mockClear().mockReturnThis();
  }
  chain.run.mockClear();
  editor.chain.mockClear().mockImplementation(() => chain);
}

vi.mock('@tiptap/react', () => ({
  useEditor: vi.fn(() => editor),
  EditorContent: () => <div data-testid="rich-text-editor-content" />,
}));

vi.mock('@tiptap/starter-kit', () => ({
  default: { configure: vi.fn() },
}));

vi.mock('@tiptap/extension-link', () => ({
  default: { configure: vi.fn() },
}));

vi.mock('@tiptap/extension-image', () => ({
  default: { configure: vi.fn() },
}));

vi.mock('@tiptap/extension-placeholder', () => ({
  default: { configure: vi.fn() },
}));

describe('RichTextEditor', () => {
  beforeEach(() => {
    editor.isActive.mockClear().mockReturnValue(false);
    configureChain();
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('renders the toolbar, editor content and reports updates', () => {
    const onChange = vi.fn();
    render(<RichTextEditor content="<p>Hello</p>" onChange={onChange} />);

    const config = vi.mocked(useEditor).mock.calls[0][0];
    config?.onUpdate?.({
      editor: { getHTML: () => '<p>Updated</p>' },
    } as never);

    expect(onChange).toHaveBeenCalledWith('<p>Updated</p>');
    expect(screen.getByTestId('rich-text-editor-content')).toBeInTheDocument();
    expect(screen.getByTitle('Bold')).toBeInTheDocument();
    expect(screen.getByTitle('Insert image')).toBeInTheDocument();
  });

  it('renders nothing while the editor initializes', () => {
    vi.mocked(useEditor).mockReturnValueOnce(
      null as unknown as ReturnType<typeof useEditor>,
    );

    const { container } = render(
      <RichTextEditor content="" onChange={() => undefined} />,
    );

    expect(container).toBeEmptyDOMElement();
  });

  it('runs the matching command for each formatting button', () => {
    render(<RichTextEditor content="" onChange={() => undefined} />);

    for (const title of [
      'Bold',
      'Italic',
      'Underline',
      'Strikethrough',
      'Heading 1',
      'Heading 2',
      'Heading 3',
      'Bullet list',
      'Numbered list',
      'Block quote',
    ]) {
      fireEvent.click(screen.getByTitle(title));
    }

    expect(chain.focus).toHaveBeenCalledTimes(10);
    expect(chain.toggleBold).toHaveBeenCalledTimes(1);
    expect(chain.toggleItalic).toHaveBeenCalledTimes(1);
    expect(chain.toggleUnderline).toHaveBeenCalledTimes(1);
    expect(chain.toggleStrike).toHaveBeenCalledTimes(1);
    expect(chain.toggleHeading).toHaveBeenCalledTimes(3);
    expect(chain.toggleBulletList).toHaveBeenCalledTimes(1);
    expect(chain.toggleOrderedList).toHaveBeenCalledTimes(1);
    expect(chain.toggleBlockquote).toHaveBeenCalledTimes(1);
    expect(chain.run).toHaveBeenCalledTimes(10);
  });

  it('marks the active command', () => {
    editor.isActive.mockImplementation(
      (name: string, attrs?: { level?: number }) =>
        name === 'bold' || attrs?.level === 2,
    );

    render(<RichTextEditor content="" onChange={() => undefined} />);

    expect(screen.getByTitle('Bold')).toHaveClass('active');
    expect(screen.getByTitle('Heading 2')).toHaveClass('active');
    expect(screen.getByTitle('Italic')).not.toHaveClass('active');
  });

  it('adds a link when a URL is supplied', () => {
    const prompt = vi.fn().mockReturnValue('https://example.com/letter');
    window.prompt = prompt;

    render(<RichTextEditor content="" onChange={() => undefined} />);
    fireEvent.click(screen.getByTitle('Insert link'));

    expect(prompt).toHaveBeenCalledWith('URL:');
    expect(chain.focus).toHaveBeenCalledTimes(1);
    expect(chain.setLink).toHaveBeenCalledWith({
      href: 'https://example.com/letter',
    });
    expect(chain.run).toHaveBeenCalledTimes(1);
  });

  it('does nothing when the link prompt is cancelled', () => {
    window.prompt = vi.fn().mockReturnValue(null);

    render(<RichTextEditor content="" onChange={() => undefined} />);
    fireEvent.click(screen.getByTitle('Insert link'));

    expect(chain.setLink).not.toHaveBeenCalled();
  });

  it('adds an image when a URL is supplied', () => {
    window.prompt = vi.fn().mockReturnValue('https://example.com/letter.png');

    render(<RichTextEditor content="" onChange={() => undefined} />);
    fireEvent.click(screen.getByTitle('Insert image'));

    expect(chain.focus).toHaveBeenCalledTimes(1);
    expect(chain.setImage).toHaveBeenCalledWith({
      src: 'https://example.com/letter.png',
    });
    expect(chain.run).toHaveBeenCalledTimes(1);
  });

  it('does nothing when the image prompt is cancelled', () => {
    window.prompt = vi.fn().mockReturnValue(null);

    render(<RichTextEditor content="" onChange={() => undefined} />);
    fireEvent.click(screen.getByTitle('Insert image'));

    expect(chain.setImage).not.toHaveBeenCalled();
  });
});
