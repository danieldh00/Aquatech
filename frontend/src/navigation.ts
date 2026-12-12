import type { RouteLocationRaw } from 'vue-router'

/** One entry in the sidebar. */
export interface NavItem {
  readonly label: string
  readonly to: RouteLocationRaw
}

/** A titled block of entries in the sidebar; a group without a title sits at the top. */
export interface NavGroup {
  readonly title: string | null
  readonly items: readonly NavItem[]
}

/**
 * The sidebar of the app. A converted domain adds its screens here, in the group it had in the old app.
 * Rights per item follow with the roles (phase 1).
 */
export const navigation: readonly NavGroup[] = [
  { title: null, items: [{ label: 'Overzicht', to: { name: 'home' } }] },
  { title: 'Account', items: [{ label: 'Beveiliging', to: { name: 'security' } }] },
]
