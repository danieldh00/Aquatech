import type { RouteLocationRaw } from 'vue-router'

import type { Part } from './part'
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
  /** Hidden for a user who has this right, because that user reaches the screen another way. */
  readonly unless?: string
  /** Only shown while this module is switched on (Beheer > Modules); the server checks it too. */
  readonly module?: string
  /**
   * Collapsible sub-heading inside the group (for example Artikelen > Voorraad, Inhoud, Beheer). Items with the same
   * section follow each other in the list; the block is open while it holds the current page.
   */
  readonly section?: string
  /** Field of /api/me with a number shown as a badge next to the label (for example unread news); 0 shows nothing. */
  readonly count?: 'news_unread' | 'customer_notes_mine' | 'inquiries_shop' | 'inquiries_service'
  /**
   * `phone`: a screen meant for the phone (scanning in the warehouse). The pc menu leaves it out, while its address keeps
   * working; the mobile app (/pwa) has it in its own menu (Melding: TAK-0132).
   */
  readonly device?: 'phone'
  /** The part of the company this entry belongs to, in a group that holds both (Melding: TAK-0621). */
  readonly part?: Part
}

/** A run of items in a group: without `section` they stand loose, with one they sit under a collapsible sub-heading. */
export interface NavBlock {
  readonly section: string | null
  readonly items: readonly NavItem[]
}

/** A titled block of entries in the sidebar; a group without a title sits at the top. */
export interface NavGroup {
  readonly title: string | null
  /** Start page of the group: a click on the head opens it (and unfolds the group). Without one the head only unfolds. */
  readonly to?: RouteLocationRaw
  /** Icon of the collapsible group head (old app: NAV_GROUPS). */
  readonly icon?: string
  /** Where the group sits: loose links at the top, loose links between the groups, collapsible groups, or the compact links at the bottom. */
  readonly place?: 'top' | 'single' | 'footer'
  /** The part of the company the group belongs to; the sidebar shows it in the block of that part. `both` is used by the two parts. */
  readonly part?: Part | 'both'
  readonly items: readonly NavItem[]
}

