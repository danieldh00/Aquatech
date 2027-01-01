// Contract of the view model the old Node storefront serves for the shop pages that Vue renders (ADR 0154,
// Melding: TAK-0151). Source: hub/backend/src/webshop/storefront-vue-model.js; a field added there goes here too.
// Money and stock rules are resolved in that model (ADR 0016); the Vue components only choose and format.

/** An aanbieding (temporary lower price) of an item, for the struck-through price and the badge. */
export interface Promo {
  percent: number
  regularIncl: number
  regularExcl: number
  saveIncl: number
  saveExcl: number
  /** The last day of the offer (YYYY-MM-DD); absent without an end date. */
  until?: string
}

/** A catalog product or subartikel with the fields a page or a product card reads. */
export interface ShopItem {
  code: string
  name: string
  label?: string
  meta?: string
  slug?: string
  unit?: string
  image?: string
  inStock: boolean
  priceIncl: number
  priceExcl: number
  /** Only present for a business customer (the server leaves it out for everyone else). */
  priceBusiness: number
  priceBusinessIncl: number
  vatRate?: number
  promo?: Promo | null
  itemId?: string
  categoryName?: string
  categorySlug?: string
  attributeName?: string
  /** The stock line of a card, resolved by the model (TAK-0156). */
  stockLabel?: { text: string; state: 'in' | 'out' }
  subItems?: ShopItem[]
}

/** A packaging in the Verpakking choice of a product card, with the price-per-unit line. */
export interface CardPackaging {
  packCode: string
  cartCode: string
  name: string
  factor: number
  price: number
  inStock: boolean
  staffOnly: boolean
  /** Only for an article that is ending: the stock line of this packaging (Melding: TAK-0589). */
  stockLabel?: string
  note: { per: string; benefit: string }
}

/** A product card in a list: the product and, with analytics on, the GA4 item (JSON) for add_to_cart. */
export interface CardItem extends ShopItem {
  analyticsItem: string
  /** The packagings the visitor may choose (only for an article without subartikelen). */
  packagings?: CardPackaging[]
  /** With an active specification filter: the card is one fitting subartikel of an artikelgroep and links to ?v=<code> (Melding: TAK-0340). */
  variantCode?: string
}

/** One block of the specification filters in the side bar (TAK-0162): a van–tot range or a list of checkboxes. */
export type SpecFilterGroup =
  | { key: string; name: string; unit: string; help?: string; kind: 'range'; fromName: string; toName: string; from: string; to: string; min: string; max: string }
  /** A range attribute: the customer fills in what is needed, and what has it within its range fits (Melding: TAK-0640). */
  | { key: string; name: string; unit: string; help?: string; kind: 'contains'; fieldName: string; value: string; min: string; max: string }
  | { key: string; name: string; unit: string; help?: string; kind: 'list'; fieldName: string; options: { value: string; label: string; count: number; checked: boolean }[] }

/** The specification filters of a category or search page (storefront-vue-model.js, specFiltersModelOf); new shop only. */
export interface SpecFiltersModel {
  groups: SpecFilterGroup[]
  /** The other filters (stock, price, sorting, search term) the form keeps. */
  hidden: { name: string; value: string }[]
  /** The chosen specification filters as address pairs (f-<key>, f-<key>-van, f-<key>-tot). */
  params: { name: string; value: string }[]
  chips: { label: string; href: string }[]
  clearHref: string
  resultCount: number
}

/** One category in the menu tree. */
export interface MenuCategory {
  slug: string
  name: string
  hidden: boolean
  children: MenuCategory[]
}

/** A link in a footer column or in the menu. */
export interface FooterLink {
  path: string
  label: string
}

/** What the visitor may do or see, computed by the server from the session (the single source for hiding elements). */
export interface ShopCan {
  beheer: boolean
  stock: boolean
  businessPrices: boolean
  wholesale: boolean
}

/** The flags of this visitor that change how a page looks. */
export interface ShopFlags {
  ordering: boolean
  cartCount: number
  business: boolean
  exclVat: boolean
  staff: boolean
  canStock: boolean
  wholesale: boolean
  analytics: string
  clarity: string
  /** The Google Ads ID with the conversion label ("AW-1/label"); only there when the shop advertises. */
  ads?: string
  /** The Tag Manager container ID; only there when the shop advertises. */
  tagManager?: string
  captcha: string
}

