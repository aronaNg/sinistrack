import { Alert, Skeleton, Stack, Typography } from '@mui/material';
import { useAuth } from '../../../../hooks/useAuth';
import DocumentList from '../../../documents/components/DocumentList';
import DocumentUpload from '../../../documents/components/DocumentUpload';
import { categoryOptionsFor } from '../../../documents/constants';
import { useGetDocumentsQuery } from '../../../documents/documentsApi';
import { canUploadDocument } from '../../../documents/permissions';
import { FINAL_STATUSES } from '../../constants';

export default function DocumentsTab({ claim }) {
  const { user } = useAuth();
  const { data: documents = [], isLoading, error } = useGetDocumentsQuery(claim.id);

  return (
    <Stack spacing={2}>
      {canUploadDocument(user, claim) && (
        <DocumentUpload claimId={claim.id} categories={categoryOptionsFor(user.role)} />
      )}
      {FINAL_STATUSES.includes(claim.status) && (
        <Alert severity="info">Les documents d'un dossier clôturé ou annulé sont figés : aucun ajout ni suppression.</Alert>
      )}

      {isLoading && <Skeleton variant="rounded" height={120} />}
      {error && <Alert severity="error">{error.message}</Alert>}
      {!isLoading && !error && documents.length === 0 && (
        <Typography color="text.secondary">Aucun document pour le moment.</Typography>
      )}
      {documents.length > 0 && <DocumentList documents={documents} claim={claim} />}
    </Stack>
  );
}