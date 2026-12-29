import { useDispatch } from 'react-redux';
import { useNavigate } from 'react-router-dom';
import PageHeader from '../../../components/PageHeader';
import { showToast } from '../../ui/uiSlice';
import { useCreateClaimMutation } from '../claimsApi';
import ClaimForm from '../components/ClaimForm';

export default function ClaimCreatePage() {
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const [createClaim] = useCreateClaimMutation();

  // Une erreur remonte au formulaire, qui l'affiche sous les champs concernés
  const handleSubmit = async (payload) => {
    const claim = await createClaim(payload).unwrap();

    dispatch(showToast({ severity: 'success', message: `Sinistre ${claim.claim_number} déclaré.` }));
    navigate(`/claims/${claim.id}`, { replace: true });
  };

  return (
    <>
      <PageHeader title="Déclarer un sinistre" subtitle="Le numéro de dossier est attribué automatiquement." />
      <ClaimForm mode="create" onSubmit={handleSubmit} submitLabel="Déclarer le sinistre" />
    </>
  );
}