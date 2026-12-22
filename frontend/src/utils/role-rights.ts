import type { Right, RightsCatalogue } from '@/api/team'

import { neededBy, rightsWithNeeds } from './rights'

/** The choices of the role editor per domain (ADR 0168): a level, extra actions from Bewerken, and the mobile app. */

const EDIT = 'bewerken'

/** The level of a domain in these rights: the highest one, or '' for none. */
export function levelOf(domain: string, rights: readonly string[], catalogue: RightsCatalogue): string {
  return Object.keys(catalogue.levels).reverse().find((level) => rights.includes(`${domain}.${level}`)) ?? ''
}

/** Extra actions of a domain. */
export function actionsOf(domain: string, catalogue: RightsCatalogue): Right[] {
  return catalogue.data.filter((right) => right.type === 'actie' && right.domain === domain)
}

/** The mobile right of a domain, when the mobile app has screens for it. */
export function mobileOf(domain: string, catalogue: RightsCatalogue): Right | undefined {
  return catalogue.data.find((right) => right.type === 'mobiel' && right.domain === domain)
}

/** The part of a label after the domain: "Voorraad: correctie boeken" gives "Correctie boeken". */
export function shortLabel(right: Right): string {
  const text = right.label.slice(right.label.indexOf(': ') + 1).trim()
  return text.charAt(0).toUpperCase() + text.slice(1)
}

/** Another level for a domain. Below Bewerken the extra actions go too, and with Geen also the mobile screens. */
export function withLevel(domain: string, level: string, rights: readonly string[], catalogue: RightsCatalogue): string[] {
  const order = Object.keys(catalogue.levels)
  const mayAct = order.indexOf(level) >= order.indexOf(EDIT)
  const kept = rights.filter((key) => {
    const right = catalogue.data.find((item) => item.key === key)
    if (right?.domain !== domain) return true
    if (right.type === 'actie') return mayAct
    return right.type === 'mobiel' && level !== ''
  })
  return rightsWithNeeds(level === '' ? kept : [...kept, `${domain}.${level}`], catalogue.data)
}

/** One right on, with what it needs, or off, with the rights that need it. */
export function withRight(key: string, on: boolean, rights: readonly string[], catalogue: RightsCatalogue): string[] {
  if (on) return rightsWithNeeds([...rights, key], catalogue.data)
  const gone = [key, ...neededBy(key, rights, catalogue.data)]
  return rights.filter((other) => !gone.includes(other))
}

export interface RoleSummary {
  /** Per level from high to low, for example "Volledig: Magazijn". */
  may: { label: string; names: string[] }[]
  mayNot: string[]
  hidden: string[]
}

/** The rights of a role in words: what it may do, may not open and does not see. */
export function summaryOf(rights: readonly string[], catalogue: RightsCatalogue): RoleSummary {
  const levels = new Map(catalogue.domains.map((domain) => [domain.key, levelOf(domain.key, rights, catalogue)]))
  const named = (level: string) => catalogue.domains.filter((domain) => levels.get(domain.key) === level).map((domain) => domain.label)
  const extra = catalogue.data.filter((right) => right.type === 'actie' && rights.includes(right.key)).map((right) => right.label)
  return {
    may: [
      ...Object.entries(catalogue.levels).reverse().map(([level, label]) => ({ label, names: named(level) })),
      { label: 'Extra', names: extra },
    ].filter((line) => line.names.length > 0),
    mayNot: named(''),
    hidden: catalogue.data.filter((right) => right.type === 'gegevens' && !rights.includes(right.key)).map((right) => right.label),
  }
}

/** The right of the fixed role Beheerder; whoever has it always has everything. */
const ADMIN = 'beheer'

export function isAdmin(rights: readonly string[]): boolean {
  return rights.includes(ADMIN)
}

/** Locked for these rights: only Beheerder has it, and nobody can be given it. */
export function isLockedFor(right: Right | undefined, rights: readonly string[]): boolean {
  return right?.locked === true && !isAdmin(rights)
}

/** Every right that is chosen in the row of a domain: levels, extra actions and the mobile app. */
export function keysOfDomain(domain: string, catalogue: RightsCatalogue): string[] {
  return catalogue.data.filter((right) => right.domain === domain).map((right) => right.key)
}

export interface RightChanges {
  added: string[]
  removed: string[]
}

/** How the rights of a person differ from the role (backend: `Rights::differences`). */
export function changesFrom(role: readonly string[], person: readonly string[]): RightChanges {
  return { added: person.filter((key) => !role.includes(key)), removed: role.filter((key) => !person.includes(key)) }
}

/** The role with the differences of a person on top (backend: `Rights::ofPerson`): what was taken away always wins. */
export function withChanges(role: readonly string[], changes: RightChanges, catalogue: RightsCatalogue): string[] {
  const full = rightsWithNeeds([...role, ...changes.added], catalogue.data).filter((key) => !changes.added.includes(key) || catalogue.data.find((right) => right.key === key)?.locked !== true)
  return full.filter((key) => !rightsWithNeeds([key], catalogue.data).some((needed) => changes.removed.includes(needed)))
}

/** Gives these rights the state they have in the role again. */
export function backToRole(keys: readonly string[], rights: readonly string[], role: readonly string[], catalogue: RightsCatalogue): string[] {
  const without = keys.filter((key) => !role.includes(key)).reduce<string[]>((left, key) => withRight(key, false, left, catalogue), [...rights])
  return keys.filter((key) => role.includes(key)).reduce<string[]>((left, key) => withRight(key, true, left, catalogue), without)
}
