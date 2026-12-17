// Build and tests of the shop SSR server (ADR 0154): `vite build --config vite.shop.config.ts` writes one Node file
// (dist-shop-ssr/ssr.mjs) with Vue and Inertia bundled in, so the runtime image needs no node_modules for it.
// `vitest run --config vite.shop.config.ts` runs the shop tests (src/shop/__tests__).
import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vitest/config'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  plugins: [vue()],
  publicDir: false,
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  ssr: { noExternal: true, target: 'node' },
  build: {
    ssr: 'src/shop/ssr.ts',
    outDir: 'dist-shop-ssr',
    emptyOutDir: true,
    rolldownOptions: { output: { entryFileNames: 'ssr.mjs', format: 'es' } },
  },
  test: {
    environment: 'jsdom',
    include: ['src/shop/__tests__/**/*.test.ts'],
  },
})
