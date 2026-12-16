import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { navigation } from '@/navigation'
import { routes } from '@/router/routes'
import { owner } from '@/__tests__/fake-api'

import { loginAddress, pwaAccess } from '../access'
import { hrefOf } from '../menu-links'
import { quickLinksFor } from '../quick-links'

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

describe('hrefOf', () => {
  it('turns every pc menu entry into an address of the app', () => {
    const items = navigation.flatMap((group) => group.items)
    const broken = items.filter((item) => !(hrefOf(item) ?? '').startsWith('/')).map((item) => item.label)
    const outside = items.filter((item) => item.to !== undefined && !(hrefOf(item) ?? '').startsWith('/app/')).map((item) => item.label)
    expect(broken).toEqual([])
    expect(outside).toEqual([])
  })

  it('lists the address the router gives for every screen of the menu', () => {
    const router = createRouter({ history: createMemoryHistory(), routes })
    for (const item of navigation.flatMap((group) => group.items)) {
      if (item.to === undefined) continue
      expect(hrefOf(item)).toBe(`/app${router.resolve(item.to).fullPath}`)
    }
  })

  it('keeps a page outside the app as it is', () => {
    expect(hrefOf({ label: 'Beregeningsplanner', href: '/app/beregening/' })).toBe('/app/beregening/')
    expect(hrefOf({ label: 'Inkooporders', to: { name: 'purchase-orders' } })).toBe('/app/inkooporders')
  })

  it('gives null for an unknown screen', () => {
    expect(hrefOf({ label: 'Weg', to: { name: 'bestaat-niet' } })).toBeNull()
  })
})

describe('quickLinksFor', () => {
  it('shows only the buttons the role and the modules allow', () => {
    const labels = quickLinksFor((right) => right === 'voorraad', () => true).map((link) => link.label)
    expect(labels).toEqual(['Artikelen'])
  })

  it('opens purchase orders inside the app with the right Mobiele app: inkoop', () => {
    const link = quickLinksFor((right) => right === 'pwa.inkoop', () => true).find((entry) => entry.label === 'Inkooporders')
    expect(link?.href).toBe('/pwa/inkooporders')
  })

  it('hides a button whose module is off', () => {
    const labels = quickLinksFor(() => true, (module) => module !== 'ontvangst').map((link) => link.label)
    expect(labels).not.toContain('Scannen')
  })

  it('opens Ontvangst inside the app with the right Mobiele app: ontvangst', () => {
    expect(quickLinksFor((right) => right === 'orderpick', () => true).map((link) => link.label)).not.toContain('Scannen')
    const link = quickLinksFor((right) => right === 'pwa.ontvangst', () => true).find((entry) => entry.label === 'Scannen')
    expect(link?.href).toBe('/pwa/ontvangst')
  })
})
