// Build of the public website aquatechservice.nl (ADR 0196): `vite build --config vite.website.config.ts` writes the files for the
// browser and the list Laravel reads (dist-website/build), the same with `--ssr` the part that draws the pages on the server
// (dist-website-ssr/website.mjs), which the SSR server of the shop loads. Apart from the shop, because the templates of the old site need
// their white space.
import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig(({ isSsrBuild }) => ({
  base: '/build/',
  publicDir: false,
  plugins: [
    // The old templates have spaces and line breaks between inline elements, and those take up room on the page.
    vue({
      template: {
        compilerOptions: { whitespace: 'preserve' },
        // Images keep their address from the old site; nginx and Laravel serve them, not Vite.
        transformAssetUrls: false,
      },
    }),
  ],
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  // Everything in one file, so the server that renders the pages needs no node_modules.
  ssr: { noExternal: true, target: 'node' },
  // Lightbox has CSS for old Internet Explorer that the minifier would stop at.
  css: { lightningcss: { errorRecovery: true } },
  build: isSsrBuild
    ? {
        outDir: 'dist-website-ssr',
        emptyOutDir: true,
        rolldownOptions: {
          output: { entryFileNames: 'website.mjs', format: 'es', codeSplitting: false },
        },
      }
    : {
        outDir: 'dist-website/build',
        emptyOutDir: true,
        manifest: 'manifest.json',
        rolldownOptions: { input: 'src/website/app.ts' },
      },
}))
