import { computed, reactive } from 'vue'

import { session } from './session'

/**
 * The part of the company somebody works in (Melding: TAK-0621): the webshop, the installation work, or both. It is only a
 * view: it hides the menu entries of the other part and sets the filter Soort of the lists, and never gives or takes a right.
 */
export type Part = 'aquatechshop' | 'aquatechservice'

export const PARTS: readonly { key: Part; label: string; icon: string }[] = [
  { key: 'aquatechshop', label: 'Aquatechshop', icon: 'cart' },
  { key: 'aquatechservice', label: 'Aquatechservice', icon: 'sprinkler' },
]

/** Made in this visit, per user; also holds the choice when the browser keeps nothing. */
const chosen = reactive<Record<string, Part | ''>>({})
const keyOf = (userId: string): string => `aquatech_part_${userId}`

/** The choice of this user in this browser; empty is both parts. */
export function partOf(userId: string): Part | '' {
  const now = chosen[userId]
  if (now !== undefined) return now
  try {
    const stored = localStorage.getItem(keyOf(userId))
    return PARTS.find((part) => part.key === stored)?.key ?? ''
  } catch {
    return ''
  }
}

/** The part the signed-in user works in now; empty is both. */
export const part = computed<Part | ''>(() => (session.user === null ? '' : partOf(session.user.id)))

/** Chooses a part for the signed-in user and remembers it for the next visit. */
export function choosePart(value: Part | ''): void {
  const userId = session.user?.id
  if (userId === undefined) return
  chosen[userId] = value
  try {
    localStorage.setItem(keyOf(userId), value)
  } catch {
    // No storage: the choice lasts until the page is loaded again.
  }
}

/** The filter Soort that goes with the part: Handel is the webshop, Installatie the installation work. */
export function partKind(): 'handel' | 'installatie' | '' {
  if (part.value === '') return ''
  return part.value === 'aquatechshop' ? 'handel' : 'installatie'
}

/**
 * The address of a list behind a count (a task, a KPI): counts cover both parts, so the list has to show both as well,
 * also for somebody who chose one part. Other screens keep their address.
 */
export function ofBothParts(route: string): string {
  if (part.value === '' || !/^\/(offertes|bestellingen|werkorders|facturen)(\?|$)/.test(route)) return route
  return `${route}${route.includes('?') ? '&' : '?'}soort=`
}
