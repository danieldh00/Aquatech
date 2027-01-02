import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner } from '@/__tests__/fake-api'

import { loginAddress, pwaAccess } from '../access'
import { platformOf, showInstallTip } from '../install-tip'
import { PWA_SCREENS, placeScreens, screenAllowed, screensFor } from '../pwa-screens'
import { pwaRoutes } from '../router'

const withPwa = { ...owner, modules: {} }

describe('pwaAccess', () => {
  it('asks to sign in without a session', () => {
    expect(pwaAccess(null)).toBe('login')
  })

  it('sends a user without 2FA to the security page first', () => {
    expect(pwaAccess({ ...withPwa, two_factor_missing: true })).toBe('two-factor')
  })

  it('opens for a fitter without 2FA', () => {
    expect(pwaAccess({ ...withPwa, two_factor_missing: false })).toBe('ok')
  })

  it('refuses while the module is off', () => {
    expect(pwaAccess({ ...withPwa, modules: { pwa: false } })).toBe('module-off')
  })

  it('refuses a role without the right Mobiele app', () => {
    expect(pwaAccess({ ...withPwa, rights: owner.rights.filter((right) => right !== 'mobiel.app') })).toBe('no-right')
  })

  it('opens the app for a role with the right while the module is on', () => {
    expect(pwaAccess(withPwa)).toBe('ok')
  })

  it('builds a sign-in address that returns to the page', () => {
    expect(loginAddress('/pwa/?x=1')).toBe('/app/inloggen?terug=%2Fpwa%2F%3Fx%3D1')
  })
})

describe('screensFor', () => {
  it('shows only the screens the role and the modules allow', () => {
    const labels = screensFor((right) => ['mobiel.app', 'mobiel.inkoop', 'mobiel.inkoop+inkoop.bewerken'].includes(right), () => true).map((screen) => screen.label)
    expect(labels).toEqual(['Start', 'Gesprek vastleggen', 'Inkooporders', 'Notities'])
  })

  it('hides a screen whose module is off', () => {
    const labels = screensFor(() => true, (module) => module !== 'ontvangst').map((screen) => screen.label)
    expect(labels).not.toContain('Ontvangen')
    expect(labels).toContain('Picken')
  })

  it.each(['mobiel.magazijn', 'mobiel.voorraad'])('opens Ontvangen and Tellen with %s', (own) => {
    const may = (rights: string[]) => (right: string): boolean => right.split('+').every((part) => part.split('|').some((key) => rights.includes(key)))
    const can = may([own, 'voorraad.bewerken'])
    // Without booking stock there is nothing to receive.
    expect(screensFor(may([own]), () => true).map((screen) => screen.label)).not.toContain('Ontvangen')
    expect(screensFor(can, () => true).map((screen) => screen.label)).toEqual(expect.arrayContaining(['Ontvangen', 'Tellen']))
    expect(screenAllowed('/ontvangst', can, () => true)).toBe(true)
    expect(screenAllowed('/ontvangst', (right) => right.split('|').includes('mobiel.klanten'), () => true)).toBe(false)
  })

  it('hides each screen without its right and while the module it works on is off (Melding: TAK-0470)', () => {
    const all = (): boolean => true
    const labels = (off: string) => screensFor(all, (module) => module !== off).map((screen) => screen.label)
    const hiddenBy: Record<string, string[]> = {
      planning: ['Planning'],
      werkorders: ['Planning', 'Werkbon'],
      voorraad: ['Voorraad', 'Gesprek vastleggen', 'Inkooporders'],
      offertes: ['Offerte'],
      facturen: ['Facturen'],
      orderpick: ['Picken', 'Ontvangen', 'Tellen'],
      ontvangst: ['Ontvangen'],
      voorraadtelling: ['Tellen'],
    }
    const every = PWA_SCREENS.map((screen) => screen.label)
    for (const [module, hidden] of Object.entries(hiddenBy)) {
      expect(labels(module)).toEqual(every.filter((label) => !hidden.includes(label)))
    }
    for (const screen of PWA_SCREENS.filter((candidate) => candidate.right !== null)) {
      expect(screenAllowed(screen.to, (right) => right !== screen.right, () => true)).toBe(false)
    }
    // Only real modules: a screen has no switch of its own in Beheer > Modules.
    expect(PWA_SCREENS.flatMap((screen) => screen.modules).filter((module) => module.startsWith('pwa'))).toEqual([])
  })

  it('shows each new part only with its own right', () => {
    const only = (right: string) => screensFor((given) => given === right, () => true).map((screen) => screen.label)
    expect(only('mobiel.planning')).toEqual(['Start', 'Planning'])
    expect(only('mobiel.werkorders')).toEqual(['Start', 'Werkbon'])
    expect(only('mobiel.klanten')).toEqual(['Start', 'Klanten', 'Aanvragen'])
    expect(only('mobiel.artikelen')).toEqual(['Start', 'Voorraad'])
    expect(only('mobiel.offertes+offertes.bewerken')).toEqual(['Start', 'Offerte'])
    expect(only('mobiel.app')).toEqual(['Start', 'Notities'])
    expect(only('mobiel.facturen')).toEqual(['Start', 'Facturen'])
    expect(only('mobiel.rapportages')).toEqual(['Start', 'Cijfers website'])
  })

  it('names only paths inside the app that its router knows', () => {
    const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
    for (const screen of PWA_SCREENS) {
      expect(screen.to.startsWith('/app')).toBe(false)
      expect(router.resolve(screen.to).name).not.toBe(undefined)
      expect(router.resolve(screen.to).matched[0]?.path).not.toBe('/:rest(.*)*')
    }
  })
})

