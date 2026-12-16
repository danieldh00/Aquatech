import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner } from '@/__tests__/fake-api'

import { loginAddress, pwaAccess } from '../access'
import { platformOf, showInstallTip } from '../install-tip'
import { PWA_SCREENS, screenAllowed, screensFor } from '../pwa-screens'
import { pwaRoutes } from '../router'

const withPwa = { ...owner, rights: [...owner.rights, 'pwa'], modules: {} }

describe('pwaAccess', () => {
  it('asks to sign in without a session', () => {
    expect(pwaAccess(null)).toBe('login')
  })

  it('sends a user without 2FA to the security page first', () => {
    expect(pwaAccess({ ...withPwa, two_factor_enabled: false })).toBe('two-factor')
  })

  it('refuses while the module is off', () => {
    expect(pwaAccess({ ...withPwa, modules: { pwa: false } })).toBe('module-off')
  })

  it('refuses a role without the right Mobiele app', () => {
    expect(pwaAccess({ ...withPwa, rights: owner.rights })).toBe('no-right')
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
    const labels = screensFor((right) => right === 'pwa.inkoop', () => true).map((screen) => screen.label)
    expect(labels).toEqual(['Start', 'Gesprek vastleggen', 'Inkooporders'])
  })

  it('hides a screen whose module is off', () => {
    const labels = screensFor(() => true, (module) => module !== 'ontvangst').map((screen) => screen.label)
    expect(labels).not.toContain('Ontvangen')
    expect(labels).toContain('Picken')
  })

  it('opens Ontvangen only with the right Mobiele app: ontvangst', () => {
    expect(screensFor((right) => right === 'orderpick', () => true).map((screen) => screen.label)).not.toContain('Ontvangen')
    expect(screenAllowed('/ontvangst', (right) => right === 'pwa.ontvangst', () => true)).toBe(true)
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

  it('opens Ontvangst inside the app with the right Mobiele app: ontvangst', () => {
    expect(quickLinksFor((right) => right === 'orderpick', () => true).map((link) => link.label)).not.toContain('Scannen')
    const link = quickLinksFor((right) => right === 'pwa.ontvangst', () => true).find((entry) => entry.label === 'Scannen')
    expect(link?.href).toBe('/pwa/ontvangst')
  })
})
