import { Link as RouterLink, useParams, useSearchParams } from 'react-router-dom';
import { Alert, Box, Button, Card, CardContent, LinearProgress, Tab, Tabs, Typography } from '@mui/material';
import ClaimHeader from '../components/ClaimHeader';
import GeneralTab from '../components/tabs/GeneralTab';
import HistoryTab from '../components/tabs/HistoryTab';
import PartiesTab from '../components/tabs/PartiesTab';
import { useGetClaimQuery } from '../claimsApi';

const TABS = [
  { key: 'info', label: 'Informations générales' },
  { key: 'parties', label: 'Véhicule et assuré' },
  { key: 'expertise', label: 'Expertises et rapports' },
  { key: 'documents', label: 'Documents' },
  { key: 'history', label: 'Historique et commentaires' },
];

const ERROR_MESSAGES = {
  403: "Vous n'avez pas accès à ce dossier.",
  404: 'Ce sinistre est introuvable.',
};

function SoonTab() {
  return (
    <Card>
      <CardContent>
        <Typography color="text.secondary">Cet onglet sera construit à l'étape 6c-2.</Typography>
      </CardContent>
    </Card>
  );
}

export default function ClaimDetailPage() {
  const { id } = useParams();
  const [params, setParams] = useSearchParams();
  const { data: claim, error, isLoading } = useGetClaimQuery(id);

  if (isLoading) return <LinearProgress />;

  if (error) {
    return (
      <Alert
        severity="error"
        action={
          <Button color="inherit" size="small" component={RouterLink} to="/claims">
            Retour à la liste
          </Button>
        }
      >
        {ERROR_MESSAGES[error.status] ?? error.message}
      </Alert>
    );
  }

  // L'onglet actif est dans l'adresse (?tab=history) : rechargement et partage de lien conservent la vue
  const requested = params.get('tab');
  const active = TABS.some((tab) => tab.key === requested) ? requested : 'info';

  const handleTabChange = (_event, key) => setParams(key === 'info' ? {} : { tab: key }, { replace: true });

  return (
    <>
      <ClaimHeader claim={claim} />

      <Tabs
        value={active}
        onChange={handleTabChange}
        variant="scrollable"
        scrollButtons="auto"
        aria-label="Sections du sinistre"
        sx={{ borderBottom: 1, borderColor: 'divider', mb: 2 }}
      >
        {TABS.map((tab) => (
          <Tab key={tab.key} value={tab.key} label={tab.label} id={`claim-tab-${tab.key}`} aria-controls={`claim-panel-${tab.key}`} />
        ))}
      </Tabs>

      <Box role="tabpanel" id={`claim-panel-${active}`} aria-labelledby={`claim-tab-${active}`}>
        {active === 'info' && <GeneralTab claim={claim} />}
        {active === 'parties' && <PartiesTab claim={claim} />}
        {active === 'history' && <HistoryTab claim={claim} />}
        {(active === 'expertise' || active === 'documents') && <SoonTab />}
      </Box>
    </>
  );
}