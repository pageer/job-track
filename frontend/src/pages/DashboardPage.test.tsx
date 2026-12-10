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

function submitNewSearch(name = 'Autumn 2026', startDate = '2026-09-01'): void {
  fireEvent.change(screen.getByLabelText('Name'), {
    target: { value: name },
  });
  fireEvent.change(screen.getByLabelText('Start date'), {
    target: { value: startDate },
  });
  fireEvent.click(screen.getByRole('button', { name: 'Create' }));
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

  it('renders active and closed searches in the list', async () => {
    vi.spyOn(api, 'get').mockResolvedValue([
      search({ id: 1, name: 'Ongoing' }),
      search({ id: 2, name: 'Closed', endDate: '2026-07-01' }),
    ]);

    renderDashboard('/searches');

    expect(await screen.findByText('Ongoing')).toBeInTheDocument();
    expect(screen.getByText('Closed')).toBeInTheDocument();
    expect(screen.getAllByText('3 jobs')).toHaveLength(2);
    expect(screen.getByText(/— ongoing/)).toBeInTheDocument();
    expect(screen.getByText(/— Jun/)).toBeInTheDocument();
  });

  it.each([
    { rejects: new ApiError(500, 'Server error.'), message: 'Server error.' },
    { rejects: new Error('down'), message: 'Failed to load job searches.' },
  ])('surfaces a load failure', async ({ rejects, message }) => {
    vi.spyOn(api, 'get').mockRejectedValue(rejects);

    renderDashboard();

    expect(await screen.findByText(message)).toBeInTheDocument();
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
    submitNewSearch();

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
    await screen.findByLabelText('Name');
    submitNewSearch();

    await waitFor(() => {
      expect(screen.getByText('A search already exists.')).toBeInTheDocument();
    });
  });

  it('surfaces a generic create failure', async () => {
    vi.spyOn(api, 'get').mockResolvedValueOnce([]);
    vi.spyOn(api, 'post').mockRejectedValueOnce(new Error('down'));

    renderDashboard();

    fireEvent.click(
      await screen.findByRole('button', {
        name: 'Create your first job search',
      }),
    );
    await screen.findByLabelText('Name');
    submitNewSearch();

    expect(
      await screen.findByText('Failed to create the job search.'),
    ).toBeInTheDocument();
  });

  it('creates a search from the header with an optional end date', async () => {
    const get = vi
      .spyOn(api, 'get')
      .mockResolvedValueOnce([search({ id: 1 })])
      .mockResolvedValueOnce([
        search({ id: 9, name: 'Closed search', endDate: '2026-12-31' }),
      ]);
    const post = vi
      .spyOn(api, 'post')
      .mockResolvedValueOnce(search({ id: 9, name: 'Closed search' }));

    renderDashboard('/searches');

    await screen.findByText('Summer 2026');
    fireEvent.click(screen.getByRole('button', { name: 'New job search' }));
    fireEvent.change(screen.getByLabelText('Name'), {
      target: { value: 'Closed search' },
    });
    fireEvent.change(screen.getByLabelText('Start date'), {
      target: { value: '2026-09-01' },
    });
    fireEvent.change(screen.getByLabelText('End date (optional)'), {
      target: { value: '2026-12-31' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Create' }));

    await waitFor(() => {
      expect(post).toHaveBeenCalledWith('/api/job-searches', {
        name: 'Closed search',
        startDate: '2026-09-01',
        endDate: '2026-12-31',
      });
      expect(get).toHaveBeenCalledTimes(2);
    });
  });

  it('does not create a search when required fields are blank', async () => {
    vi.spyOn(api, 'get').mockResolvedValueOnce([]);
    const post = vi.spyOn(api, 'post');

    renderDashboard();

    fireEvent.click(
      await screen.findByRole('button', {
        name: 'Create your first job search',
      }),
    );
    const form = document.querySelector('form');
    if (!(form instanceof HTMLFormElement)) {
      throw new Error('The new-search form was not rendered.');
    }
    fireEvent.submit(form);

    expect(post).not.toHaveBeenCalled();
    expect(
      screen.queryByRole('button', { name: 'Create' }),
    ).toBeInTheDocument();
  });

  it('closes the new search modal from its close button', async () => {
    vi.spyOn(api, 'get').mockResolvedValueOnce([search({ id: 1 })]);
    const post = vi.spyOn(api, 'post');

    renderDashboard('/searches');

    await screen.findByText('Summer 2026');
    fireEvent.click(screen.getByRole('button', { name: 'New job search' }));
    fireEvent.click(screen.getByRole('button', { name: 'Close' }));

    expect(post).not.toHaveBeenCalled();
    expect(screen.queryByLabelText('Name')).not.toBeInTheDocument();
  });

  it('cancels the new search modal without saving', async () => {
    vi.spyOn(api, 'get').mockResolvedValueOnce([search({ id: 1 })]);
    const post = vi.spyOn(api, 'post');

    renderDashboard('/searches');

    await screen.findByText('Summer 2026');
    fireEvent.click(screen.getByRole('button', { name: 'New job search' }));
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));

    expect(post).not.toHaveBeenCalled();
    expect(screen.queryByLabelText('Name')).not.toBeInTheDocument();
  });
});
