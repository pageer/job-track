import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  act,
  fireEvent,
  render,
  screen,
  waitFor,
} from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { api, ApiError } from '../api';
import type {
  AiAction,
  AiChatResponse,
  AiConversation,
  AiMessage,
} from '../types';
import AssistantPage from './AssistantPage';

const conversation: AiConversation = {
  id: 12,
  title: 'Called Jane',
  createdAt: '2026-11-07T10:00:00+00:00',
  updatedAt: '2026-11-07T10:05:00+00:00',
};

const list = { conversations: [conversation] };

const userMessage: AiMessage = {
  id: 40,
  turnId: 'turn-1',
  role: 'user',
  content: 'Called Jane today',
  model: null,
  createdAt: '2026-11-07T10:00:00+00:00',
};

const assistantMessage: AiMessage = {
  id: 41,
  turnId: 'turn-1',
  role: 'assistant',
  content: 'Added the contact.',
  model: 'test/model',
  createdAt: '2026-11-07T10:00:01+00:00',
};

const action: AiAction = {
  id: 7,
  turnId: 'turn-1',
  toolName: 'create_contact',
  operation: 'create',
  entityType: 'contact',
  entityId: 9,
  targetId: null,
  summary: 'Added a contact with Jane Doe',
  changes: [],
  createdAt: '2026-11-07T10:00:01+00:00',
};

const turn: AiChatResponse = {
  conversation,
  messages: [userMessage, assistantMessage],
  actions: [action],
};

function renderPage() {
  return render(
    <MemoryRouter>
      <AssistantPage />
    </MemoryRouter>,
  );
}

