import type { RouteLocationRaw } from 'vue-router'

import type { BeheerGroup } from './beheer-menu'
import type { NavGroup, NavItem } from './navigation'

/** One step in the trail of the top bar; the last step has no `to`. */
export interface Crumb {
  readonly label: string
  readonly to?: RouteLocationRaw
}

/** Detail pages whose address does not start with the address of their sidebar entry (kept here so the main bundle stays small). */
const DETAIL_PREFIXES: Readonly<Record<string, readonly string[]>> = { '/artikelen/overzicht': ['/artikelen/artikel'] }

/** "importeren" -> "Importeren" for a sub page that has no entry of its own in the sidebar. */
function humanize(segment: string): string {
  const text = decodeURIComponent(segment).replace(/-/g, ' ')
  return text.charAt(0).toUpperCase() + text.slice(1)
}

/**
 * The trail for the open page, derived from the sidebar: group > sub-heading > entry, plus one step for a detail or
 * sub page below that entry (the record name, or the last address segment). Empty on the overview and on pages the
 * sidebar does not know. Every step but the last links to its page.
 *
 * @param path path of the open route.
 * @param groups sidebar groups the user may see.
 * @param resolve turns a sidebar target into its path.
 * @param record name of the open record, when the screen set one.
 * @param hasParams whether the open route has parameters (a detail page).
 * @param beheer the Beheer menu and the root step ("Beheer") for pages under /beheer, which the sidebar shows as one entry.
 */
export function crumbsFor(
  path: string,
  groups: readonly NavGroup[],
  resolve: (to: RouteLocationRaw) => string,
  record: string | null,
  hasParams: boolean,
  beheer?: { readonly root: Crumb; readonly groups: readonly BeheerGroup[] },
): Crumb[] {
  if (beheer !== undefined && (path === '/beheer' || path.startsWith('/beheer/'))) {
    const menu: NavGroup[] = beheer.groups.map((group) => ({ title: group.title, items: group.items }))
    const inMenu = crumbsFor(path, menu, resolve, record, hasParams)
    if (inMenu.length > 0) return [beheer.root, ...inMenu]
  }
  let best: { group: NavGroup; item: NavItem; prefix: string } | null = null
  for (const group of groups) {
    for (const item of group.items) {
      if (item.to === undefined) continue
      let own: string
      try {
        own = resolve(item.to)
      } catch {
        continue
      }
      for (const prefix of [own, ...(item.under ?? []), ...(DETAIL_PREFIXES[own] ?? [])]) {
        if (prefix === '/' || !(path === prefix || path.startsWith(prefix + '/'))) continue
        if (best === null || prefix.length > best.prefix.length) best = { group, item, prefix }
      }
    }
  }
  if (best === null) return []

  const { group, item, prefix } = best
  const rest = path.slice(prefix.length).split('/').filter((segment) => segment !== '')
  const crumbs: Crumb[] = []
  if (group.title !== null) crumbs.push({ label: group.title, to: group.items.find((other) => other.to !== undefined)?.to })
  if (item.section !== undefined && item.section !== item.label) {
    crumbs.push({ label: item.section, to: group.items.find((other) => other.section === item.section)?.to })
  }
  crumbs.push({ label: item.title ?? item.label, to: rest.length > 0 ? item.to : undefined })
  if (rest.length > 0) {
    const last = rest[rest.length - 1] ?? ''
    crumbs.push({ label: record ?? (hasParams ? 'Details' : humanize(last)) })
  }
  return crumbs
}
