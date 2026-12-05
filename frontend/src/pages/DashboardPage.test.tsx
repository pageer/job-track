import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { api, ApiError } from '../api';
import { JobSearchesProvider } from '../jobSearches';
import type { JobSearch } from '../types';
import DashboardPage from './DashboardPage';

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

function renderDashboard(initialEntry = '/') {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <JobSearchesProvider>
        <Routes>
          <Route path="/" element={<DashboardPage />} />
          <Route
            path="/searches"
            element={<DashboardPage redirectToActive={false} />}
          />
          <Route path="/searches/:searchId" element={<div>Job list</div>} />
        </Routes>
      </JobSearchesProvider>
    </MemoryRouter>,
  );
}

describe('DashboardPage', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('redirects to the only active job search', async () => {
    vi.spyOn(api, 'get').mockResolvedValue([
      search({ id: 7 }),
      search({ id: 1, name: 'Closed', endDate: '2026-07-01' }),
    ]);

    renderDashboard();

    expect(await screen.findByText('Job list')).toBeInTheDocument();
  });

  it('stays on the job search list when several searches are active', async () => {
    vi.spyOn(api, 'get').mockResolvedValue([
      search({ id: 1 }),
      search({ id: 2 }),
    ]);

    renderDashboard();

    expect(
      await screen.findByRole('heading', { name: 'Job Searches' }),
    ).toBeInTheDocument();
    expect(screen.queryByText('Job list')).not.toBeInTheDocument();
  });

  it('never redirects from the /searches list, even with one active search', async () => {
    vi.spyOn(api, 'get').mockResolvedValue([search({ id: 7 })]);

    renderDashboard('/searches');

    expect(
      await screen.findByRole('heading', { name: 'Job Searches' }),
    ).toBeInTheDocument();
    expect(screen.queryByText('Job list')).not.toBeInTheDocument();
  });

  it('surfaces a load failure', async () => {
    vi.spyOn(api, 'get').mockRejectedValue(new ApiError(500, 'Server error.'));

    renderDashboard();

    expect(await screen.findByText('Server error.')).toBeInTheDocument();
  });

  it('surfaces a generic load failure without an API error', async () => {
    vi.spyOn(api, 'get').mockRejectedValue(new Error('down'));

    renderDashboard();

    expect(
      await screen.findByText('Failed to load job searches.'),
    ).toBeInTheDocument();
  });

  it('creates a search from the empty state without an end date', async () => {
    const get = vi
      .spyOn(api, 'get')
      .mockResolvedValueOnce([]) // initial load: no searches
      .mockResolvedValueOnce([search({ id: 9, name: 'Autumn 2026' })]); // reload after create
    const post = vi
      .spyOn(api, 'post')
      .mockResolvedValueOnce(search({ id: 9, name: 'Autumn 2026' }));

    renderDashboard();

    fireEvent.click(
      await screen.findByRole('button', {
        name: 'Create your first job search',
      }),
    );

    const nameInput = await screen.findByLabelText('Name');
    fireEvent.change(nameInput, { target: { value: 'Autumn 2026' } });
    fireEvent.change(screen.getByLabelText('Start date'), {
      target: { value: '2026-09-01' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Create' }));

    await waitFor(() => {
      expect(post).toHaveBeenCalledWith('/api/job-searches', {
        name: 'Autumn 2026',
        startDate: '2026-09-01',
      });
      expect(get).toHaveBeenCalledTimes(2);
    });
  });

  it('surfaces a create failure', async () => {
    vi.spyOn(api, 'get').mockResolvedValueOnce([]);
    vi.spyOn(api, 'post').mockRejectedValueOnce(
      new ApiError(409, 'A search already exists.'),
    );

    renderDashboard();

    fireEvent.click(
      await screen.findByRole('button', {
        name: 'Create your first job search',
      }),
    );
    fireEvent.change(await screen.findByLabelText('Name'), {
      target: { value: 'Autumn 2026' },
    });
    fireEvent.change(screen.getByLabelText('Start date'), {
      target: { value: '2026-09-01' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Create' }));

    await waitFor(() => {
      expect(screen.getByText('A search already exists.')).toBeInTheDocument();
    });
  });
});
