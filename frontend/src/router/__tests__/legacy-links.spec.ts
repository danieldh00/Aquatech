import { describe, expect, it } from 'vitest'
import type { RouteLocationNormalized } from 'vue-router'

import { legacyItemLink } from '../legacy-links'

const ID = '0193a1c2-7d4e-7f00-8a00-000000000001'

/** A minimal route location for the redirect. */
function at(path: string, query: Record<string, string> = {}, hash = ''): RouteLocationNormalized {
  return { path, query, hash } as unknown as RouteLocationNormalized
}

describe('legacyItemLink', () => {
  it('sends an old ?id= link to the item address, keeping other query and hash', () => {
    expect(legacyItemLink(at('/werkorders/', { id: ID, tab: 'x' }, '#fotos'))).toEqual({ path: `/werkorders/${ID}`, query: { tab: 'x' }, hash: '#fotos', replace: true })
    expect(legacyItemLink(at('/offertes', { id: ID.toUpperCase() }))).toEqual({ path: `/offertes/${ID}`, query: {}, hash: '', replace: true })
  })

  it('leaves other navigations alone', () => {
    expect(legacyItemLink(at('/werkorders'))).toBe(true)
    expect(legacyItemLink(at('/werkorders', { id: 'not-a-uuid' }))).toBe(true)
    expect(legacyItemLink(at('/klanten', { id: ID }))).toBe(true)
    expect(legacyItemLink(at(`/werkorders/${ID}`, { id: ID }))).toBe(true)
  })
})
