import { render } from '@testing-library/react';
import { Provider } from 'react-redux';
import { MemoryRouter } from 'react-router-dom';
import { ThemeProvider } from '@mui/material/styles';
import { setupStore } from '../app/store';
import { theme } from '../app/theme';

export const userFor = (role) => ({
  id: 1,
  first_name: 'Marie',
  last_name: 'Lefèvre',
  full_name: 'Marie Lefèvre',
  email: 'marie@example.test',
  role,
});

export const authState = (role) => ({
  auth: { user: userFor(role), status: 'authenticated', sessionExpired: false },
});

export const guestState = (overrides = {}) => ({
  auth: { user: null, status: 'unauthenticated', sessionExpired: false, ...overrides },
});

export function renderWithProviders(ui, { preloadedState, route = '/' } = {}) {
  const store = setupStore(preloadedState);

  return {
    store,
    ...render(
      <Provider store={store}>
        <ThemeProvider theme={theme}>
          <MemoryRouter initialEntries={[route]}>{ui}</MemoryRouter>
        </ThemeProvider>
      </Provider>,
    ),
  };
}