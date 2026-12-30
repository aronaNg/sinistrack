import { useEffect, useState } from 'react';
import { Link as RouterLink } from 'react-router-dom';
import { useForm, useWatch } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Alert, Box, Button, Card, CardContent, Stack, TextField, Typography } from '@mui/material';
import { applyServerErrors } from '../../../api/errors';
import FormSelect from '../../../components/form/FormSelect';
import { useGetClientVehiclesQuery } from '../../clients/clientsApi';
import { useGetInsurersQuery } from '../../insurers/insurersApi';
import { toClaimPayload, toFormValues } from '../claimForm';
import { INCIDENT_TYPE_OPTIONS, SEVERITY_OPTIONS } from '../constants';
import { claimSchema } from '../schemas';
import ClientPicker from './ClientPicker';

const NO_VEHICLES = [];
const FULL_WIDTH = { gridColumn: '1 / -1' };
const GRID = { display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', md: '1fr 1fr' } };
const SHRINK = { inputLabel: { shrink: true } };

const vehicleLabel = (vehicle) =>
  `${vehicle.registration_number} — ${vehicle.brand} ${vehicle.model}${vehicle.year ? ` (${vehicle.year})` : ''}`;

/**
 * Déclaration (`mode="create"`) et modification (`mode="edit"`) d'un sinistre.
 * `onSubmit(payload)` doit rejeter avec l'erreur de l'API pour afficher les messages du serveur.
 */
export default function ClaimForm({ mode, claim, onSubmit, submitLabel }) {
  const isEdit = mode === 'edit';
  const [client, setClient] = useState(claim?.client ?? null);
  const [formError, setFormError] = useState(null);

  const { data: insurers = NO_VEHICLES } = useGetInsurersQuery();

  const {
    register,
    handleSubmit,
    control,
    setValue,
    getValues,
    setError,
    formState: { errors, isSubmitting },
  } = useForm({ resolver: zodResolver(claimSchema), defaultValues: toFormValues(claim) });

  const clientId = useWatch({ control, name: 'client_id' });
  const { data: vehicles = NO_VEHICLES, isFetching: vehiclesLoading } = useGetClientVehiclesQuery(clientId, {
    skip: isEdit || !clientId,
  });

  // Un client qui n'a qu'un véhicule : on le présélectionne
  useEffect(() => {
    if (!isEdit && vehicles.length === 1 && !getValues('vehicle_id')) {
      setValue('vehicle_id', String(vehicles[0].id), { shouldValidate: true });
    }
  }, [isEdit, vehicles, getValues, setValue]);

  const handleClientChange = (next) => {
    setClient(next);
    setValue('client_id', next ? String(next.id) : '', { shouldValidate: Boolean(next) });
    setValue('vehicle_id', '');
  };

  const submit = async (values) => {
    setFormError(null);

    try {
      await onSubmit(toClaimPayload(values, { includeClient: !isEdit }));
    } catch (error) {
      const applied = applyServerErrors(setError, error);
      setFormError(applied ? 'Corrigez les champs signalés.' : error.message);
    }
  };

  const noVehicle = Boolean(clientId) && !vehiclesLoading && vehicles.length === 0;
  // L'assureur du dossier est proposé dès l'ouverture, avant la fin du chargement de la liste complète
  const insurerOptions = insurers.map((insurer) => ({ value: String(insurer.id), label: insurer.name }));
  if (claim?.insurer && !insurerOptions.some((option) => option.value === String(claim.insurer.id))) {
    insurerOptions.unshift({ value: String(claim.insurer.id), label: claim.insurer.name });
  }
  return (
    <Box component="form" noValidate onSubmit={handleSubmit(submit)}>
      <Stack spacing={2}>
        {formError && <Alert severity="error">{formError}</Alert>}

        <Card>
          <CardContent>
            <Typography variant="subtitle1" sx={{ fontWeight: 600, mb: 2 }}>
              Assuré et véhicule
            </Typography>

            {isEdit ? (
              <Stack spacing={0.5}>
                <Typography>
                  {claim.client.full_name} — {claim.client.client_number}
                </Typography>
                <Typography color="text.secondary">
                  {claim.vehicle.registration_number} — {claim.vehicle.brand} {claim.vehicle.model}
                </Typography>
                <Typography variant="caption" color="text.secondary">
                  Le client et le véhicule ne peuvent plus être modifiés après la déclaration.
                </Typography>
              </Stack>
            ) : (
              <Box sx={GRID}>
                <ClientPicker
                  value={client}
                  onChange={handleClientChange}
                  error={Boolean(errors.client_id)}
                  helperText={errors.client_id?.message}
                />
                <FormSelect
                  control={control}
                  name="vehicle_id"
                  label="Véhicule"
                  required
                  disabled={!clientId || vehiclesLoading}
                  options={vehicles.map((vehicle) => ({ value: String(vehicle.id), label: vehicleLabel(vehicle) }))}
                  helperText={
                    noVehicle ? "Ce client n'a aucun véhicule : ajoutez-en un avant de déclarer le sinistre." : undefined
                  }
                />
              </Box>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardContent>
            <Typography variant="subtitle1" sx={{ fontWeight: 600, mb: 2 }}>
              Le sinistre
            </Typography>

            <Box sx={GRID}>
              <TextField
                label="Date et heure du sinistre"
                type="datetime-local"
                required
                slotProps={SHRINK}
                error={Boolean(errors.incident_date)}
                helperText={errors.incident_date?.message}
                {...register('incident_date')}
              />
              <TextField
                label="Lieu du sinistre"
                required
                error={Boolean(errors.incident_location)}
                helperText={errors.incident_location?.message}
                {...register('incident_location')}
              />
              <FormSelect control={control} name="incident_type" label="Type de sinistre" required options={INCIDENT_TYPE_OPTIONS} />
              <FormSelect control={control} name="severity" label="Gravité" required options={SEVERITY_OPTIONS} />
              <TextField
                label="Description"
                required
                multiline
                minRows={4}
                sx={FULL_WIDTH}
                error={Boolean(errors.description)}
                helperText={errors.description?.message}
                {...register('description')}
              />
            </Box>
          </CardContent>
        </Card>

        <Card>
          <CardContent>
            <Typography variant="subtitle1" sx={{ fontWeight: 600, mb: 2 }}>
              Gestion
            </Typography>

            <Box sx={GRID}>
              <FormSelect 
                control={control} 
                name="insurer_id" 
                label="Assureur" 
                required options={insurerOptions} 
              />
              <TextField
                label="Numéro de police"
                error={Boolean(errors.policy_number)}
                helperText={errors.policy_number?.message}
                {...register('policy_number')}
              />
              <TextField
                label="Montant estimé (€)"
                inputMode="decimal"
                error={Boolean(errors.estimated_amount)}
                helperText={errors.estimated_amount?.message}
                {...register('estimated_amount')}
              />
              <TextField
                label="Échéance de traitement"
                type="datetime-local"
                slotProps={SHRINK}
                error={Boolean(errors.due_at)}
                helperText={errors.due_at?.message ?? "Au-delà, le dossier est signalé « en retard »."}
                {...register('due_at')}
              />
            </Box>
          </CardContent>
        </Card>

        <Stack direction="row" spacing={1} sx={{ justifyContent: 'flex-end' }}>
          <Button component={RouterLink} to={isEdit ? `/claims/${claim.id}` : '/claims'}>
            Annuler
          </Button>
          <Button type="submit" variant="contained" disabled={isSubmitting}>
            {isSubmitting ? 'Enregistrement…' : submitLabel}
          </Button>
        </Stack>
      </Stack>
    </Box>
  );
}