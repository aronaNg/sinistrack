import { Outlet } from 'react-router-dom';
import { Box, Card, CardContent, Typography } from '@mui/material';

export default function AuthLayout() {
  return (
    <Box sx={{ minHeight: '100vh', display: 'grid', placeItems: 'center', p: 2, bgcolor: 'background.default' }}>
      <Box sx={{ width: '100%', maxWidth: 420 }}>
        <Typography variant="h4" component="div" color="primary" align="center" sx={{ mb: 0.5 }}>
          Sinistrack
        </Typography>
        <Typography variant="body2" color="text.secondary" align="center" sx={{ mb: 3 }}>
          Gestion des sinistres automobiles
        </Typography>
        <Card>
          <CardContent sx={{ p: 3 }}>
            <Outlet />
          </CardContent>
        </Card>
      </Box>
    </Box>
  );
}