/** Where the shop explains delivery and returns, as paths below the shop root. */
export interface ShopPolicy {
  /** The part about shipping, empty while there is no such text. */
  shipping: string
  returns: string
  withdrawal: string
  /** Cooling-off days for consumers. */
  days: number
}

/** Header, menu and footer of every shop page. */
export interface LayoutModel {
  version: string
  year: number
  plannerOn: boolean
  can: ShopCan
  shop: ShopFlags
  payments: { key: string; name: string }[] | null
  site: {
    notice: { enabled: boolean; text: string; color: string }
    contact: { phone: string; kvk: string; address: string; email: string }
    footer: { about: string }
  }
  menuPages: { slug: string; title: string }[]
  footerColumns: Record<'kennisbank' | 'klantenservice' | 'account' | 'over-ons', FooterLink[]>
  legalLinks: { slug: string; title: string }[]
  /** Where delivery and returns are explained; absent while the old withdrawal page is still in use (Melding: TAK-0372). */
  policy?: ShopPolicy
  /** The explanation behind the "?" at every lead time; absent with the standard text (Melding: TAK-0633). */
  leadHelp?: string
  groups: { slug: string; name: string; categories: MenuCategory[] }[]
}

/** The head of a page: title, description, noindex and (shop open for search engines) canonical, OpenGraph and JSON-LD. */
export interface HeadModel {
  title: string
  description: string
  noindex: boolean
  seo: { url: string; ogType: string; image: string; twitterCard: string; jsonLd: string } | null
  /** The analytics events of the page as JSON, empty without analytics. */
  events: string
}

/** A packaging the visitor can choose on the product page. */
export interface PackagingChoice {
  packCode: string
  name: string
  factor: number
  price: number
  staffOnly: boolean
  href: string
}

/** The product page, resolved for one request. */
export interface ProductPageModel {
  layout: LayoutModel
  head: HeadModel
  root: string
  product: {
    code: string
    name: string
    slug: string
    unit: string
    attributeName: string
    categoryName: string
    categorySlug: string
    articleGroupSlug: string
    parentName: string
  }
  group: { slug: string; name: string } | null
  image: string
  /** All pictures with the main one first; only with more than one (Melding: TAK-0634). */
  images?: string[]
  shownName: string
  subItems: { code: string; label: string }[]
  chosen: { code: string; meta: string } | null
  shown: ShopItem
  stockQty: number | null
  packagings: PackagingChoice[]
  unitHref: string
  pack: {
    packCode: string
    cartCode: string
    name: string
    factor: number
    price: number
    priceIncl: number
    inStock: boolean
  } | null
  packNote: { per: string; benefit: string } | null
  ownStock: { text: string; available: boolean; ownLead: boolean } | null
  leadText: string
  deliveryNote: string
  viewedItem: string
  trust: { freeFrom: number; online: boolean }
  stockAlert: { status: string } | null
  details: {
    description: string
    /** help = the explanation behind the "?" (Melding: TAK-0632). */
    specifications: { name: string; value: string; help?: string }[]
    documents: { id: string; name: string; size: number }[]
    /** Measuring points of the pumps of this product, only when the shown one has them (Melding: TAK-0637). */
    pumpCurves?: PumpCurveSeries[]
  }
  related: {
    fits: CardItem[]
    together: CardItem[]
    bundle: { codes: string[]; names: string[]; total: number } | null
  } | null
  readMore: { path: string; title: string }[]
}

/** The pump curve of one variant: pairs of m³ per hour and metres, sorted by flow. */
export interface PumpCurveSeries {
  label: string
  current: boolean
  points: [number, number][]
}

/** One category in the side tree of a browse page; subcategories only along the path to the current page. */
export interface SideTreeItem {
  slug: string
  name: string
  current: boolean
  children: SideTreeItem[]
}

/** A main category or category page, resolved for one request (storefront-vue-model.js, browsePageModel). */
export interface BrowsePageModel {
  layout: LayoutModel
  head: HeadModel
  root: string
  scripts: { subItems: boolean; productCards: boolean }
  group: { slug: string; name: string }
  chain: { slug: string; name: string }[]
  hasCategory: boolean
  subject: { name: string; intro: { heading: boolean; text: string }[] }
  sideTree: SideTreeItem[]
  plannerPromo: boolean
  blocks: { slug: string; name: string; image: { kind: string; name: string } | null; countText: string }[]
  priceForm: { min: string; max: string; hidden: { name: string; value: string }[]; clearHref: string } | null
  /** Absent on an older model. */
  specFilters?: SpecFiltersModel | null
  list: {
    resultText: string
    onlyInStock: boolean
    allHref: string
    stockHref: string
    sorts: { label: string; href: string; current: boolean }[]
    empty: boolean
    cards: CardItem[]
    pages: PagesModel | null
  } | null
}

