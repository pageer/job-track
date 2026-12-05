import { describe, expect, it } from 'vitest';
import {
  actionCountLabel,
  actionTargetPath,
  conversationTitle,
  groupActionsByTurn,
} from './aiChat';
import type { AiAction, AiMessage } from './types';

function message(
  id: number,
  role: AiMessage['role'],
  turnId: string,
  content: string | null = 'text',
): AiMessage {
  return {
    id,
    turnId,
    role,
    content,
    model: null,
    createdAt: '2026-11-07T10:00:00+00:00',
  };
}

function action(
  id: number,
  turnId: string,
  entityType: string,
  entityId: number | null = 1,
  targetId: number | null = null,
): AiAction {
  return {
    id,
    turnId,
    toolName: 'create_person',
    operation: 'create',
    entityType,
    entityId,
    targetId,
    summary: 'Did something',
    changes: [],
    createdAt: '2026-11-07T10:00:00+00:00',
  };
}

describe('conversationTitle', () => {
  it('collapses whitespace', () => {
    expect(conversationTitle('  Called   Jane\nat Acme  ')).toBe(
      'Called Jane at Acme',
    );
  });

  it('falls back for blank input', () => {
    expect(conversationTitle('   \n\t ')).toBe('New conversation');
  });

  it('keeps short titles untouched', () => {
    expect(conversationTitle('Short')).toBe('Short');
  });

  it('truncates long titles to 60 characters with an ellipsis', () => {
    const title = conversationTitle('a'.repeat(100));

    expect(title).toHaveLength(60);
    expect(title.endsWith('…')).toBe(true);
    expect(title.slice(0, -1)).toHaveLength(59);
  });
});

describe('groupActionsByTurn', () => {
  it('groups actions under the last visible assistant message', () => {
    const messages = [
      message(1, 'user', 'turn-1'),
      message(2, 'assistant', 'turn-1', null),
      message(3, 'tool', 'turn-1'),
      message(4, 'assistant', 'turn-1', 'Added Jane.'),
      message(5, 'user', 'turn-2'),
      message(6, 'assistant', 'turn-2', 'Added Bob.'),
    ];
    const actions = [
      action(10, 'turn-1', 'person'),
      action(11, 'turn-1', 'contact'),
      action(12, 'turn-2', 'job_activity'),
    ];

    const grouped = groupActionsByTurn(messages, actions);

    expect(grouped.get(4)?.map((a) => a.id)).toEqual([10, 11]);
    expect(grouped.get(6)?.map((a) => a.id)).toEqual([12]);
  });

  it('attaches actions of a failed turn to its last visible message', () => {
    // A mid-turn failure has no assistant text, but the writes committed and
    // the failure notice may not be loaded yet — the rows must still render.
    const grouped = groupActionsByTurn(
      [message(1, 'user', 'turn-1')],
      [action(10, 'turn-1', 'job_note')],
    );

    expect(grouped.get(1)?.map((a) => a.id)).toEqual([10]);
  });

  it('ignores actions whose turn has no visible message at all', () => {
    const grouped = groupActionsByTurn(
      [message(1, 'user', 'turn-0')],
      [action(10, 'turn-1', 'person')],
    );

    expect(grouped.size).toBe(0);
  });

  it('returns an empty map when there are no actions', () => {
    expect(
      groupActionsByTurn([message(1, 'assistant', 'turn-1')], []).size,
    ).toBe(0);
  });
});

describe('actionTargetPath', () => {
  it('links job activities to the activity tracker', () => {
    expect(actionTargetPath(action(1, 't', 'job_activity'))).toBe(
      '/activities',
    );
  });

  it('links job notes to their job page', () => {
    expect(actionTargetPath(action(1, 't', 'job_note', 57, 12))).toBe(
      '/jobs/12',
    );
    expect(actionTargetPath(action(1, 't', 'job_note', 57, null))).toBeNull();
  });

  it('links networking entities to the networking page', () => {
    expect(actionTargetPath(action(1, 't', 'person'))).toBe('/networking');
    expect(actionTargetPath(action(1, 't', 'contact'))).toBe('/networking');
    expect(actionTargetPath(action(1, 't', 'company'))).toBe('/networking');
  });

  it('links jobs to their detail page', () => {
    expect(actionTargetPath(action(1, 't', 'job', 42))).toBe('/jobs/42');
  });

  it('returns null for a job without an id', () => {
    expect(actionTargetPath(action(1, 't', 'job', null))).toBeNull();
  });

  it('returns null for unknown entity types', () => {
    expect(actionTargetPath(action(1, 't', 'resume'))).toBeNull();
  });
});

describe('actionCountLabel', () => {
  it('pluralizes correctly', () => {
    expect(actionCountLabel(1)).toBe('1 change');
    expect(actionCountLabel(2)).toBe('2 changes');
    expect(actionCountLabel(0)).toBe('0 changes');
  });
});
