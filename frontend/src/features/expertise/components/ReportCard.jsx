import { useState } from 'react';
import { useDispatch } from 'react-redux';
import { Alert, Box, Button, Card, CardContent, Stack, Typography } from '@mui/material';
import ActionDialog from '../../../components/ActionDialog';
import InfoItem from '../../../components/InfoItem';
import { useAuth } from '../../../hooks/useAuth';
import { formatDateTime, formatMoney } from '../../../utils/format';
import { HANDLER_ROLES } from '../../auth/roles';
import { showToast } from '../../ui/uiSlice';
import { REPORT_STATUSES } from '../constants';
import { useRejectReportMutation, useValidateReportMutation } from '../expertiseApi';
import { canEditReport, canReviewReport } from '../permissions';
import ReportForm from './ReportForm';
import StatusBadge from './StatusBadge';

const GRID = { display: 'grid', gap: 2.5, gridTemplateColumns: { xs: '1fr', sm: '1fr 1fr' } };

const Multiline = ({ text }) => (text ? <Box sx={{ whiteSpace: 'pre-wrap' }}>{text}</Box> : null);

export default function ReportCard({ claim, report }) {
  const dispatch = useDispatch();
  const { user, hasRole } = useAuth();
  const [editing, setEditing] = useState(false);
  const [reviewing, setReviewing] = useState(null);
  const [validateReport] = useValidateReportMutation();
  const [rejectReport] = useRejectReportMutation();

  if (editing) {
    return (
      <Card>
        <CardContent>
          <ReportForm claim={claim} report={report} onClose={() => setEditing(false)} />
        </CardContent>
      </Card>
    );
  }

  const confirmValidation = async () => {
    await validateReport({ claimId: claim.id, reportId: report.id }).unwrap();

    dispatch(showToast({ severity: 'success', message: 'Rapport validé : l\'expert a été prévenu.' }));
    setReviewing(null);
  };

  const confirmRejection = async (reason) => {
    await rejectReport({ claimId: claim.id, reportId: report.id, reason }).unwrap();

    dispatch(showToast({ severity: 'success', message: 'Rapport rejeté : l\'expert a été prévenu.' }));
    setReviewing(null);
  };

  const duration = report.repair_duration_days
    ? `${report.repair_duration_days} jour${report.repair_duration_days > 1 ? 's' : ''}`
    : null;
  const awaitingStatusChange =
    hasRole(...HANDLER_ROLES) && report.status === 'submitted' && claim.status === 'report_submitted';

  return (
    <Card>
      <CardContent>
        <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1.5} sx={{ mb: 2, justifyContent: 'space-between' }}>
          <Stack direction="row" spacing={1} useFlexGap sx={{ alignItems: 'center', flexWrap: 'wrap' }}>
            <StatusBadge statuses={REPORT_STATUSES} status={report.status} />
            <Typography variant="body2" color="text.secondary">
              {report.expert?.full_name} · {formatDateTime(report.submitted_at ?? report.created_at)}
            </Typography>
          </Stack>

          <Stack direction="row" spacing={1} useFlexGap sx={{ flexWrap: 'wrap', alignItems: 'flex-start' }}>
            {canEditReport(user, report) && (
              <Button variant="outlined" onClick={() => setEditing(true)}>
                {report.status === 'rejected' ? 'Corriger le rapport' : 'Modifier le brouillon'}
              </Button>
            )}
            {canReviewReport(user, claim, report) && (
              <>
                <Button variant="contained" onClick={() => setReviewing('validate')}>
                  Valider le rapport
                </Button>
                <Button variant="outlined" color="error" onClick={() => setReviewing('reject')}>
                  Rejeter le rapport
                </Button>
              </>
            )}
          </Stack>
        </Stack>

        <Stack spacing={2}>
          {report.status === 'rejected' && report.rejection_reason && (
            <Alert severity="error">Rapport rejeté : {report.rejection_reason}</Alert>
          )}
          {awaitingStatusChange && (
            <Alert severity="info">
              Pour valider ou rejeter ce rapport, passez d'abord le dossier en « En attente de validation » (bouton en haut de la page).
            </Alert>
          )}

          <Box sx={GRID}>
            <InfoItem label="Constats">
              <Multiline text={report.findings} />
            </InfoItem>
            <InfoItem label="Description des dommages">
              <Multiline text={report.damage_description} />
            </InfoItem>
            <InfoItem label="Estimation des réparations">{report.repair_estimate ? formatMoney(report.repair_estimate) : null}</InfoItem>
            <InfoItem label="Durée estimée">{duration}</InfoItem>
            <InfoItem label="Recommandations">
              <Multiline text={report.recommendations} />
            </InfoItem>
          </Box>

          {report.status === 'validated' && (
            <Typography variant="caption" color="text.secondary">
              Validé par {report.validated_by?.full_name ?? '—'} le {formatDateTime(report.validated_at)}
            </Typography>
          )}
        </Stack>
      </CardContent>

      {reviewing === 'validate' && (
        <ActionDialog
          title="Valider le rapport"
          description="Le rapport sera validé, l'affectation terminée et l'expert prévenu. Le dossier pourra ensuite être clôturé."
          confirmLabel="Confirmer la validation"
          onConfirm={confirmValidation}
          onClose={() => setReviewing(null)}
        />
      )}
      {reviewing === 'reject' && (
        <ActionDialog
          title="Rejeter le rapport"
          warning="Le dossier passera au statut « Rejeté » et l'expert devra corriger son rapport."
          reasonLabel="Motif du rejet"
          reasonRequired
          confirmLabel="Confirmer le rejet"
          confirmColor="error"
          onConfirm={confirmRejection}
          onClose={() => setReviewing(null)}
        />
      )}
    </Card>
  );
}