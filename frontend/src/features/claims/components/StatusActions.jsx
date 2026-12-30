import { useState } from 'react';
import { useDispatch } from 'react-redux';
import { Button } from '@mui/material';
import { showToast } from '../../ui/uiSlice';
import { useChangeClaimStatusMutation } from '../claimsApi';
import StatusDialog from './StatusDialog';

/** Un bouton par transition proposée par le backend (`available_transitions`), l'annulation en dernier. */
export default function StatusActions({ claim }) {
  const dispatch = useDispatch();
  const [changeStatus] = useChangeClaimStatusMutation();
  const [selected, setSelected] = useState(null);

  const transitions = [...(claim.available_transitions ?? [])].sort(
    (a, b) => Number(a.status === 'cancelled') - Number(b.status === 'cancelled'),
  );

  if (transitions.length === 0) return null;

  const handleConfirm = async (reason) => {
    await changeStatus({ id: claim.id, status: selected.status, reason }).unwrap();

    dispatch(showToast({ severity: 'success', message: `Statut mis à jour : ${selected.label}.` }));
    setSelected(null);
  };

  return (
    <>
      {transitions.map((transition) =>
        transition.status === 'cancelled' ? (
          <Button key={transition.status} color="error" variant="outlined" onClick={() => setSelected(transition)}>
            Annuler le dossier
          </Button>
        ) : (
          <Button key={transition.status} variant="contained" onClick={() => setSelected(transition)}>
            {`Passer en « ${transition.label} »`}
          </Button>
        ),
      )}

      {selected && (
        <StatusDialog
          key={selected.status}
          transition={selected}
          onClose={() => setSelected(null)}
          onConfirm={handleConfirm}
        />
      )}
    </>
  );
}