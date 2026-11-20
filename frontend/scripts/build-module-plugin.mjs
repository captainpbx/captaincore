#!/usr/bin/env node
/*
 * Builds a module's run-time screens: <module>/frontend/plugin.tsx → <module>/frontend/dist/plugin.js
 * (+ plugin.css). React, the UI kit, api, i18n, icons and theme are not bundled; the admin app shares
 * them through window.CaptainHost (see src/plugins.tsx).
 *
 *   node scripts/build-module-plugin.mjs /path/to/module [--watch]
 */
import path from 'node:path';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';
import { build } from 'vite';
import react from '@vitejs/plugin-react';

const here = path.dirname(fileURLToPath(import.meta.url));
const frontendRoot = path.resolve(here, '..');
const moduleDir = path.resolve(process.argv[2] ?? '');
const entry = path.join(moduleDir, 'frontend', 'plugin.tsx');
if (!process.argv[2] || !fs.existsSync(entry)) {
  console.error('Usage: build-module-plugin.mjs <module folder>  (needs frontend/plugin.tsx)');
  process.exit(2);
}
const id = path.basename(moduleDir);

const shared = {
  react: 'CaptainHost.React',
  'react/jsx-runtime': 'CaptainHost.jsxRuntime',
  'react-dom': 'CaptainHost.ReactDOM',
  '@captaincore/api': 'CaptainHost.api',
  '@captaincore/i18n': 'CaptainHost.i18n',
  '@captaincore/icons': 'CaptainHost.icons',
  '@captaincore/theme': 'CaptainHost.theme',
  '@captaincore/ui': 'CaptainHost.ui',
};

await build({
  configFile: false,
  root: moduleDir,
  logLevel: 'warn',
  plugins: [react()],
  define: { 'process.env.NODE_ENV': JSON.stringify('production') },
  build: {
    outDir: path.join(moduleDir, 'frontend', 'dist'),
    emptyOutDir: true,
    sourcemap: false,
    watch: process.argv.includes('--watch') ? {} : null,
    lib: {
      entry,
      name: `CaptainModule_${id.replace(/[^a-zA-Z0-9]/g, '_')}`,
      formats: ['iife'],
      fileName: () => 'plugin.js',
      cssFileName: 'plugin',
    },
    rollupOptions: {
      external: Object.keys(shared),
      output: { globals: shared },
    },
  },
  resolve: { dedupe: ['react', 'react-dom'] },
  esbuild: { jsx: 'automatic' },
  cacheDir: path.join(frontendRoot, 'node_modules', '.vite-plugin-' + id),
});
console.log(`Built ${path.relative(process.cwd(), path.join(moduleDir, 'frontend', 'dist'))}/plugin.js`);
