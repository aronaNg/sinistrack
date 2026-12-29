import { Chip } from '@mui/material';
import { CLAIM_STATUSES } from '../constants';

export default function StatusChip({ status, label }) {
  const config = CLAIM_STATUSES[status] ?? { label: label ?? status, color: 'default' };

  return (
    <Chip
      size="small"
      color={config.color}
      variant={config.color === 'default' ? 'outlined' : 'filled'}
      label={config.label}
    />
  );
}