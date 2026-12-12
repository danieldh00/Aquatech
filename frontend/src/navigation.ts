import type { RouteLocationRaw } from 'vue-router'

import { moduleOn } from './session'

/** One entry in the sidebar. */
export interface NavItem {
  readonly label: string
  readonly to: RouteLocationRaw
  /** Only shown to a user whose role has this right (the route checks it too). */
  readonly right?: string
  /** Only shown while this module is switched on (Beheer > Modules); the server checks it too. */
  readonly module?: string
  /**
   * Collapsible sub-heading inside the group (for example Artikelen > Voorraad, Inhoud, Beheer). Items with the same
   * section follow each other in the list; the block is open while it holds the current page.
   */
  readonly section?: string
  /** Field of /api/me with a number shown as a badge next to the label (for example unread news); 0 shows nothing. */
  readonly count?: 'news_unread'
}

/** A run of items in a group: without `section` they stand loose, with one they sit under a collapsible sub-heading. */
export interface NavBlock {
  readonly section: string | null
  readonly items: readonly NavItem[]
}

/** A titled block of entries in the sidebar; a group without a title sits at the top. */
export interface NavGroup {
  readonly title: string | null
  readonly items: readonly NavItem[]
}

/**
 * The sidebar of the app. A converted domain adds its screens here, in the group it had in the old app.
 * An item with `right` is only shown with that right; a group without visible items is hidden.
 */
