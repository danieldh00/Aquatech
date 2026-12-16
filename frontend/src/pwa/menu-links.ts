import type { NavItem } from '@/navigation'

/**
 * The menu of the mobile app is the menu of the pc (Melding: TAK-0036, hard requirement: same names, same order).
 * Its entries name screens of the app (`to`); the mobile app is a page of its own, so every entry becomes a plain link
 * to the address of that screen under /app/. The addresses are listed here instead of loading the app's routes: that
 * import reshaped the shared chunks and pushed the main bundle over its budget. A test checks this list against the
 * router, so a new menu entry without an address fails the build.
 */
export const MENU_PATHS: Readonly<Record<string, string>> = {
  home: '/',
  portal: '/portaal',
  news: '/nieuws',
  quotes: '/offertes',
  orders: '/bestellingen',
  customers: '/klanten',
  klantdossiers: '/klantdossiers',
  invoices: '/facturen',
  debtors: '/debiteuren',
  orderpick: '/orderpick',
  articles: '/artikelen/overzicht',
  stock: '/artikelen/voorraad',
  'stock-reservations': '/artikelen/gereserveerd',
  'stock-movements': '/artikelen/mutaties',
  backorders: '/artikelen/backorders',
  'stock-counts': '/artikelen/telling',
  classification: '/artikelen/indeling',
  'price-factor': '/artikelen/prijsfactor',
  'merge-articles': '/artikelen/samenvoegen',
  'convert-codes': '/artikelen/omzetten',
  'import-export': '/artikelen/import-export',
  'purchase-proposal': '/bestelvoorstel',
  'purchase-orders': '/inkooporders',
  shipments: '/zendingen',
  suppliers: '/leveranciers',
  freight: '/inkoop/vracht',
  plans: '/plannen',
  workorders: '/werkorders',
  planning: '/planning',
  timesheet: '/werkorders/urenstaat',
  meldingen: '/meldingen',
  'plan-requests': '/beheer/aanvragen',
  security: '/beveiliging',
}

/** The address an entry of the pc menu opens, or null when it names no known screen. */
export function hrefOf(item: NavItem): string | null {
  if (item.href !== undefined) return item.href
  const to = item.to
  if (typeof to !== 'object' || !('name' in to) || typeof to.name !== 'string') return null
  const path = MENU_PATHS[to.name]
  return path === undefined ? null : `/app${path}`
}
