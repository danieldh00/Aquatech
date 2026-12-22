import type { RouteLocationRaw } from 'vue-router'

import { can } from '@/session'

interface WebshopTab {
  readonly key: string
  readonly label: string
  readonly to: RouteLocationRaw
  readonly right: string
}

const ALL_TABS: readonly WebshopTab[] = [
  { key: 'orders', label: 'Bestellingen', to: { name: 'orders' }, right: 'verkooporders.inzien' },
  { key: 'to-pick', label: 'Te picken', to: { name: 'to-pick' }, right: 'verkooporders.inzien' },
  { key: 'backorders', label: 'Backorders', to: { name: 'webshop-backorders' }, right: 'verkooporders.inzien' },
  { key: 'returns', label: 'Retouren', to: { name: 'returns' }, right: 'verkooporders.inzien' },
  { key: 'report', label: 'Rapportage', to: { name: 'webshop-report' }, right: 'rapportages.inzien+gegevens.projectbedragen' },
  { key: 'search-misses', label: 'Zoektermen', to: { name: 'webshop-search-misses' }, right: 'rapportages.inzien' },
  { key: 'funnel', label: 'Funnel', to: { name: 'webshop-funnel' }, right: 'rapportages.inzien' },
]

/** The tabs above every webshop order screen that this user may open: the strip of the old "Webshopbestellingen" page, each tab a link. */
export function webshopTabs(): readonly WebshopTab[] {
  return ALL_TABS.filter((tab) => can(tab.right))
}

/** Title and intro line of the old page, above the tabs on every tab. */
export const WEBSHOP_TITLE = 'Webshopbestellingen'
export const WEBSHOP_SUBTITLE = 'Bestellingen, retouren en de rapportage van de eigen webshop (startpagina /).'
