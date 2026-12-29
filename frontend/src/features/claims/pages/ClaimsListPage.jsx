import { useEffect, useRef, useState } from 'react';
import { Link as RouterLink } from 'react-router-dom';
import {
  Alert,
  Badge,
  Button,
  Card,
  Collapse,
  InputAdornment,
  LinearProgress,
  Stack,
  TablePagination,
  TextField,
  Typography,
} from '@mui/material';
import AddIcon from '@mui/icons-material/Add';
import FilterListIcon from '@mui/icons-material/FilterList';
import SearchIcon from '@mui/icons-material/Search';
import PageHeader from '../../../components/PageHeader';
import { useAuth } from '../../../hooks/useAuth';
import { useDebouncedValue } from '../../../hooks/useDebouncedValue';
import { HANDLER_ROLES, STAFF_ROLES } from '../../auth/roles';
import { useGetClaimsQuery } from '../claimsApi';
import ClaimFilters from '../components/ClaimFilters';
import ClaimsTable from '../components/ClaimsTable';
import { countActiveFilters, effectiveSort, toApiParams } from '../filters';
import { useClaimFilters } from '../useClaimFilters';

const PAGE_LABELS = { first: 'Première page', last: 'Dernière page', next: 'Page suivante', previous: 'Page précédente' };

export default function ClaimsListPage() {
  const { hasRole } = useAuth();
  const isStaff = hasRole(...STAFF_ROLES);
  const canCreate = hasRole(...HANDLER_ROLES);

  const { filters, update, reset } = useClaimFilters();
  const [showFilters, setShowFilters] = useState(false);

  // La saisie est locale ; l'adresse (donc la requête) n'est mise à jour qu'après une pause de frappe
  const [searchText, setSearchText] = useState(filters.search);
  const debouncedSearch = useDebouncedValue(searchText, 400);
  const lastPushed = useRef(filters.search);

  useEffect(() => {
    if (debouncedSearch !== lastPushed.current) {
      lastPushed.current = debouncedSearch;
      update({ search: debouncedSearch });
    }
  }, [debouncedSearch, update]);

  // Changement venu de l'adresse (retour arrière, réinitialisation) : on recale le champ
  useEffect(() => {
    if (filters.search !== lastPushed.current) {
      lastPushed.current = filters.search;
      setSearchText(filters.search);
    }
  }, [filters.search]);

  const { data, error, isLoading, isFetching, refetch } = useGetClaimsQuery(toApiParams(filters));
  const claims = data?.data ?? [];
  const meta = data?.meta;

  // Page devenue hors limites (filtre plus restrictif) : retour à la dernière page existante
  useEffect(() => {
    if (meta && meta.last_page >= 1 && filters.page > meta.last_page) {
      update({ page: meta.last_page });
    }
  }, [meta, filters.page, update]);

  const { sort, direction } = effectiveSort(filters);
  const activeFilters = countActiveFilters(filters);

  const handleSort = (column) => {
    update({ sort: column, direction: sort === column && direction === 'asc' ? 'desc' : 'asc' });
  };

  const handleReset = () => {
    lastPushed.current = '';
    setSearchText('');
    reset();
  };

  const title = isStaff ? 'Sinistres' : 'Mes missions';
  const subtitle = meta ? `${meta.total} dossier${meta.total > 1 ? 's' : ''}` : undefined;

  return (
    <>
      <PageHeader
        title={title}
        subtitle={subtitle}
        actions={
          canCreate && (
            <Button component={RouterLink} to="/claims/create" variant="contained" startIcon={<AddIcon />}>
              Déclarer un sinistre
            </Button>
          )
        }
      />

      <Card>
        <Stack sx={{ p: 2 }}>
          <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1.5}>
            <TextField
              fullWidth
              size="small"
              label="Rechercher un sinistre"
              placeholder="Numéro, client, immatriculation, lieu…"
              value={searchText}
              onChange={(event) => setSearchText(event.target.value)}
              slotProps={{
                input: {
                  startAdornment: (
                    <InputAdornment position="start">
                      <SearchIcon fontSize="small" />
                    </InputAdornment>
                  ),
                },
              }}
            />
            <Badge badgeContent={activeFilters} color="primary">
              <Button
                variant="outlined"
                startIcon={<FilterListIcon />}
                aria-expanded={showFilters}
                onClick={() => setShowFilters((visible) => !visible)}
                sx={{ whiteSpace: 'nowrap' }}
              >
                Filtres
              </Button>
            </Badge>
          </Stack>

          <Collapse in={showFilters} unmountOnExit>
            <ClaimFilters filters={filters} onChange={update} onReset={handleReset} isStaff={isStaff} />
          </Collapse>
        </Stack>

        {isFetching && !isLoading ? <LinearProgress /> : <div style={{ height: 4 }} />}

        {error && (
          <Alert
            severity="error"
            sx={{ m: 2 }}
            action={
              <Button color="inherit" size="small" onClick={refetch}>
                Réessayer
              </Button>
            }
          >
            {error.message}
          </Alert>
        )}

        {!error && !isLoading && claims.length === 0 && (
          <Typography color="text.secondary" align="center" sx={{ py: 6 }}>
            Aucun sinistre ne correspond à votre recherche.
          </Typography>
        )}

        {(isLoading || claims.length > 0) && (
          <ClaimsTable
            claims={claims}
            loading={isLoading}
            sort={sort}
            direction={direction}
            onSort={handleSort}
            showManager={isStaff}
          />
        )}

        {meta && meta.total > 0 && (
          <TablePagination
            component="div"
            count={meta.total}
            page={Math.max(0, Math.min(filters.page, meta.last_page) - 1)}
            rowsPerPage={filters.per_page}
            rowsPerPageOptions={[10, 15, 25, 50]}
            onPageChange={(_event, page) => update({ page: page + 1 })}
            onRowsPerPageChange={(event) => update({ per_page: Number(event.target.value) })}
            labelRowsPerPage="Lignes par page"
            labelDisplayedRows={({ from, to, count }) => `${from}–${to} sur ${count}`}
            getItemAriaLabel={(type) => PAGE_LABELS[type]}
          />
        )}
      </Card>
    </>
  );
}