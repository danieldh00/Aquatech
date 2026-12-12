import { describe, expect, it } from 'vitest'

import { plannerShopOf } from '../shop'

describe('plannerShopOf', () => {
  it('geeft geen winkel zolang de webshop uit staat', () => {
    expect(plannerShopOf(undefined)).toBeNull()
    expect(plannerShopOf({ webshop: false, 'webshop-bestellen': true })).toBeNull()
  })

  it('toont de winkel, bestellen alleen met Bestellen en afrekenen aan', () => {
    expect(plannerShopOf({ webshop: true })).toEqual({ ordering: false })
    expect(plannerShopOf({ webshop: true, 'webshop-bestellen': true })).toEqual({ ordering: true })
  })
})
