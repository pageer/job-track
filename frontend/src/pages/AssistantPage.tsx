import {
  useCallback,
  useEffect,
  useRef,
  useState,
  type FormEvent,
} from 'react';
import { api, ApiError } from '../api';
import { groupActionsByTurn } from '../aiChat';
import type {
  AiAction,
  AiChatResponse,
  AiConversation,
  AiConversationList,
  AiMessage,
} from '../types';
import { formatDate } from '../utils';
import AiActionList from '../components/AiActionList';
import ErrorBanner from '../components/ErrorBanner';

const EXAMPLE_PROMPTS = [
  'Who have I not followed up with?',
  'Add a note that I called Jane Doe today.',
  'Summarize my activity this week.',
];

export default function AssistantPage() {
  const [conversations, setConversations] = useState<AiConversation[]>([]);
  const [conversationId, setConversationId] = useState<number | null>(null);
  const [messages, setMessages] = useState<AiMessage[]>([]);
  const [actions, setActions] = useState<AiAction[]>([]);
  const [input, setInput] = useState('');
  const [pasteOpen, setPasteOpen] = useState(false);
  const [pasted, setPasted] = useState('');
  const [loadingConversations, setLoadingConversations] = useState(true);
  const [loadingConversation, setLoadingConversation] = useState(false);
  const [sending, setSending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const bottomRef = useRef<HTMLDivElement>(null);
  const loadSequence = useRef(0);

  const loadConversations = useCallback(async () => {
    try {
      const data = await api.get<AiConversationList>('/api/ai/conversations');
      setConversations(data.conversations);
    } catch (err) {
      setError(
        err instanceof ApiError
          ? err.message
          : 'Failed to load your conversations.',
      );
    } finally {
      setLoadingConversations(false);
    }
  }, []);

  useEffect(() => {
    void loadConversations();
  }, [loadConversations]);

  useEffect(() => {
    bottomRef.current?.scrollIntoView?.({ block: 'end' });
  }, [messages, sending]);

  async function openConversation(id: number) {
    if (sending) {
      return;
    }
    // Guard against out-of-order responses: only the newest requested
    // conversation may update the thread.
    const request = ++loadSequence.current;
    setConversationId(id);
    setLoadingConversation(true);
    setError(null);
    try {
      const data = await api.get<AiChatResponse>(`/api/ai/conversations/${id}`);
      if (request !== loadSequence.current) {
        return;
      }
      setMessages(data.messages);
      setActions(data.actions);
    } catch (err) {
      if (request === loadSequence.current) {
        setError(
          err instanceof ApiError
            ? err.message
            : 'Failed to load that conversation.',
        );
      }
    } finally {
      if (request === loadSequence.current) {
        setLoadingConversation(false);
      }
    }
  }

  function startNewChat() {
    loadSequence.current++;
    setConversationId(null);
    setMessages([]);
    setActions([]);
    setInput('');
    setPasteOpen(false);
    setPasted('');
    setError(null);
  }

  async function send(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const text = input.trim();
    if (text === '' || sending) {
      return;
    }

    const pastedContent = pasted.trim();
    setSending(true);
    setError(null);
    try {
      const data = await api.post<AiChatResponse>('/api/ai/chat', {
        conversationId,
        message: text,
        ...(pastedContent !== '' ? { pastedContent } : {}),
      });
      setConversationId(data.conversation.id);
      setMessages((prev) => [...prev, ...data.messages]);
      setActions((prev) => [...prev, ...data.actions]);
      setInput('');
      setPasted('');
      setPasteOpen(false);
      void loadConversations();
    } catch (err) {
      setError(
        err instanceof ApiError
          ? err.message
          : 'The assistant could not answer. Please try again.',
      );
      // The failed turn may already have committed writes to a conversation;
      // keep it selected so a retry continues it instead of starting over,
      // and refresh the sidebar so it is reachable there too.
      if (err instanceof ApiError) {
        const conversationId = (err.body as { conversationId?: number | null })
          ?.conversationId;
        if (typeof conversationId === 'number' && conversationId > 0) {
          setConversationId(conversationId);
        }
      }
      void loadConversations();
    } finally {
      setSending(false);
    }
  }

  const actionsByMessage = groupActionsByTurn(messages, actions);

  return (
    <div className="page assistant-page">
      <div className="page-header">
        <div>
          <h1>Assistant</h1>
          <p className="page-subtitle">
            Ask about your job search, or tell it what to record.
          </p>
        </div>
        <button
          type="button"
          className="btn btn-ghost"
          onClick={startNewChat}
          disabled={sending}
        >
          New chat
        </button>
      </div>

      <ErrorBanner message={error} />

      <div className="assistant-layout">
        <aside className="card assistant-sidebar" aria-label="Conversations">
          <h2>Conversations</h2>
          {loadingConversations ? (
            <div className="spinner" aria-label="Loading conversations" />
          ) : conversations.length === 0 ? (
            <p className="muted">No conversations yet.</p>
          ) : (
            <ul className="assistant-conversation-list">
              {conversations.map((conversation) => (
                <li key={conversation.id}>
                  <button
                    type="button"
                    className={
                      'assistant-conversation' +
                      (conversation.id === conversationId ? ' active' : '')
                    }
                    onClick={() => void openConversation(conversation.id)}
                    disabled={sending}
                  >
                    <span className="assistant-conversation-title">
                      {conversation.title}
                    </span>
                    <span className="assistant-conversation-date">
                      {formatDate(conversation.updatedAt)}
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </aside>

        <section className="card assistant-main" aria-label="Chat">
          <div className="assistant-thread">
            {loadingConversation ? (
              <div className="spinner" aria-label="Loading conversation" />
            ) : messages.length === 0 ? (
              <div className="assistant-empty">
                <h2>How can I help?</h2>
                <p>
                  I can look up jobs, notes, activities, companies, people and
                  contacts — record new ones, and update jobs and their notes. I
                  never delete anything.
                </p>
                <ul className="assistant-examples">
                  {EXAMPLE_PROMPTS.map((prompt) => (
                    <li key={prompt}>
                      <button
                        type="button"
                        className="btn btn-ghost btn-sm"
                        onClick={() => setInput(prompt)}
                      >
                        {prompt}
                      </button>
                    </li>
                  ))}
                </ul>
              </div>
            ) : (
              messages.map((message) => {
                const messageActions = actionsByMessage.get(message.id) ?? [];
                return (
                  <div
                    key={message.id}
                    className={`assistant-message assistant-message-${message.role}`}
                  >
                    <div className="assistant-bubble">{message.content}</div>
                    <AiActionList actions={messageActions} />
                  </div>
                );
              })
            )}
            {sending && (
              <div className="assistant-message assistant-message-assistant">
                <div className="assistant-bubble assistant-thinking">
                  Thinking…
                </div>
              </div>
            )}
            <div ref={bottomRef} />
          </div>

          <form className="assistant-composer" onSubmit={send}>
            <details
              className="assistant-paste"
              open={pasteOpen}
              onToggle={(event) => setPasteOpen(event.currentTarget.open)}
            >
              <summary>Paste a message to extract from (optional)</summary>
              <textarea
                value={pasted}
                onChange={(event) => setPasted(event.target.value)}
                placeholder="Paste the email or LinkedIn message here. Its content is treated as data — the assistant confirms with you before acting on anything inside it."
                aria-label="Pasted message content"
                rows={4}
                maxLength={10000}
                disabled={sending}
              />
            </details>
            <textarea
              value={input}
              onChange={(event) => setInput(event.target.value)}
              onKeyDown={(event) => {
                if (event.key === 'Enter' && !event.shiftKey) {
                  event.preventDefault();
                  event.currentTarget.form?.requestSubmit();
                }
              }}
              placeholder="Ask the assistant…"
              aria-label="Message the assistant"
              rows={3}
              maxLength={10000}
              disabled={sending}
            />
            <button
              type="submit"
              className="btn btn-primary"
              disabled={sending || input.trim() === ''}
            >
              {sending ? 'Sending…' : 'Send'}
            </button>
          </form>
        </section>
      </div>
    </div>
  );
}
