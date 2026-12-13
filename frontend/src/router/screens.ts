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
   * GET paths of the first data, fetched right away by the main bundle (the screen's own request takes the answer).
   * Saves the round trip of loading the API client chunk before its request can start. Exact paths, query included.
   */
  data?: readonly string[]
}

// The Beheer screens warm their data through a dynamic import, so the team API client stays out of the main bundle;
// it travels in parallel with the screen's own chunk.
export const screens = {
  home: { load: () => import('../views/HomeView.vue'), data: ['/api/status'], warm: () => void import('@/api/status').then((status) => { status.statusPreload.warm() }) },
  login: { load: () => import('../views/LoginView.vue') },
  security: { load: () => import('../views/SecurityView.vue') },
  users: { load: () => import('../views/GebruikersView.vue'), warm: () => void import('@/api/team').then((team) => { team.usersPreload.warm() }) },
  roles: { load: () => import('../views/RollenView.vue'), data: ['/api/team/roles', '/api/team/rights'], warm: () => void import('@/api/team').then((team) => { team.rolesPreload.warm() }) },
  customers: { load: () => import('../views/klanten/KlantenView.vue'), warm: () => void import('@/api/klanten').then((klanten) => { klanten.customersPreload.warm() }) },
  customerImport: { load: () => import('../views/klanten/KlantenImportView.vue') },
  customer: { load: () => import('../views/klanten/KlantView.vue') },
  debtors: { load: () => import('../views/klanten/DebiteurenView.vue'), warm: () => void import('@/api/klanten').then((klanten) => { klanten.debtorsPreload.warm() }) },
  orders: { load: () => import('../views/webshop/BestellingenView.vue'), warm: () => void import('@/api/webshop').then((webshop) => { webshop.ordersPreload.warm() }) },
  order: { load: () => import('../views/webshop/BestellingView.vue') },
  'to-pick': { load: () => import('../views/webshop/TePickenView.vue') },
  'webshop-backorders': { load: () => import('../views/webshop/WebshopBackordersView.vue') },
  'webshop-report': { load: () => import('../views/webshop/RapportageView.vue') },
  'webshop-search-misses': { load: () => import('../views/webshop/ZoektermenView.vue') },
  'webshop-funnel': { load: () => import('../views/webshop/FunnelView.vue') },
  returns: { load: () => import('../views/webshop/RetourenView.vue'), warm: () => void import('@/api/webshop-returns').then((returns) => { returns.returnsPreload.warm() }) },
  return: { load: () => import('../views/webshop/RetourView.vue') },
  quotes: { load: () => import('../views/offertes/OffertesView.vue'), warm: () => void import('@/api/quotes').then((quotes) => { quotes.quotesPreload.warm() }) },
  quote: { load: () => import('../views/offertes/OfferteView.vue') },
  quoteSettings: { load: () => import('../views/offertes/OfferteInstellingenView.vue') },
  publicQuote: { load: () => import('../views/offertes/OpenbareOfferteView.vue') },
  invoices: { load: () => import('../views/facturen/FacturenView.vue'), warm: () => void import('@/api/invoices').then((invoices) => { invoices.invoicesPreload.warm() }) },
  invoice: { load: () => import('../views/facturen/FactuurView.vue') },
  workOrders: { load: () => import('../views/werkorders/WerkordersView.vue'), warm: () => void import('@/api/workorders').then((workorders) => { workorders.workOrdersPreload.warm() }) },
  workOrder: { load: () => import('../views/werkorders/WerkorderView.vue') },
  timesheet: { load: () => import('../views/werkorders/UrenstaatView.vue') },
  planning: { load: () => import('../views/werkorders/PlanningView.vue') },
  appointment: { load: () => import('../views/werkorders/AfspraakView.vue') },
  portal: { load: () => import('../views/portaal/PortaalView.vue'), data: ['/api/portal', '/api/portal/invoices', '/api/portal/requests'] },
  portalQuote: { load: () => import('../views/portaal/PortaalOfferteView.vue') },
  klantdossiers: { load: () => import('../views/klantdossiers/KlantdossiersView.vue') },
  klantdossier: { load: () => import('../views/klantdossiers/KlantdossierView.vue') },
  meldingen: { load: () => import('../views/meldingen/MeldingenView.vue'), data: ['/api/service-requests?open=1'] },
  seasonReminders: { load: () => import('../views/meldingen/SeizoensherinneringenView.vue'), data: ['/api/admin/season-reminders'] },
  invoiceSettings: { load: () => import('../views/facturen/FactuurInstellingenView.vue') },
  orderpick: { load: () => import('../views/orderpick/OrderpickView.vue'), warm: () => void import('@/api/orderpick').then((orderpick) => { orderpick.pickListPreload.warm() }) },
  'orderpick-order': { load: () => import('../views/orderpick/OrderpickOrderView.vue') },
  'quote-follow-up': { load: () => import('../views/OfferteOpvolgingView.vue'), warm: () => undefined },
  captcha: { load: () => import('../views/CaptchaView.vue'), warm: () => void import('@/api/captcha').then((captcha) => { captcha.captchaPreload.warm() }) },
  'webshop-delivery-rules': { load: () => import('../views/webshop/LevermethodesView.vue') },
  'webshop-category-discounts': { load: () => import('../views/webshop/ZakelijkeKortingenView.vue') },
  'webshop-shipping': { load: () => import('../views/webshop/VerzendenView.vue') },
  'webshop-payment': { load: () => import('../views/webshop/BetalenView.vue') },
  'webshop-seo': { load: () => import('../views/webshop/ZoekmachinesView.vue') },
  dpd: { load: () => import('../views/koppelingen/DpdView.vue'), warm: () => void import('@/api/dpd').then((dpd) => { dpd.dpdPreload.warm() }) },
  takeover: { load: () => import('../views/OvernameView.vue'), data: ['/api/admin/overname'], warm: () => void import('@/api/takeover').then((takeover) => { takeover.takeoverPreload.warm() }) },
  visma: { load: () => import('../views/koppelingen/VismaKoppelingView.vue'), data: ['/api/visma'], warm: () => void import('@/api/visma').then((visma) => { visma.vismaPreload.warm() }) },
  vismaReturn: { load: () => import('../views/koppelingen/VismaTerugView.vue') },
  googleDrive: { load: () => import('../views/koppelingen/GoogleDriveView.vue'), data: ['/api/admin/backups/drive'], warm: () => void import('@/api/backups').then((backups) => { backups.drivePreload.warm() }) },
  googleDriveReturn: { load: () => import('../views/koppelingen/GoogleDriveTerugView.vue') },
  backups: { load: () => import('../views/BackupsView.vue'), data: ['/api/admin/backups'], warm: () => void import('@/api/backups').then((backups) => { backups.backupsPreload.warm() }) },
  'ai-usage': { load: () => import('../views/AiKostenView.vue'), data: [] },
  audit: { load: () => import('../views/AuditView.vue'), data: [] },
  'plan-requests': { load: () => import('../views/AanvragenView.vue'), data: [] },
  logboek: { load: () => import('../views/LogboekView.vue'), data: [] },
  monitoring: { load: () => import('../views/BewakingView.vue'), data: ['/api/admin/monitoring'], warm: () => void import('@/api/monitoring').then((monitoring) => { monitoring.monitoringPreload.warm() }) },
  setPassword: { load: () => import('../views/WachtwoordInstellenView.vue') },
  news: { load: () => import('../views/NieuwsView.vue'), data: ['/api/news'], warm: () => void import('@/api/news').then((news) => { news.newsPreload.warm() }) },
  settings: { load: () => import('../views/InstellingenView.vue'), data: ['/api/admin/settings'], warm: () => void import('@/api/settings').then((settings) => { settings.settingsPreload.warm() }) },
  modules: { load: () => import('../views/ModulesView.vue'), data: ['/api/admin/modules'], warm: () => void import('@/api/settings').then((settings) => { settings.modulesPreload.warm() }) },
  kpis: { load: () => import('../views/dashboard/KpiInstellingenView.vue'), data: ['/api/admin/dashboard-kpis'], warm: () => void import('@/api/kpis').then((kpis) => { kpis.kpiSettingsPreload.warm() }) },
  theme: { load: () => import('../views/KleurenView.vue'), data: ['/api/admin/theme'], warm: () => void import('@/api/settings').then((settings) => { settings.themePreload.warm() }) },
  'document-layout': {
    load: () => import('../views/DocumentopmaakView.vue'), data: ['/api/admin/document-layout'],
    warm: () => void import('@/api/settings').then((settings) => { settings.documentLayoutPreload.warm() }),
  },
  'mail-layout': {
    load: () => import('../views/MailOpmaakView.vue'), data: ['/api/admin/mail-layout'],
    warm: () => void import('@/api/mail-layout').then((layout) => { layout.mailLayoutPreload.warm() }),
  },
  connect: { load: () => import('../views/KoppelenView.vue') },
  aiReport: { load: () => import('../views/AiRapportView.vue') },
  aiConnector: {
    load: () => import('../views/AiKoppelingView.vue'), data: ['/api/ai-connector/connections'],
    warm: () => void import('@/api/ai-connector').then((connector) => { connector.connectionsPreload.warm() }),
  },
  articles: { load: () => import('../views/ArtikelenView.vue'), warm: () => void import('@/api/articles').then((articles) => { articles.articlesPreload.warm() }) },
  article: { load: () => import('../views/ArtikelView.vue'), warm: () => void import('@/api/articles').then((articles) => { articles.cataloguePreload.warm() }) },
  classification: { load: () => import('../views/IndelingView.vue'), warm: () => void import('@/api/articles').then((articles) => { articles.cataloguePreload.warm() }) },
  'label-templates': { load: () => import('../views/EtikettenView.vue'), data: ['/api/articles/label-templates'] },
  'price-factor': { load: () => import('../views/PrijsfactorView.vue'), warm: () => void import('@/api/articles').then((articles) => { articles.priceSettingsPreload.warm() }) },
  importExport: { load: () => import('../views/ImportExportView.vue') },
  freight: { load: () => import('../views/voorraad/VrachtView.vue'), warm: () => void import('@/api/freight').then((freight) => { freight.freightPreload.warm() }) },
  stock: { load: () => import('../views/voorraad/VoorraadView.vue'), warm: () => void import('@/api/stock').then((stock) => { stock.stockPreload.warm() }) },
  'stock-movements': { load: () => import('../views/voorraad/MutatiesView.vue'), warm: () => void import('@/api/stock').then((stock) => { stock.movementsPreload.warm() }) },
  'stock-reservations': { load: () => import('../views/voorraad/GereserveerdView.vue'), warm: () => void import('@/api/stock').then((stock) => { stock.reservationsPreload.warm() }) },
  backorders: { load: () => import('../views/voorraad/BackordersView.vue'), warm: () => void import('@/api/orderpick').then((orderpick) => { orderpick.backordersPreload.warm() }) },
  'stock-counts': { load: () => import('../views/voorraad/TellingenView.vue'), warm: () => void import('@/api/stock-counts').then((counts) => { counts.countsPreload.warm() }) },
  'stock-count': { load: () => import('../views/voorraad/TellingView.vue') },
  suppliers: { load: () => import('../views/LeveranciersView.vue'), warm: () => void import('@/api/suppliers').then((suppliers) => { suppliers.suppliersPreload.warm() }) },
  'purchase-orders': { load: () => import('../views/inkoop/InkoopordersView.vue') },
  'purchase-order': { load: () => import('../views/inkoop/InkooporderView.vue') },
  'purchase-proposal': { load: () => import('../views/inkoop/BestelvoorstelView.vue') },
  plans: { load: () => import('../views/planner/PlannenView.vue'), data: ['/api/plans?all=1'], warm: () => void import('@/api/plans').then((plans) => { plans.plansPreload.warm() }) },
  sprinklers: { load: () => import('../views/planner/SproeiersView.vue') },
} satisfies Record<string, Screen>

export type ScreenName = keyof typeof screens

export function isScreenName(name: unknown): name is ScreenName {
  return typeof name === 'string' && name in screens && Object.prototype.hasOwnProperty.call(screens, name)
}

/** Starts loading a screen's code and, for a private screen, its data. Errors surface when the router loads it itself. */
export function warmScreen(name: unknown, isPublic: boolean): void {
  if (!isScreenName(name)) return
  const screen: Screen = screens[name]
  screen.load().catch(() => undefined)
  if (isPublic) return
  for (const path of screen.data ?? []) api.prefetch(path)
  screen.warm?.()
}