/** The links to the pages of a list. */
export interface PagesModel {
  links: { number: number; href: string; current: boolean }[]
  /** Empty on the last page. */
  nextHref: string
}

/** The search page, resolved for one request (storefront-vue-model.js, searchPageModel). */
export interface SearchPageModel {
  layout: LayoutModel
  head: HeadModel
  root: string
  scripts: { subItems: boolean; productCards: boolean }
  query: string
  summary: { countText: string; truncated: number } | null
  widened: boolean
  stockFilter: { onlyInStock: boolean; allHref: string; stockHref: string } | null
  /** Absent on an older model. */
  specFilters?: SpecFiltersModel | null
  noResults: { groups: { slug: string; name: string }[]; phone: string; phoneHref: string } | null
  cards: CardItem[]
  /** More than one page of results. */
  pages?: PagesModel | null
}

/** How a block stands on the page, only what differs from the normal look (ADR 0177). `false` = not shown there. */
export interface BlockLook {
  bg?: 'wit' | 'groen' | 'navy'
  space?: 'klein' | 'ruim'
  pc?: false
  phone?: false
}

/** The own fields of each kind of block (BlockModels in the backend). Paths are below the shop root, without relative prefix. */
export type BlockContent =
  | { type: 'text'; html: string }
  | { type: 'image'; src: string; alt: string; link: string; caption: string }
  | { type: 'products'; title: string; cards: CardItem[] }
  | { type: 'faq'; title: string; items: { topic?: string; question: string; paragraphs: string[][] }[] }
  | { type: 'cta'; title: string; text: string; link: string; button: string }
  | { type: 'split'; title: string; text: string; button: string; link: string; image: HomeImage | null; side: 'links' | 'rechts' }
  | { type: 'columns'; items: { title: string; text: string }[] }
  /** Only empty space. */
  | { type: 'space'; size: 'klein' | 'normaal' | 'ruim' | 'extra' }
  /** `main`: this heading is the title of the page (h1). */
  | { type: 'hero'; image: HomeImage | null; defaultImage: boolean; title: string; text: string; button: string; href: string; main?: boolean }
  | { type: 'assortment'; title: string; text: string; tiles: { slug: string; name: string; image: string }[] }
  | { type: 'planner' }
  | { type: 'popular'; mode: 'tabs' | 'single'; best: CardItem[]; featured: CardItem[] }
  | { type: 'banners'; items: { href: string; image: HomeImage | null; title: string; button: string }[] }
  | { type: 'product-columns'; items: { title: string; group: string; rows: HomeRow[] }[] }
  | { type: 'benefits'; items: { image: string; title: string; text: string }[] }
  | { type: 'brands'; title: string; items: { image: string; name: string }[] }
  | { type: 'quote'; head: string; last: string }
  | { type: 'business'; image: HomeImage | null; title: string; text: string; button: string; href: string; form: { sent: string } | null }
  /** Only in the page editor: a block with nothing to show, its kind and why. */
  | { type: 'empty'; of: string; note: string }

/**
 * A block of a page: its content and its look. In the page editor also the key it is known by there, and in `at` the
 * places of the shown items when some items of the block have nothing to show.
 */
export type CmsBlock = BlockContent & { look?: BlockLook; editKey?: string; at?: number[] }

/** A card of the knowledge base overview. */
export interface KnowledgeCard {
  path: string
  cover: string
  meta: string
  title: string
  intro: string
}

/**
 * What differs per CMS page kind (the content of the main part of the page). `titleInHero`: the first block is a big
 * heading that is the title of the page, so the page draws no title of its own.
 */
