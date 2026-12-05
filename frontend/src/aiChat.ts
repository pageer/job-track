import type { AiAction, AiMessage } from './types';

const TITLE_LENGTH = 60;

/**
 * Mirrors the backend title rule: collapse whitespace, keep 60 characters and
 * add an ellipsis when the text is longer.
 */
export function conversationTitle(text: string): string {
  const normalized = text.replace(/\s+/g, ' ').trim();
  if (normalized === '') {
    return 'New conversation';
  }
  if (normalized.length <= TITLE_LENGTH) {
    return normalized;
  }
  return `${normalized.slice(0, TITLE_LENGTH - 1).trimEnd()}…`;
}

/**
 * Groups audit rows under the last visible assistant message of their turn, so
 * the "What changed" list renders in the right place in the thread.
 */
export function groupActionsByTurn(
  messages: AiMessage[],
  actions: AiAction[],
): Map<number, AiAction[]> {
  const lastAssistantMessage = new Map<string, number>();
  for (const message of messages) {
    if (
      message.role === 'assistant' &&
      message.content !== null &&
      message.content.trim() !== ''
    ) {
      lastAssistantMessage.set(message.turnId, message.id);
    }
  }

  const grouped = new Map<number, AiAction[]>();
  for (const action of actions) {
    const messageId = lastAssistantMessage.get(action.turnId);
    if (messageId === undefined) {
      continue;
    }
    const existing = grouped.get(messageId);
    if (existing) {
      existing.push(action);
    } else {
      grouped.set(messageId, [action]);
    }
  }

  return grouped;
}

/**
 * Where an audit row links to. Unknown entity types get no link instead of a
 * broken one.
 */
export function actionTargetPath(action: AiAction): string | null {
  switch (action.entityType) {
    case 'job':
    case 'job_note':
      return action.entityId === null ? null : `/jobs/${action.entityId}`;
    case 'job_activity':
      return '/activities';
    case 'company':
    case 'person':
    case 'contact':
      return '/networking';
    default:
      return null;
  }
}

export function actionCountLabel(count: number): string {
  return count === 1 ? '1 change' : `${count} changes`;
}
