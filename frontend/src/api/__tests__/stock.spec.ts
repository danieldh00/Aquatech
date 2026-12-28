import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiError } from '../errors'
import { bookMovement, fetchMovements, fetchReservations, fetchStock, fetchStockArticle, movementsPath, stockPath, updateStockSettings } from '../stock'
import { cancelCount, closeCount, countLinesPath, fetchCount, fetchCountLines, fetchCounts, markRecount, recordCount, startCount } from '../stock-counts'

const id = '0193a1c2-7d4e-7f00-8a00-0000000000e1'
const lineId = '0193a1c2-7d4e-7f00-8a00-0000000000e2'

const line = {
  article_id: id, code: 'KBI.20.12', name: 'Koppeling', unit: 'st', archived: false, stock_managed: true, location: 'A-01',
  on_hand: '12', reserved: '2', available: '10', min_qty: '15', reorder_qty: null, below_minimum: true, shortage: false, value_cents: 1440, value_complete: true,
}
const movement = { id: lineId, article_id: id, code: 'KBI.20.12', name: 'Koppeling', unit: 'st', kind: 'ontvangst', quantity: '12', balance: '12', source: 'handmatig', note: null, user_name: 'Daan', created_at: '2026-12-12T09:00:00+01:00' }
const kpis = { in_stock: 1, below_minimum: 1, shortage: 0, value_cents: 1440, unknown_quantity: '0', unknown_articles: 0 }
const count = { id, number: 'VT2026-01', kind: 'tussentijds', status: 'tellen', reference_date: '2026-12-12', frozen_at: '2026-12-12T08:00:00+01:00', locations: [], threshold_cents: 5000, threshold_pct: 10, note: '', created_by: 'Daan', closed_at: null, closed_by: '' }
const totals = { lines: 1, counted: 0, open: 1, recount: 0, with_difference: 0, recount_needed: 0, value_before_cents: 0, value_counted_cents: 0, difference_cents: 0, no_cost_lines: 0 }
const countLine = {
  id: lineId, article_id: id, code: 'KBI.20.12', name: 'Koppeling', unit: 'st', location: 'A-01', expected_qty: '12', unit_cost_cents: 120, cost_source: 'fifo',
  counted_qty: '11', counted_at: null, counted_by: '', status: 'geteld', resolution: null, expected_at_count: '12', moved_since: '0', off_shelf_qty: '0', off_shelf: [], difference: '-1',
  difference_cents: -120, value_before_cents: 1440, value_counted_cents: 1320, recount_needed: false,
}

describe('paths', () => {
  it('builds the stock list query', () => {
    expect(stockPath()).toBe('/api/stock?per_page=50')
    expect(stockPath({ search: ' kop ', show: 'onder-minimum', page: 2, perPage: 25 })).toBe('/api/stock?q=kop&show=onder-minimum&page=2&per_page=25')
  })

  it('builds the movement query', () => {
    expect(movementsPath({ kind: 'telling', from: '2026-01-01', to: '2026-12-31' })).toBe('/api/stock/movements?kind=telling&from=2026-01-01&to=2026-12-31&per_page=50')
  })

  it('keeps an empty location as a filter on "no location"', () => {
    expect(countLinesPath(id, { filter: 'verschillen', location: '' })).toBe(`/api/stock-counts/${id}/lines?filter=verschillen&location=&per_page=100`)
    expect(countLinesPath(id, { location: null })).toBe(`/api/stock-counts/${id}/lines?per_page=100`)
  })
})

