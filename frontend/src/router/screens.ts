import type { Component } from 'vue'

import { api } from '@/api/http'

/**
 * Every screen of the app: its code (always lazy, ADR 0014) and optionally the data it needs first.
 * The router starts both at the same time as the session check, so a first visit costs at most three
 * network rounds: the page, the main bundle, then session + screen code + screen data together.
 */
export interface Screen {
  load: () => Promise<{ default: Component }>
  /** Starts loading the screen's first data. Only called for a signed-in route (never on public screens). */
  warm?: () => void
  /**
   * GET paths of the first data, fetched by the screen table once it has loaded. Screens of the main menu have theirs in
   * `earlyData` (screens-lazy.ts) instead, so they start before this chunk is there. Exact paths, query included.
   */
  data?: readonly string[]
}

/**
 * Builds a `warm` function: loads an API module lazily and starts one of its preloads.
 * @param load dynamic import of the API module (kept literal at the call site so the bundler splits it)
 * @param pick chooses the preload inside that module
 */
function warmWith<Module>(load: () => Promise<Module>, pick: (module: Module) => { warm: () => void }): () => void {
  return () => void load().then((module) => { pick(module).warm() })
}

// The Beheer screens warm their data through a dynamic import, so the team API client stays out of the main bundle;
// it travels in parallel with the screen's own chunk.
export const screens = {
  home: { load: () => import('../views/HomeView.vue'), warm: warmWith(() => import('@/api/status'), (module) => module.statusPreload) },
  login: { load: () => import('../views/LoginView.vue') },
  microsoftReturn: { load: () => import('../views/MicrosoftTerugView.vue') },
  firstStart: { load: () => import('../views/EersteStartView.vue') },
  security: { load: () => import('../views/ProfielView.vue') },
  customers: { load: () => import('../views/klanten/KlantenView.vue'), warm: warmWith(() => import('@/api/klanten'), (module) => module.customersPreload) },
  'customer-notes': { load: () => import('../views/klanten/KlantNotitiesView.vue') },
  'inquiries-shop': { load: () => import('../views/aanvragen/AanvragenShopView.vue') },
  'inquiries-service': { load: () => import('../views/aanvragen/AanvragenServiceView.vue') },
  'site-figures': { load: () => import('../views/websitecijfers/WebsitecijfersView.vue'), data: ['/api/site-figures'] },
  lessons: { load: () => import('../views/aanvragen/GeleerdView.vue') },
  inquiry: { load: () => import('../views/aanvragen/AanvraagRouteView.vue') },
  'customer-import': { load: () => import('../views/klanten/KlantenImportView.vue') },
  customer: { load: () => import('../views/klanten/KlantView.vue') },
  debtors: { load: () => import('../views/klanten/DebiteurenView.vue'), warm: warmWith(() => import('@/api/klanten'), (module) => module.debtorsPreload) },
  quotes: { load: () => import('../views/offertes/OffertesView.vue'), warm: warmWith(() => import('@/api/quotes'), (module) => module.quotesPreload) },
  quote: { load: () => import('../views/offertes/OfferteView.vue') },
  'quote-settings': { load: () => import('../views/offertes/OfferteInstellingenView.vue') },
  track: { load: () => import('../views/inkoop/LeverancierTrackView.vue') },
  publicQuote: { load: () => import('../views/offertes/OpenbareOfferteView.vue') },
  invoices: { load: () => import('../views/facturen/FacturenView.vue'), warm: warmWith(() => import('@/api/invoices'), (module) => module.invoicesPreload) },
  invoice: { load: () => import('../views/facturen/FactuurView.vue') },
  workorders: { load: () => import('../views/werkorders/WerkordersView.vue'), warm: warmWith(() => import('@/api/workorders'), (module) => module.workOrdersPreload) },
  workorder: { load: () => import('../views/werkorders/WerkorderView.vue') },
  installation: { load: () => import('../views/werkorders/InstallatieView.vue') },
  'project-results': { load: () => import('../views/werkorders/ProjectResultatenView.vue') },
  timesheet: { load: () => import('../views/werkorders/UrenstaatView.vue') },
  planning: { load: () => import('../views/werkorders/PlanningView.vue') },
  appointment: { load: () => import('../views/werkorders/AfspraakView.vue') },
  portal: { load: () => import('../views/portaal/PortaalView.vue') },
  'portal-quote': { load: () => import('../views/portaal/PortaalOfferteView.vue') },
  klantdossiers: { load: () => import('../views/klantdossiers/KlantdossiersView.vue') },
  klantdossier: { load: () => import('../views/klantdossiers/KlantdossierView.vue') },
  meldingen: { load: () => import('../views/meldingen/MeldingenView.vue') },
  'invoice-settings': { load: () => import('../views/facturen/FactuurInstellingenView.vue') },
  orderpick: { load: () => import('../views/orderpick/OrderpickView.vue'), warm: warmWith(() => import('@/api/orderpick'), (module) => module.pickListPreload) },
  'orderpick-order': { load: () => import('../views/orderpick/OrderpickOrderView.vue') },
  'orderpick-count': { load: () => import('../views/orderpick/OrderpickCountView.vue') },
  'orderpick-receive': { load: () => import('../views/orderpick/OrderpickReceiveView.vue') },
  'orderpick-receive-order': { load: () => import('../views/orderpick/OrderpickReceiveOrderView.vue') },
  visma: { load: () => import('../views/koppelingen/VismaKoppelingView.vue'), warm: warmWith(() => import('@/api/visma'), (module) => module.vismaPreload) },
  'visma-return': { load: () => import('../views/koppelingen/VismaTerugView.vue') },
  setPassword: { load: () => import('../views/WachtwoordInstellenView.vue') },
  news: { load: () => import('../views/NieuwsView.vue'), warm: warmWith(() => import('@/api/news'), (module) => module.newsPreload) },
  guides: { load: () => import('../views/HandleidingenView.vue') },
  connect: { load: () => import('../views/KoppelenView.vue') },
  aiReport: { load: () => import('../views/AiRapportView.vue') },
  aiConnector: {
    load: () => import('../views/AiKoppelingView.vue'), data: ['/api/ai-connector/connections'],
    warm: warmWith(() => import('@/api/ai-connector'), (module) => module.connectionsPreload),
  },
  articles: { load: () => import('../views/ArtikelenView.vue'), warm: warmWith(() => import('@/api/articles'), (module) => module.articlesPreload) },
  article: { load: () => import('../views/ArtikelRouteView.vue'), warm: warmWith(() => import('@/api/articles'), (module) => module.cataloguePreload) },
  classification: { load: () => import('../views/IndelingView.vue'), warm: warmWith(() => import('@/api/articles'), (module) => module.cataloguePreload) },
  'price-factor': { load: () => import('../views/PrijsfactorView.vue'), warm: warmWith(() => import('@/api/articles'), (module) => module.priceSettingsPreload) },
  'price-proposals': { load: () => import('../views/PrijzenNaTeKijkenView.vue') },
  'merge-articles': { load: () => import('../views/ArtikelenSamenvoegenView.vue') },
  'convert-codes': { load: () => import('../views/ArtikelenOmzettenView.vue') },
  'import-export': { load: () => import('../views/ImportExportView.vue') },
  freight: { load: () => import('../views/voorraad/VrachtView.vue'), warm: warmWith(() => import('@/api/freight'), (module) => module.freightPreload) },
  stock: { load: () => import('../views/voorraad/VoorraadView.vue'), warm: warmWith(() => import('@/api/stock'), (module) => module.stockPreload) },
  'stock-movements': { load: () => import('../views/voorraad/MutatiesView.vue'), warm: warmWith(() => import('@/api/stock'), (module) => module.movementsPreload) },
  'stock-booking': { load: () => import('../views/voorraad/VoorraadBoekenView.vue') },
  'stock-reservations': { load: () => import('../views/voorraad/GereserveerdView.vue'), warm: warmWith(() => import('@/api/stock'), (module) => module.reservationsPreload) },
  backorders: { load: () => import('../views/voorraad/BackordersView.vue'), warm: warmWith(() => import('@/api/orderpick'), (module) => module.backordersPreload) },
  'stock-counts': { load: () => import('../views/voorraad/TellingenView.vue'), warm: warmWith(() => import('@/api/stock-counts'), (module) => module.countsPreload) },
  'stock-count': { load: () => import('../views/voorraad/TellingView.vue') },
  suppliers: { load: () => import('../views/LeveranciersView.vue'), warm: warmWith(() => import('@/api/suppliers'), (module) => module.suppliersPreload) },
  'purchase-orders': { load: () => import('../views/inkoop/InkoopordersView.vue') },
  'purchase-order': { load: () => import('../views/inkoop/InkooporderView.vue') },
  shipments: { load: () => import('../views/inkoop/VerzendingenView.vue') },
  shipment: { load: () => import('../views/inkoop/VerzendingEntry.vue') },
  'purchase-proposal': { load: () => import('../views/inkoop/BestelvoorstelView.vue') },
  plans: { load: () => import('../views/planner/PlannenView.vue'), warm: warmWith(() => import('@/api/plans'), (module) => module.plansPreload) },
} satisfies Record<string, Screen>

export type ScreenName = keyof typeof screens

export function isScreenName(name: unknown): name is ScreenName {
  return typeof name === 'string' && name in screens && Object.prototype.hasOwnProperty.call(screens, name)
}

/** Starts loading a screen's code and, for a private screen, its data. */
function warmEntry(screen: Screen, isPublic: boolean): void {
  screen.load().catch(() => undefined)
  if (isPublic) return
  for (const path of screen.data ?? []) api.prefetch(path)
  screen.warm?.()
}

/**
 * Starts loading a screen's code and, for a private screen, the rest of its data. Errors surface when the router loads it itself.
 * `beheerKey` is the key of a Beheer screen (route meta `screen`); those live in their own chunk.
 */
export function warmScreenCode(name: unknown, isPublic: boolean, beheerKey?: string): void {
  if (beheerKey !== undefined) {
    void import('./screens-beheer').then((area) => area.beheerScreens).then((all) => { warmEntry(all[beheerKey as keyof typeof all], isPublic) }).catch(() => undefined)
    return
  }
  if (isScreenName(name)) warmEntry(screens[name], isPublic)
}