describe('placeScreens (Melding: TAK-0691)', () => {
  const labels = (screens: { label: string }[]) => screens.map((screen) => screen.label)

  it('puts the first screens in the bar and the rest on Start', () => {
    const noPlanning = placeScreens(screensFor(() => true, (module) => !['planning', 'werkorders'].includes(module)))
    expect(labels(noPlanning.bar)).toEqual(['Start', 'Klanten', 'Aanvragen', 'Voorraad'])
    expect(labels(noPlanning.tiles)).toEqual(['Offerte', 'Facturen', 'Cijfers website', 'Gesprek vastleggen', 'Inkooporders', 'Picken', 'Ontvangen', 'Tellen', 'Notities'])
  })

  it('keeps every screen reachable exactly once, for every set of rights', () => {
    const rights = [...new Set(PWA_SCREENS.flatMap((screen) => (screen.right === null ? [] : [screen.right])))]
    for (let mask = 0; mask < 2 ** rights.length; mask += 1) {
      const screens = screensFor((right) => (mask & (1 << rights.indexOf(right))) !== 0, () => true)
      const { bar, tiles } = placeScreens(screens)
      expect(bar[0]?.to).toBe('/')
      expect([...bar, ...tiles].map((screen) => screen.to).sort()).toEqual(screens.map((screen) => screen.to).sort())
    }
  })

  it('has no tiles when everything fits in the bar', () => {
    expect(placeScreens(screensFor((right) => ['mobiel.app', 'mobiel.klanten'].includes(right), () => true)).tiles).toEqual([])
  })

  it('keeps Gesprek vastleggen on Start, also with few rights', () => {
    const few = placeScreens(screensFor((right) => right === 'mobiel.inkoop+inkoop.bewerken', () => true))
    expect([labels(few.bar), labels(few.tiles)]).toEqual([['Start'], ['Gesprek vastleggen']])
  })
})

describe('install tip', () => {
  it('knows the iPhone and the iPad', () => {
    expect(platformOf('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)', 5)).toBe('ios')
    expect(platformOf('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', 5)).toBe('ios')
    expect(platformOf('Mozilla/5.0 (Linux; Android 15)', 5)).toBe('other')
  })

  it('never shows when the app runs from the home screen', () => {
    const storage = { getItem: () => null } as unknown as Storage
    const standalone = { matchMedia: () => ({ matches: true }) as unknown as MediaQueryList, navigator: {} as Navigator, localStorage: storage }
    expect(showInstallTip(standalone)).toBe(false)
    expect(showInstallTip({ ...standalone, matchMedia: () => ({ matches: false }) as unknown as MediaQueryList })).toBe(true)
  })
})
