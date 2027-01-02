import { fileURLToPath, URL } from 'node:url'

import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// https://vite.dev/config/
// In development /api and /sanctum are proxied to the Laravel backend so the SPA and the API
// share one origin. That keeps Sanctum's cookie-based SPA authentication working (ADR 0010).
const backendUrl = process.env.VITE_BACKEND_URL ?? 'http://localhost:8000'

// The components of the website and all others, with the parts of a file (`?vue&type=style`) too: the plugin below only looks at
// `exclude` for those, and a style that both handle is scoped twice.
const WEBSITE = /[\\/]src[\\/]website[\\/].*\.vue(?:\?|$)/
const NOT_WEBSITE = /^(?!.*[\\/]src[\\/]website[\\/]).*\.vue(?:\?|$)/

export default defineConfig({
  // The SPA lives under /app/ next to the old app (ADR 0012). Hashed files go to /app/spa-assets/,
  // which the web server serves as immutable (ADR 0014).
  base: '/app/',
  plugins: [
    vue({ exclude: [WEBSITE, /node_modules/] }),
    // The page builder draws pages of the website with the website's own components, compiled as in vite.website.config.ts. Their styles
    // are in the frame of the page only (SiteStyles.php): in the app itself they would change its fields and headings.
    vue({ include: [WEBSITE], exclude: [NOT_WEBSITE], template: { compilerOptions: { whitespace: 'preserve' }, transformAssetUrls: false } }),
    {
      name: 'website-styles-in-frame',
      enforce: 'pre',
      load: (id: string): string | undefined => (/[\\/]src[\\/]website[\\/].*\.vue\?vue&type=style/.test(id) ? '' : undefined),
    },
    {
      // The mobile app's manifest and icons are served at /pwa/ (nginx), but Vite puts the base in front of every
      // public file in the HTML: /app/pwa/… goes to the old app, so the phone found no icon (Melding: TAK-0036).
      name: 'pwa-public-urls',
      enforce: 'post',
      transformIndexHtml: (html: string): string => html.replaceAll('"/app/pwa/', '"/pwa/'),
      // `vite preview` (the e2e server) serves the build only under /app/; like nginx, every /pwa/ screen gets the app's page.
      configurePreviewServer: (server) => {
        server.middlewares.use((req, _res, next) => {
          if (req.url?.startsWith('/pwa/') === true && !/\.[a-z0-9]+(\?|$)/i.test(req.url)) {
            req.url = '/app/pwa/index.html'
          }
          next()
        })
      },
    },
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  build: {
    assetsDir: 'spa-assets',
    rolldownOptions: {
      // Three pages: the SPA, the Beregeningsplanner (a full-screen page outside the SPA shell, ADR 0077) and the mobile
      // app (Melding: TAK-0036), each with its own entry so neither adds to the main bundle of the SPA.
      input: {
        main: fileURLToPath(new URL('./index.html', import.meta.url)),
        beregening: fileURLToPath(new URL('./beregening/index.html', import.meta.url)),
        pwa: fileURLToPath(new URL('./pwa/index.html', import.meta.url)),
      },
      output: {
        // The base components travel as one chunk with one stylesheet: as separate files every screen waited for
        // some 26 small requests (measured 2026-12-12, ADR 0014). They stay out of the main bundle.
        codeSplitting: { includeDependenciesRecursively: false, groups: [
            { name: 'ui', test: /src[\\/]components[\\/]ui[\\/]/ },
            // Vue and its router travel as one file: as separate files they gzip about 1.4 KB worse (main bundle budget), and this
            // way they stay cached when only the app itself changes. The planner page loads some 3.6 KB more this way.
            { name: 'vue-core', test: /node_modules[\\/](@vue[\\/](runtime-core|runtime-dom|reactivity|shared)|vue-router)[\\/]/ },
          ] },
      },
    },
  },
  // Vue without the Options API and the production devtools hooks: every component uses <script setup>, so this
  // only drops dead code from the main bundle (ADR 0014).
  define: { __VUE_OPTIONS_API__: 'false', __VUE_PROD_DEVTOOLS__: 'false', __VUE_PROD_HYDRATION_MISMATCH_DETAILS__: 'false' },
  server: {
    proxy: {
      '/api': backendUrl,
      '/sanctum': backendUrl,
    },
  },
})
