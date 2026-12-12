import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import {
  bookFreightInvoice,
  describeRule,
  fetchFreightLayers,
  fetchFreightRule,
  freightLayersPath,
  freightPlanSchema,
  previewFreightInvoice,
  updateFreightSettings,
} from '../freight'

const layerId = '0193a1c2-7d4e-7f00-8a00-000000120001'
const articleId = '0193a1c2-7d4e-7f00-8a00-0000000e0006'
const units = [{ key: 'europallet', label: 'Europallet', ldm: '0.4' }]
const resolved = { mode: 'percentage', pct: '3', per_quantity: null, unit: '', source: 'standaard', warning: null }
const plan = {
  amount_cents: 1000,
  basis: 'inkoopwaarde',
  warnings: [],
  lines: [{ layer_id: layerId, article_id: articleId, code: 'A', name: 'Artikel', quantity: '10', unit_cost_cents: 100, rule: resolved, amount_cents: 1000 }],
}

describe('freightLayersPath', () => {
  it('leaves the query out by default and adds a trimmed search and all=1', () => {
    expect(freightLayersPath()).toBe('/api/stock/freight/layers')
    expect(freightLayersPath('  koppeling ', true)).toBe('/api/stock/freight/layers?q=koppeling&all=1')
  })
})

describe('describeRule', () => {
  it('names the percentage and its source', () => {
    expect(describeRule(resolved, units)).toBe('3% (standaardpercentage)')
  })

  it('names the quantity per unit with the unit label', () => {
    expect(describeRule({ ...resolved, mode: 'per_eenheid', pct: null, per_quantity: '120', unit: 'europallet', source: 'categorie' }, units)).toBe(
      '120 per Europallet (categorie)',
    )
  })
})

describe('client', () => {
  it('reads the receipts and the rule of an article', async () => {
    const client = fakeApi({
      'GET /api/stock/freight/layers?q=A': [200, { data: [{ layer_id: layerId, article_id: articleId, code: 'A', name: 'Artikel', received_at: '2026-12-10T09:00:00+01:00', quantity: '10', unit_cost_cents: null, freight_cents: null, freight_source: '', note: '', invoices: '' }] }],
      [`GET /api/stock/articles/${articleId}/freight`]: [200, { rule: { mode: '', pct: null, per_quantity: null, unit: '' }, resolved, settings: { default_pct: '3', units } }],
    })
    expect((await fetchFreightLayers('A', false, client))[0]?.unit_cost_cents).toBeNull()
    expect((await fetchFreightRule('articles', articleId, client)).resolved.source).toBe('standaard')
  })

  it('previews and books a freight invoice and saves the setting', async () => {
    const client = fakeApi({
      'POST /api/stock/freight/preview': [200, plan],
      'POST /api/stock/freight/invoices': [201, { ...plan, id: '0193a1c2-7d4e-7f00-8a00-000000120002' }],
      'PUT /api/stock/freight/settings': [200, { default_pct: '2.5', units }],
    })
    expect((await previewFreightInvoice([layerId], 1000, client)).lines[0]?.amount_cents).toBe(1000)
    const booked = await bookFreightInvoice({ amount_cents: 1000, carrier: '', invoice_number: 'VF-1', invoice_date: '', note: '', layer_ids: [layerId] }, client)
    expect(booked.basis).toBe('inkoopwaarde')
    expect((await updateFreightSettings({ default_pct: '2.5', units: [] }, client)).default_pct).toBe('2.5')
  })

  it('refuses an amount as a float', () => {
    expect(freightPlanSchema.safeParse({ ...plan, amount_cents: 10.5 }).success).toBe(false)
  })
})
