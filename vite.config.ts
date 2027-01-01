import { defineConfig } from 'vite';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

// HayOS admin build: React + shadcn -> public/admin/assets/.
// Node yalnızca geliştirme/CI build aşamasında gerekir.
const projectRoot = fileURLToPath(new URL('.', import.meta.url));

export default defineConfig({
  plugins: [react(), tailwindcss()],
  publicDir: false,
  base: './',
  resolve: {
    alias: {
      '@': resolve(projectRoot, 'src'),
    },
  },
  build: {
    outDir: resolve(projectRoot, 'public/admin/assets'),
    emptyOutDir: true,
    assetsDir: '.',
    manifest: 'manifest.json',
    cssCodeSplit: true,
    minify: true,
    sourcemap: false,
    rollupOptions: {
      input: {
        app: resolve(projectRoot, 'src/main.tsx'),
        login: resolve(projectRoot, 'src/login.tsx'),
      },
      output: {
        entryFileNames: '[name]-[hash].js',
        chunkFileNames: 'chunk-[hash].js',
        assetFileNames: '[name]-[hash].[ext]',
      },
    },
  },
});
