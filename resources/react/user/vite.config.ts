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
      // React comes from WordPress (script handles react, react-dom, react-jsx-runtime; enqueued as
      // dependencies by ThemeService) instead of being bundled — required by Plugin Check / WordPress.org.
      external: ['react', 'react-dom', 'react-dom/client', 'react/jsx-runtime'],
      output: {
        format: 'iife',
        globals: {
          react: 'React',
          'react-dom': 'ReactDOM',
          'react-dom/client': 'ReactDOM',
          'react/jsx-runtime': 'ReactJSXRuntime',
        },
        inlineDynamicImports: true,
        entryFileNames: 'main.js',
        // main.css keeps its fixed name (enqueued by ThemeService); fonts keep theirs
        assetFileNames: (a) => (a.names.some((n) => n.endsWith('.css')) ? 'main.css' : '[name].[ext]'),
      },
    },
  },
  test: {
    environment: 'jsdom',
    include: ['src/**/*.test.{ts,tsx}'],
  },
});
