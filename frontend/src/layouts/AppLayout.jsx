import { useState } from 'react';
import { Link as RouterLink, Outlet, useMatch, useNavigate } from 'react-router-dom';
import { useDispatch } from 'react-redux';
import {
  AppBar,
  Avatar,
  Badge,
  Box,
  Divider,
  Drawer,
  IconButton,
  List,
  ListItemButton,
  ListItemIcon,
  ListItemText,
  Menu,
  MenuItem,
  Toolbar,
  Typography,
  useMediaQuery,
} from '@mui/material';
import { useTheme } from '@mui/material/styles';
import LogoutOutlined from '@mui/icons-material/LogoutOutlined';
import MenuIcon from '@mui/icons-material/Menu';
import NotificationsOutlined from '@mui/icons-material/NotificationsOutlined';
import SettingsOutlined from '@mui/icons-material/SettingsOutlined';
import { useAuth } from '../hooks/useAuth';
import { logout } from '../features/auth/authSlice';
import { ROLE_LABELS } from '../features/auth/roles';
import { useGetUnreadCountQuery } from '../features/notifications/notificationsApi';
import { navigationItems } from '../routes/navigation';

const DRAWER_WIDTH = 248;

function NavItem({ item, onNavigate }) {
  const match = useMatch({ path: item.path, end: false });

  return (
    <ListItemButton
      component={RouterLink}
      to={item.path}
      selected={Boolean(match)}
      onClick={onNavigate}
      sx={{ borderRadius: 2, mb: 0.5 }}
    >
      <ListItemIcon sx={{ minWidth: 40 }}>{item.icon}</ListItemIcon>
      <ListItemText primary={item.label} />
    </ListItemButton>
  );
}

export default function AppLayout() {
  const theme = useTheme();
  const isDesktop = useMediaQuery(theme.breakpoints.up('md'));
  const dispatch = useDispatch();
  const navigate = useNavigate();
  const { user, hasRole } = useAuth();
  const [mobileOpen, setMobileOpen] = useState(false);
  const [menuAnchor, setMenuAnchor] = useState(null);

  // Rafraîchi chaque minute : pas de WebSocket pour l'instant
  const { data: unreadCount = 0 } = useGetUnreadCountQuery(undefined, { pollingInterval: 60_000 });

  const items = navigationItems.filter((item) => hasRole(...item.roles));
  const initials = `${user.first_name?.[0] ?? ''}${user.last_name?.[0] ?? ''}`.toUpperCase();

  const handleLogout = async () => {
    setMenuAnchor(null);
    await dispatch(logout());
    navigate('/login', { replace: true });
  };

  const drawer = (
    <Box sx={{ p: 1.5 }}>
      <Toolbar disableGutters sx={{ px: 1.5 }}>
        <Typography variant="h6" component="div" color="primary" sx={{ fontWeight: 800 }}>
          Sinistrack
        </Typography>
      </Toolbar>
      <Divider sx={{ mb: 1.5 }} />
      <List component="nav" aria-label="Navigation principale">
        {items.map((item) => (
          <NavItem key={item.path} item={item} onNavigate={() => setMobileOpen(false)} />
        ))}
      </List>
    </Box>
  );

  return (
    <Box sx={{ display: 'flex', minHeight: '100vh', bgcolor: 'background.default' }}>
      <AppBar
        position="fixed"
        color="inherit"
        elevation={0}
        sx={{
          borderBottom: 1,
          borderColor: 'divider',
          ml: { md: `${DRAWER_WIDTH}px` },
          width: { md: `calc(100% - ${DRAWER_WIDTH}px)` },
        }}
      >
        <Toolbar>
          {!isDesktop && (
            <IconButton edge="start" aria-label="Ouvrir le menu" onClick={() => setMobileOpen(true)} sx={{ mr: 1 }}>
              <MenuIcon />
            </IconButton>
          )}
          <Box sx={{ flexGrow: 1 }} />

          <IconButton component={RouterLink} to="/notifications" aria-label={`Notifications (${unreadCount} non lues)`}>
            <Badge badgeContent={unreadCount} color="error" max={99}>
              <NotificationsOutlined />
            </Badge>
          </IconButton>

          <IconButton onClick={(event) => setMenuAnchor(event.currentTarget)} aria-label="Menu utilisateur" sx={{ ml: 1 }}>
            <Avatar sx={{ width: 34, height: 34, bgcolor: 'primary.main', fontSize: 14 }}>{initials}</Avatar>
          </IconButton>
          <Menu anchorEl={menuAnchor} open={Boolean(menuAnchor)} onClose={() => setMenuAnchor(null)}>
            <Box sx={{ px: 2, py: 1 }}>
              <Typography variant="subtitle2">{user.full_name}</Typography>
              <Typography variant="caption" color="text.secondary">
                {ROLE_LABELS[user.role]}
              </Typography>
            </Box>
            <Divider />
            <MenuItem component={RouterLink} to="/settings" onClick={() => setMenuAnchor(null)}>
              <ListItemIcon>
                <SettingsOutlined fontSize="small" />
              </ListItemIcon>
              Paramètres
            </MenuItem>
            <MenuItem onClick={handleLogout}>
              <ListItemIcon>
                <LogoutOutlined fontSize="small" />
              </ListItemIcon>
              Se déconnecter
            </MenuItem>
          </Menu>
        </Toolbar>
      </AppBar>

      <Drawer
        variant={isDesktop ? 'permanent' : 'temporary'}
        open={isDesktop || mobileOpen}
        onClose={() => setMobileOpen(false)}
        ModalProps={{ keepMounted: true }}
        sx={{
          width: isDesktop ? DRAWER_WIDTH : 0,
          flexShrink: 0,
          '& .MuiDrawer-paper': { width: DRAWER_WIDTH, boxSizing: 'border-box' },
        }}
      >
        {drawer}
      </Drawer>

      <Box component="main" sx={{ flexGrow: 1, minWidth: 0 }}>
        <Toolbar />
        <Box sx={{ p: { xs: 2, md: 3 } }}>
          <Outlet />
        </Box>
      </Box>
    </Box>
  );
}