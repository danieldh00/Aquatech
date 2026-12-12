import type { RouteLocationRaw } from 'vue-router'

/** One entry in the sidebar. */
export interface NavItem {
  readonly label: string
  readonly to: RouteLocationRaw
  /** Only shown to a user whose role has this right (the route checks it too). */
  readonly right?: string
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
  { title: null, items: [{ label: 'Overzicht', to: { name: 'home' } }, { label: 'Nieuws', to: { name: 'news' } }] },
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
    ],
  },
  {
    title: 'Verkoop',
    items: [
      { label: 'Klanten', to: { name: 'customers' }, right: 'klanten' },
      { label: 'Debiteuren', to: { name: 'debtors' }, right: 'facturen' },
    ],
  },
  { title: 'Account', items: [{ label: 'Beveiliging', to: { name: 'security' } }] },
  {
    title: 'Beheer',
    items: [
      { label: 'Gebruikers', to: { name: 'users' }, right: 'beheer' },
      { label: 'Rollen', to: { name: 'roles' }, right: 'beheer' },
    ],
  },
]

/** The sidebar as this user may see it: items without the needed right and then empty groups are left out. */
export function visibleNavigation(groups: readonly NavGroup[], can: (right: string) => boolean): NavGroup[] {
  return groups
    .map((group) => ({ ...group, items: group.items.filter((item) => item.right === undefined || can(item.right)) }))
    .filter((group) => group.items.length > 0)
}
