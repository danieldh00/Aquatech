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
  { title: null, items: [{ label: 'Overzicht', to: { name: 'home' } }, { label: 'Nieuws', to: { name: 'news' }, module: 'nieuws' }] },
  {
    title: 'Verkoop',
    items: [
      { label: 'Klanten', to: { name: 'customers' }, right: 'klanten' },
      { label: 'Debiteuren', to: { name: 'debtors' }, right: 'facturen' },
    ],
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
      { label: 'Gebruikers', to: { name: 'users' }, right: 'beheer' },
      { label: 'Rollen', to: { name: 'roles' }, right: 'beheer' },
      { label: 'Instellingen', to: { name: 'settings' }, right: 'beheer' },
      { label: 'Modules', to: { name: 'modules' }, right: 'beheer' },
      { label: 'Kleuren', to: { name: 'theme' }, right: 'beheer' },
      { label: 'Documentopmaak', to: { name: 'document-layout' }, right: 'beheer' },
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
