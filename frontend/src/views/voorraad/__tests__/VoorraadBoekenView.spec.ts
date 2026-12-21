import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import { rememberBookSelection } from '@/api/stockBooking'
import { saveFile } from '@/utils/save-file'

import VoorraadBoekenView from '../VoorraadBoekenView.vue'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

const first = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const second = '0193a1c2-7d4e-7f00-8a00-0000000e0002'
const ids = [first, second]
const category = '0193a1c2-7d4e-7f00-8a00-0000000c0001'
const catalogue = {
  categories: [{ id: category, parent_id: null, level: 1, name: 'Unidelta tyleen koppelingen', sort: 0, price_factor: null, archived: false, article_count: 2 }],
  brands: [],
  kinds: [],
  units: [],
  suppliers: [],
  vat_rates: [21, 9, 0],
  kpis: { articles: 2, article_groups: 1, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'none', rounding_direction: 'up' },
}
const lines = [
  { article_id: ids[0], code: '14-1', name: '16 x 1/2', unit: 'st', group_code: '14', group_name: 'Unidelta PE knie', on_hand: '0', cost_price_cents: 112, transport_cost_cents: 3, landed_cents: 115 },
  { article_id: ids[1], code: '14-2', name: '20 x 1/2', unit: 'st', group_code: '14', group_name: 'Unidelta PE knie', on_hand: '12', cost_price_cents: 118, transport_cost_cents: 3, landed_cents: 121 },
]
const preview = {
  counts: { wijzigt: 1, ongewijzigd: 0, overgeslagen: 0, fout: 0 },
  totals: { value_difference_cents: 5600, without_price: 0 },
  rows: [{ line: 2, code: '14-1', name: '16 x 1/2', status: 'wijzigt', problems: [], warnings: [], changes: [{ label: 'Voorraad', from: '0', to: '50 (+50)' }], value_difference_cents: 5600 }],
}
const bookLinesPath = `GET /api/stock/book-lines?categories%5B%5D=${category}`

describe('VoorraadBoekenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.clearAllMocks()
    sessionStorage.clear()
  })

  it('lists nothing until a category is chosen, then lists the articles under their group', async () => {
    const calls = stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], [bookLinesPath]: [200, { data: lines }] })
    const wrapper = mount(VoorraadBoekenView, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Kies een categorie of leverancier')
    expect(calls).not.toContain(bookLinesPath)

    const pick = wrapper.findAll('select').find((select) => select.text().includes('Kies een categorie'))
    await pick?.setValue(category)
    await flushPromises()

    expect(calls).toContain(bookLinesPath)
    expect(wrapper.text()).toContain('14 Unidelta PE knie')
    expect(wrapper.text()).toContain('14-2')
    expect(wrapper.get('[data-test="book-check"]').attributes('disabled')).toBeDefined()
  })

  it('shows the stock after booking, checks the filled lines and books after the check', async () => {
    rememberBookSelection(ids)
    const calls = stubFetch({
      'GET /api/articles/catalogue': [200, catalogue],
      [`GET /api/stock/book-lines?articles%5B%5D=${first}&articles%5B%5D=${second}`]: [200, { data: lines }],
      'POST /api/stock/bulk-book': [200, preview],
    })
    const wrapper = mount(VoorraadBoekenView, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.get('[data-test="book-selection"]').text()).toContain('2 gekozen artikelen')

    await wrapper.get('[data-test="qty-14-1"]').setValue('50')
    expect(wrapper.text()).toContain('1 regels ingevuld, 50 stuks')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-test="book-value"]').text()).toContain('56,00')
    expect(calls.filter((call) => call === 'POST /api/stock/bulk-book')).toHaveLength(1)
  })

  it('downloads the Excel of the listed articles', async () => {
    const calls = stubFetch({
      'GET /api/articles/catalogue': [200, catalogue],
      [bookLinesPath]: [200, { data: lines }],
      [`GET /api/stock/book-sheet?categories%5B%5D=${category}`]: [200, { x: 1 }],
    })
    const wrapper = mount(VoorraadBoekenView, { attachTo: document.body })
    await flushPromises()
    await wrapper.findAll('select').find((select) => select.text().includes('Kies een categorie'))?.setValue(category)
    await flushPromises()
    await wrapper.get('[data-test="book-download"]').trigger('click')
    await flushPromises()

    expect(calls).toContain(`GET /api/stock/book-sheet?categories%5B%5D=${category}`)
    expect(saveFile).toHaveBeenCalledTimes(1)
  })
})
