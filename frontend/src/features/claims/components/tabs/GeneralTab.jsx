import { useState } from 'react';
import { Alert, Box, Button, Card, CardContent, Stack, Typography } from '@mui/material';
import { useAuth } from '../../../../hooks/useAuth';
import InfoItem from '../../../../components/InfoItem';
import { formatDate, formatDateTime, formatMoney } from '../../../../utils/format';
import { ROLES } from '../../../auth/roles';
import { FINAL_STATUSES, INCIDENT_TYPES } from '../../constants';
import ManagerDialog from '../ManagerDialog';
import SeverityChip from '../SeverityChip';
import StatusChip from '../StatusChip';

const GRID = { display: 'grid', gap: 2.5, gridTemplateColumns: { xs: '1fr', sm: '1fr 1fr', lg: 'repeat(3, 1fr)' } };

export default function GeneralTab({ claim }) {
  const { hasRole } = useAuth();
  const [changingManager, setChangingManager] = useState(false);

  const canChangeManager = hasRole(ROLES.ADMIN) && !FINAL_STATUSES.includes(claim.status);

  return (
    <Stack spacing={2}>
      {claim.is_overdue && (
        <Alert severity="warning">
          Ce dossier est en retard : l'échéance du {formatDate(claim.due_at)} est dépassée.
        </Alert>
      )}

      <Card>
        <CardContent>
          <Box sx={GRID}>
            <InfoItem label="Statut">
              <StatusChip status={claim.status} label={claim.status_label} />
            </InfoItem>
            <InfoItem label="Type de sinistre">{INCIDENT_TYPES[claim.incident_type] ?? claim.incident_type}</InfoItem>
            <InfoItem label="Gravité">
              <SeverityChip severity={claim.severity} />
            </InfoItem>

            <InfoItem label="Date et heure du sinistre">{formatDateTime(claim.incident_date)}</InfoItem>
            <InfoItem label="Lieu du sinistre">{claim.incident_location}</InfoItem>
            <InfoItem label="Déclaré le">{formatDateTime(claim.declaration_date)}</InfoItem>

            <InfoItem label="Échéance de traitement">{claim.due_at ? formatDateTime(claim.due_at) : null}</InfoItem>
            <InfoItem label="Montant estimé">{formatMoney(claim.estimated_amount)}</InfoItem>
            <InfoItem label="Assureur">
              {claim.insurer ? `${claim.insurer.name} (${claim.insurer.code})` : null}
            </InfoItem>

            <InfoItem label="Numéro de police">{claim.policy_number}</InfoItem>
            <InfoItem label="Gestionnaire">
              <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                <span>{claim.manager?.full_name ?? '—'}</span>
                {canChangeManager && (
                  <Button size="small" onClick={() => setChangingManager(true)}>
                    Changer
                  </Button>
                )}
              </Stack>
            </InfoItem>
            {claim.closed_at && <InfoItem label="Clôturé le">{formatDateTime(claim.closed_at)}</InfoItem>}
            {claim.archived_at && <InfoItem label="Archivé le">{formatDateTime(claim.archived_at)}</InfoItem>}
          </Box>
        </CardContent>
      </Card>

      <Card>
        <CardContent>
          <Typography variant="subtitle1" sx={{ fontWeight: 600, mb: 1 }}>
            Description
          </Typography>
          <Typography sx={{ whiteSpace: 'pre-wrap' }}>{claim.description}</Typography>
        </CardContent>
      </Card>

      {changingManager && <ManagerDialog claim={claim} onClose={() => setChangingManager(false)} />}
    </Stack>
  );
}