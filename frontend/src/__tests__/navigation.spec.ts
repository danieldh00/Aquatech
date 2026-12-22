import { describe, expect, it } from 'vitest'

import { beheerMenu, searchBeheerMenu, visibleBeheerMenu } from '../beheer-menu'
import { moduleOfBeheerScreen } from '../beheer-modules'
import { routes } from '../router/routes'
import { blocksOf, moduleOfRoute, navigation, visibleNavigation, type NavGroup } from '../navigation'

const groups: NavGroup[] = [
  { title: null, items: [{ label: 'Overzicht', to: '/' }, { label: 'Nieuws', to: '/nieuws', module: 'nieuws' }] },
  { title: 'Beheer', items: [{ label: 'Modules', to: '/beheer/modules', right: 'beheer' }] },
  { title: 'Koppelingen', items: [{ label: 'Visma', to: '/visma', module: 'visma' }] },
]

function labels(result: NavGroup[]): string[] {
  return result.flatMap((group) => group.items.map((item) => item.label))
}

describe('visibleNavigation', () => {
  it('hides items of a module that is off and then the empty group', () => {
    const result = visibleNavigation(groups, () => true, (module) => module !== 'nieuws' && module !== 'visma')
    expect(labels(result)).toEqual(['Overzicht', 'Modules'])
    expect(result.map((group) => group.title)).toEqual([null, 'Beheer'])
  })

  it('leaves the screens meant for the phone (Magazijn) out of the pc menu', () => {
    const titles = visibleNavigation(navigation, () => true, () => true).map((group) => group.title)
    expect(titles).not.toContain('Magazijn')
    expect(navigation.find((group) => group.title === 'Magazijn')?.items.every((item) => item.device === 'phone')).toBe(true)
  })

  it('needs both the right and the module', () => {
    expect(labels(visibleNavigation(groups, () => false, () => true))).toEqual(['Overzicht', 'Nieuws', 'Visma'])
  })

  it('shows Beheer as one entry; its screens sit in the Beheer menu column', () => {
    const single = navigation.find((group) => group.place === 'single')
    expect(single?.items.map((item) => item.label)).toEqual(['Beheer'])
    expect(navigation.find((group) => group.title === 'Beheer')).toBeUndefined()
  })

  it('puts "Naar de webshop" first in the footer, only while the webshop is on', () => {
    const footer = navigation.find((group) => group.place === 'footer')
    expect(footer?.items[0]).toMatchObject({ label: 'Naar de webshop', href: '/', module: 'webshop' })
    const on = visibleNavigation(navigation, () => true, () => true).find((group) => group.place === 'footer')
    const off = visibleNavigation(navigation, () => true, (module) => module !== 'webshop').find((group) => group.place === 'footer')
    expect(on?.items.map((item) => item.label)).toContain('Naar de webshop')
    expect(off?.items.map((item) => item.label)).not.toContain('Naar de webshop')
  })

  it('keeps the old group order and hides items without the right', () => {
    expect(beheerMenu.map((group) => group.title)).toEqual(['Overzicht', 'Organisatie & gebruikers', 'Verkoop', 'Webshop', 'Modules', 'Koppelingen', 'Toegang & beveiliging', 'Systeem'])
    const visible = visibleBeheerMenu((right) => right === 'facturen.volledig', () => true)
    expect(visible.flatMap((group) => group.items.map((item) => item.label))).toEqual(['Visma eAccounting'])
    // Melding: TAK-0328: the search finds the Mollie connection under Koppelingen, next to Webshop > Betalen.
    expect(searchBeheerMenu(beheerMenu, 'mollie').map((group) => [group.title, group.items.map((item) => item.label)])).toEqual([['Webshop', ['Betalen']], ['Koppelingen', ['Mollie']]])
  })

  it('hides every module-bound Beheer screen and its search hits when the module is off', () => {
    const labels = (isOn: (module: string) => boolean, query = '') =>
      searchBeheerMenu(visibleBeheerMenu(() => true, isOn), query).flatMap((group) => group.items.map((item) => item.label))
    const webshopScreens = ['Webshop-inhoud', 'Levermethodes', 'Zakelijke kortingen', 'Verzenden', 'Betalen', 'Zoekmachines']
    expect(labels(() => true)).toEqual(expect.arrayContaining(webshopScreens))
    const off = labels((module) => module !== 'webshop')
    for (const label of webshopScreens) expect(off).not.toContain(label)
    expect(labels((module) => module !== 'webshop', 'mollie')).toEqual([])
    expect(labels((module) => module !== 'offerte-opvolging')).not.toContain('Offerte-opvolging')
  })

  it('hides the season reminders settings when that module is off', () => {
    const labels = (isOn: (module: string) => boolean) =>
      visibleBeheerMenu(() => true, isOn).flatMap((group) => group.items.map((item) => item.label))
    expect(labels(() => true)).toContain('Seizoensherinneringen')
    expect(labels((module) => module !== 'seizoensherinneringen')).not.toContain('Seizoensherinneringen')
  })

  it('opens Beheer > Overzicht > Plannen on its own Beheer route, not the planner screen', () => {
    const overview = beheerMenu.find((group) => group.title === 'Overzicht')
    const item = overview?.items.find((candidate) => candidate.label === 'Plannen')
    expect(item?.to).toEqual({ name: 'beheer-plans' })
    expect(routes.find((route) => route.name === 'beheer-plans')?.path).toBe('/beheer/plannen')
  })

  it('still finds the module of a Beheer screen', () => {
    expect(moduleOfBeheerScreen('label-templates')).toBe('etiketten')
    expect(moduleOfBeheerScreen('dpd')).toBe('orderpick')
    expect(moduleOfBeheerScreen('beheer-plans')).toBe('plannen')
    expect(moduleOfBeheerScreen('webshop-seo')).toBe('webshop')
    expect(moduleOfBeheerScreen('users')).toBeNull()
    expect(moduleOfBeheerScreen('visma-settings')).toBe('visma')
  })
})

describe('blocksOf', () => {
  it('keeps loose items loose and puts runs with the same section under one sub-heading, in list order', () => {
    const blocks = blocksOf([
      { label: 'Artikelen', to: '/a' },
      { label: 'Gereserveerd', to: '/b', section: 'Voorraad' },
      { label: 'Telling', to: '/c', section: 'Voorraad' },
      { label: 'Teksten', to: '/d', section: 'Inhoud' },
    ])
    expect(blocks.map((block) => [block.section, block.items.map((item) => item.label)])).toEqual([
      [null, ['Artikelen']],
      ['Voorraad', ['Gereserveerd', 'Telling']],
      ['Inhoud', ['Teksten']],
    ])
  })
})

describe('moduleOfRoute', () => {
  it('finds the module of a screen by route name or by the paths it covers', () => {
    expect(moduleOfRoute('suppliers', '/leveranciers')).toBe('voorraad')
    expect(moduleOfRoute('stock-counts', '/x')).toBe('voorraadtelling')
    expect(moduleOfRoute('planning', '/planning')).toBe('planning')
    expect(moduleOfRoute('return', '/retouren/abc')).toBe('webshop')
    expect(moduleOfRoute('home', '/')).toBeNull()
    expect(moduleOfRoute(null, '/retouren-x')).toBeNull()
  })
})
