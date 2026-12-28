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
  it('shows the single step Overzicht on the overview', () => {
    expect(crumbsFor('/', groups, resolve, null, false)).toEqual([{ label: 'Overzicht' }])
  })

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

  it('starts at the start page of a group that has one', () => {
    const installation: NavGroup[] = [{ title: 'Installatie', to: '/installatie', items: [{ label: 'Werkorders', to: '/werkorders' }] }]
    expect(crumbsFor('/installatie', installation, resolve, null, false)).toEqual([{ label: 'Installatie' }])
    expect(crumbsFor('/werkorders', installation, resolve, null, false)).toEqual([{ label: 'Installatie', to: '/installatie' }, { label: 'Werkorders', to: undefined }])
  })

  it('falls back to a generic label without a record name and to nothing on unknown pages', () => {
    expect(crumbsFor('/artikelen/artikel/42', groups, resolve, null, true)[2]?.label).toBe('Details')
    expect(crumbsFor('/nergens', groups, resolve, null, false)).toEqual([])
  })

  it('goes back to the list as it was, only from a detail page (Melding: TAK-0545)', () => {
    const back = (to: unknown): string => `${String(to)}?zoek=pomp`
    expect(crumbsFor('/artikelen/artikel/42', groups, resolve, 'X', true, back)[1]?.to).toBe('/artikelen/overzicht?zoek=pomp')
    expect(crumbsFor('/artikelen/voorraad', groups, resolve, null, false, back)[1]?.to).toBeUndefined()
  })
})
