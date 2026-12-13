import type { RouteLocationRaw } from 'vue-router'

/** The tabs above every invoice overview screen: the same strip as the old Facturen page, each tab a link. */
export const INVOICE_TABS: readonly { key: string; label: string; to: RouteLocationRaw }[] = [
  { key: 'list', label: 'Facturen', to: { name: 'invoices' } },
  { key: 'debtors', label: 'Debiteuren', to: { name: 'debtors' } },
  { key: 'visma', label: 'Visma', to: { name: 'visma' } },
  { key: 'export', label: 'Export boekhouding', to: { name: 'invoices', query: { tab: 'export' } } },
  { key: 'settings', label: 'Instellingen', to: { name: 'invoice-settings' } },
]
