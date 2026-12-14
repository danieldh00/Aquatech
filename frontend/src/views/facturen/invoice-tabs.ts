import type { RouteLocationRaw } from 'vue-router'

/** The tabs above every invoice overview screen: the same strip as the old Facturen page, each tab a link. */
export const INVOICE_TABS: readonly { key: string; label: string; to: RouteLocationRaw }[] = [
  { key: 'list', label: 'Facturen', to: { name: 'invoices' } },
  { key: 'debtors', label: 'Debiteuren', to: { name: 'debtors' } },
  { key: 'visma', label: 'Visma', to: { name: 'visma' } },
  { key: 'export', label: 'Export boekhouding', to: { name: 'invoices', query: { tab: 'export' } } },
  { key: 'settings', label: 'Instellingen', to: { name: 'invoice-settings' } },
]

/** Title and intro line of the old page, above the tabs on every tab. */
export const INVOICE_TITLE = 'Facturen'
export const INVOICE_SUBTITLE = 'Facturen vanuit een werkorder (knop Factuur maken in het menu van de werkorder), uit afgeronde webshopbestellingen of als losse verkoop. Een concept pas je vrij aan; definitief krijgt hij een doorlopend nummer, een debiteur en ligt hij vast. Versturen gaat per e-mail met de factuur als PDF. De export voor de boekhouding zet elke regel onder de juiste omzetcategorie.'
