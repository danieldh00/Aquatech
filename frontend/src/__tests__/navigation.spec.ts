import { describe, expect, it } from 'vitest'

import { beheerMenu, searchBeheerMenu, visibleBeheerMenu } from '../beheer-menu'
import { moduleOfBeheerScreen } from '../beheer-modules'
import { routes } from '../router/routes'
import { blocksOf, forPart, moduleOfRoute, navigation, partsIn, visibleNavigation, zonesOf, type NavGroup } from '../navigation'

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
    const single = navigation.find((group) => group.place === 'single' && group.title === null)
    expect(single?.items.map((item) => item.label)).toEqual(['Beheer'])
    expect(navigation.find((group) => group.title === 'Beheer')).toBeUndefined()
  })

  it('puts what belongs to one part of the company in its own block', () => {
    const zones = zonesOf(navigation).map((zone) => [zone.part, zone.groups.map((group) => group.title)])
    expect(zones).toEqual([
      [null, ['Aanvragen']],
      ['aquatechshop', ['Aquatechshop']],
      ['aquatechservice', ['Aquatechservice', 'Installatie']],
      ['both', ['Verkoop', 'Magazijn', 'Artikelen', 'Inkoop', null]],
    ])
  })

  it('leaves out only the entries of the other part', () => {
    expect(forPart(navigation, '')).toEqual(navigation)
    const shop = labels(forPart(navigation, 'aquatechshop'))
    const service = labels(forPart(navigation, 'aquatechservice'))
    expect(shop).toContain('Bestellingen')
    expect(shop).not.toContain('Werkorders')
    expect(shop).not.toContain('Aquatechservice')
    expect(service).toContain('Klantdossiers')
    expect(service).not.toContain('Bestellingen')
    expect(new Set([...shop, ...service])).toEqual(new Set(labels([...navigation])))
    expect(partsIn(navigation).size).toBe(2)
    expect(partsIn(forPart(navigation, 'aquatechshop'))).toEqual(new Set(['aquatechshop']))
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
    // Melding: TAK-0328, TAK-0471: the search finds both payment screens under Koppelingen, as tabs of one entry.
    expect(searchBeheerMenu(beheerMenu, 'mollie').map((group) => [group.title, group.items.map((item) => item.label)])).toEqual([['Koppelingen', ['Betalen', 'Mollie']]])
  })

  it('hides every module-bound Beheer screen and its search hits when the module is off', () => {
    const labels = (isOn: (module: string) => boolean, query = '') =>
      searchBeheerMenu(visibleBeheerMenu(() => true, isOn), query).flatMap((group) => group.items.map((item) => item.label))
    const webshopScreens = ['Webshop-inhoud', 'Levermethodes', 'Verzenden', 'Betalen (Mollie)', 'Zoekmachines']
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

  it('has no entry or search hit for the screens that left Beheer, and sends their old addresses on (Melding: TAK-0469)', () => {
    const all = visibleBeheerMenu(() => true, () => true)
    for (const name of ['Plannen', 'Zakelijke kortingen', 'Overname oude app']) {
      expect(searchBeheerMenu(all, name).flatMap((group) => group.items.map((item) => item.label))).not.toContain(name)
    }
    const redirectOf = (path: string) => routes.find((route) => route.path === path)?.redirect
    expect(redirectOf('/beheer/plannen')).toEqual({ name: 'plans' })
    expect(redirectOf('/beheer/webshop/zakelijke-kortingen')).toEqual({ name: 'price-agreements' })
    expect(redirectOf('/beheer/systeem/overname')).toEqual({ name: 'beheer' })
  })

  describe('entries with tabs (Melding: TAK-0471)', () => {
    const everything = () => visibleBeheerMenu(() => true, () => true)
    const entry = (menu: ReturnType<typeof visibleBeheerMenu>, label: string) => menu.flatMap((group) => group.items).find((item) => item.label === label)

    it('puts seven screens under three entries, each on its old address', () => {
      const tabs = (label: string) => entry(everything(), label)?.tabs?.map((tab) => [tab.label, routes.find((route) => typeof tab.to === 'object' && 'name' in tab.to && route.name === tab.to.name)?.path])
      expect(tabs('Huisstijl')).toEqual([['Kleuren', '/beheer/kleuren'], ['Documentopmaak', '/beheer/documentopmaak'], ['Mail-opmaak', '/beheer/mailopmaak']])
      expect(tabs('Betalen (Mollie)')).toEqual([['Betalen', '/beheer/webshop/betalen'], ['Mollie', '/beheer/koppelingen/mollie']])
      expect(tabs('Logboeken')).toEqual([['Logboek', '/beheer/systeem/logboek'], ['Auditlog', '/beheer/beveiliging/auditlog']])
      const labels = everything().flatMap((group) => group.items.map((item) => item.label))
      for (const label of ['Kleuren', 'Documentopmaak', 'Mail-opmaak', 'Betalen', 'Mollie', 'Logboek', 'Auditlog']) expect(labels).not.toContain(label)
    })

    it('finds every old name and opens that tab', () => {
      const names = { Kleuren: 'theme', Documentopmaak: 'document-layout', 'Mail-opmaak': 'mail-layout', Betalen: 'webshop-payment', Mollie: 'mollie', Logboek: 'logboek', Auditlog: 'audit' }
      for (const [label, name] of Object.entries(names)) {
        const hit = searchBeheerMenu(everything(), label).flatMap((group) => group.items).find((item) => item.label === label)
        expect(hit?.to).toEqual({ name })
      }
      expect(searchBeheerMenu(everything(), 'logboeken').flatMap((group) => group.items.map((item) => item.label))).toEqual(['Logboeken'])
    })

    it('leaves out tabs without the right or module, opens the first that is left, and goes when none is', () => {
      expect(entry(visibleBeheerMenu(() => true, (module) => module !== 'webshop'), 'Betalen (Mollie)')).toBeUndefined()
      expect(entry(visibleBeheerMenu((right) => right !== 'instellingen.inzien', () => true), 'Huisstijl')).toBeUndefined()
      expect(entry(visibleBeheerMenu((right) => right === 'systeem.inzien', () => true), 'Logboeken')?.to).toEqual({ name: 'logboek' })
    })
  })

  it('still finds the module of a Beheer screen', () => {
    expect(moduleOfBeheerScreen('label-templates')).toBe('etiketten')
    expect(moduleOfBeheerScreen('dpd')).toBe('orderpick')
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
