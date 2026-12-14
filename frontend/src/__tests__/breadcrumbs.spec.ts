import { describe, expect, it } from 'vitest'

import { crumbsFor } from '@/breadcrumbs'
import type { NavGroup } from '@/navigation'

const groups: NavGroup[] = [
  {
    title: 'Artikelen',
    items: [
      { label: 'Artikelen', to: '/artikelen/overzicht', under: ['/artikelen/artikel'] },
      { label: 'Voorraad', to: '/artikelen/voorraad', section: 'Voorraad' },
    ],
  },
]
const resolve = (to: unknown): string => String(to)

describe('crumbsFor', () => {
  it('gives group, page and record name for a detail page', () => {
    const crumbs = crumbsFor('/artikelen/artikel/42', groups, resolve, 'UD.KBI.20.12', true)
    expect(crumbs.map((crumb) => crumb.label)).toEqual(['Artikelen', 'Artikelen', 'UD.KBI.20.12'])
    expect(crumbs.map((crumb) => crumb.to !== undefined)).toEqual([true, true, false])
  })

  it('has no link on the last crumb of a list page and skips a sub-heading equal to the page', () => {
    const crumbs = crumbsFor('/artikelen/voorraad', groups, resolve, null, false)
    expect(crumbs.map((crumb) => crumb.label)).toEqual(['Artikelen', 'Voorraad'])
    expect(crumbs[1]?.to).toBeUndefined()
  })

  it('falls back to a generic label without a record name and to nothing on unknown pages', () => {
    expect(crumbsFor('/artikelen/artikel/42', groups, resolve, null, true)[2]?.label).toBe('Details')
    expect(crumbsFor('/nergens', groups, resolve, null, false)).toEqual([])
  })

  it('puts Beheer first for pages under /beheer', () => {
    const beheer = { root: { label: 'Beheer', to: '/beheer/aanvragen' }, groups: [{ title: 'Koppelingen', items: [{ label: 'DPD', to: '/beheer/koppelingen/dpd', right: 'beheer' }] }] }
    const crumbs = crumbsFor('/beheer/koppelingen/dpd', groups, resolve, null, false, beheer)
    expect(crumbs.map((crumb) => crumb.label)).toEqual(['Beheer', 'Koppelingen', 'DPD'])
  })
})
