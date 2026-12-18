// Guards the inventory of the old shop (docs/shop-ssr/inventaris.json, ADR 0154 rollout, Melding: TAK-0155): every row
// of a page that Vue draws must carry a proof. The old storefront is gone (Melding: TAK-0201), so the inventory is a
// frozen record and is no longer regenerated.
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = resolve(import.meta.dirname, '../../../..')
const rows = JSON.parse(readFileSync(resolve(ROOT, 'docs/shop-ssr/inventaris.json'), 'utf8')) as { id: string; pages: string[]; proof: string; status: string }[]

describe('shop inventory', () => {
  it('has a proof for every row of a page that Vue draws', () => {
    const switched = rows.filter((row) => ['product', 'browse', 'search', 'cms', 'home', 'cart', 'account', 'contact', 'wholesale', 'checkout', 'order', 'planner', 'all', 'assets'].includes(row.pages[0] ?? ''))
    expect(switched.length).toBeGreaterThan(100)
    const unproven = switched.filter((row) => row.proof === '' || row.status !== 'proven').map((row) => row.id)
    expect(unproven).toEqual([])
  })
})
