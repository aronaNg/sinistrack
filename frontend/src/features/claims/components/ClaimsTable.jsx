import { Link as RouterLink, useNavigate } from 'react-router-dom';
import {
  Chip,
  Link,
  Skeleton,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  TableSortLabel,
  Typography,
} from '@mui/material';
import ScheduleOutlined from '@mui/icons-material/ScheduleOutlined';
import { formatDate, formatMoney } from '../../../utils/format';
import SeverityChip from './SeverityChip';
import StatusChip from './StatusChip';

const COLUMNS = [
  { id: 'claim_number', label: 'N° dossier', sortable: true },
  { id: 'declaration_date', label: 'Déclaré le', sortable: true },
  { id: 'incident_date', label: 'Sinistre le', sortable: true },
  { id: 'client', label: 'Client' },
  { id: 'vehicle', label: 'Véhicule' },
  { id: 'status', label: 'Statut', sortable: true },
  { id: 'severity', label: 'Gravité' },
  { id: 'due_at', label: 'Échéance', sortable: true },
  { id: 'estimated_amount', label: 'Montant estimé', sortable: true, align: 'right' },
  { id: 'manager', label: 'Gestionnaire', staffOnly: true },
];

function TwoLines({ primary, secondary }) {
  return (
    <>
      <Typography variant="body2">{primary ?? '—'}</Typography>
      {secondary && (
        <Typography variant="caption" color="text.secondary">
          {secondary}
        </Typography>
      )}
    </>
  );
}

export default function ClaimsTable({ claims, loading, sort, direction, onSort, showManager }) {
  const navigate = useNavigate();
  const columns = COLUMNS.filter((column) => showManager || !column.staffOnly);

  return (
    <TableContainer>
      <Table size="small" aria-label="Liste des sinistres">
        <TableHead>
          <TableRow>
            {columns.map((column) => (
              <TableCell
                key={column.id}
                align={column.align}
                sortDirection={column.sortable && sort === column.id ? direction : false}
                sx={{ whiteSpace: 'nowrap', fontWeight: 600 }}
              >
                {column.sortable ? (
                  <TableSortLabel
                    active={sort === column.id}
                    direction={sort === column.id ? direction : 'asc'}
                    onClick={() => onSort(column.id)}
                  >
                    {column.label}
                  </TableSortLabel>
                ) : (
                  column.label
                )}
              </TableCell>
            ))}
          </TableRow>
        </TableHead>

        <TableBody>
          {loading &&
            Array.from({ length: 6 }, (_, row) => (
              <TableRow key={`skeleton-${row}`}>
                {columns.map((column) => (
                  <TableCell key={column.id}>
                    <Skeleton />
                  </TableCell>
                ))}
              </TableRow>
            ))}

          {!loading &&
            claims.map((claim) => (
              <TableRow key={claim.id} hover sx={{ cursor: 'pointer' }} onClick={() => navigate(`/claims/${claim.id}`)}>
                <TableCell sx={{ whiteSpace: 'nowrap' }}>
                  <Link
                    component={RouterLink}
                    to={`/claims/${claim.id}`}
                    underline="hover"
                    sx={{ fontWeight: 600 }}
                    onClick={(event) => event.stopPropagation()}
                  >
                    {claim.claim_number}
                  </Link>
                </TableCell>
                <TableCell>{formatDate(claim.declaration_date)}</TableCell>
                <TableCell>{formatDate(claim.incident_date)}</TableCell>
                <TableCell>
                  <TwoLines primary={claim.client?.full_name} secondary={claim.client?.client_number} />
                </TableCell>
                <TableCell>
                  <TwoLines
                    primary={claim.vehicle?.registration_number}
                    secondary={claim.vehicle ? `${claim.vehicle.brand} ${claim.vehicle.model}` : null}
                  />
                </TableCell>
                <TableCell>
                  <StatusChip status={claim.status} label={claim.status_label} />
                </TableCell>
                <TableCell>
                  <SeverityChip severity={claim.severity} />
                </TableCell>
                <TableCell sx={{ whiteSpace: 'nowrap' }}>
                  {formatDate(claim.due_at)}
                  {claim.is_overdue && (
                    <Chip
                      size="small"
                      color="error"
                      icon={<ScheduleOutlined />}
                      label="En retard"
                      sx={{ ml: 1 }}
                    />
                  )}
                </TableCell>
                <TableCell align="right" sx={{ whiteSpace: 'nowrap' }}>
                  {formatMoney(claim.estimated_amount)}
                </TableCell>
                {showManager && <TableCell>{claim.manager?.full_name ?? '—'}</TableCell>}
              </TableRow>
            ))}
        </TableBody>
      </Table>
    </TableContainer>
  );
}