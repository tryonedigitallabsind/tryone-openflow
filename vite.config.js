import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  publicDir: false,
  // Browser tests in e2e/ are run by Playwright, not Vitest.
  test: { include: ['resources/js/**/*.test.{js,jsx}'] },
  build: {
    outDir: 'public/app',
    emptyOutDir: true,
    cssCodeSplit: false,
    rollupOptions: {
      input: 'resources/js/main.jsx',
      output: { entryFileNames: 'app.js', assetFileNames: 'app[extname]', chunkFileNames: '[name].js' },
    },
  },
});