export type CmsPageContent =
  | { kind: 'content'; title: string; blocks: CmsBlock[]; facts: AboutFact[]; titleInHero?: boolean }
  | { kind: 'about-own'; title: string; blocks: CmsBlock[]; facts: AboutFact[]; titleInHero?: boolean }
  | { kind: 'about'; title: string; blocks: CmsBlock[]; facts: AboutFact[] }
  | { kind: 'knowledge-index'; title: string; rubriek: string; query: string; maxQuery: number; chips: { key: string; label: string; path: string; current: boolean }[]; cards: KnowledgeCard[] }
  | { kind: 'advice-index'; title: string; cards: KnowledgeCard[] }
  | { kind: 'article'; title: string; rubriek: string; rubriekTitle: string; meta: string; cover: string; intro: string; blocks: CmsBlock[]; headings: { id: string; text: string }[]; products: CardItem[] }
  | { kind: 'landing'; title: string; intro: string; blocks: CmsBlock[]; products: CardItem[]; reads: { path: string; title: string }[]; titleInHero?: boolean }
  /** A place page (ADR 0178): its own blocks between those of the template. `template`: the template itself, in the page editor. */
  | { kind: 'place'; title: string; intro: string; place: string; template?: true; before: CmsBlock[]; blocks: CmsBlock[]; after: CmsBlock[]; products: CardItem[]; reads: { path: string; title: string }[]; titleInHero?: boolean }
  | { kind: 'place-index'; title: string; places: { path: string; title: string }[] }

/** A company fact on the Over ons page. */
export interface AboutFact {
  label: string
  text: string
  href: string
}

/** A CMS page (Over ons, Vaste pagina, Kennisbank, Advies), resolved for one request. */
export interface CmsPageModel {
  layout: LayoutModel
  head: HeadModel
  /** Whether the page has a canonical path (false = text is masked for Clarity). */
  canonical: boolean
  root: string
  scripts: { subItems: boolean; productCards: boolean }
  page: CmsPageContent
}

/** An image from Beheer: the plain address and, when a WebP version exists, its sources (root-less paths). */
export interface HomeImage {
  src: string
  webp: { sources: { src: string; width: number }[]; withSizes: boolean } | null
}

/** A small product line in the columns of the home page. */
export type HomeRow = ShopItem & { stockLabel: { text: string; state: 'in' | 'out' } }

/** The home page (Melding: TAK-0163), resolved for one request. `empty`: the shop has no products yet. */
export interface HomePageModel {
  layout: LayoutModel
  head: HeadModel
  canonical: boolean
  root: string
  scripts: { subItems: boolean; productCards: boolean }
  page: {
    kind: 'home'
    empty: boolean
    blocks: CmsBlock[]
  }
}

/** A notice at the top of a project list or quote page (fixed text per code). */
export interface AccountNotice {
  className: 'form-info' | 'form-error'
  text: string
}

/** The company fields of a business request or registration (filled-in values). */
export interface BusinessValues {
  companyName: string
  kvkNumber: string
  vatNumber: string
}

/** A hidden field from a link in the mail (webshop API). */
export interface LinkField {
  name: string
  value: string
}

