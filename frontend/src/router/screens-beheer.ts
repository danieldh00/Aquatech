import type { Screen } from './screens'

/**
 * The Beheer screens, in a chunk of their own: the main bundle only knows their paths (routes.ts) and loads this table
 * the first time a Beheer screen is opened. Same shape as `screens`.
 */
export const beheerScreens = {
  users: { load: () => import('../views/GebruikersView.vue'), warm: () => void import('@/api/team').then((team) => { team.usersPreload.warm() }) },
  roles: { load: () => import('../views/RollenView.vue'), data: ['/api/team/roles', '/api/team/rights'], warm: () => void import('@/api/team').then((team) => { team.rolesPreload.warm() }) },
  orders: { load: () => import('../views/webshop/BestellingenView.vue'), warm: () => void import('@/api/webshop').then((webshop) => { webshop.ordersPreload.warm() }) },
  'order-new': { load: () => import('../views/webshop/NieuweBestellingView.vue') },
  order: { load: () => import('../views/webshop/BestellingView.vue') },
  'to-pick': { load: () => import('../views/webshop/TePickenView.vue') },
  'webshop-backorders': { load: () => import('../views/webshop/WebshopBackordersView.vue') },
  'webshop-report': { load: () => import('../views/webshop/RapportageView.vue') },
  'webshop-search-misses': { load: () => import('../views/webshop/ZoektermenView.vue') },
  'webshop-funnel': { load: () => import('../views/webshop/FunnelView.vue') },
  returns: { load: () => import('../views/webshop/RetourenView.vue'), warm: () => void import('@/api/webshop-returns').then((returns) => { returns.returnsPreload.warm() }) },
  return: { load: () => import('../views/webshop/RetourView.vue') },
  seasonReminders: { load: () => import('../views/meldingen/SeizoensherinneringenView.vue'), data: ['/api/admin/season-reminders'] },
  'quote-follow-up': { load: () => import('../views/OfferteOpvolgingView.vue'), warm: () => undefined },
  captcha: { load: () => import('../views/CaptchaView.vue'), warm: () => void import('@/api/captcha').then((captcha) => { captcha.captchaPreload.warm() }) },
  'webshop-content': { load: () => import('../views/webshop/WebshopInhoudView.vue') },
  'webshop-delivery-rules': { load: () => import('../views/webshop/LevermethodesView.vue') },
  'webshop-category-discounts': { load: () => import('../views/webshop/ZakelijkeKortingenView.vue') },
  'price-agreements': { load: () => import('../views/PrijsafsprakenView.vue'), data: ['/api/price-agreements'] },
  'customer-sign-ups': { load: () => import('../views/klanten/NieuweAanmeldingenView.vue') },
  'webshop-shipping': { load: () => import('../views/webshop/VerzendenView.vue') },
  'webshop-payment': { load: () => import('../views/webshop/BetalenView.vue') },
  'webshop-seo': { load: () => import('../views/webshop/ZoekmachinesView.vue') },
  dpd: { load: () => import('../views/koppelingen/DpdView.vue'), warm: () => void import('@/api/dpd').then((dpd) => { dpd.dpdPreload.warm() }) },
  takeover: { load: () => import('../views/OvernameView.vue'), data: ['/api/admin/overname'], warm: () => void import('@/api/takeover').then((takeover) => { takeover.takeoverPreload.warm() }) },
  goExpress: { load: () => import('../views/koppelingen/GoExpressView.vue'), warm: () => void import('@/api/goExpress').then((go) => { go.goLinkPreload.warm() }) },
  aisStream: { load: () => import('../views/koppelingen/ScheepsvolgingView.vue'), warm: () => void import('@/api/aisStream').then((ais) => { ais.aisPreload.warm() }) },
  microsoftMail: { load: () => import('../views/koppelingen/MicrosoftMailView.vue'), data: ['/api/admin/settings'], warm: () => void import('@/api/settings').then((settings) => { settings.settingsPreload.warm() }) },
  aiKey: { load: () => import('../views/koppelingen/AiSleutelView.vue'), data: ['/api/admin/settings'], warm: () => void import('@/api/settings').then((settings) => { settings.settingsPreload.warm() }) },
  googleDrive: { load: () => import('../views/koppelingen/GoogleDriveView.vue'), data: ['/api/admin/backups/drive'], warm: () => void import('@/api/backups').then((backups) => { backups.drivePreload.warm() }) },
  googleDriveReturn: { load: () => import('../views/koppelingen/GoogleDriveTerugView.vue') },
  backups: { load: () => import('../views/BackupsView.vue'), data: ['/api/admin/backups'], warm: () => void import('@/api/backups').then((backups) => { backups.backupsPreload.warm() }) },
  'system-update': { load: () => import('../views/UpdatesView.vue'), data: ['/api/admin/system-update'], warm: () => void import('@/api/systemUpdate').then((update) => { update.systemUpdatePreload.warm() }) },
  'ai-usage': { load: () => import('../views/AiKostenView.vue'), data: [] },
  audit: { load: () => import('../views/AuditView.vue'), data: [] },
  'plan-requests': { load: () => import('../views/AanvragenView.vue'), data: [] },
  archive: { load: () => import('../views/ArchiefView.vue'), data: [] },
  logboek: { load: () => import('../views/LogboekView.vue'), data: [] },
  monitoring: { load: () => import('../views/BewakingView.vue'), data: ['/api/admin/monitoring'], warm: () => void import('@/api/monitoring').then((monitoring) => { monitoring.monitoringPreload.warm() }) },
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
  'label-templates': { load: () => import('../views/EtikettenView.vue'), data: ['/api/articles/label-templates'] },
  'beheer-plans': { load: () => import('../views/planner/PlannenView.vue'), data: ['/api/plans?all=1'], warm: () => void import('@/api/plans').then((plans) => { plans.plansPreload.warm() }) },
  sprinklers: { load: () => import('../views/planner/SproeiersView.vue') },
} satisfies Record<string, Screen>

export type BeheerScreenName = keyof typeof beheerScreens