describe('AssistantPage', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('loads conversations and shows a selected thread with its audit list', async () => {
    const get = vi.spyOn(api, 'get');
    get.mockResolvedValue(list);
    get.mockResolvedValueOnce(list);
    get.mockResolvedValueOnce(turn);

    renderPage();

    fireEvent.click(await screen.findByRole('button', { name: /Called Jane/ }));

    expect(await screen.findByText('Added the contact.')).toBeInTheDocument();
    expect(screen.getByText('Called Jane today')).toBeInTheDocument();
    expect(screen.getByText('What changed · 1 change')).toBeInTheDocument();
    expect(
      screen.getByRole('link', { name: 'Added a contact with Jane Doe' }),
    ).toHaveAttribute('href', '/networking');
  });

  it('sends a message and appends the returned turn', async () => {
    vi.spyOn(api, 'get').mockResolvedValue(list);
    const post = vi.spyOn(api, 'post').mockResolvedValue(turn);

    renderPage();

    const composer = await screen.findByLabelText('Message the assistant');
    fireEvent.change(composer, { target: { value: 'Called Jane today' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));

    expect(await screen.findByText('Added the contact.')).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith('/api/ai/chat', {
      conversationId: null,
      message: 'Called Jane today',
    });
    expect(composer).toHaveValue('');
  });

  it('keeps the conversation id for the next message', async () => {
    vi.spyOn(api, 'get').mockResolvedValue(list);
    const post = vi.spyOn(api, 'post').mockResolvedValue(turn);

    renderPage();

    const composer = await screen.findByLabelText('Message the assistant');
    fireEvent.change(composer, { target: { value: 'Called Jane today' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));
    await screen.findByText('Added the contact.');

    fireEvent.change(composer, { target: { value: 'Add a follow-up note' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));

    expect(post).toHaveBeenLastCalledWith('/api/ai/chat', {
      conversationId: 12,
      message: 'Add a follow-up note',
    });
  });

  it('sends pasted content alongside the message and clears it', async () => {
    vi.spyOn(api, 'get').mockResolvedValue(list);
    const post = vi.spyOn(api, 'post').mockResolvedValue(turn);

    renderPage();

    fireEvent.click(
      await screen.findByText('Paste a message to extract from (optional)'),
    );
    const pasted = screen.getByLabelText('Pasted message content');
    fireEvent.change(pasted, {
      target: { value: 'Dear candidate, we regret to inform you…' },
    });
    const composer = screen.getByLabelText('Message the assistant');
    fireEvent.change(composer, { target: { value: 'Add a note about this.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));

    await waitFor(() => {
      expect(post).toHaveBeenCalledWith('/api/ai/chat', {
        conversationId: null,
        message: 'Add a note about this.',
        pastedContent: 'Dear candidate, we regret to inform you…',
      });
    });
    expect(screen.getByLabelText('Pasted message content')).toHaveValue('');
  });

  it('omits the pasted field when the paste area is empty', async () => {
    vi.spyOn(api, 'get').mockResolvedValue(list);
    const post = vi.spyOn(api, 'post').mockResolvedValue(turn);

    renderPage();

    fireEvent.click(
      await screen.findByText('Paste a message to extract from (optional)'),
    );
    const composer = await screen.findByLabelText('Message the assistant');
    fireEvent.change(composer, { target: { value: 'Hello there' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));

    expect(await screen.findByText('Added the contact.')).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith('/api/ai/chat', {
      conversationId: null,
      message: 'Hello there',
    });
  });

  it('keeps the conversation selected when a mid-turn send fails', async () => {
    vi.spyOn(api, 'get').mockResolvedValue(list);
    const post = vi
      .spyOn(api, 'post')
      .mockRejectedValueOnce(
        new ApiError(502, 'OpenRouter could not answer.', {
          conversationId: 12,
        }),
      )
      .mockResolvedValueOnce(turn);

    renderPage();

    const composer = await screen.findByLabelText('Message the assistant');
    fireEvent.change(composer, { target: { value: 'Do the thing' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));

    await waitFor(() => {
      expect(
        screen.getByText('OpenRouter could not answer.'),
      ).toBeInTheDocument();
    });

    // The retry must continue the failed conversation, not start a new one.
    fireEvent.change(composer, { target: { value: 'Try again' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));

    await waitFor(() => {
      expect(post).toHaveBeenLastCalledWith('/api/ai/chat', {
        conversationId: 12,
        message: 'Try again',
      });
    });
  });

  it('surfaces send errors and re-enables the composer', async () => {
    vi.spyOn(api, 'get').mockResolvedValue(list);
    vi.spyOn(api, 'post').mockRejectedValue(
      new ApiError(503, 'OpenRouter is not configured.'),
    );

    renderPage();

    const composer = await screen.findByLabelText('Message the assistant');
    fireEvent.change(composer, { target: { value: 'Hello' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'OpenRouter is not configured.',
    );
    expect(composer).not.toBeDisabled();
  });

  it('disables the composer while a turn is pending', async () => {
    vi.spyOn(api, 'get').mockResolvedValue(list);
    let resolveTurn: (value: AiChatResponse) => void = () => {};
    vi.spyOn(api, 'post').mockReturnValue(
      new Promise<AiChatResponse>((resolve) => {
        resolveTurn = resolve;
      }),
    );

    renderPage();

    const composer = await screen.findByLabelText('Message the assistant');
    fireEvent.change(composer, { target: { value: 'Hello' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));

    expect(screen.getByText('Thinking…')).toBeInTheDocument();
    expect(composer).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Sending…' })).toBeDisabled();

    await act(async () => {
      resolveTurn(turn);
    });

    expect(await screen.findByText('Added the contact.')).toBeInTheDocument();
    expect(composer).not.toBeDisabled();
  });

  it('fills the composer from an example prompt', async () => {
    vi.spyOn(api, 'get').mockResolvedValue({ conversations: [] });

    renderPage();

    expect(await screen.findByText('How can I help?')).toBeInTheDocument();
    fireEvent.click(
      screen.getByRole('button', {
        name: 'Who have I not followed up with?',
      }),
    );

    expect(screen.getByLabelText('Message the assistant')).toHaveValue(
      'Who have I not followed up with?',
    );
  });

  it('starts a new chat when New chat is clicked', async () => {
    const get = vi.spyOn(api, 'get');
    get.mockResolvedValue(list);
    get.mockResolvedValueOnce(list);
    get.mockResolvedValueOnce(turn);

    renderPage();

    fireEvent.click(await screen.findByRole('button', { name: /Called Jane/ }));
    expect(await screen.findByText('Added the contact.')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'New chat' }));

    expect(screen.queryByText('Added the contact.')).not.toBeInTheDocument();
    expect(screen.getByText('How can I help?')).toBeInTheDocument();
  });
});
