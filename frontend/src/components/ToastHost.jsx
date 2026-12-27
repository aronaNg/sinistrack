import { useDispatch, useSelector } from 'react-redux';
import { Alert, Snackbar } from '@mui/material';
import { hideToast, selectToast } from '../features/ui/uiSlice';

export default function ToastHost() {
  const dispatch = useDispatch();
  const toast = useSelector(selectToast);

  if (!toast) return null;

  const handleClose = (_event, reason) => {
    if (reason !== 'clickaway') dispatch(hideToast());
  };

  return (
    <Snackbar key={toast.id} open autoHideDuration={5000} onClose={handleClose} anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}>
      <Alert severity={toast.severity} variant="filled" onClose={handleClose}>
        {toast.message}
      </Alert>
    </Snackbar>
  );
}