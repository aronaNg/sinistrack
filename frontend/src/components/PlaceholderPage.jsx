import { Card, CardContent, Typography } from '@mui/material';
import PageHeader from './PageHeader';

/** Écran réservé : la route et les droits sont en place, le contenu arrive à l'étape indiquée. */
export default function PlaceholderPage({ title, step }) {
  return (
    <>
      <PageHeader title={title} />
      <Card>
        <CardContent>
          <Typography color="text.secondary">Cet écran sera construit à l'étape {step}.</Typography>
        </CardContent>
      </Card>
    </>
  );
}