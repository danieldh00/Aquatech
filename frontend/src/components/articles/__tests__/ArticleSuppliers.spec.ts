import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import type { Article, Catalogue } from '@/api/articles'

import ArticleSuppliers from '../ArticleSuppliers.vue'
import { article, ids, recordFetch } from './fixtures'

const catalogue = {
  suppliers: [
    { id: ids.supplierA, name: 'Hunter', archived: false },
    { id: ids.supplierB, name: 'Rain Bird', archived: false },
    { id: ids.supplierC, name: 'Oud BV', archived: true },
  ],
} as unknown as Catalogue

const link = (supplierId: string, name: string, extra: Record<string, unknown> = {}) => ({
  supplier_id: supplierId,
  supplier_name: name,
  supplier_sku: 'SKU-1',
  cost_price_cents: 1250,
  order_qty: 10,
  lead_days: 3,
  lead_days_min: 3,
  preferred: false,
  supplier_product_name: '',
  supplier_note: '',
  packs: [],
  ...extra,
})

function mountIt(suppliers: unknown[] = []) {
  return mount(ArticleSuppliers, { props: { article: article({ suppliers }) as unknown as Article, catalogue }, attachTo: document.body })
}

describe('ArticleSuppliers', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('offers only active suppliers that are not linked yet', () => {
    const wrapper = mountIt([link(ids.supplierA, 'Hunter')])
    const labels = wrapper.get('select').findAll('option').map((option) => option.text())
    expect(labels).toEqual(['Leverancier toevoegen…', 'Rain Bird'])
  })

  it('adds a row via the select and removes a row', async () => {
    const wrapper = mountIt()
    expect(wrapper.text()).toContain('Nog geen leveranciers gekoppeld.')
    await wrapper.get('select').setValue(ids.supplierB)
    expect(wrapper.find('input[aria-label="Inkoopprijs Rain Bird"]').exists()).toBe(true)
    expect((wrapper.get('select').element as HTMLSelectElement).value).toBe('')
    await wrapper.get('button[aria-label="Rain Bird verwijderen"]').trigger('click')
    expect(wrapper.find('input[aria-label="Inkoopprijs Rain Bird"]').exists()).toBe(false)
  })

  it('keeps only one preferred supplier', async () => {
    const requests = recordFetch(200, article())
    const wrapper = mountIt([link(ids.supplierA, 'Hunter', { preferred: true }), link(ids.supplierB, 'Rain Bird')])
    await wrapper.get('input[aria-label="Rain Bird is de voorkeursleverancier"]').trigger('change')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    const body = requests[0]?.body as { suppliers: { supplier_id: string; preferred: boolean }[] }
    expect(body.suppliers.map((entry) => [entry.supplier_id, entry.preferred])).toEqual([[ids.supplierA, false], [ids.supplierB, true]])
  })

  it('sends the typed values as cents and numbers and emits saved', async () => {
    const requests = recordFetch(200, article())
    const wrapper = mountIt()
    await wrapper.get('select').setValue(ids.supplierA)
    await wrapper.get('input[aria-label="Artikelnummer leverancier Hunter"]').setValue(' H-9 ')
    await wrapper.get('input[aria-label="Inkoopprijs Hunter"]').setValue('12,34')
    await wrapper.get('input[aria-label="Bestellen per Hunter"]').setValue('6')
    await wrapper.get('input[aria-label="Levertijd Hunter"]').setValue('')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(requests).toEqual([{
      method: 'PUT',
      path: `/api/articles/${ids.article}/suppliers`,
      body: { suppliers: [{ supplier_id: ids.supplierA, supplier_sku: 'H-9', cost_price_cents: 1234, order_qty: 6, lead_days_min: null, lead_days: null, preferred: false, supplier_product_name: '', supplier_note: '', packs: [] }] },
    }])
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('shows and sends a lead time range, and refuses a reversed one', async () => {
    const requests = recordFetch(200, article())
    const wrapper = mountIt([link(ids.supplierA, 'Hunter', { lead_days_min: 50, lead_days: 60 })])
    const input = wrapper.get('input[aria-label="Levertijd Hunter"]')
    expect((input.element as HTMLInputElement).value).toBe('50-60')
    await input.setValue('60-50')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(requests).toHaveLength(0)
    expect(wrapper.text()).toContain('bereik zoals 50-60')
    await input.setValue('45 – 55')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(requests[0]?.body).toMatchObject({ suppliers: [{ lead_days_min: 45, lead_days: 55 }] })
    await input.setValue('21')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(requests[1]?.body).toMatchObject({ suppliers: [{ lead_days_min: 21, lead_days: 21 }] })
  })

  it('sends an empty sku as null and prefills existing values', async () => {
    const requests = recordFetch(200, article())
    const wrapper = mountIt([link(ids.supplierA, 'Hunter', { supplier_sku: null, cost_price_cents: null, order_qty: null, lead_days: null, lead_days_min: null })])
    expect((wrapper.get('input[aria-label="Inkoopprijs Hunter"]').element as HTMLInputElement).value).toBe('')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(requests[0]?.body).toEqual({ suppliers: [{ supplier_id: ids.supplierA, supplier_sku: null, cost_price_cents: null, order_qty: null, lead_days_min: null, lead_days: null, preferred: false, supplier_product_name: '', supplier_note: '', packs: [] }] })
  })

  it('refuses invalid numbers without a request', async () => {
    const requests = recordFetch(200, article())
    const wrapper = mountIt([link(ids.supplierA, 'Hunter')])
    await wrapper.get('input[aria-label="Bestellen per Hunter"]').setValue('1,5')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Hunter: controleer de bedragen en aantallen.')
    expect(requests).toEqual([])
  })

  it('shows 422 messages from the server', async () => {
    recordFetch(422, { message: 'Ongeldig', errors: { 'suppliers.0.supplier_id': ['Leverancier bestaat niet.'] } })
    const wrapper = mountIt([link(ids.supplierA, 'Hunter')])
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Leverancier bestaat niet.')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('ignores an unknown supplier id', async () => {
    const wrapper = mountIt()
    const select = wrapper.get('select')
    ;(select.element as HTMLSelectElement).add(new Option('x', 'onbekend'))
    await select.setValue('onbekend')
    expect(wrapper.find('input[aria-label^="Inkoopprijs"]').exists()).toBe(false)
  })

  it('sends the manufacturer name, note and purchase packs', async () => {
    const requests = recordFetch(200, article())
    const wrapper = mountIt([link(ids.supplierA, 'Hunter')])
    await wrapper.get('textarea[aria-label="Productnaam bij de fabrikant Hunter"]').setValue('PGP Ultra')
    await wrapper.get('textarea[aria-label="Notitie voor de fabrikant Hunter"]').setValue('Graag Engels etiket\nTweede regel')
    await wrapper.findAll('button').find((button) => button.text() === '+ Inkoopverpakking')?.trigger('click')
    await wrapper.get('input[aria-label="Naam verpakking 1 Hunter"]').setValue('Doos')
    await wrapper.get('input[aria-label="Stuks per verpakking 1 Hunter"]').setValue('40')
    await wrapper.get('input[aria-label="Prijs per verpakking 1 Hunter"]').setValue('80')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    const body = requests[0]?.body as { suppliers: { supplier_product_name: string; supplier_note: string; packs: unknown[] }[] }
    expect(body.suppliers[0]).toMatchObject({
      supplier_product_name: 'PGP Ultra',
      supplier_note: 'Graag Engels etiket\nTweede regel',
      packs: [{ name: 'Doos', qty: 40, supplier_sku: '', cost_price_cents: 8000 }],
    })
  })

  it('refuses a purchase pack without a name or with fewer than 2 pieces, and removes a pack', async () => {
    const requests = recordFetch(200, article())
    const wrapper = mountIt([link(ids.supplierA, 'Hunter', { packs: [{ name: 'Zak', qty: 10, supplier_sku: 'Z', cost_price_cents: 500 }] })])
    expect((wrapper.get('input[aria-label="Naam verpakking 1 Hunter"]').element as HTMLInputElement).value).toBe('Zak')
    await wrapper.get('input[aria-label="Stuks per verpakking 1 Hunter"]').setValue('1')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('geef elke inkoopverpakking een naam')
    expect(requests).toEqual([])
    await wrapper.get('button[aria-label="Verpakking 1 van Hunter verwijderen"]').trigger('click')
    expect(wrapper.find('input[aria-label="Naam verpakking 1 Hunter"]').exists()).toBe(false)
  })
})