describe('stock client', () => {
  const api = fakeApi({
    'GET /api/stock?per_page=50': [200, { data: [line], total: 1, page: 1, per_page: 50, kpis }],
    [`GET /api/stock/articles/${id}`]: [200, { ...line, layers: [], movements: [movement], reservations: [] }],
    [`POST /api/stock/articles/${id}/movements`]: [201, movement],
    [`PUT /api/stock/articles/${id}/settings`]: [200, { article_id: id, min_qty: '15', reorder_qty: null, location: 'A-01' }],
    'GET /api/stock/movements?per_page=50': [200, { data: [movement], total: 1, page: 1, per_page: 50 }],
    'GET /api/stock/reservations?per_page=50': [200, { data: [], total: 0, page: 1, per_page: 50 }],
  })

  it('calls every route and parses the answer', async () => {
    expect((await fetchStock({}, api)).kpis.below_minimum).toBe(1)
    expect((await fetchStockArticle(id, api)).movements).toHaveLength(1)
    expect((await bookMovement(id, { kind: 'ontvangst', quantity: '12', note: null, unit_cost_cents: 120 }, api)).balance).toBe('12')
    expect((await updateStockSettings(id, { min_qty: '15', reorder_qty: null, location: 'A-01' }, api)).location).toBe('A-01')
    expect((await fetchMovements({}, api)).total).toBe(1)
    expect((await fetchReservations(1, '', api)).total).toBe(0)
  })
})

describe('stock count client', () => {
  const api = fakeApi({
    'GET /api/stock-counts?per_page=25': [200, { data: [{ ...count, totals: null }], total: 1, page: 1, per_page: 25 }],
    [`GET /api/stock-counts/${id}`]: [200, { ...count, totals, write_off: { lines: 0, no_cost_lines: 0, value_cents: 0, largest: [] }, summary: [], location_list: [{ location: 'A-01', lines: 1, open: 1 }] }],
    [`GET /api/stock-counts/${id}/lines?per_page=100`]: [200, { data: [countLine], total: 1, page: 1, per_page: 100 }],
    'POST /api/stock-counts': [201, count],
    [`POST /api/stock-counts/${id}/lines/${lineId}/count`]: [200, countLine],
    [`POST /api/stock-counts/${id}/recount`]: [200, { marked: 1 }],
    [`POST /api/stock-counts/${id}/close`]: [409, { message: '1 regels zijn niet geteld.', code: 'open_lines' }],
    [`POST /api/stock-counts/${id}/cancel`]: [200, { ...count, status: 'geannuleerd' }],
  })

  it('calls every route and parses the answer', async () => {
    expect((await fetchCounts(1, api)).data[0]?.number).toBe('VT2026-01')
    expect((await fetchCount(id, api)).location_list[0]?.open).toBe(1)
    expect((await fetchCountLines(id, {}, api)).data[0]?.difference).toBe('-1')
    expect((await startCount({ kind: 'tussentijds', reference_date: '2026-12-12', locations: [], threshold_cents: 5000, threshold_pct: 10, note: null }, api)).id).toBe(id)
    expect((await recordCount(id, lineId, '11', 'client-key-1', api)).counted_qty).toBe('11')
    expect((await markRecount(id, { over_threshold: true }, api)).marked).toBe(1)
    expect((await cancelCount(id, api)).status).toBe('geannuleerd')
  })

  it('passes the message and code of a conflict on', async () => {
    const error: unknown = await closeCount(id, { open: null, accept_recounts: false, password: 'geheim' }, api).catch((caught: unknown) => caught)
    expect(error).toBeInstanceOf(ApiError)
    expect((error as ApiError).status).toBe(409)
    expect((error as ApiError).userMessage).toBe('1 regels zijn niet geteld.')
    expect((error as ApiError).code).toBe('open_lines')
  })
})

describe('ids converted from the old app', () => {
  it('accepts an id without the RFC version bits (an md5 based uuid of the migration) in a stock line', async () => {
    const { stockLineSchema } = await import('../stock')
    const line = {
      article_id: 'ade67233-b6eb-e32d-5647-92d8d8503f55',
      code: 'ATN.PF230V13A',
      name: 'Aquatech Pressflow 230V | 13A',
      unit: 'st',
      archived: false,
      stock_managed: true,
      location: '',
      on_hand: '16',
      reserved: '12',
      available: '4',
      min_qty: '20',
      reorder_qty: null,
      below_minimum: true,
      shortage: false,
      value_cents: 33168,
      value_complete: false,
    }
    expect(stockLineSchema.safeParse(line).success).toBe(true)
  })
})
