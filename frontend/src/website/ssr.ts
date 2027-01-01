// Draws a page of the website on the server. The SSR server of the shop (src/shop/ssr.ts) hands over every page that is not one of the shop.
import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createInertiaApp } from '@inertiajs/vue3'
import type { Page } from '@inertiajs/core'
import { resolvePage } from './pages'

/**
 * Draws one page.
 * @param page What Laravel sends: the component and its data.
 * @returns The lines of the head and the body; the browser takes over from there.
 */
export function drawPage(page: Page): Promise<{ head: string[]; body: string }> {
  return createInertiaApp({
    page,
    render: renderToString,
    resolve: resolvePage,
    setup: ({ App, props, plugin }) => createSSRApp({ render: () => h(App, props) }).use(plugin),
  })
}
