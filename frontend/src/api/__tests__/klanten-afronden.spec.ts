import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'
import { card, customerPrivate } from '@/__tests__/klanten-fixtures'

import { ApiContractError, ApiValidationError } from '../errors'
import {
  anonymizeCustomer,
  applyCustomerImport,
  bulkCustomers,
  downloadCustomerExport,
  downloadImportTemplate,
  fetchAnonymizePreview,
  lookupAddress,
  previewCustomerImport,
} from '../klanten'

const file = new File(['x'], 'klanten.xlsx')
const preview = {
  unknown: ['Opmerking'],
  counts: { nieuw: 1, wijzigt: 0, ongewijzigd: 0, fout: 1 },
  rows: [
    { line: 2, status: 'nieuw', name: 'Jan', email: 'jan@example.com', matched_by: null, problems: [], changes: [] },
    { line: 3, status: 'fout', name: '', email: '', matched_by: null, problems: ['Naam ontbreekt'], changes: [] },
  ],
}

describe('klanten api: bulk, address, import and privacy', () => {
  it('sends a bulk action and validates the answer', async () => {
    const client = fakeApi({ 'POST /api/customers/bulk': [200, { action: 'archive', done: 1, blocked: [{ id: 'x', name: 'Jan', reason: 'Heeft inlog' }] }] })
    const result = await bulkCustomers('archive', [customerPrivate.id], undefined, client)
    expect(result.done).toBe(1)
    expect(result.blocked[0]?.reason).toBe('Heeft inlog')
  })

  it('rejects a bulk answer with an unknown action', async () => {
    const client = fakeApi({ 'POST /api/customers/bulk': [200, { action: 'wissen', done: 1, blocked: [] }] })
    await expect(bulkCustomers('archive', [customerPrivate.id], undefined, client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('looks up an address by postcode and number', async () => {
    const client = fakeApi({
      'GET /api/address-lookup?postcode=8071AB&house_number=12&suffix=A': [200, { found: true, text: 'Hoofdstraat 12A\n8071 AB Nunspeet' }],
    })
    expect((await lookupAddress('8071AB', '12', 'A', client)).text).toBe('Hoofdstraat 12A\n8071 AB Nunspeet')
  })

  it('checks and applies an import file', async () => {
    const client = fakeApi({
      'POST /api/customers/import': [200, preview],
    })
    expect((await previewCustomerImport(file, client)).counts.fout).toBe(1)
    const applied = fakeApi({ 'POST /api/customers/import': [200, { created: 1, updated: 0, skipped: 1, unchanged: 0, failed: [] }] })
    expect((await applyCustomerImport(file, true, applied)).created).toBe(1)
  })

  it('turns a wrong file into a field error', async () => {
    const client = fakeApi({ 'POST /api/customers/import': [422, { message: 'x', errors: { file: ['Geen Excel-bestand'] } }] })
    await expect(previewCustomerImport(file, client)).rejects.toBeInstanceOf(ApiValidationError)
  })

  it('downloads the template with the name the server gives', async () => {
    const fetcher = (): Promise<Response> =>
      Promise.resolve(new Response('PK', { status: 200, headers: { 'Content-Disposition': 'attachment; filename="klanten-importvoorbeeld.xlsx"' } }))
    const { createApiClient } = await import('../http')
    const client = createApiClient({ fetcher: fetcher, readCookies: () => 'XSRF-TOKEN=t' })
    const result = await downloadImportTemplate(client)
    expect(result.filename).toBe('klanten-importvoorbeeld.xlsx')
    expect(await result.blob.text()).toBe('PK')
  })

  it('asks the export for the same filters as the list, without paging', async () => {
    const paths: string[] = []
    const fetcher = (input: RequestInfo | URL): Promise<Response> => {
      paths.push(typeof input === 'string' ? input : input instanceof URL ? input.href : input.url)
      return Promise.resolve(new Response('PK', { status: 200, headers: { 'Content-Disposition': 'attachment; filename="klanten.xlsx"' } }))
    }
    const { createApiClient } = await import('../http')
    const client = createApiClient({ fetcher: fetcher, readCookies: () => 'XSRF-TOKEN=t' })
    const result = await downloadCustomerExport({ search: 'jan', group: 'zakelijk', archive: 'alles' }, client)
    expect(result.filename).toBe('klanten.xlsx')
    expect(paths[0]).toContain('/api/customers/export?q=jan&group=zakelijk&archive=alles')
  })

  it('reads the erase preview and erases with name and password', async () => {
    const client = fakeApi({
      [`GET /api/customers/${customerPrivate.id}/anonymize-preview`]: [200, { anonymized: false, blockers: ['Open factuur'] }],
      [`POST /api/customers/${customerPrivate.id}/anonymize`]: [200, card(customerPrivate)],
    })
    expect((await fetchAnonymizePreview(customerPrivate.id, client)).blockers).toEqual(['Open factuur'])
    expect((await anonymizeCustomer(customerPrivate.id, 'Jan de Boer', 'geheim', client)).customer.id).toBe(customerPrivate.id)
  })
})