/** Whoever may open at least one screen of Beheer sees the entry; the screens are in beheer-menu.ts. */
const BEHEER_ANY = 'instellingen.inzien|systeem.inzien|webshop.inzien|artikelen.volledig|voorraad.volledig|facturen.volledig|beheer'
/** The plan screens need two rights together; `+` binds weaker than `|`, hence the list twice. */
const BEHEER_RIGHTS = `${BEHEER_ANY}|plannen.volledig+${BEHEER_ANY}|plannen.alle`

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
      { label: 'Nieuws', to: { name: 'news' }, icon: 'news', right: 'nieuws.inzien', module: 'nieuws', count: 'news_unread' },
    ],
  },
  {
    // What visitors ask, per site (Melding: TAK-0620); not part of Verkoop, because the service site has its own.
    title: 'Aanvragen',
    icon: 'mail',
    items: [
      { label: 'Aquatechshop', to: { name: 'inquiries-shop' }, icon: 'cart', right: 'klanten.inzien', count: 'inquiries_shop', under: ['/aanvragen/aquatechshop'], part: 'aquatechshop' },
      { label: 'Aquatechservice', to: { name: 'inquiries-service' }, icon: 'sprinkler', right: 'klanten.inzien', count: 'inquiries_service', under: ['/aanvragen/aquatechservice'], part: 'aquatechservice' },
      { label: 'Geleerd', to: { name: 'lessons' }, icon: 'news', right: 'klanten.inzien' },
    ],
  },
  {
    title: 'Aquatechshop',
    place: 'single',
    part: 'aquatechshop',
    items: [
      { label: 'Bestellingen', title: 'Webshopbestellingen', to: { name: 'orders' }, under: ['/bestellingen', '/retouren'], icon: 'box', right: 'verkooporders.inzien', module: 'webshop' },
      // The reports sit as tabs under Bestellingen; whoever may not see the orders reaches them here.
      { label: 'Verkooprapport', to: { name: 'webshop-report' }, icon: 'table', right: 'rapportages.inzien+gegevens.projectbedragen', unless: 'verkooporders.inzien', module: 'webshop' },
    ],
  },
  {
    title: 'Aquatechservice',
    place: 'single',
    part: 'aquatechservice',
    items: [
      { label: 'Website', to: { name: 'website' }, icon: 'globe', right: 'website.inzien' },
      { label: 'Websitecijfers', to: { name: 'site-figures' }, icon: 'table', right: 'rapportages.inzien' },
    ],
  },
  {
    // Everything about the installation work stays in this group (TAK-0351); the head opens the start page.
    title: 'Installatie',
    to: { name: 'installation' },
    icon: 'wrench',
    part: 'aquatechservice',
    items: [
      { label: 'Werkorders', to: { name: 'workorders' }, icon: 'clipboard', right: 'werkorders.inzien', module: 'werkorders' },
      { label: 'Planning', to: { name: 'planning' }, icon: 'calendar', right: 'planning.inzien', module: 'planning' },
      { label: 'Beregeningsplanner', href: '/app/beregening/', icon: 'sprinkler', right: 'plannen.inzien', module: 'beregening' },
      { label: 'Plannen', to: { name: 'plans' }, icon: 'table', right: 'plannen.inzien', module: 'plannen' },
      { label: 'Urenstaat', to: { name: 'timesheet' }, icon: 'table', right: 'werkorders.inzien', module: 'werkorders' },
      { label: 'Klantdossiers', to: { name: 'klantdossiers' }, icon: 'folder', right: 'werkorders.inzien', module: 'klantdossier' },
      { label: 'Resultaat per project', to: { name: 'project-results' }, icon: 'chart', right: 'gegevens.nacalculatie', module: 'nacalculatie' },
      { label: 'Meldingen', to: { name: 'meldingen' }, icon: 'alert', right: 'werkorders.inzien', module: 'meldingen' },
    ],
  },
  {
    title: 'Verkoop',
    icon: 'tag',
    part: 'both',
    items: [
      { label: 'Offertes', to: { name: 'quotes' }, icon: 'quote', right: 'offertes.inzien', module: 'offertes' },
      { label: 'Klanten', to: { name: 'customers' }, icon: 'user', right: 'klanten.inzien' },
      { label: 'Klantnotities', to: { name: 'customer-notes' }, icon: 'news', right: 'klanten.inzien', module: 'pwa-klantnotities', count: 'customer_notes_mine' },
      { label: 'Facturen', to: { name: 'invoices' }, under: ['/facturen'], icon: 'invoice', right: 'facturen.inzien', module: 'facturen' },
      { label: 'Debiteuren', to: { name: 'debtors' }, icon: 'invoice', right: 'facturen.inzien', module: 'facturen' },
    ],
  },
  {
    title: 'Magazijn',
    icon: 'box',
    part: 'both',
    items: [{ label: 'Orderpick', to: { name: 'orderpick' }, under: ['/orderpick'], icon: 'box', right: 'magazijn.inzien', module: 'orderpick', device: 'phone' }],
  },
  {
    title: 'Artikelen',
    icon: 'box',
    part: 'both',
    items: [
      { label: 'Artikelen', to: { name: 'articles' }, icon: 'box', right: 'artikelen.inzien', module: 'voorraad' },
      { label: 'Voorraad', to: { name: 'stock' }, icon: 'box', right: 'voorraad.inzien', section: 'Voorraad', module: 'voorraad' },
      { label: 'Gereserveerd', to: { name: 'stock-reservations' }, icon: 'clipboard', right: 'voorraad.inzien', section: 'Voorraad', module: 'voorraad' },
      { label: 'Mutaties', to: { name: 'stock-movements' }, icon: 'table', right: 'voorraad.inzien', section: 'Voorraad', module: 'voorraad' },
      { label: 'Backorders', to: { name: 'backorders' }, icon: 'truck', right: 'voorraad.inzien', section: 'Voorraad', module: 'voorraad' },
      { label: 'Voorraad boeken', to: { name: 'stock-booking' }, icon: 'box', right: 'voorraad.bewerken', section: 'Voorraad', module: 'voorraad' },
      { label: 'Telling', to: { name: 'stock-counts' }, icon: 'table', right: 'voorraad.inzien', section: 'Voorraad', module: 'voorraadtelling' },
      { label: 'Indeling', to: { name: 'classification' }, icon: 'tag', right: 'artikelen.inzien', section: 'Beheer', module: 'voorraad' },
      { label: 'Prijsfactor', to: { name: 'price-factor' }, icon: 'tag', right: 'artikelen.inzien+gegevens.inkoopprijzen', section: 'Beheer', module: 'voorraad' },
      { label: 'Prijzen na te kijken', to: { name: 'price-proposals' }, icon: 'tag', right: 'artikelen.inzien+gegevens.inkoopprijzen', section: 'Beheer', module: 'voorraad' },
      { label: 'Samenvoegen', to: { name: 'merge-articles' }, icon: 'tag', right: 'artikelen.volledig', section: 'Beheer', module: 'voorraad' },
      { label: 'Omzetten', to: { name: 'convert-codes' }, icon: 'tag', right: 'artikelen.volledig', section: 'Beheer', module: 'voorraad' },
      { label: 'Import en export', to: { name: 'import-export' }, icon: 'truck', right: 'artikelen.importexport', section: 'Beheer', module: 'voorraad' },
    ],
  },
  {
    title: 'Inkoop',
    icon: 'truck',
    part: 'both',
    items: [
      { label: 'Bestelvoorstel', to: { name: 'purchase-proposal' }, icon: 'clipboard', right: 'inkoop.inzien', module: 'voorraad' },
      { label: 'Inkooporders', to: { name: 'purchase-orders' }, icon: 'truck', right: 'inkoop.inzien', module: 'voorraad' },
      { label: 'Zendingen', to: { name: 'shipments' }, icon: 'truck', right: 'inkoop.inzien', module: 'voorraad' },
      { label: 'Leveranciers', to: { name: 'suppliers' }, icon: 'handshake', right: 'inkoop.inzien', module: 'voorraad' },
      { label: 'Vracht', to: { name: 'freight' }, icon: 'tag', right: 'voorraad.inzien+gegevens.inkoopprijzen', module: 'voorraad' },
    ],
  },
  {
    // One entry like in the old app; the groups and screens of Beheer sit in the menu column of the page (beheer-menu.ts).
    title: null,
    place: 'single',
    part: 'both',
    items: [{ label: 'Beheer', to: { name: 'beheer' }, under: ['/beheer'], icon: 'shield', right: BEHEER_RIGHTS }],
  },
  {
    title: null,
    place: 'footer',
    items: [
      { label: 'Naar de webshop', href: '/', icon: 'cart', module: 'webshop' },
      { label: 'Mijn profiel', to: { name: 'security' }, icon: 'user' },
    ],
  },
]

