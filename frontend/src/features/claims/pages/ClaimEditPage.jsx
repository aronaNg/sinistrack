import { useDispatch } from 'react-redux';
import { Link as RouterLink, useNavigate, useParams } from 'react-router-dom';
import { Alert, Button, LinearProgress } from '@mui/material';
import PageHeader from '../../../components/PageHeader';
import { showToast } from '../../ui/uiSlice';
import { useGetClaimQuery, useUpdateClaimMutation } from '../claimsApi';
import ClaimForm from '../components/ClaimForm';
import { FINAL_STATUSES } from '../constants';

export default function ClaimEditPage() {
  const { id } = useParams();
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { data: claim, error, isLoading } = useGetClaimQuery(id);
  const [updateClaim] = useUpdateClaimMutation();

  if (isLoading) return <LinearProgress />;

  if (error) {
    return (
      <Alert
        severity="error"
        action={
          <Button color="inherit" size="small" component={RouterLink} to="/claims">
            Retour à la liste
          </Button>
        }
      >
        {error.status === 403 ? "Vous n'avez pas accès à ce dossier." : error.message}
      </Alert>
    );
  }

  const handleSubmit = async (payload) => {
    await updateClaim({ id: claim.id, ...payload }).unwrap();

    dispatch(showToast({ severity: 'success', message: `Sinistre ${claim.claim_number} mis à jour.` }));
    navigate(`/claims/${claim.id}`);
  };

  return (
    <>
      <PageHeader title={`Modifier ${claim.claim_number}`} />

      {FINAL_STATUSES.includes(claim.status) ? (
        <Alert severity="info">Un dossier clôturé ou annulé ne peut plus être modifié.</Alert>
      ) : (
        <ClaimForm mode="edit" claim={claim} onSubmit={handleSubmit} submitLabel="Enregistrer" />
      )}
    </>
  );
}