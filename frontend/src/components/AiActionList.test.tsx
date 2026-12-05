import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import AiActionList from './AiActionList';
import type { AiAction } from '../types';

function action(overrides: Partial<AiAction> = {}): AiAction {
  return {
    id: 1,
    turnId: 'turn-1',
    toolName: 'create_contact',
    operation: 'create',
    entityType: 'contact',
    entityId: 9,
    targetId: null,
    summary: 'Added a contact with Jane Doe',
    changes: [],
    createdAt: '2026-11-07T10:00:00+00:00',
    ...overrides,
  };
}

function renderList(actions: AiAction[]) {
  return render(
    <MemoryRouter>
      <AiActionList actions={actions} />
    </MemoryRouter>,
  );
}

describe('AiActionList', () => {
  it('renders nothing when there are no actions', () => {
    const { container } = renderList([]);

    expect(container).toBeEmptyDOMElement();
  });

  it('renders a summary, operation and a link to the entity page', () => {
    renderList([
      action(),
      action({
        id: 2,
        entityType: 'job_activity',
        summary: 'Logged an activity',
      }),
    ]);

    expect(screen.getByText('What changed · 2 changes')).toBeInTheDocument();
    expect(
      screen.getAllByText('create', { selector: '.ai-action-op' }),
    ).toHaveLength(2);
    expect(
      screen.getByRole('link', { name: 'Added a contact with Jane Doe' }),
    ).toHaveAttribute('href', '/networking');
    expect(
      screen.getByRole('link', { name: 'Logged an activity' }),
    ).toHaveAttribute('href', '/activities');
  });

  it('renders an unlinked summary for unknown entity types', () => {
    renderList([action({ entityType: 'resume', summary: 'Updated a resume' })]);

    expect(screen.getByText('Updated a resume')).toBeInTheDocument();
    expect(screen.queryByRole('link')).not.toBeInTheDocument();
  });

  it('uses the singular label for one change', () => {
    renderList([action()]);

    expect(screen.getByText('What changed · 1 change')).toBeInTheDocument();
  });
});
