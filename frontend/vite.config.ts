import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import path from 'node:path';

const modulesRoot = path.resolve(__dirname, '../../captainpbx-modules');

export default defineConfig({
  plugins: [react()],
  resolve: {
    alias: {
      '@captaincore': path.resolve(__dirname, 'src'),
      '@modules': modulesRoot,
      '@brand': path.resolve(__dirname, 'theme/brand'),
      react: path.resolve(__dirname, 'node_modules/react'),
      'react-dom': path.resolve(__dirname, 'node_modules/react-dom'),
      '@xyflow/react': path.resolve(__dirname, 'node_modules/@xyflow/react'),
      '@testing-library/react': path.resolve(__dirname, 'node_modules/@testing-library/react'),
      '@testing-library/jest-dom': path.resolve(__dirname, 'node_modules/@testing-library/jest-dom'),
      'sip.js': path.resolve(__dirname, 'node_modules/sip.js'),
    },
    dedupe: ['react', 'react-dom'],
  },
  server: {
    host: '127.0.0.1',
    port: 5173,
    strictPort: true,
    fs: {
      allow: [path.resolve(__dirname, '..'), modulesRoot],
    },
    proxy: {
      '/api': 'http://127.0.0.1:8000',
    },
  },
  preview: {
    host: '127.0.0.1',
    port: 4173,
    strictPort: true,
  },
  test: {
    environment: 'jsdom',
    globals: false,
    setupFiles: ['./src/test-setup.ts'],
    include: ['src/**/*.test.ts', 'src/**/*.test.tsx', `${modulesRoot}/auth/frontend/**/*.test.tsx`, `${modulesRoot}/portal/frontend/**/*.test.ts`, `${modulesRoot}/portal/frontend/**/*.test.tsx`, `${modulesRoot}/parking/frontend/**/*.test.tsx`, `${modulesRoot}/queues/frontend/**/*.test.ts`, `${modulesRoot}/queues/frontend/**/*.test.tsx`, `${modulesRoot}/recordings/frontend/**/*.test.ts`, `${modulesRoot}/captainimport/frontend/**/*.test.tsx`, `${modulesRoot}/captainai/frontend/**/*.test.tsx`, `${modulesRoot}/captainforge/frontend/**/*.test.tsx`, `${modulesRoot}/extensions/frontend/**/*.test.tsx`, `${modulesRoot}/ivr/frontend/**/*.test.ts`],
  },
});
