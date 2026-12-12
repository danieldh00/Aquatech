import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import {
  archiveSupplier,
  createSupplier,
  deleteSupplier,
  fetchSupplier,
  fetchSuppliers,
  restoreSupplier,
  suppliersPath,
  updateSupplier,
  type SupplierInput,
} from '../suppliers'

const id = '0193a1c2-7d4e-7f00-8a00-0000000000d1'

const summary = { id, name: 'Hunter', code: null, contact_name: null, email: null, phone: null, city: null, archived: false }
const supplier = {
  ...summary,
  order_email: null,
  website: null,
  address: null,
  postal_code: null,
  country: null,
  customer_no: null,
  vat_no: null,
  chamber_no: null,
  iban: null,
  payment_days: 30,
  min_order_amount_cents: null,
  franco_amount_cents: null,
  default_discount_pct: null,
  notes: null,
  price_factor: null, vat_status: null, vat_checked_at: null, vat_name: null,
  contacts: [{ id, name: 'Piet', role: 'inkoop', email: null, phone: null }],
}

describe('suppliersPath', () => {
  it('has defaults', () => {
    expect(suppliersPath()).toBe('/api/suppliers?page=1&per_page=25')
  })

  it('adds trimmed search, archive status and paging', () => {
    expect(suppliersPath({ search: ' hun ', status: 'archief', page: 2, perPage: 10 })).toBe('/api/suppliers?q=hun&status=archief&page=2&per_page=10')
    expect(suppliersPath({ search: ' ', status: 'actief' })).toBe('/api/suppliers?page=1&per_page=25')
  })
})

describe('suppliers client', () => {
  const api = fakeApi({
    'GET /api/suppliers?page=1&per_page=25': [200, { data: [summary], total: 1, page: 1, per_page: 25 }],
    [`GET /api/suppliers/${id}`]: [200, supplier],
    'POST /api/suppliers': [201, supplier],
    [`PUT /api/suppliers/${id}`]: [200, supplier],
    [`POST /api/suppliers/${id}/archive`]: [200, supplier],
    [`POST /api/suppliers/${id}/restore`]: [200, supplier],
    [`DELETE /api/suppliers/${id}`]: [204],
  })

  it('calls every route with the right method and parses the answer', async () => {
    expect((await fetchSuppliers({}, api)).data[0]?.name).toBe('Hunter')
    expect((await fetchSupplier(id, api)).contacts).toHaveLength(1)
    const input = {} as SupplierInput
    expect((await createSupplier(input, api)).id).toBe(id)
    expect((await updateSupplier(id, input, api)).id).toBe(id)
    expect((await archiveSupplier(id, api)).id).toBe(id)
    expect((await restoreSupplier(id, api)).id).toBe(id)
    await expect(deleteSupplier(id, api)).resolves.toBeUndefined()
  })
})
