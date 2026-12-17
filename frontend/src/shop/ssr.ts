// Inertia SSR server of the shop pages (ADR 0154, Melding: TAK-0151). Laravel sends the page object (component +
// view model) to this Node process; it renders the Vue page to HTML and returns head and body. The shop pages are
// not hydrated: no page data and no extra script go to the browser, so the page is the same as the old one.
import { createSSRApp, h, type DefineComponent } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createInertiaApp } from '@inertiajs/vue3'
import createServer from '@inertiajs/vue3/server'
import ProductPage from './pages/ProductPage.vue'
import { productPageHead } from './pages/product-head'
import { unwrapInertiaBody } from './render'
import type { ProductPageModel } from './model'

/** The environment of the Node process (the app tsconfig has no Node types). */
declare const process: { env: Record<string, string | undefined> }

/** The port the Laravel Inertia gateway calls (INERTIA_SSR_URL). */
const PORT = Number(process.env.SHOP_SSR_PORT ?? 13714)

createServer(async (page) => {
  if (page.component !== 'Shop/ProductPage') throw new Error(`Unknown shop page ${page.component}`)
  const props = page.props as unknown as { model: ProductPageModel; rootPrefix?: string }
  const rendered: { head: string[]; body: string } = await createInertiaApp({
    page,
    render: renderToString,
    resolve: () => ProductPage as unknown as DefineComponent,
    setup: ({ App, props: appProps, plugin }) => createSSRApp({ render: () => h(App, appProps) }).use(plugin),
  })
  const { head, bodyOpen } = productPageHead(props.model, props.rootPrefix ?? '')
  return { head: [head], body: `${bodyOpen}\n${unwrapInertiaBody(rendered.body)}\n</body>` }
}, { port: PORT, host: '0.0.0.0' })
