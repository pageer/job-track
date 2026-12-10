import { afterEach, describe, expect, it, vi } from 'vitest';
import { renderHook, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { api } from './api';
import type { JobSearch } from './types';
import {
  activeJobSearch,
  JobSearchesProvider,
  jobsNavTarget,
  useJobSearches,
} from './jobSearches';

function search(overrides: Partial<JobSearch>): JobSearch {
  return {
    id: 1,
    name: 'Summer 2026',
    startDate: '2026-06-01',
    endDate: null,
    createdAt: '2026-06-01T00:00:00Z',
    jobCount: 3,
    ...overrides,
  };
}

const closed = (id: number) =>
  search({ id, name: `Closed ${id}`, endDate: '2026-07-01' });

describe('activeJobSearch', () => {
  it('returns the only ongoing search', () => {
    const ongoing = search({ id: 7 });
    expect(activeJobSearch([closed(1), ongoing, closed(2)])).toBe(ongoing);
  });

  it('returns null when nothing is ongoing', () => {
    expect(activeJobSearch([closed(1), closed(2)])).toBeNull();
  });

  it('returns null when several searches are ongoing', () => {
    expect(activeJobSearch([search({ id: 1 }), search({ id: 2 })])).toBeNull();
  });

  it('returns null for an empty list', () => {
    expect(activeJobSearch([])).toBeNull();
  });
});

describe('JobSearchesProvider', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  function renderProvider() {
    return renderHook(() => useJobSearches(), {
      wrapper: ({ children }: { children: ReactNode }) => (
        <JobSearchesProvider>{children}</JobSearchesProvider>
      ),
    });
  }

  it('loads searches and shares them through context', async () => {
    const searches = [search({ id: 7 })];
    vi.spyOn(api, 'get').mockResolvedValue(searches);

    const { result } = renderProvider();

    await waitFor(() => {
      expect(result.current.searches).toEqual(searches);
    });
  });

  it('throws when the hook is used outside its provider', () => {
    expect(() => renderHook(() => useJobSearches())).toThrow(
      'useJobSearches must be used within a JobSearchesProvider',
    );
  });

  it('keeps the previous list when a refresh fails', async () => {
    const searches = [search({ id: 7 })];
    const get = vi
      .spyOn(api, 'get')
      .mockResolvedValueOnce(searches)
      .mockRejectedValueOnce(new Error('down'));

    const { result } = renderProvider();

    await waitFor(() => {
      expect(result.current.searches).toEqual(searches);
    });

    await result.current.refresh();

    expect(get).toHaveBeenCalledTimes(2);
    expect(result.current.searches).toEqual(searches);
  });
});

describe('jobsNavTarget', () => {
  it('links to the job list of a single active search', () => {
    expect(jobsNavTarget([closed(1), search({ id: 7 })])).toEqual({
      to: '/searches/7',
      label: 'Jobs',
      end: false,
    });
  });

  it('links to the job search list when no search is active', () => {
    expect(jobsNavTarget([closed(1), closed(2)])).toEqual({
      to: '/searches',
      label: 'Job Searches',
      end: true,
    });
  });

  it('links to the job search list when several searches are active', () => {
    const target = jobsNavTarget([search({ id: 1 }), search({ id: 2 })]);
    expect(target).toEqual({
      to: '/searches',
      label: 'Job Searches',
      end: true,
    });
  });

  it('falls back to the job search list before the searches load', () => {
    expect(jobsNavTarget([])).toEqual({
      to: '/searches',
      label: 'Job Searches',
      end: true,
    });
  });
});
