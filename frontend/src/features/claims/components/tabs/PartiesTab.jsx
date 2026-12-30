import { Link as RouterLink } from 'react-router-dom';
import { Box, Button, Card, CardContent, Link, Skeleton, Typography } from '@mui/material';
import InfoItem from '../../../../components/InfoItem';
import { useAuth } from '../../../../hooks/useAuth';
import { formatKilometers } from '../../../../utils/format';
import { STAFF_ROLES } from '../../../auth/roles';
import { useGetClientQuery } from '../../../clients/clientsApi';

const GRID = { display: 'grid', gap: 2.5, gridTemplateColumns: { xs: '1fr', sm: '1fr 1fr' } };
const COLUMNS = { display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', md: '1fr 1fr' } };

const Pending = ({ loading, children }) => (loading ? <Skeleton width={140} /> : children);

export default function PartiesTab({ claim }) {
  const { hasRole } = useAuth();
  const isStaff = hasRole(...STAFF_ROLES);

  // Les coordonnées complètes viennent de la fiche client, réservée au staff : l'expert voit l'essentiel
  const { data: client, isLoading } = useGetClientQuery(claim.client.id, { skip: !isStaff });
  const vehicle = client?.vehicles?.find((candidate) => candidate.id === claim.vehicle.id);
  const loading = isStaff && isLoading;

  const phone = client?.phone ?? claim.client.phone;
  const address = client ? [client.address, [client.postal_code, client.city].filter(Boolean).join(' ')].filter(Boolean).join(', ') : null;

  return (
    <Box sx={COLUMNS}>
      <Card>
        <CardContent>
          <Typography variant="subtitle1" sx={{ fontWeight: 600, mb: 2 }}>
            Assuré
          </Typography>

          <Box sx={GRID}>
            <InfoItem label="Nom">{claim.client.full_name}</InfoItem>
            <InfoItem label="Numéro client">{claim.client.client_number}</InfoItem>
            <InfoItem label="Téléphone">
              {phone ? <Link href={`tel:${phone.replace(/\s/g, '')}`}>{phone}</Link> : null}
            </InfoItem>
            {isStaff && (
              <>
                <InfoItem label="Adresse email">
                  <Pending loading={loading}>
                    {client?.email ? <Link href={`mailto:${client.email}`}>{client.email}</Link> : null}
                  </Pending>
                </InfoItem>
                <InfoItem label="Adresse">
                  <Pending loading={loading}>{address}</Pending>
                </InfoItem>
              </>
            )}
          </Box>

          {isStaff && (
            <Button component={RouterLink} to={`/clients/${claim.client.id}`} size="small" sx={{ mt: 2 }}>
              Voir la fiche client
            </Button>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardContent>
          <Typography variant="subtitle1" sx={{ fontWeight: 600, mb: 2 }}>
            Véhicule
          </Typography>

          <Box sx={GRID}>
            <InfoItem label="Immatriculation">{claim.vehicle.registration_number}</InfoItem>
            <InfoItem label="Marque et modèle">{`${claim.vehicle.brand} ${claim.vehicle.model}`}</InfoItem>
            <InfoItem label="Année">{claim.vehicle.year}</InfoItem>
            {isStaff && (
              <>
                <InfoItem label="Numéro de série (VIN)">
                  <Pending loading={loading}>{vehicle?.vin}</Pending>
                </InfoItem>
                <InfoItem label="Kilométrage">
                  <Pending loading={loading}>{vehicle ? formatKilometers(vehicle.mileage) : null}</Pending>
                </InfoItem>
              </>
            )}
          </Box>
        </CardContent>
      </Card>
    </Box>
  );
}