export const navigation: readonly NavGroup[] = [
  {
    title: null,
    items: [
      { label: 'Overzicht', to: { name: 'home' } },
      { label: 'Mijn portaal', to: { name: 'portal' }, right: 'portaal', module: 'portaal' },
      { label: 'Nieuws', to: { name: 'news' }, module: 'nieuws', count: 'news_unread' },
    ],
  },
  {
    title: 'Artikelen',
    items: [
      { label: 'Artikelen', to: { name: 'articles' }, right: 'voorraad' },
      { label: 'Voorraad', to: { name: 'stock' }, right: 'voorraad' },
      { label: 'Gereserveerd', to: { name: 'stock-reservations' }, right: 'voorraad' },
      { label: 'Mutaties', to: { name: 'stock-movements' }, right: 'voorraad' },
      { label: 'Telling', to: { name: 'stock-counts' }, right: 'voorraad' },
      { label: 'Leveranciers', to: { name: 'suppliers' }, right: 'voorraad' },
      { label: 'Indeling', to: { name: 'classification' }, right: 'voorraad' },
      { label: 'Prijsfactor', to: { name: 'price-factor' }, right: 'voorraad' },
      { label: 'Import en export', to: { name: 'import-export' }, right: 'voorraad' },
    ],
  },
  {
    title: 'Inkoop',
    items: [
      { label: 'Inkooporders', to: { name: 'purchase-orders' }, right: 'voorraad' },
      { label: 'Bestelvoorstel', to: { name: 'purchase-proposal' }, right: 'voorraad' },
      { label: 'Vracht', to: { name: 'freight' }, right: 'voorraad' },
    ],
  },
  {
    title: 'Verkoop',
    items: [
      { label: 'Klanten', to: { name: 'customers' }, right: 'klanten' },
      { label: 'Offertes', to: { name: 'quotes' }, right: 'offertes', module: 'offertes' },
      { label: 'Facturen', to: { name: 'invoices' }, right: 'facturen', module: 'facturen' },
      { label: 'Debiteuren', to: { name: 'debtors' }, right: 'facturen' },
      { label: 'Bestellingen', to: { name: 'orders' }, right: 'beheer' },
      { label: 'Retouren', to: { name: 'returns' }, right: 'beheer' },
    ],
  },
  {
    title: 'Planner',
    items: [
      { label: 'Plannen', to: { name: 'plans' }, right: 'plannen', module: 'plannen' },
    ],
  },
  {
    title: 'Werk',
    items: [
      { label: 'Werkorders', to: { name: 'workorders' }, right: 'werkorders', module: 'werkorders' },
      { label: 'Planning', to: { name: 'planning' }, right: 'planning', module: 'werkorders' },
      { label: 'Urenstaat', to: { name: 'timesheet' }, right: 'werkorders', module: 'werkorders' },
      { label: 'Meldingen', to: { name: 'meldingen' }, right: 'werkorders', module: 'meldingen' },
    ],
  },
  {
    title: 'Magazijn',
    items: [{ label: 'Orderpick', to: { name: 'orderpick' }, right: 'orderpick', module: 'orderpick' }],
  },
  {
    title: 'Account',
    items: [
      { label: 'Beveiliging', to: { name: 'security' } },
      { label: 'AI-koppeling', to: { name: 'ai-connector' }, module: 'ai-koppeling' },
    ],
  },
  {
    title: 'Beheer',
    items: [
      { label: 'Gebruikers', to: { name: 'users' }, right: 'beheer', section: 'Organisatie & gebruikers' },
      { label: 'Rollen', to: { name: 'roles' }, right: 'beheer', section: 'Organisatie & gebruikers' },
      { label: 'Instellingen', to: { name: 'settings' }, right: 'beheer', section: 'Instellingen' },
      { label: 'Modules', to: { name: 'modules' }, right: 'beheer', section: 'Instellingen' },
      { label: 'KPI\'s op het dashboard', to: { name: 'kpis' }, right: 'beheer', module: 'dashboard-cijfers', section: 'Instellingen' },
      { label: 'Kleuren', to: { name: 'theme' }, right: 'beheer', section: 'Instellingen' },
      { label: 'Sproeiers', to: { name: 'sprinklers' }, right: 'beheer', module: 'beregening', section: 'Instellingen' },
      { label: 'Documentopmaak', to: { name: 'document-layout' }, right: 'beheer', section: 'Instellingen' },
      { label: 'Etiketten', to: { name: 'label-templates' }, right: 'beheer', module: 'etiketten', section: 'Instellingen' },
      { label: 'Mail-opmaak', to: { name: 'mail-layout' }, right: 'beheer', section: 'Instellingen' },
      { label: 'Captcha en spam', to: { name: 'captcha' }, right: 'beheer', section: 'Instellingen' },
      { label: 'Levermethodes', to: { name: 'webshop-delivery-rules' }, right: 'beheer', section: 'Webshop' },
      { label: 'Zakelijke kortingen', to: { name: 'webshop-category-discounts' }, right: 'beheer', section: 'Webshop' },
      { label: 'Verzenden', to: { name: 'webshop-shipping' }, right: 'beheer', section: 'Webshop' },
      { label: 'Zoekmachines', to: { name: 'webshop-seo' }, right: 'beheer', section: 'Webshop' },
      { label: 'DPD verzendlabels', to: { name: 'dpd' }, right: 'beheer', section: 'Koppelingen' },
      { label: 'Visma', to: { name: 'visma' }, right: 'facturen', module: 'visma', section: 'Koppelingen' },
      { label: 'Google Drive', to: { name: 'google-drive' }, right: 'beheer', section: 'Koppelingen' },
      { label: 'Back-ups', to: { name: 'backups' }, right: 'beheer', section: 'Systeem' },
      { label: 'Bewaking', to: { name: 'monitoring' }, right: 'beheer', section: 'Systeem' },
      { label: 'Overname oude app', to: { name: 'takeover' }, right: 'beheer', section: 'Systeem' },
    ],
  },
]

/**
 * The sidebar as this user may see it: items without the needed right or of a module that is off, and then empty
 * groups, are left out.
 */
export function visibleNavigation(
  groups: readonly NavGroup[],
  can: (right: string) => boolean,
  isOn: (module: string) => boolean = moduleOn,
): NavGroup[] {
  return groups
    .map((group) => ({
      ...group,
      items: group.items.filter((item) => (item.right === undefined || can(item.right)) && (item.module === undefined || isOn(item.module))),
    }))
    .filter((group) => group.items.length > 0)
}

/** Splits the items of a group into runs: loose items and blocks under one sub-heading, in the order of the list. */
export function blocksOf(items: readonly NavItem[]): NavBlock[] {
  const blocks: { section: string | null; items: NavItem[] }[] = []
  for (const item of items) {
    const section = item.section ?? null
    const last = blocks[blocks.length - 1]
    if (last !== undefined && last.section === section) last.items.push(item)
    else blocks.push({ section, items: [item] })
  }
  return blocks
}
