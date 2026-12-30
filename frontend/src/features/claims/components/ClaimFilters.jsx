import {
  Box,
  Button,
  Checkbox,
  FormControlLabel,
  ListItemText,
  MenuItem,
  Stack,
  Switch,
  TextField,
} from '@mui/material';
import { useGetExpertsQuery } from '../../experts/expertsApi';
import { useGetInsurersQuery } from '../../insurers/insurersApi';
import { INCIDENT_TYPE_OPTIONS, SEVERITY_OPTIONS, STATUS_OPTIONS, CLAIM_STATUSES } from '../constants';

const ANY = <em>Tous</em>;

function SelectFilter({ label, value, onChange, options }) {
  return (
    <TextField select fullWidth size="small" label={label} value={value} onChange={(event) => onChange(event.target.value)}>
      <MenuItem value="">{ANY}</MenuItem>
      {options.map((option) => (
        <MenuItem key={option.value} value={option.value}>
          {option.label}
        </MenuItem>
      ))}
    </TextField>
  );
}

export default function ClaimFilters({ filters, onChange, onReset, isStaff }) {
  // Réservés au staff : un expert n'a pas le droit d'interroger ces endpoints
  const { data: insurers = [] } = useGetInsurersQuery(undefined, { skip: !isStaff });
  const { data: experts = [] } = useGetExpertsQuery(undefined, { skip: !isStaff });

  const expertOptions = experts.map((expert) => ({
    value: String(expert.id),
    label: expert.user?.full_name ?? expert.registration_number,
  }));

  return (
    <Box sx={{ pt: 2 }}>
      <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: '1fr 1fr', lg: 'repeat(4, 1fr)' } }}>
        <TextField
          select
          fullWidth
          size="small"
          label="Statut"
          value={filters.status}
          onChange={(event) => {
            const { value } = event.target;
            onChange({ status: typeof value === 'string' ? value.split(',') : value });
          }}
          slotProps={{
            select: {
              multiple: true,
              renderValue: (selected) => selected.map((status) => CLAIM_STATUSES[status]?.label ?? status).join(', '),
            },
          }}
        >
          {STATUS_OPTIONS.map((option) => (
            <MenuItem key={option.value} value={option.value}>
              <Checkbox checked={filters.status.includes(option.value)} size="small" />
              <ListItemText primary={option.label} />
            </MenuItem>
          ))}
        </TextField>

        {isStaff && (
          <SelectFilter
            label="Assureur"
            value={filters.insurer_id}
            onChange={(value) => onChange({ insurer_id: value })}
            options={insurers.map((insurer) => ({ value: String(insurer.id), label: insurer.name }))}
          />
        )}
        {isStaff && (
          <SelectFilter
            label="Expert"
            value={filters.expert_id}
            onChange={(value) => onChange({ expert_id: value })}
            options={expertOptions}
          />
        )}

        <SelectFilter
          label="Type de sinistre"
          value={filters.incident_type}
          onChange={(value) => onChange({ incident_type: value })}
          options={INCIDENT_TYPE_OPTIONS}
        />
        <SelectFilter
          label="Gravité"
          value={filters.severity}
          onChange={(value) => onChange({ severity: value })}
          options={SEVERITY_OPTIONS}
        />
        <TextField
          fullWidth
          size="small"
          type="date"
          label="Sinistre à partir du"
          value={filters.incident_from}
          onChange={(event) => onChange({ incident_from: event.target.value })}
          slotProps={{ inputLabel: { shrink: true } }}
        />
        <TextField
          fullWidth
          size="small"
          type="date"
          label="Sinistre jusqu'au"
          value={filters.incident_to}
          onChange={(event) => onChange({ incident_to: event.target.value })}
          slotProps={{ inputLabel: { shrink: true } }}
        />
      </Box>

      <Stack direction="row" spacing={3} useFlexGap sx={{ mt: 1.5, alignItems: 'center', flexWrap: 'wrap' }}>
        <FormControlLabel
          control={<Switch checked={filters.overdue} onChange={(event) => onChange({ overdue: event.target.checked })} />}
          label="En retard uniquement"
        />
        <FormControlLabel
          control={<Switch checked={filters.archived} onChange={(event) => onChange({ archived: event.target.checked })} />}
          label="Dossiers archivés"
        />
        <Button onClick={onReset} sx={{ ml: 'auto' }}>
          Réinitialiser
        </Button>
      </Stack>
    </Box>
  );
}