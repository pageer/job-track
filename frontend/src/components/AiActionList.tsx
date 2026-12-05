import { Link } from 'react-router-dom';
import { actionCountLabel, actionTargetPath } from '../aiChat';
import type { AiAction } from '../types';

/**
 * Audit list shown under the assistant message that produced the changes.
 */
export default function AiActionList({ actions }: { actions: AiAction[] }) {
  if (actions.length === 0) {
    return null;
  }

  return (
    <details className="ai-actions">
      <summary>What changed · {actionCountLabel(actions.length)}</summary>
      <ul className="ai-action-list">
        {actions.map((action) => {
          const path = actionTargetPath(action);
          return (
            <li key={action.id} className="ai-action">
              <span className="ai-action-op">{action.operation}</span>
              {path ? (
                <Link to={path}>{action.summary}</Link>
              ) : (
                <span>{action.summary}</span>
              )}
            </li>
          );
        })}
      </ul>
    </details>
  );
}
