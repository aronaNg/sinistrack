import { useCallback, useMemo } from 'react';
import { useSearchParams } from 'react-router-dom';
import { parseFilters, toSearchParams } from './filters';

/** Les filtres vivent dans l'adresse : rechargement, retour arrière et partage de lien fonctionnent. */
export function useClaimFilters() {
  const [searchParams, setSearchParams] = useSearchParams();
  const filters = useMemo(() => parseFilters(searchParams), [searchParams]);

  const update = useCallback(
    (partial) => {
      setSearchParams(
        (previous) => {
          const next = { ...parseFilters(previous), ...partial };

          // Modifier un filtre ramène à la première page, sauf si la page est demandée explicitement
          if (!('page' in partial)) next.page = 1;

          return toSearchParams(next);
        },
        { replace: true },
      );
    },
    [setSearchParams],
  );

  const reset = useCallback(() => setSearchParams(new URLSearchParams(), { replace: true }), [setSearchParams]);

  return { filters, update, reset };
}