/** The page part of an account page (Melding: TAK-0168), per kind. */
export type AccountPageContent =
  | { kind: 'login'; heading: string; error: string; login: string; next: string }
  | { kind: 'register'; heading: string; error: string; displayName: string; email: string; next: string; business: boolean; values: BusinessValues; opened: string }
  | { kind: 'forgot'; heading: string; error: string; email: string; sent: boolean; opened: string }
  | { kind: 'planner'; heading: string; error: string; displayName: string; email: string; opened: string }
  | { kind: 'reset'; heading: string; error: string; done: boolean; expired: boolean; link: LinkField[] | null }
  | { kind: 'verify'; heading: string; error: string; done: boolean; link: LinkField[] | null }
  | {
      kind: 'account'
      displayName: string
      username: string
      email: string
      verification: { kind: 'none' } | { kind: 'verified'; verified: boolean } | { kind: 'resend'; sent: '' | 'ja' | 'nee' | 'limiet' }
      business:
        | { kind: 'none' }
        | { kind: 'business'; details: string }
        | { kind: 'pending'; requested: boolean }
        | { kind: 'form'; error: string; viesName: string; values: BusinessValues; opened: string }
      orders: boolean
      projectLists: boolean
      shopQuotes: boolean
      /** Staff only: the buttons to the planner and the profile in the app (customers have no app access, TAK-0170). */
      appLinks: boolean
    }
  | {
      /** Mijn profiel of a customer (TAK-0172): drawn by Laravel, not by the old storefront. */
      kind: 'profile'
      /** Notice after a save, empty without. */
      notice: string
      /** The form with an error ('gegevens', 'e-mail', 'wachtwoord'), empty without. */
      form: string
      error: string
      name: string
      phone: string
      email: string
      /** The address typed in the e-mail form after an error. */
      newEmail: string
      emailVerified: boolean
    }
  | {
      /** Confirm a new e-mail address with the link from the mail (TAK-0172). */
      kind: 'email-change'
      state: 'confirm' | 'invalid' | 'done' | 'taken' | 'limit'
      email: string
      link: LinkField[]
    }
  | {
      /** Stop the seizoensherinneringen with the link from the mail (TAK-0531). */
      kind: 'season-unsubscribe'
      state: 'confirm' | 'invalid' | 'done' | 'limit'
      link: LinkField[]
    }
  | {
      kind: 'orders'
      backorders: { orderId: string; orderNumber: string; name: string; code: string; qty: string; expected: string }[]
      rows: { id: string; number: string; date: string; status: string; total: string }[]
      hasAny: boolean
      page: number
      pages: number
    }
  | { kind: 'project-lists'; notice: AccountNotice | null; status: 'business_only' | 'error' | 'empty' | 'list'; lists: { id: string; name: string; note: string; lineCount: string; value: string }[] }
  | { kind: 'project-list'; notice: AccountNotice | null; name: string; note: string; lines: { name: string; code: string; available: boolean; qty: string; unit: string; total: string }[]; total: string }
  | {
      /** The quote request form below the cart (TAK-0176, /winkelwagen/offerte/). */
      kind: 'quote-form'
      /** The error text by its fixed code, empty without. */
      error: string
      values: { name: string; wishDate: string; address: string; contactName: string; contactPhone: string; ofaNumber: string; remark: string }
      lists: { id: string; name: string; selected: boolean }[]
    }
  /** Answers of a shop form handled by Laravel (TAK-0176): not found (404) and an order without access. */
  | { kind: 'not-found'; home: string }
  | { kind: 'no-order-access'; home: string }
  /** After a sign-up whose e-mail address still has to be confirmed (checkMailPage, Melding: TAK-0181). */
  | { kind: 'check-mail'; email: string; home: string }
  | { kind: 'quotes'; notice: AccountNotice | null; status: 'business_only' | 'error' | 'empty' | 'list'; quotes: { id: string; number: string; link: boolean; title: string; status: string; validUntil: string; amount: string }[] }
  | {
      kind: 'quote'
      notice: AccountNotice | null
      number: string
      status: string
      validUntil: string
      reference: string
      title: string
      deliveryAddress: string
      /** Set when general terms (PDF) go with this quote; they open at voorwaarden.pdf. */
      termsFile?: true
      /** An Installatie quote names the address "Werkadres". */
      workAddress: boolean
      intro: string
      lines: { description: string; code: string; quantity: string; unit: string; amount: string; contents: string[] }[]
      excl: string
      vat: string
      total: string
      canRespond: boolean
      version: string
    }

/** View model of an account page (Melding: TAK-0168): log in, register, password, e-mail, Mijn account and its lists. */
export interface AccountPageModel {
  layout: LayoutModel
  head: HeadModel
  /** Always false: account pages have no canonical address and are personal. */
  canonical: boolean
  root: string
  /** page: an extra script from the assets (account-link.js), empty without. */
  scripts: { page: string }
  page: AccountPageContent
}

/** The notice about the plan material above the cart (from the planner). */
export interface CartPlanInfo {
  added: number
  notOrderable: string[]
  otherUnit: string[]
}

/** One line of the cart table, with prices as the visitor sees them (incl. or excl. VAT). */
export interface CartRow {
  code: string
  name: string
  problem: boolean
  stockNote: string
  packProblem: string
  unit: number
  discount: { pct: string; label: string } | null
  qty: number
  total: number
}

