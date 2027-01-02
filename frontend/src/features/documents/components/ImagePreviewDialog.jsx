import { useEffect, useState } from 'react';
import { Alert, Box, Button, CircularProgress, Dialog, DialogActions, DialogContent, DialogTitle } from '@mui/material';
import { fetchDocumentBlob } from '../documentsClient';

/** Aperçu d'une image : le fichier est récupéré avec la session, puis affiché depuis une URL temporaire. */
export default function ImagePreviewDialog({ item, onClose }) {
  const [state, setState] = useState({ url: null, error: null });

  useEffect(() => {
    let objectUrl = null;
    let cancelled = false;

    fetchDocumentBlob(item)
      .then((blob) => {
        if (cancelled) return;

        objectUrl = URL.createObjectURL(blob);
        setState({ url: objectUrl, error: null });
      })
      .catch((error) => {
        if (!cancelled) setState({ url: null, error: error.message });
      });

    return () => {
      cancelled = true;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [item]);

  return (
    <Dialog open onClose={onClose} fullWidth maxWidth="md" aria-labelledby="preview-title">
      <DialogTitle id="preview-title">{item.original_name}</DialogTitle>

      <DialogContent sx={{ textAlign: 'center' }}>
        {state.error && <Alert severity="error">{state.error}</Alert>}
        {!state.url && !state.error && <CircularProgress aria-label="Chargement de l'aperçu" />}
        {state.url && <Box component="img" src={state.url} alt={item.original_name} sx={{ maxWidth: '100%', maxHeight: '70vh' }} />}
      </DialogContent>

      <DialogActions>
        <Button onClick={onClose}>Fermer</Button>
      </DialogActions>
    </Dialog>
  );
}