// Guards the inventory of the old shop (docs/shop-ssr/inventaris.json, ADR 0154 rollout, Melding: TAK-0155): it must be
// current (a new route, query parameter, header, cookie or client script behaviour in the old storefront fails this
// test until the inventory is regenerated and reviewed) and every row of a page that Vue draws must carry a proof.
import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = resolve(import.meta.dirname, '../../../..')
const rows = JSON.parse(readFileSync(resolve(ROOT, 'docs/shop-ssr/inventaris.json'), 'utf8')) as { id: string; pages: string[]; proof: string; status: string }[]

describe('shop inventory', () => {
  it('is current', () => {
    expect(() => execFileSync('node', ['scripts/shop-ssr/inventaris.mjs', '--check'], { cwd: ROOT, stdio: 'pipe' })).not.toThrow()
  })

  it('has a proof for every row of a page that Vue draws', () => {
    const switched = rows.filter((row) => ['product', 'browse', 'search', 'cms', 'home', 'cart', 'account', 'contact', 'wholesale', 'checkout', 'order', 'planner', 'all', 'assets'].includes(row.pages[0] ?? ''))
    expect(switched.length).toBeGreaterThan(100)
    const unproven = switched.filter((row) => row.proof === '' || row.status !== 'proven').map((row) => row.id)
    expect(unproven).toEqual([])
  })
})