/** The cart page (Melding: TAK-0164), resolved for one request. */
export interface CartPageModel {
  layout: LayoutModel
  head: HeadModel
  canonical: boolean
  root: string
  scripts: { subItems: boolean; productCards: boolean; extra?: string }
  page: {
    kind: 'cart'
    empty: boolean
    plan: CartPlanInfo | null
    /** Root-less path behind Verder winkelen (empty = the start page). */
    continuePath: string
    notices?: {
      reordered: { added: number; notOrderable: string[] } | null
      projectList: { kind: string; text: string } | null
      quoteSent: boolean
      quoteError: string
      full: string
      missing: string[]
      /** Names of the articles a refused order was short of. */
      short?: string[]
      /** Articles of a project list or an earlier order that cannot be ordered now. */
      leftOut?: string[]
    }
    suffix?: string
    rows?: CartRow[]
    totals?: { business: boolean; subtotal: number; byRate: { rate: number; excl: number; vat: number }[]; total: number }
    shipping?: { countryName: string; label: string; free: boolean; price: number; excl: boolean; leadText: string; bar: { kind: 'remaining'; remaining: number; max: number; value: number } | { kind: 'free' } | { kind: 'none' } } | null
    note?: { business: boolean; showExcl: boolean; payment: string }
    projectList?: boolean
    quote?: '' | 'link' | 'form'
    canCheckout?: boolean
    trust?: { leadText: string; freeFrom: number; business: boolean; online: boolean }
  }
}

/** The view model of the contact page (ADR 0154, Melding: TAK-0171). */
export interface ContactPageModel {
  layout: LayoutModel
  head: HeadModel
  canonical: boolean
  root: string
  scripts: { subItems: boolean; productCards: boolean }
  page: {
    kind: 'contact'
    phone: { text: string; link: string } | null
    email: string
    faqSlug: string
    /** Whether the contact form works (a mail server is set up). */
    formOn: boolean
    sent: boolean
    error: string
    values: Record<string, string>
    /** Moment the page was made (ms); the server computes the fill time from it. */
    openedAt: number
    subjects: { key: string; label: string }[]
  }
}

/** One line of the quick order list of the wholesale window. */
export interface WholesaleRow {
  code: string
  name: string
  meta: string
  search: string
  category: string
  /** Unit price excl. VAT at the minimum quantity. */
  price: number
  unit: string
  tiers: { minQty: number; price: number }[]
  terms: string
  inStock: boolean
  packSize: number
  minimum: number
}

/** The view model of the wholesale window (ADR 0154, Melding: TAK-0171). */
export interface WholesalePageModel {
  layout: LayoutModel
  head: HeadModel
  canonical: boolean
  root: string
  scripts: { subItems: boolean; productCards: boolean; extra?: string }
  page: {
    kind: 'wholesale'
    /** Fixed discount (%) of the customer, 0 without. */
    discount: number
    categories: { slug: string; name: string }[]
    recent: { id: string; number: string; date: string; total: number }[]
    rows: WholesaleRow[]
    /** Only with a large catalogue: `rows` is one page, and the server searches. */
    list?: { search: string; category: string; countText: string; pages: PagesModel | null }
    /** The outcome of an action of the window (Melding: TAK-0184); absent on a plain visit. */
    notice?: WholesaleNotice | null
    /** The pasted list that stays in the paste box after a problem; absent or empty otherwise. */
    pasted?: string
  }
}

/** The outcome of an action of the wholesale window (noticeBlock in storefront-wholesale-pages.js). */
export interface WholesaleNotice {
  added: number
  adjusted: { code: string; from: number; to: number; reason: string }[]
  problems: { text: string; message: string }[]
  skipped: string[]
}

/** One address block of the checkout form: postcode, street, city and the "not found" box. */
export interface CheckoutAddress {
  postcode: string
  street: string
  city: string
  manual: boolean
}

/** One shipping method on the checkout form; `data` are the attributes afrekenen.js reads to update the summary. */
export interface CheckoutShippingOption {
  method: string
  label: string
  available: boolean
  checked: boolean
  price: string
  lead: string
  reason: string
  note: string
  data: Record<string, string>
}

