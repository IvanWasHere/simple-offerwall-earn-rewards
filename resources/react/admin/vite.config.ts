import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { resolve } from 'node:path';

// Admin SPA bundle (§13.5): one classic-script IIFE + one stylesheet, no hashes,
// enqueued by ThemeService::enqueueAdmin() from assets/dist/admin/.
export default defineConfig({
  plugins: [react()],
  base: './',
  define: {
    'process.env.NODE_ENV': JSON.stringify(process.env.NODE_ENV ?? 'production'),
  },
  build: {
    outDir: resolve(__dirname, '../../../assets/dist/admin'),
    emptyOutDir: true,
    cssCodeSplit: false,
    sourcemap: false,
    target: 'es2019',
    rollupOptions: {
      input: resolve(__dirname, 'src/main.tsx'),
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
        assetFileNames: 'main.[ext]',
      },
    },
  },
});
