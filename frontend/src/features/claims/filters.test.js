import { describe, expect, it } from 'vitest';
import {
  DEFAULT_PER_PAGE,
  countActiveFilters,
  effectiveSort,
  emptyFilters,
  parseFilters,
  toApiParams,
  toSearchParams,
} from './filters';

const parse = (query) => parseFilters(new URLSearchParams(query));

describe('parseFilters', () => {
  it('returns the defaults for an empty address', () => {
    expect(parse('')).toEqual(emptyFilters());
  });

  it('reads every filter from the address', () => {
    const filters = parse(
      'search=dupont&status=declared&status=under_analysis&insurer_id=2&overdue=1&archived=1&sort=due_at&direction=desc&page=3&per_page=25',
    );

    expect(filters).toMatchObject({
      search: 'dupont',
      status: ['declared', 'under_analysis'],
      insurer_id: '2',
      overdue: true,
      archived: true,
      sort: 'due_at',
      direction: 'desc',
      page: 3,
      per_page: 25,
    });
  });

  it('falls back to safe values for nonsense', () => {
    const filters = parse('page=-4&per_page=abc&overdue=yes');

    expect(filters.page).toBe(1);
    expect(filters.per_page).toBe(DEFAULT_PER_PAGE);
    expect(filters.overdue).toBe(false);
  });

  it('caps the page size at what the API accepts', () => {
    expect(parse('per_page=5000').per_page).toBe(100);
  });
});

describe('toSearchParams', () => {
  it('omits the defaults to keep links short', () => {
    expect(toSearchParams(emptyFilters()).toString()).toBe('');
  });

  it('round-trips a full set of filters', () => {
    const filters = {
      ...emptyFilters(),
      search: 'ab123cd',
      status: ['declared', 'rejected'],
      severity: 'high',
      incident_from: '2026-11-01',
      overdue: true,
      page: 2,
      per_page: 50,
    };

    expect(parseFilters(toSearchParams(filters))).toEqual(filters);
  });
});

describe('toApiParams', () => {
  it('sends only what is set, with booleans as 1', () => {
    const params = toApiParams({ ...emptyFilters(), status: ['declared'], overdue: true, search: '  dupont ' });

    expect(params).toEqual({ page: 1, per_page: 15, search: 'dupont', status: ['declared'], overdue: 1 });
  });

  it('does not send empty filters', () => {
    expect(toApiParams(emptyFilters())).toEqual({ page: 1, per_page: 15 });
  });
});

describe('effectiveSort', () => {
  it('defaults to the most recent declaration first, like the backend', () => {
    expect(effectiveSort(emptyFilters())).toEqual({ sort: 'declaration_date', direction: 'desc' });
  });

  it('sorts ascending when a column is chosen without a direction', () => {
    expect(effectiveSort({ ...emptyFilters(), sort: 'claim_number' })).toEqual({ sort: 'claim_number', direction: 'asc' });
  });

  it('keeps an explicit direction', () => {
    expect(effectiveSort({ ...emptyFilters(), sort: 'due_at', direction: 'desc' })).toEqual({
      sort: 'due_at',
      direction: 'desc',
    });
  });
});

describe('countActiveFilters', () => {
  it('counts the panel filters but not the search, the sort or the pagination', () => {
    const filters = { ...emptyFilters(), search: 'x', sort: 'due_at', page: 4, status: ['declared'], overdue: true };

    expect(countActiveFilters(filters)).toBe(2);
    expect(countActiveFilters(emptyFilters())).toBe(0);
  });
});