import { createAsyncThunk, createSlice } from '@reduxjs/toolkit';
import { api } from '../../api';
import { authApi } from '../../api/auth';
import { toPlainError } from '../../api/errors';

export const fetchCurrentUser = createAsyncThunk('auth/fetchCurrentUser', async (_, { rejectWithValue }) => {
  try {
    return await authApi.me();
  } catch (error) {
    return rejectWithValue(toPlainError(error));
  }
});

export const login = createAsyncThunk('auth/login', async (credentials, { rejectWithValue }) => {
  try {
    return await authApi.login(credentials);
  } catch (error) {
    return rejectWithValue(toPlainError(error));
  }
});

export const logout = createAsyncThunk('auth/logout', async (_, { dispatch }) => {
  try {
    await authApi.logout();
  } catch {
    // Session déjà expirée côté serveur : on déconnecte quand même l'interface
  }

  // Le cache appartenait à l'utilisateur précédent : il ne doit jamais fuiter vers le suivant
  dispatch(api.util.resetApiState());
});

const initialState = {
  user: null,
  /** idle → loading (démarrage) → authenticated | unauthenticated */
  status: 'idle',
  sessionExpired: false,
};

const authSlice = createSlice({
  name: 'auth',
  initialState,
  reducers: {
    sessionExpired(state) {
      state.user = null;
      state.status = 'unauthenticated';
      state.sessionExpired = true;
    },
  },
  extraReducers: (builder) => {
    builder
      .addCase(fetchCurrentUser.pending, (state) => {
        if (state.status === 'idle') state.status = 'loading';
      })
      .addCase(fetchCurrentUser.fulfilled, (state, { payload }) => {
        state.user = payload;
        state.status = 'authenticated';
      })
      .addCase(fetchCurrentUser.rejected, (state) => {
        state.user = null;
        state.status = 'unauthenticated';
      })
      .addCase(login.fulfilled, (state, { payload }) => {
        state.user = payload;
        state.status = 'authenticated';
        state.sessionExpired = false;
      })
      .addCase(logout.fulfilled, (state) => {
        state.user = null;
        state.status = 'unauthenticated';
        state.sessionExpired = false;
      });
  },
});

export const { sessionExpired } = authSlice.actions;
export default authSlice.reducer;

export const selectUser = (state) => state.auth.user;
export const selectAuthStatus = (state) => state.auth.status;
export const selectSessionExpired = (state) => state.auth.sessionExpired;