import { defineAsyncComponent, h } from 'vue'

import { session } from '@/session'

/*
 * The header and sidebar (AppHeader.vue + navigation.ts) are their own chunk, so a new menu entry costs nothing in
 * the main bundle (ADR 0014). The download starts as soon as this module is evaluated, in parallel with the router
 * and the first screen. Until it is in, the same static shell as in index.html stays in view (app-shell.css).
 */
const headerModule = import('./AppHeader.vue')

/** Static stand-in with the classes of index.html: navy top bar and, when signed in, an empty sidebar. */
const ShellHeader = {
  name: 'ShellHeader',
  /** Renders the top bar, plus the empty sidebar rail for a signed-in user. */
  render() {
    return [
      h('header', { class: 'shell-header' }, [h('img', { class: 'brand-logo', src: '/app/logo-white.png', alt: '' })]),
      session.user === null
        ? null
        : h('div', { class: 'shell-sidebar', 'aria-hidden': 'true' }, [
            h('div', { class: 'at-nav-head' }, [h('img', { class: 'at-nav-logo', src: '/app/logo-white.png', alt: '' })]),
          ]),
    ]
  },
}

export const LazyAppHeader = defineAsyncComponent({
  loader: () => headerModule,
  loadingComponent: ShellHeader,
  delay: 0,
})
