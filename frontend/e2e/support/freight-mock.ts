import type { Page } from '@playwright/test'

/** API mocks of the Vracht screen (ADR 0120): the setting, the receipts and the booked freight invoices. */

const layerId = '0193a1c2-7d4e-7f00-8a00-000000120001'
const articleId = '0193a1c2-7d4e-7f00-8a00-0000000e0006'

const units = [{ key: 'europallet', label: 'Europallet', ldm: '0.4' }, { key: 'trailer', label: 'Trailer', ldm: '13.6' }]

/** Setting, receipts and invoices of the Vracht screen, and the rule card on an article or category. */
export async function mockFreight(page: Page): Promise<void> {
  await page.route((url) => /\/api\/stock\/(articles|categories)\/[0-9a-f-]+\/freight$/.test(url.pathname), (route) =>
    route.fulfill({
      json: {
        rule: { mode: '', pct: null, per_quantity: null, unit: '' },
        resolved: { mode: 'percentage', pct: '3', per_quantity: null, unit: '', source: 'standaard', warning: null },
        settings: { default_pct: '3', units },
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/stock/freight/settings'), (route) =>
    route.fulfill({ json: { default_pct: '3', units } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/stock/freight/layers'), (route) =>
    route.fulfill({
      json: {
        data: [{
          layer_id: layerId, article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', received_at: '2026-12-10T09:00:00+01:00',
          quantity: '100', unit_cost_cents: 120, freight_cents: 360, freight_source: 'geschat', note: 'inkoop:IO2026-0004', invoices: '',
        }],
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/stock/freight/invoices'), (route) =>
    route.fulfill({
      json: {
        data: [{
          id: '0193a1c2-7d4e-7f00-8a00-000000120002', invoice_number: 'VF-2026-118', carrier: 'Transport Noord', invoice_date: '2026-12-11', amount_cents: 9000,
          note: '', created_by: 'Eigenaar', created_at: '2026-12-11T10:00:00+01:00', layers: 2, files: 1,
        }],
      },
    }),
  )
}
