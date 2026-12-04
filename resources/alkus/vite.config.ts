import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

export default defineConfig(({ command, mode }) => ({
  base: mode === 'sara-ai' ? '/sara-ai-build/' : command === 'serve' ? '/alkus/' : '/alkus-build/',
  plugins: [react()],
  optimizeDeps: {
    include: ['chart.js/auto'],
  },
  build: {
    outDir: mode === 'sara-ai' ? '../../public/sara-ai-build' : '../../public/alkus-build',
    emptyOutDir: true,
    ...(mode === 'sara-ai' ? { manifest: true, rollupOptions: { input: 'src/sara-ai.tsx' } } : {}),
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
