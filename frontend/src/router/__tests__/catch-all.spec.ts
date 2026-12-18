import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { routes } from '../routes'

describe('unknown addresses', () => {
  it('send an unknown address (an old app page) to the start page', () => {
    const router = createRouter({ history: createMemoryHistory('/app/'), routes })
    const unknown = router.resolve('/hoofdbeheer/tenants')
    const redirect = unknown.matched[0]?.redirect
    expect(unknown.matched[0]?.path).toBe('/:pathMatch(.*)*')
    expect(redirect).toEqual({ name: 'home' })
    expect(router.resolve('/klanten').matched[0]?.path).toBe('/klanten')
  })
})
