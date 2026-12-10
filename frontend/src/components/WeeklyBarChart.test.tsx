import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import WeeklyBarChart from './WeeklyBarChart';
import type { WeeklyChartPoint } from '../reports';

describe('WeeklyBarChart', () => {
  it('shows the empty message when there are no points', () => {
    renderChart([]);

    expect(screen.getByText('Nothing logged yet.')).toBeInTheDocument();
    expect(
      screen.queryByRole('img', { name: 'Weekly activity' }),
    ).not.toBeInTheDocument();
  });

  it('renders zero-height bars for zero values and proportionally scales others', () => {
    const points: WeeklyChartPoint[] = [
      { key: '2026-09-14', label: 'Sep 14', value: 0, displayValue: '0' },
      { key: '2026-09-21', label: 'Sep 21', value: 2, displayValue: '2' },
    ];

    renderChart(points);

    expect(screen.getByTitle('Sep 14: 0')).toBeInTheDocument();
    expect(screen.getByTitle('Sep 21: 2')).toBeInTheDocument();
    expect(screen.getByText('0')).toBeInTheDocument();
    expect(screen.getByText('2')).toBeInTheDocument();
  });
});

function renderChart(points: WeeklyChartPoint[]): void {
  render(
    <WeeklyBarChart
      points={points}
      ariaLabel="Weekly activity"
      emptyMessage="Nothing logged yet."
    />,
  );
}
