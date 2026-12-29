import { Chip } from '@mui/material';
import { SEVERITIES } from '../constants';

export default function SeverityChip({ severity }) {
  const config = SEVERITIES[severity] ?? { label: severity, color: 'default' };

  return <Chip size="small" variant="outlined" color={config.color} label={config.label} />;
}