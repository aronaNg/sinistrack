import { Box, Typography } from '@mui/material';

/** Couple libellé / valeur des fiches de consultation. */
export default function InfoItem({ label, children }) {
  return (
    <Box>
      <Typography variant="caption" color="text.secondary" component="div">
        {label}
      </Typography>
      <Typography component="div">{children || '—'}</Typography>
    </Box>
  );
}