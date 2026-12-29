export const DEFAULT_PER_PAGE = 15;
export const DEFAULT_SORT = 'declaration_date';

const MAX_PER_PAGE = 100;

const TEXT_KEYS = [
  'insurer_id', 'expert_id', 'incident_type', 'severity', 'incident_from', 'incident_to', 'sort', 'direction',
];

export const emptyFilters = () => ({
  search: '',
  status: [],
  insurer_id: '',
  expert_id: '',
  incident_type: '',
  severity: '',
  incident_from: '',
  incident_to: '',
  overdue: false,
  archived: false,
  sort: '',
  direction: '',
  page: 1,
  per_page: DEFAULT_PER_PAGE,
});

function positiveInt(value, fallback) {
  const number = Number.parseInt(value ?? '', 10);

  return Number.isInteger(number) && number > 0 ? number : fallback;
}

/** Adresse → filtres (valeurs inconnues ou absurdes ramenées aux valeurs par défaut). */
export function parseFilters(params) {
  const filters = emptyFilters();

  filters.search = params.get('search') ?? '';
  filters.status = params.getAll('status');
  TEXT_KEYS.forEach((key) => {
    filters[key] = params.get(key) ?? '';
  });
  filters.overdue = params.get('overdue') === '1';
  filters.archived = params.get('archived') === '1';
  filters.page = positiveInt(params.get('page'), 1);
  filters.per_page = Math.min(positiveInt(params.get('per_page'), DEFAULT_PER_PAGE), MAX_PER_PAGE);

  return filters;
}

/** Filtres → adresse : les valeurs par défaut sont omises pour garder des liens courts. */
export function toSearchParams(filters) {
  const params = new URLSearchParams();

  if (filters.search) params.set('search', filters.search);
  filters.status.forEach((status) => params.append('status', status));
  TEXT_KEYS.forEach((key) => {
    if (filters[key]) params.set(key, filters[key]);
  });
  if (filters.overdue) params.set('overdue', '1');
  if (filters.archived) params.set('archived', '1');
  if (filters.page > 1) params.set('page', String(filters.page));
  if (filters.per_page !== DEFAULT_PER_PAGE) params.set('per_page', String(filters.per_page));

  return params;
}

/** Filtres → paramètres de `GET /claims`. */
export function toApiParams(filters) {
  const params = { page: filters.page, per_page: filters.per_page };

  if (filters.search.trim()) params.search = filters.search.trim();
  if (filters.status.length > 0) params.status = filters.status;
  TEXT_KEYS.forEach((key) => {
    if (filters[key]) params[key] = filters[key];
  });
  if (filters.overdue) params.overdue = 1;
  if (filters.archived) params.archived = 1;

  return params;
}

/** Tri réellement appliqué : sans choix explicite, le backend trie par date de déclaration, du plus récent au plus ancien. */
export function effectiveSort(filters) {
  return {
    sort: filters.sort || DEFAULT_SORT,
    direction: filters.direction || (filters.sort ? 'asc' : 'desc'),
  };
}

export function countActiveFilters(filters) {
  return [
    filters.status.length > 0,
    filters.insurer_id,
    filters.expert_id,
    filters.incident_type,
    filters.severity,
    filters.incident_from,
    filters.incident_to,
    filters.overdue,
    filters.archived,
  ].filter(Boolean).length;
}