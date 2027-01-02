import { Chip } from '@mui/material';

export default function StatusBadge({ statuses, status }) {
  const config = statuses[status] ?? { label: status, color: 'default' };

  return (
    <Chip
      size="small"
      color={config.color}
      variant={config.color === 'default' ? 'outlined' : 'filled'}
      label={config.label}
    />
  );
}