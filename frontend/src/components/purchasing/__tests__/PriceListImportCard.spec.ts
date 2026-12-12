import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import PriceListImportCard from '../PriceListImportCard.vue'

const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const suppliers = 'GET /api/suppliers?page=1&per_page=200'
const supplierPage = { data: [{ id: supplierId, name: 'Groothandel Noord', code: null, contact_name: null, email: null, phone: null, city: null, archived: false }], total: 1, page: 1, per_page: 200 }

function result(line: number, status: string, manual = false) {
  return {
    line, code: `GN-${String(line)}`, name: `Artikel ${String(line)}`, status, manual, problems: status === 'fout' ? ['Geen geldige prijs.'] : [], warnings: [], changes: [],
    article_id: null, article_code: status === 'onbekend' ? null : `A-${String(line)}`,
    old_cost_price_cents: 100, new_cost_price_cents: 120, old_sale_price_cents: 200, new_sale_price_cents: 240,
  }
}

const preview = {
  mapping: { sku: 'Artikelnummer', price: 'Prijs' },
  discount_pct: '0',
  results: [result(2, 'wijzigt'), result(3, 'wijzigt', true), result(4, 'fout')],
  counts: { nieuw: 0, wijzigt: 2, ongewijzigd: 0, onbekend: 0, fout: 1 },
}

function button(wrapper: VueWrapper, label: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === label)
  if (!found) throw new Error(`Geen knop "${label}"`)
  return found
}

async function chooseFile(wrapper: VueWrapper): Promise<void> {
  await wrapper.get('select').setValue(supplierId)
  const input = wrapper.get('input[type="file"]')
  Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'prijslijst.xlsx')] })
  await input.trigger('change')
}

describe('PriceListImportCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('checks the file and keeps hand-changed prices unless asked', async () => {
    const calls = stubFetch({ [suppliers]: [200, supplierPage], [`POST /api/purchasing/price-lists/${supplierId}/preview`]: [200, preview] })
    const wrapper = mount(PriceListImportCard, { attachTo: document.body })
    await flushPromises()
    expect(button(wrapper, 'Prijslijst controleren').attributes('disabled')).toBeDefined()

    await chooseFile(wrapper)
    await button(wrapper, 'Prijslijst controleren').trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/purchasing/price-lists/${supplierId}/preview`)
    expect(wrapper.text()).toContain('Geen geldige prijs.')
    expect(wrapper.text()).toContain('Prijs is met de hand aangepast.')
    expect(wrapper.text()).toMatch(/1,00 → €\s1,20/)
    button(wrapper, '1 prijzen opslaan')
    await wrapper.get('.check input').setValue(true)
    button(wrapper, '2 prijzen opslaan')
  })

  it('sends the file with the lines to overwrite and shows the result', async () => {
    let sent: FormData | null = null
    stubFetch({ [suppliers]: [200, supplierPage], [`POST /api/purchasing/price-lists/${supplierId}/preview`]: [200, preview] })
    const wrapper = mount(PriceListImportCard, { attachTo: document.body })
    await flushPromises()
    await chooseFile(wrapper)
    await button(wrapper, 'Prijslijst controleren').trigger('click')
    await flushPromises()
    await wrapper.get('.check input').setValue(true)

    vi.stubGlobal('fetch', (_input: unknown, init?: RequestInit) => {
      sent = init?.body instanceof FormData ? init.body : null
      return Promise.resolve(new Response(JSON.stringify({ changed: 2, added: 0, unchanged: 0, skipped: 1, failed: [] }), { status: 200 }))
    })
    await button(wrapper, '2 prijzen opslaan').trigger('click')
    await flushPromises()

    expect((sent as FormData | null)?.getAll('overwrite[]')).toEqual(['3'])
    expect((sent as FormData | null)?.get('file')).toBeInstanceOf(File)
    expect(wrapper.text()).toContain('0 nieuw, 2 bijgewerkt, 0 ongewijzigd, 1 overgeslagen.')
  })
})
