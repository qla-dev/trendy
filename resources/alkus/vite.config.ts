import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

export default defineConfig(({ command }) => ({
  base: command === 'serve' ? '/alkus/' : '/alkus-build/',
  plugins: [react()],
  optimizeDeps: {
    include: ['chart.js/auto'],
  },
  build: {
    outDir: '../../public/alkus-build',
    emptyOutDir: true,
  },
  server: {
    port: 3002,
    strictPort: true,
    proxy: {
      '/alkus/api': 'http://127.0.0.1:8000',
      '/images/ai-payment': 'http://127.0.0.1:8000',
    },
  },
}));