/** The checkout form (Melding: TAK-0179), with every value as the old checkoutPage() resolves it. */
export interface CheckoutContent {
  kind: 'checkout'
  error: string
  expectedTotal: string
  orderKey: string
  guest: boolean
  business: boolean
  name: string
  company: string
  /** Which VAT number field: 'private' (optional, checked with VIES), 'business', or none. */
  vat: '' | 'private' | 'business'
  vatNumber: string
  /** The tick "Ik bestel zakelijk, zonder bedenktijd" is on; absent when it is not (Melding: TAK-0370). */
  businessOrder?: boolean
  /** The e-mail address of the account (read-only field), empty for a guest or an account without address. */
  accountEmail: string
  email: string
  phone: string
  shipping: { countries: { code: string; name: string }[] | null; country: string; options: CheckoutShippingOption[]; chosenNote: string }
  deliverySame: boolean
  billing: CheckoutAddress & { countries: { code: string; name: string }[] | null; country: string }
  delivery: CheckoutAddress
  note: string
  dropship: { on: boolean; proofEmail: string } | null
  /** No options: ordering is not possible now, `note` says why. With options: why on account is not among them. */
  payment: { options: string[]; selected: string; note?: string }
  terms: boolean
  /** Mark of the texts the customer agrees to, sent back with the form (Melding: TAK-0372). */
  termsVersion?: string
  opened: string
  submit: string
  summary: {
    items: { text: string; price: string }[]
    ship: { label: string; price: string } | null
    totalCaption: string
    total: string
    vatNote: string
    trust: { leadText: string; freeFrom: number; business: boolean; online: boolean }
  }
}

/** One earlier return of an order. */
export interface OrderReturn {
  id: string
  number: string
  status: string
  statusLabel: string
  date: string
  lines: { kind: '' | 'ok' | 'no'; text: string }[]
  decisionNote: string
  credit: string
  rejected: boolean
  withdraw: boolean
}

/** One block "Levering": what the customer wants to know, the steps and the lines in it. */
export interface OrderDelivery {
  heading: string
  steps: { label: string; done: boolean }[]
  /** How many steps are done; the last one of them is where the delivery is now. */
  reached: number
  pickup: boolean
  lines: { name: string; qty: string }[]
}

/** The order page: thank-you page and order detail (Melding: TAK-0179). Prices and dates come formatted. */
export interface OrderContent {
  kind: 'order'
  /** The order id: the /test/ preview links its forms and files to the real order address. */
  id: string
  number: string
  thanks: boolean
  thanksText: string
  placedText: string
  business: boolean
  rows: { name: string; code: string; unit: string; qty: number; total: string }[]
  shipping: { caption: string; price: string } | null
  totals: { subtotal: string; byRate: { rate: number; excl: string; vat: string }[]; total: string; caption: string }
  vatNote: string
  /** Supplier deliveries of the order (Melding: TAK-0649): only what the customer may know; left out without one. */
  deliveries?: OrderDelivery[]
  delivery: { pickup: true } | { pickup: false; address: string[]; billing: string[] | null; eta: string; tracking: { url: string; code: string } | null }
  payment:
    | { state: 'paid'; paidOn: string; method: string }
    | { state: 'closed'; cancelled: boolean }
    | { state: 'open' | 'failed'; error: string; prepay?: { amount_cents: number; transfer: string; online: boolean } }
    | null
  statusLabel: string
  invoice: string
  fulfilment: { lines: { name: string; code: string; ordered: number; delivered: number; backorder: number; label: string; expected: string }[]; shipments: string } | null
  history: string
  dropship: { proofEmail: string; slip: { name: string; pages: number } | null; open: boolean } | null
  thanksSlip: boolean
  edit: { allowed: false; message: { kind: 'info' | 'error'; text: string } | null } | { allowed: true; message: { kind: 'info' | 'error'; text: string } | null; hint: string; lines: { lineId: string; name: string; code: string; qty: number; min: number }[] } | null
  returns: {
    error: string
    earlier: OrderReturn[]
    form: { lines: { code: string; name: string; qty: number; value: string }[]; reasons: { key: string; label: string; selected: boolean }[]; note: string; until: string } | null
    closedNote: string
  } | null
  guest: boolean
  accountCreated: boolean
  accountOffer: { email: string; error: string } | null
  reorder: boolean
}

/** The page part of a checkout or order page. */
export type OrderPageContent =
  | CheckoutContent
  | { kind: 'checkout-login'; guestAllowed: boolean }
  | OrderContent
  | { kind: 'guest-no-access' }
  | { kind: 'guest-link-invalid' }

/** View model of the checkout and order pages (Melding: TAK-0179): always noindex, personal. */
export interface OrderPageModel {
  layout: LayoutModel
  head: HeadModel
  canonical: boolean
  root: string
  /** Page scripts from the assets, in order (adres.js and afrekenen.js on the checkout form, pakbon.js on a dropship order). */
  scripts: string[]
  /** Address of an automatic redirect (meta refresh), relative to the page; empty without. */
  refresh: string
  page: OrderPageContent
}
