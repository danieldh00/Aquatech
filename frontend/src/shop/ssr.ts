// Inertia SSR server of the shop pages (ADR 0154, Melding: TAK-0151). Laravel sends the page object (component +
// view model) to this Node process; it renders the Vue page to HTML and returns head and body. The shop pages are
// not hydrated: no page data and no extra script go to the browser, so the page is the same as the old one.
import { createSSRApp, h, type DefineComponent } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createInertiaApp } from '@inertiajs/vue3'
import createServer from '@inertiajs/vue3/server'
import type { Page } from '@inertiajs/core'
import BrowsePage from './pages/BrowsePage.vue'
import ProductPage from './pages/ProductPage.vue'
import SearchPage from './pages/SearchPage.vue'
import CmsPage from './pages/CmsPage.vue'
import HomePage from './pages/HomePage.vue'
import AccountPage from './pages/AccountPage.vue'
import CartPage from './pages/CartPage.vue'
import ContactPage from './pages/ContactPage.vue'
import WholesalePage from './pages/WholesalePage.vue'
import OrderPage from './pages/OrderPage.vue'
import { orderPageHead } from './pages/order-head'
import { wholesalePageHead } from './pages/wholesale-head'
import { contactPageHead } from './pages/contact-head'
import { cartPageHead } from './pages/cart-head'
import { homePageHead } from './pages/home-head'
import { accountPageHead } from './pages/account-head'
import { cmsPageHead } from './pages/cms-head'
import { browsePageHead } from './pages/browse-head'
import { productPageHead } from './pages/product-head'
import { searchPageHead } from './pages/search-head'
import { unwrapInertiaBody } from './render'
import { guardRender, type RenderGuard } from './render-guard'
import type {
  OrderPageModel,
  AccountPageModel,
  BrowsePageModel,
  CartPageModel,
  CmsPageModel,
  ContactPageModel,
  HomePageModel,
  ProductPageModel,
  SearchPageModel,
  WholesalePageModel,
} from './model'

/** The environment of the Node process (the app tsconfig has no Node types). */
declare const process: { env: Record<string, string | undefined> }

/** The port the Laravel Inertia gateway calls (INERTIA_SSR_URL). */
const PORT = Number(process.env.SHOP_SSR_PORT ?? 13714)

/** The Vue page and the head builder of each page the shop draws on the server. */
interface ShopPage {
  component: unknown
  head: (model: never, rootPrefix: string) => { head: string; bodyOpen: string }
}
const PAGES: Record<string, ShopPage> = {
  'Shop/ProductPage': { component: ProductPage, head: productPageHead },
  'Shop/BrowsePage': { component: BrowsePage, head: browsePageHead },
  'Shop/SearchPage': { component: SearchPage, head: searchPageHead },
  'Shop/CmsPage': { component: CmsPage, head: cmsPageHead },
  'Shop/HomePage': { component: HomePage, head: homePageHead },
  'Shop/AccountPage': { component: AccountPage, head: accountPageHead },
  'Shop/CartPage': { component: CartPage, head: cartPageHead },
  'Shop/ContactPage': { component: ContactPage, head: contactPageHead },
  'Shop/WholesalePage': { component: WholesalePage, head: wholesalePageHead },
  'Shop/OrderPage': { component: OrderPage, head: orderPageHead },
}

/** The pages of the website aquatechservice.nl (src/website/ssr.ts, ADR 0196): a build of its own, next to this file. */
interface WebsitePages {
  drawPage: (page: Page) => Promise<{ head: string[]; body: string }>
}
let websitePages: Promise<WebsitePages> | undefined

/**
 * Loads the pages of the website when the first one is asked, so a Hub without the website does not keep them in memory.
 * @returns What draws a page.
 */
function website(): Promise<WebsitePages> {
  const file = process.env.WEBSITE_SSR_FILE ?? './website.mjs'
  websitePages ??= import(/* @vite-ignore */ file) as Promise<WebsitePages>
  return websitePages
}

createServer(
  async (page) => {
    if (!page.component.startsWith('Shop/')) return (await website()).drawPage(page)
    const entry = PAGES[page.component]
    if (!entry) throw new Error(`Unknown shop page ${page.component}`)
    const props = page.props as unknown as {
      model:
        | ProductPageModel
        | BrowsePageModel
        | SearchPageModel
        | CmsPageModel
        | HomePageModel
        | CartPageModel
        | ContactPageModel
        | WholesalePageModel
        | AccountPageModel
        | OrderPageModel
      rootPrefix?: string
    }
    let guard: RenderGuard | undefined
    const rendered: { head: string[]; body: string } = await createInertiaApp({
      page,
      render: renderToString,
      resolve: () => entry.component as DefineComponent,
      setup: ({ App, props: appProps, plugin }) => {
        const app = createSSRApp({ render: () => h(App, appProps) }).use(plugin)
        guard = guardRender(app)
        return app
      },
    })
    // A component error would leave a cut-off page: fail instead, so Laravel hands over to the old storefront.
    guard?.assertClean()
    const { head, bodyOpen } = entry.head(props.model as never, props.rootPrefix ?? '')
    return { head: [head], body: `${bodyOpen}\n${unwrapInertiaBody(rendered.body)}\n</body>` }
  },
  { port: PORT, host: '0.0.0.0' },
)
