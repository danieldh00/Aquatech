import { fileURLToPath, URL } from 'node:url'

import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// https://vite.dev/config/
// In development /api and /sanctum are proxied to the Laravel backend so the SPA and the API
// share one origin. That keeps Sanctum's cookie-based SPA authentication working (ADR 0010).
const backendUrl = process.env.VITE_BACKEND_URL ?? 'http://localhost:8000'

export default defineConfig({
  // The SPA lives under /app/ next to the old app (ADR 0012). Hashed files go to /app/spa-assets/,
  // which the web server serves as immutable (ADR 0014).
  base: '/app/',
  plugins: [vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  build: {
    assetsDir: 'spa-assets',
  },
  server: {
    proxy: {
      '/api': backendUrl,
      '/sanctum': backendUrl,
    },
  },
})
