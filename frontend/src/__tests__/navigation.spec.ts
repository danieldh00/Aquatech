import { describe, expect, it } from 'vitest'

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

  it('needs both the right and the module', () => {
    expect(labels(visibleNavigation(groups, () => false, () => true))).toEqual(['Overzicht', 'Nieuws', 'Visma'])
  })

  it('puts the four settings screens in Beheer, only with the right beheer', () => {
    const beheer = navigation.find((group) => group.title === 'Beheer')
    const settings = beheer?.items.filter((item) => ['Instellingen', 'Modules', 'Kleuren', 'Documentopmaak'].includes(item.label)) ?? []
    expect(settings).toHaveLength(4)
    expect(settings.every((item) => item.right === 'beheer')).toBe(true)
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
