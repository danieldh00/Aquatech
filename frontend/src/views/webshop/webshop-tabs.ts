import type { RouteLocationRaw } from 'vue-router'

/** The tabs above every webshop order screen: the strip of the old "Webshopbestellingen" page, each tab a link. */
export const WEBSHOP_TABS: readonly { key: string; label: string; to: RouteLocationRaw }[] = [
  { key: 'orders', label: 'Bestellingen', to: { name: 'orders' } },
  { key: 'to-pick', label: 'Te picken', to: { name: 'to-pick' } },
  { key: 'backorders', label: 'Backorders', to: { name: 'webshop-backorders' } },
  { key: 'returns', label: 'Retouren', to: { name: 'returns' } },
  { key: 'report', label: 'Rapportage', to: { name: 'webshop-report' } },
  { key: 'search-misses', label: 'Zoektermen', to: { name: 'webshop-search-misses' } },
  { key: 'funnel', label: 'Funnel', to: { name: 'webshop-funnel' } },
]

/** Title and intro line of the old page, above the tabs on every tab. */
export const WEBSHOP_TITLE = 'Webshopbestellingen'
export const WEBSHOP_SUBTITLE = 'Bestellingen, retouren en de rapportage van de eigen webshop (startpagina /).'
