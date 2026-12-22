import { defineConfig } from 'vite';

export default defineConfig({
  root: 'assets',
  base: '/build/',
  publicDir: false,
  build: {
    outDir: '../public/build',
    emptyOutDir: true,
    manifest: true,
    rollupOptions: { input: 'main.ts' },
  },
});
