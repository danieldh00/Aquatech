import type { RouteLocationRaw } from 'vue-router'

import { moduleOn } from './session'

/** One entry in the sidebar. */
export interface NavItem {
  readonly label: string
  /** Title in the top bar when it differs from the menu label (the old module title, for example Webshopbestellingen). */
  readonly title?: string
  /** The screen in the app; an entry that leaves the app (the planner is its own page) has `href` instead. */
  readonly to?: RouteLocationRaw
  /** Address of a page outside the app, opened with a full page load. */
  readonly href?: string
  /** Paths that also count as this entry (its tabs and detail pages), so the menu keeps marking it. */
  readonly under?: readonly string[]
  /** Icon name from `components/nav-icons.ts`; without one the module icon shows. */
  readonly icon?: string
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
  /** Icon of the collapsible group head (old app: NAV_GROUPS). */
  readonly icon?: string
  /** Where the group sits: loose links at the top, collapsible groups, or the compact links at the bottom. */
  readonly place?: 'top' | 'footer'
  readonly items: readonly NavItem[]
}

/**
 * The sidebar of the app. A converted domain adds its screens here, in the group it had in the old app.
 * An item with `right` is only shown with that right; a group without visible items is hidden.
 */
export const navigation: readonly NavGroup[] = [
  {
    title: null,
    place: 'top',
    items: [
      { label: 'Overzicht', to: { name: 'home' }, icon: 'home' },
      { label: 'Mijn portaal', to: { name: 'portal' }, icon: 'user', right: 'portaal', module: 'portaal' },
      { label: 'Nieuws', to: { name: 'news' }, icon: 'news', module: 'nieuws', count: 'news_unread' },
    ],
  },
  {
    title: 'Verkoop',
    icon: 'tag',
    items: [
      { label: 'Offertes', to: { name: 'quotes' }, icon: 'quote', right: 'offertes', module: 'offertes' },
      { label: 'Bestellingen', title: 'Webshopbestellingen', to: { name: 'orders' }, under: ['/bestellingen', '/retouren'], icon: 'box', right: 'beheer', module: 'webshop' },
      { label: 'Klanten', to: { name: 'customers' }, icon: 'user', right: 'klanten' },
      { label: 'Klantdossiers', to: { name: 'klantdossiers' }, icon: 'folder', right: 'werkorders', module: 'klantdossier' },
      { label: 'Facturen', to: { name: 'invoices' }, icon: 'invoice', right: 'facturen', module: 'facturen' },
      { label: 'Debiteuren', to: { name: 'debtors' }, icon: 'invoice', right: 'facturen', module: 'facturen' },
    ],
  },
  {
    title: 'Magazijn',
    icon: 'box',
    items: [{ label: 'Orderpick', to: { name: 'orderpick' }, under: ['/orderpick'], icon: 'box', right: 'orderpick', module: 'orderpick' }],
  },
  {
    title: 'Artikelen',
    icon: 'box',
    items: [
      { label: 'Artikelen', to: { name: 'articles' }, icon: 'box', right: 'voorraad', module: 'voorraad' },
      { label: 'Voorraad', to: { name: 'stock' }, icon: 'box', right: 'voorraad', section: 'Voorraad', module: 'voorraad' },
      { label: 'Gereserveerd', to: { name: 'stock-reservations' }, icon: 'clipboard', right: 'voorraad', section: 'Voorraad', module: 'voorraad' },
      { label: 'Mutaties', to: { name: 'stock-movements' }, icon: 'table', right: 'voorraad', section: 'Voorraad', module: 'voorraad' },
      { label: 'Backorders', to: { name: 'backorders' }, icon: 'truck', right: 'voorraad', section: 'Voorraad', module: 'voorraad' },
      { label: 'Telling', to: { name: 'stock-counts' }, icon: 'table', right: 'voorraad', section: 'Voorraad', module: 'voorraadtelling' },
      { label: 'Indeling', to: { name: 'classification' }, icon: 'tag', right: 'voorraad', section: 'Beheer', module: 'voorraad' },
      { label: 'Prijsfactor', to: { name: 'price-factor' }, icon: 'tag', right: 'voorraad', section: 'Beheer', module: 'voorraad' },
      { label: 'Samenvoegen', to: { name: 'merge-articles' }, icon: 'tag', right: 'voorraad', section: 'Beheer', module: 'voorraad' },
      { label: 'Omzetten', to: { name: 'convert-codes' }, icon: 'tag', right: 'voorraad', section: 'Beheer', module: 'voorraad' },
      { label: 'Import en export', to: { name: 'import-export' }, icon: 'truck', right: 'voorraad', section: 'Beheer', module: 'voorraad' },
    ],
  },
  {
    title: 'Inkoop',
    icon: 'truck',
    items: [
      { label: 'Bestelvoorstel', to: { name: 'purchase-proposal' }, icon: 'clipboard', right: 'voorraad', module: 'voorraad' },
      { label: 'Inkooporders', to: { name: 'purchase-orders' }, icon: 'truck', right: 'voorraad', module: 'voorraad' },
      { label: 'Zendingen', to: { name: 'shipments' }, icon: 'truck', right: 'voorraad', module: 'voorraad' },
      { label: 'Leveranciers', to: { name: 'suppliers' }, icon: 'handshake', right: 'voorraad', module: 'voorraad' },
      { label: 'Vracht', to: { name: 'freight' }, icon: 'tag', right: 'voorraad', module: 'voorraad' },
    ],
  },
  {
    title: 'Planner & werk',
    icon: 'sprinkler',
    items: [
      { label: 'Beregeningsplanner', href: '/app/beregening/', icon: 'sprinkler', right: 'plannen', module: 'beregening' },
      { label: 'Plannen', to: { name: 'plans' }, icon: 'table', right: 'plannen', module: 'plannen' },
      { label: 'Werkorders', to: { name: 'workorders' }, icon: 'clipboard', right: 'werkorders', module: 'werkorders' },
      { label: 'Planning', to: { name: 'planning' }, icon: 'calendar', right: 'planning', module: 'planning' },
      { label: 'Urenstaat', to: { name: 'timesheet' }, icon: 'table', right: 'werkorders', module: 'werkorders' },
      { label: 'Meldingen', to: { name: 'meldingen' }, icon: 'alert', right: 'werkorders', module: 'meldingen' },
    ],
  },
  {
    title: 'Beheer',
    icon: 'shield',
    items: [
      { label: 'Gebruikers', to: { name: 'users' }, icon: 'user', right: 'beheer', section: 'Organisatie & gebruikers' },
      { label: 'Rollen', to: { name: 'roles' }, icon: 'shield', right: 'beheer', section: 'Organisatie & gebruikers' },
      { label: 'Aanvragen', to: { name: 'plan-requests' }, icon: 'table', right: 'beheer', section: 'Organisatie & gebruikers' },
      { label: 'Instellingen', to: { name: 'settings' }, icon: 'shield', right: 'beheer', section: 'Instellingen' },
      { label: 'Modules', to: { name: 'modules' }, icon: 'module', right: 'beheer', section: 'Instellingen' },
      { label: 'KPI\'s op het dashboard', to: { name: 'kpis' }, icon: 'chart', right: 'beheer', module: 'dashboard-cijfers', section: 'Instellingen' },
      { label: 'Kleuren', to: { name: 'theme' }, icon: 'shield', right: 'beheer', section: 'Instellingen' },
      { label: 'Sproeiers', to: { name: 'sprinklers' }, icon: 'sprinkler', right: 'beheer', module: 'beregening', section: 'Instellingen' },
      { label: 'Documentopmaak', to: { name: 'document-layout' }, icon: 'quote', right: 'beheer', section: 'Instellingen' },
      { label: 'Etiketten', to: { name: 'label-templates' }, icon: 'tag', right: 'beheer', module: 'etiketten', section: 'Instellingen' },
      { label: 'Mail-opmaak', to: { name: 'mail-layout' }, icon: 'news', right: 'beheer', section: 'Instellingen' },
      { label: 'Offerte-opvolging', to: { name: 'quote-follow-up' }, icon: 'quote', right: 'beheer', module: 'offertes', section: 'Instellingen' },
      { label: 'Captcha en spam', to: { name: 'captcha' }, icon: 'shield', right: 'beheer', section: 'Instellingen' },
      { label: 'Webshop-inhoud', to: { name: 'webshop-content' }, icon: 'globe', right: 'beheer', section: 'Webshop' },
      { label: 'Levermethodes', to: { name: 'webshop-delivery-rules' }, icon: 'truck', right: 'beheer', section: 'Webshop' },
      { label: 'Zakelijke kortingen', to: { name: 'webshop-category-discounts' }, icon: 'tag', right: 'beheer', section: 'Webshop' },
      { label: 'Verzenden', to: { name: 'webshop-shipping' }, icon: 'truck', right: 'beheer', section: 'Webshop' },
      { label: 'Betalen', to: { name: 'webshop-payment' }, icon: 'invoice', right: 'beheer', section: 'Webshop' },
      { label: 'Zoekmachines', to: { name: 'webshop-seo' }, icon: 'globe', right: 'beheer', section: 'Webshop' },
      { label: 'DPD verzendlabels', to: { name: 'dpd' }, icon: 'truck', right: 'beheer', section: 'Koppelingen' },
      { label: 'Visma', to: { name: 'visma-settings' }, icon: 'invoice', right: 'facturen', module: 'visma', section: 'Koppelingen' },
      { label: 'Google Drive', to: { name: 'google-drive' }, icon: 'folder', right: 'beheer', section: 'Koppelingen' },
      { label: 'Auditlog', to: { name: 'audit' }, icon: 'shield', right: 'beheer', section: 'Toegang & beveiliging' },
      { label: 'Back-ups', to: { name: 'backups' }, icon: 'shield', right: 'beheer', section: 'Systeem' },
      { label: 'Archief', to: { name: 'archive' }, icon: 'table', right: 'beheer', section: 'Systeem' },
      { label: 'Logboek', to: { name: 'logboek' }, icon: 'table', right: 'beheer', section: 'Systeem' },
      { label: 'AI-kosten', to: { name: 'ai-usage' }, icon: 'chart', right: 'beheer', section: 'Systeem' },
      { label: 'Bewaking', to: { name: 'monitoring' }, icon: 'alert', right: 'beheer', section: 'Systeem' },
      { label: 'Overname oude app', to: { name: 'takeover' }, icon: 'folder', right: 'beheer', section: 'Systeem' },
    ],
  },
  {
    title: null,
    place: 'footer',
    items: [
      { label: 'Mijn profiel', to: { name: 'security' }, icon: 'user' },
      { label: 'AI-koppeling', to: { name: 'ai-connector' }, icon: 'module', module: 'ai-koppeling' },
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

/**
 * The module (Beheer > Modules) a screen belongs to, read from the sidebar: the item with that route name, or the item
 * whose `under` paths hold the path (a detail screen such as /bestellingen/:id). Null when no module item covers it.
 */
export function moduleOfRoute(name: string | null, path: string, groups: readonly NavGroup[] = navigation): string | null {
  for (const group of groups) {
    for (const item of group.items) {
      if (item.module === undefined) continue
      const itemName = typeof item.to === 'object' && 'name' in item.to ? item.to.name : undefined
      if ((name !== null && itemName === name) || (item.under ?? []).some((prefix) => path === prefix || path.startsWith(`${prefix}/`))) {
        return item.module
      }
    }
  }
  return null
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
