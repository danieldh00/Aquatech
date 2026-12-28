import { describe, expect, it, vi } from 'vitest'

import type { ApiClient } from '../http'
import {
  confirmEntry,
  deleteOrderDraft,
  ENTRY_SOURCE_LABELS,
  ENTRY_SOURCES,
  fetchOrderDraft,
  fetchOrderDrafts,
  parseEntryForm,
  priceEntry,
  saveOrderDraft,
  searchEntryArticles,
  searchEntryCustomers,
} from '../manualOrders'

/** A client that answers every request with the given value and remembers the calls. */
function fakeClient(answer: unknown) {
  const request = vi.fn().mockResolvedValue(answer)
  return { client: { request } as unknown as ApiClient, request }
}

describe('manualOrders', () => {
  it('has a Dutch label for every source', () => {
    for (const source of ENTRY_SOURCES) expect(ENTRY_SOURCE_LABELS[source]).not.toBe('')
  })

  it('starts empty when a concept is not a form of this version', () => {
    expect(parseEntryForm({})).toBeNull()
    expect(parseEntryForm('x')).toBeNull()
  })

  it('reads a saved form back', () => {
    const form = {
      customer: null, source: 'telefoon', customer_reference: '', contact_person: '', source_message: '', internal_note: '',
      desired_on: '', shipping_method: 'dpd', shipping_cost: '0', vat_shift: false, send_confirmation: true,
      street: '', house_number: '', postcode: '', city: '', country: 'NL', lines: [],
    }
    expect(parseEntryForm(form)?.source).toBe('telefoon')
  })
})

describe('manualOrders requests', () => {
  it('unwraps the search answers and encodes the query', async () => {
    const customers = fakeClient({ data: [{ id: 'a' }] })
    expect(await searchEntryCustomers('a&b', customers.client)).toEqual([{ id: 'a' }])
    expect(customers.request.mock.calls[0]?.[0]).toBe('/api/webshop/order-entry/customers?q=a%26b')
    const articles = fakeClient({ data: [] })
    expect(await searchEntryArticles('pijp', articles.client)).toEqual([])
    expect(articles.request.mock.calls[0]?.[0]).toBe('/api/webshop/order-entry/articles?q=pijp')
  })

  it('posts the entry for pricing and confirming, with the details merged for confirming', async () => {
    const priced = fakeClient({ lines: [] })
    await priceEntry({ lines: [] } as never, priced.client)
    expect(priced.request.mock.calls[0]?.[0]).toBe('/api/webshop/order-entry/price')
    const made = fakeClient({ id: 'x', number: 'VO-1', shortages: [] })
    await confirmEntry({ lines: [] } as never, { internal_note: 'n' } as never, 'one-form-key', made.client)
    expect(made.request.mock.calls[0]?.[1]).toMatchObject({ method: 'POST', headers: { 'Idempotency-Key': 'one-form-key' }, body: { lines: [], internal_note: 'n' } })
  })

  it('opens a concept whose empty fields the server stored as null (Melding: TAK-0529)', () => {
    const stored = {
      customer: null, source: 'telefoon', customer_reference: null, contact_person: null, source_message: null, internal_note: null, desired_on: null, shipping_method: 'ophalen',
      shipping_cost: null, vat_shift: false, send_confirmation: true, street: null, house_number: null, postcode: null, city: null, country: 'NL',
      lines: [{ key: 1, code: 'SPR-1', name: 'Sproeier', qty: '60', price: null, vat_rate: '21' }],
    }
    expect(parseEntryForm(stored)).toMatchObject({ contact_person: '', desired_on: '', lines: [{ qty: '60', price: '' }] })
  })

  it('lists, reads, saves and deletes concepts', async () => {
    const list = fakeClient({ data: [] })
    expect(await fetchOrderDrafts(list.client)).toEqual([])
    const one = fakeClient({ id: 'd' })
    await fetchOrderDraft('d/1', one.client)
    expect(one.request.mock.calls[0]?.[0]).toBe('/api/webshop/order-drafts/d%2F1')
    const input = { source: 'telefoon', customer_id: null, title: 't', data: {} } as never
    const created = fakeClient({ id: 'n' })
    await saveOrderDraft(input, null, created.client)
    expect(created.request.mock.calls[0]).toEqual(['/api/webshop/order-drafts', expect.objectContaining({ method: 'POST' })])
    const changed = fakeClient({ id: 'n' })
    await saveOrderDraft(input, 'n', changed.client)
    expect(changed.request.mock.calls[0]).toEqual(['/api/webshop/order-drafts/n', expect.objectContaining({ method: 'PUT' })])
    const removed = fakeClient(undefined)
    await deleteOrderDraft('n', removed.client)
    expect(removed.request.mock.calls[0]?.[1]).toEqual({ method: 'DELETE' })
  })
})