/**
 * The sidebar as this user may see it: items without the needed right or of a module that is off, and then empty
 * groups, are left out. Screens meant for the phone are left out too: the mobile app has its own menu.
 */
export function visibleNavigation(
  groups: readonly NavGroup[],
  can: (right: string) => boolean,
  isOn: (module: string) => boolean = moduleOn,
): NavGroup[] {
  return groups
    .map((group) => ({
      ...group,
      items: group.items.filter((item) =>
        (item.right === undefined || can(item.right))
        && (item.unless === undefined || !can(item.unless))
        && (item.module === undefined || isOn(item.module))
        && item.device !== 'phone'),
    }))
    .filter((group) => group.items.length > 0)
}

/** The parts of the company this menu has entries of. */
export function partsIn(groups: readonly NavGroup[]): Set<Part> {
  const parts = new Set<Part>()
  for (const { part, items } of groups) {
    if (part !== undefined && part !== 'both') parts.add(part)
    for (const item of items) if (item.part !== undefined) parts.add(item.part)
  }
  return parts
}

/** The menu for somebody who works in one part: without the entries of the other part. Empty is both parts. */
export function forPart(groups: readonly NavGroup[], part: Part | ''): NavGroup[] {
  const fits = (own: Part | 'both' | undefined): boolean => part === '' || own === undefined || own === 'both' || own === part
  return groups
    .filter((group) => fits(group.part))
    .map((group) => ({ ...group, items: group.items.filter((item) => fits(item.part)) }))
    .filter((group) => group.items.length > 0)
}

/** Groups that follow each other and belong to the same part: one block of the sidebar. */
export interface NavZone {
  readonly part: Part | 'both' | null
  readonly groups: readonly NavGroup[]
}

/** The blocks between the links at the top and those at the bottom. */
export function zonesOf(groups: readonly NavGroup[]): NavZone[] {
  const zones: { part: Part | 'both' | null; groups: NavGroup[] }[] = []
  for (const group of groups) {
    if (group.place === 'top' || group.place === 'footer') continue
    const last = zones[zones.length - 1]
    if (last !== undefined && last.part === (group.part ?? null)) last.groups.push(group)
    else zones.push({ part: group.part ?? null, groups: [group] })
  }
  return zones
}

/**
 * The module (Beheer > Modules) a screen belongs to, read from the sidebar: the item with that route name, or the item
 * whose `under` paths hold the path (a detail screen such as /bestellingen/:id). Null when no module item covers it;
 * Beheer settings screens are then looked up in `beheer-modules.ts` (a chunk of its own, not in the main bundle).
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

/** Rights with which the block and the bell of open tasks can hold something (backend: Dashboard\OpenTasks). */
export const TASK_RIGHTS = 'planning.inzien|verkooporders.inzien|facturen.inzien|inkoop.inzien|artikelen.inzien'
