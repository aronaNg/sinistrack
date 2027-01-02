import process from 'node:process';
import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  server: {
    host: true,
    port: 5173,
    strictPort: true,
    // Utile sous macOS/Windows si le rechargement automatique ne se déclenche pas
    watch: { usePolling: process.env.VITE_USE_POLLING === 'true' },
  },
    test: {
    environment: 'jsdom',
    setupFiles: './src/test/setup.js',
    css: false,
    // Les premiers rendus MUI d'un fichier sont lents (styles, portails) : 5 s par défaut est trop juste
    testTimeout: 20000,
  },
});