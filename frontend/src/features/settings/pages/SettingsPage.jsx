import { Card, CardContent, Stack, Typography } from '@mui/material';
import PageHeader from '../../../components/PageHeader';
import { useAuth } from '../../../hooks/useAuth';
import { ROLE_LABELS } from '../../auth/roles';

function Field({ label, value }) {
  return (
    <div>
      <Typography variant="caption" color="text.secondary">
        {label}
      </Typography>
      <Typography>{value}</Typography>
    </div>
  );
}

export default function SettingsPage() {
  const { user } = useAuth();

  return (
    <>
      <PageHeader title="Paramètres" subtitle="Votre profil" />
      <Card sx={{ maxWidth: 520 }}>
        <CardContent>
          <Stack spacing={2}>
            <Field label="Nom" value={user.full_name} />
            <Field label="Adresse email" value={user.email} />
            <Field label="Rôle" value={ROLE_LABELS[user.role]} />
            {user.expert && <Field label="Numéro d'inscription" value={user.expert.registration_number} />}
          </Stack>
        </CardContent>
      </Card>
    </>
  );
}