import { readdirSync, readFileSync } from 'node:fs'
import { join, sep } from 'node:path'

import { describe, expect, it } from 'vitest'

const root = join(import.meta.dirname, '..')
const SHARED = /useListAddress\(/

/** Screens with a table or search field that is no list of its own, and why. */
const NO_LIST: Record<string, string> = {
  'views/ImportExportView.vue': 'what goes in the export file',
  'pwa/views/PwaConversationView.vue': 'one conversation',
  'pwa/views/PwaQuoteView.vue': 'articles to add to a quote',
  'pwa/views/PwaStartView.vue': 'start screen',
  'views/voorraad/StockThen.vue': 'part of Voorraad, which keeps the filters',
  'views/webshop/NieuweBestellingView.vue': 'the customer and articles of a new order',
  'views/voorraad/VrachtView.vue': 'orders to tick for a freight invoice',
}

function screens(folder: string): string[] {
  return readdirSync(join(root, folder), { recursive: true, encoding: 'utf8' })
    .filter((file) => file.endsWith('View.vue') || file === 'voorraad/StockThen.vue').map((file) => `${folder}/${file.split(sep).join('/')}`)
}

/** Every list keeps its search, filters and page in the address, through the shared composable (Melding: TAK-0545, V-001). */
describe('lists and the address', () => {
  const files = [...screens('views'), ...screens('pwa/views')].map((file) => ({ file, text: readFileSync(join(root, file), 'utf8') }))

  it('uses the shared composable on every screen with a pager or a search of its own', () => {
    const lists = files.filter(({ text }) => /<UiPager|type="search"/.test(text) || /const (search|\w*[fF]ilter) = ref/.test(text))
    expect(lists.length).toBeGreaterThan(30)
    const missing = lists.filter(({ file, text }) => !SHARED.test(text) && !(file in NO_LIST)).map(({ file }) => file)
    expect(missing).toEqual([])
  })

  it('has no exception that is not needed any more', () => {
    const stale = Object.keys(NO_LIST).filter((file) => SHARED.test(files.find((screen) => screen.file === file)?.text ?? 'useListAddress('))
    expect(stale).toEqual([])
  })

  it('declares the columns above the call: a sort in the address is checked while the screen is being set up', () => {
    const late = files.flatMap(({ file, text }) => {
      const call = text.search(SHARED)
      if (call < 0) return []
      return [...text.slice(call).matchAll(/ortField\(\w+, \(\) => \[?(?:\.\.\.)?([A-Za-z_]+)/g)]
        .map(([, columns = '']) => columns)
        .filter((columns) => text.search(new RegExp(`const ${columns}\\b`)) > call)
        .map((columns) => `${file}: ${columns}`)
    })
    expect(late).toEqual([])
  })
})
