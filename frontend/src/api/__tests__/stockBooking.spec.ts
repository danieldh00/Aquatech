import { afterEach, describe, expect, it, vi } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'
import { createApiClient } from '@/api/http'

import { applyBooking, downloadBookSheet, fetchBookLines, previewBooking, rememberBookSelection, takeBookSelection } from '../stockBooking'

const line = {
  article_id: '0193a1c2-7d4e-7f00-8a00-0000000e0001',
  code: '14-1',
  name: '16 x 1/2',
  unit: 'st',
  group_code: '14',
  group_name: 'Unidelta PE knie',
  on_hand: '0',
  cost_price_cents: 112,
  transport_cost_cents: 3,
  landed_cents: 115,
}
const preview = { counts: { wijzigt: 1, ongewijzigd: 0, overgeslagen: 0, fout: 0 }, totals: { value_difference_cents: 5600, without_price: 0 }, rows: [] }

describe('stockBooking api', () => {
  afterEach(() => {
    sessionStorage.clear()
  })

  it('asks for the lines of categories, a supplier and chosen articles', async () => {
    const client = fakeApi({ 'GET /api/stock/book-lines?categories%5B%5D=c1&categories%5B%5D=c2&supplier=s1&articles%5B%5D=a1': [200, { data: [line] }] })

    const lines = await fetchBookLines({ categories: ['c1', 'c2'], supplier: 's1', articles: ['a1'] }, client)

    expect(lines).toHaveLength(1)
    expect(lines[0]?.group_name).toBe('Unidelta PE knie')
  })

  it('downloads the sheet of the same filter', async () => {
    const client = fakeApi({ 'GET /api/stock/book-sheet?categories%5B%5D=c1': [200, { x: 1 }] })

    const file = await downloadBookSheet({ categories: ['c1'], supplier: '', articles: [] }, client)

    expect(file.blob.size).toBeGreaterThan(0)
  })

  it('checks and books the typed lines', async () => {
    const client = fakeApi({
      'POST /api/stock/bulk-book': [200, preview],
    })
    const rows = [{ code: '14-1', quantity: '50', cost_price: '1,12' }]

    expect((await previewBooking(rows, { kind: 'ontvangst', reason: '', note: '' }, client)).counts.wijzigt).toBe(1)
    await expect(applyBooking(rows, { kind: 'ontvangst', reason: '', note: '' }, fakeApi({ 'POST /api/stock/bulk-book': [200, { updated: 1, skipped: 0, unchanged: 0, failed: [] }] }))).resolves.toMatchObject({ updated: 1 })
  })

  it('sends the batch key and lists the articles an earlier attempt already booked (TAK-0333)', async () => {
    const fetcher = vi.fn<typeof fetch>(() => Promise.resolve(new Response(JSON.stringify({ updated: 0, skipped: 0, unchanged: 0, failed: [], already_booked: [{ line: 2, code: '14-1' }] }), { status: 200 })))
    const client = createApiClient({ readCookies: () => 'XSRF-TOKEN=test', fetcher })
    const rows = [{ code: '14-1', quantity: '50', cost_price: '' }]

    const result = await applyBooking(rows, { kind: 'ontvangst', reason: '', note: '', batch: 'b1b2c3d4-0000-4000-8000-000000000001' }, client)

    expect(result.already_booked).toEqual([{ line: 2, code: '14-1' }])
    const sent = fetcher.mock.calls[0]?.[1]?.body
    const body = JSON.parse(typeof sent === 'string' ? sent : '{}') as Record<string, unknown>
    expect(body).toMatchObject({ apply: true, batch: 'b1b2c3d4-0000-4000-8000-000000000001' })
    // Without the key of an older server answer the list is empty.
    await expect(applyBooking(rows, { kind: 'ontvangst', reason: '', note: '' }, fakeApi({ 'POST /api/stock/bulk-book': [200, { updated: 1, skipped: 0, unchanged: 0, failed: [] }] }))).resolves.toMatchObject({ already_booked: [] })
  })

  it('hands the ticked articles to the page once', () => {
    rememberBookSelection(['a', 'b'])

    expect(takeBookSelection()).toEqual(['a', 'b'])
    expect(takeBookSelection()).toEqual([])
  })
})
