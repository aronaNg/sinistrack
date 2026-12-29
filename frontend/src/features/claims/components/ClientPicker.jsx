import { useState } from 'react';
import { Autocomplete, TextField, Typography } from '@mui/material';
import { useDebouncedValue } from '../../../hooks/useDebouncedValue';
import { useSearchClientsQuery } from '../../clients/clientsApi';

const MIN_CHARACTERS = 2;

/** Sélection d'un client par recherche côté serveur (nom, numéro, immatriculation, ville…). */
export default function ClientPicker({ value, onChange, error, helperText }) {
  const [input, setInput] = useState('');
  const term = useDebouncedValue(input.trim(), 350);
  const enabled = term.length >= MIN_CHARACTERS;

  const { data, isFetching } = useSearchClientsQuery(term, { skip: !enabled });
  const options = enabled ? (data?.data ?? []) : [];

  return (
    <Autocomplete
      value={value}
      options={options}
      loading={isFetching}
      // Le filtrage est fait par le serveur
      filterOptions={(candidates) => candidates}
      isOptionEqualToValue={(option, selected) => option.id === selected.id}
      getOptionLabel={(option) => `${option.full_name} — ${option.client_number}`}
      onChange={(_event, next) => onChange(next)}
      onInputChange={(_event, text, reason) => {
        if (reason === 'input') setInput(text);
      }}
      noOptionsText={input.trim().length < MIN_CHARACTERS ? 'Saisissez au moins 2 caractères' : 'Aucun client trouvé'}
      loadingText="Recherche…"
      renderOption={(props, option) => {
        const { key, ...rest } = props;

        return (
          <li key={key} {...rest}>
            <div>
              <Typography variant="body2">
                {option.full_name} — {option.client_number}
              </Typography>
              <Typography variant="caption" color="text.secondary">
                {[option.postal_code, option.city].filter(Boolean).join(' ') || 'Adresse non renseignée'}
              </Typography>
            </div>
          </li>
        );
      }}
      renderInput={(params) => (
        <TextField {...params} required label="Client" error={error} helperText={helperText} />
      )}
    />
  );
}