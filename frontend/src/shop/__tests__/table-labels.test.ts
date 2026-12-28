// On a phone the head of a table disappears and every row becomes a card (winkel.css): each cell then names its column itself
// (Melding: TAK-0533). The first cell says which item it is and needs no name.
import { globSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const shop = resolve(__dirname, '..')
const files = globSync('**/*.vue', { cwd: shop }).filter((file) => readFileSync(resolve(shop, file), 'utf8').includes('class="cart-table'))

describe('tables of the shop on a phone', () => {
  it.each(files)('%s names the column in every cell', (file) => {
    const source = readFileSync(resolve(shop, file), 'utf8')
    const bodies = [...source.matchAll(/<table class="cart-table[^]*?<tbody>([^]*?)<\/tbody>/g)].map((match) => match[1] ?? '')
    expect(bodies.length).toBeGreaterThan(0)
    for (const row of bodies.flatMap((body) => body.split('<tr').slice(1))) {
      for (const cell of row.split('<td').slice(2)) {
        const tag = cell.slice(0, cell.indexOf('>') + 1)
        // A cell with only a button explains itself.
        expect(tag.includes('data-label') || /<(button|form)/.test(cell)).toBe(true)
      }
    }
  })
})
