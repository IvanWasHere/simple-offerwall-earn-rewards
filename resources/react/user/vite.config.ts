/// <reference types="vitest/config" />
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Built for a classic <script> tag (wp_enqueue_script): one IIFE + one CSS file, no hashes.
export default defineConfig({
  base: './',
  plugins: [react()],
  build: {
    // relative to this folder (Vite root): <plugin>/assets/dist/user
    outDir: '../../../assets/dist/user',
    emptyOutDir: true,
    cssCodeSplit: false,
    manifest: false,
    sourcemap: false,
    target: 'es2019',
    rollupOptions: {
      input: 'src/main.tsx',
      output: {
        format: 'iife',
        inlineDynamicImports: true,
        entryFileNames: 'main.js',
        assetFileNames: 'main.[ext]',
      },
    },
  },
  test: {
    environment: 'jsdom',
    include: ['src/**/*.test.{ts,tsx}'],
  },
});
