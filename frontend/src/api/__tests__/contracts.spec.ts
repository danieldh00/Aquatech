import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'

import { describe, expect, it } from 'vitest'

import { fetchArticle } from '../articles'
import { createApiClient, type ApiClient } from '../http'
import { fetchCustomer } from '../klanten'
import { fetchPickList, fetchPickOrder, prepareGoLabel, registerGoLabel } from '../orderpick'
import { fetchProjectResults } from '../project-results'
import { checkCustomerPrices, fetchCustomerPriceCard, fetchSignUps } from '../price-agreements'
import { createOrder, createReceivedOrder } from '../purchasing'
import { fetchQuote, previewQuote } from '../quotes'
import { startCount } from '../stock-counts'
import { fetchDeletedWorkOrders } from '../workorders'

/**
 * Real answers of the backend, recorded per role by its feature tests (`backend/tests/Support/RecordsApiContract.php`),
 * parsed with the schema the screen uses (Melding: TAK-0380). This fails when a screen would refuse what the server
 * really sends, which a handwritten fixture cannot show. Every recording needs a line in `readers`.
 */

const folder = join(import.meta.dirname, 'contracts')
const id = '00000000-0000-4000-8000-000000000000'
const order = { supplier_id: id, expected_on: null, notes: '', supplier_reference: '', lines: [] }

const readers: Record<string, (client: ApiClient) => Promise<unknown>> = {
  'article-admin': (client) => fetchArticle(id, client),
  'article-created-no-prices': (client) => fetchArticle(id, client),
  'article-no-prices': (client) => fetchArticle(id, client),
  'customer-card-admin': (client) => fetchCustomer(id, client),
  'customer-card-installer': (client) => fetchCustomer(id, client),
  'customer-price-agreements-admin': (client) => fetchCustomerPriceCard(id, client),
  'customer-price-agreements-no-amounts': (client) => fetchCustomerPriceCard(id, client),
  'customer-price-check-no-amounts': (client) => checkCustomerPrices(id, [], client),
  'go-label-prepared': (client) => prepareGoLabel(id, [], client),
  'go-label-registered': (client) => registerGoLabel(id, [], {}, client),
  'orderpick-list': (client) => fetchPickList(client),
  'orderpick-order': (client) => fetchPickOrder(id, client),
  'purchase-order-created': (client) => createOrder(order, client),
  'purchase-order-received': (client) => createReceivedOrder(order, client),
  'quote-installation-created': (client) => fetchQuote(id, client),
  'quote-installation-preview': (client) => previewQuote({ lines: [] }, client),
  'sign-ups-admin': (client) => fetchSignUps(client),
  'sign-ups-no-contact': (client) => fetchSignUps(client),
  'stock-count-started': (client) => startCount({ kind: 'tussentijds', reference_date: '2026-01-01', locations: [], threshold_cents: 5000, threshold_pct: 10, note: '' }, client),
  'workorders-deleted': (client) => fetchDeletedWorkOrders(client),
  'workorders-results': (client) => fetchProjectResults({ from: '', to: '', search: '', status: '' }, client),
}

/** A client that answers every request with this recording. */
function recorded(name: string): ApiClient {
  const body = readFileSync(join(folder, `${name}.json`), 'utf8')
  return createApiClient({ readCookies: () => 'XSRF-TOKEN=test', fetcher: () => Promise.resolve(new Response(body, { status: 200 })) })
}

describe('recorded answers of the backend', () => {
  it('has a reader for every recording', () => {
    expect(readdirSync(folder).map((file) => file.replace(/\.json$/, '')).sort()).toEqual(Object.keys(readers).sort())
  })

  it.each(Object.entries(readers))('the screen accepts %s', async (name, read) => {
    await expect(read(recorded(name))).resolves.toBeDefined()
  })
})
