import { Alert, Box, Card, CardContent, Chip, Skeleton, Stack, Typography } from '@mui/material';
import { useAuth } from '../../../../hooks/useAuth';
import { formatDateTime } from '../../../../utils/format';
import { HANDLER_ROLES, ROLES, ROLE_LABELS, STAFF_ROLES } from '../../../auth/roles';
import { useGetClaimHistoryQuery, useGetClaimNotesQuery } from '../../claimsApi';
import NoteForm from '../NoteForm';
import StatusChip from '../StatusChip';

function StatusHistory({ claimId }) {
  const { data: history = [], isLoading, error } = useGetClaimHistoryQuery(claimId);

  if (isLoading) return <Skeleton variant="rounded" height={120} />;
  if (error) return <Alert severity="error">{error.message}</Alert>;

  // Le plus récent en premier
  const entries = [...history].reverse();

  return (
    <Stack spacing={2.5} sx={{ borderLeft: 2, borderColor: 'divider', pl: 2 }}>
      {entries.map((entry) => (
        <Box key={entry.id}>
          <Stack direction="row" spacing={1} useFlexGap sx={{ alignItems: 'center', flexWrap: 'wrap' }}>
            <StatusChip status={entry.new_status.value} label={entry.new_status.label} />
            <Typography variant="caption" color="text.secondary">
              {entry.previous_status ? `depuis « ${entry.previous_status.label} »` : 'Déclaration du dossier'}
            </Typography>
          </Stack>
          {entry.reason && (
            <Typography variant="body2" sx={{ fontStyle: 'italic', mt: 0.5 }}>
              « {entry.reason} »
            </Typography>
          )}
          <Typography variant="caption" color="text.secondary">
            {entry.author?.full_name ?? 'Système'} · {formatDateTime(entry.created_at)}
          </Typography>
        </Box>
      ))}
    </Stack>
  );
}

function NotesPanel({ claim, canWrite, canChooseVisibility }) {
  const { data: notes = [], isLoading, error } = useGetClaimNotesQuery(claim.id);

  return (
    <Stack spacing={2}>
      {isLoading && <Skeleton variant="rounded" height={120} />}
      {error && <Alert severity="error">{error.message}</Alert>}
      {!isLoading && !error && notes.length === 0 && (
        <Typography color="text.secondary">Aucun commentaire pour le moment.</Typography>
      )}

      {notes.map((note) => (
        <Box key={note.id} sx={{ p: 1.5, borderRadius: 2, bgcolor: 'action.hover' }}>
          <Stack direction="row" spacing={1} useFlexGap sx={{ alignItems: 'center', flexWrap: 'wrap', mb: 0.5 }}>
            <Typography variant="subtitle2">{note.author?.full_name}</Typography>
            {note.author?.role && (
              <Typography variant="caption" color="text.secondary">
                {ROLE_LABELS[note.author.role]}
              </Typography>
            )}
            {note.is_internal && <Chip size="small" color="warning" variant="outlined" label="Interne" />}
          </Stack>
          <Typography variant="body2" sx={{ whiteSpace: 'pre-wrap' }}>
            {note.content}
          </Typography>
          <Typography variant="caption" color="text.secondary">
            {formatDateTime(note.created_at)}
          </Typography>
        </Box>
      ))}

      {canWrite && <NoteForm claimId={claim.id} canChooseVisibility={canChooseVisibility} />}
    </Stack>
  );
}

export default function HistoryTab({ claim }) {
  const { hasRole } = useAuth();
  const isStaff = hasRole(...STAFF_ROLES);
  // Le superviseur lit sans écrire ; l'expert n'écrit que des notes visibles par tous
  const canWrite = hasRole(...HANDLER_ROLES, ROLES.EXPERT);
  const canChooseVisibility = hasRole(...HANDLER_ROLES);

  return (
    <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', md: isStaff ? '1fr 1fr' : '1fr' } }}>
      {isStaff && (
        <Card>
          <CardContent>
            <Typography variant="subtitle1" component="h2" sx={{ fontWeight: 600, mb: 2 }}>
              Historique des statuts
            </Typography>
            <StatusHistory claimId={claim.id} />
          </CardContent>
        </Card>
      )}

      <Card>
        <CardContent>
          <Typography variant="subtitle1" component="h2" sx={{ fontWeight: 600, mb: 2 }}>
            Commentaires
          </Typography>
          <NotesPanel claim={claim} canWrite={canWrite} canChooseVisibility={canChooseVisibility} />
        </CardContent>
      </Card>
    </Box>
  );
}