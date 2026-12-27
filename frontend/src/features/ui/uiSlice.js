import { createSlice, nanoid } from '@reduxjs/toolkit';

const uiSlice = createSlice({
  name: 'ui',
  initialState: { toast: null },
  reducers: {
    showToast: {
      reducer(state, { payload }) {
        state.toast = payload;
      },
      prepare(payload) {
        return { payload: { id: nanoid(), severity: 'info', ...payload } };
      },
    },
    hideToast(state) {
      state.toast = null;
    },
  },
});

export const { showToast, hideToast } = uiSlice.actions;
export default uiSlice.reducer;

export const selectToast = (state) => state.ui.toast;