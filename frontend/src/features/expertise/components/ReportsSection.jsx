import { useState } from 'react';
import { Alert, Box, Button, Card, CardContent, Skeleton, Stack, Typography } from '@mui/material';
import { useAuth } from '../../../hooks/useAuth';
import { canCreateReport } from '../permissions';
import ReportCard from './ReportCard';
import ReportForm from './ReportForm';

export default function ReportsSection({ claim, assignments, reports, loading, error }) {
  const { user } = useAuth();
  const [writing, setWriting] = useState(false);

  const ordered = [...reports].sort((a, b) => b.id - a.id);
  const canWrite = canCreateReport(user, claim, assignments, reports);

  return (
    <Box>
      <Stack direction="row" spacing={2} sx={{ mb: 1.5, justifyContent: 'space-between', alignItems: 'center' }}>
        <Typography variant="h6" component="h2">
          Rapports d'expertise
        </Typography>
        {canWrite && !writing && (
          <Button variant="contained" onClick={() => setWriting(true)}>
            Rédiger le rapport
          </Button>
        )}
      </Stack>

      {loading && <Skeleton variant="rounded" height={120} />}
      {error && <Alert severity="error">{error.message}</Alert>}

      {!loading && !error && ordered.length === 0 && !writing && (
        <Typography color="text.secondary">Aucun rapport pour le moment.</Typography>
      )}

      <Stack spacing={1.5}>
        {writing && (
          <Card>
            <CardContent>
              <ReportForm claim={claim} report={null} onClose={() => setWriting(false)} />
            </CardContent>
          </Card>
        )}

        {ordered.map((report) => (
          <ReportCard key={report.id} claim={claim} report={report} />
        ))}
      </Stack>
    </Box>
  );
}