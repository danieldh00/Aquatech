import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'
import { card, customerBusiness, customerPage, customerPrivate, debtor, debtorPage } from '@/__tests__/klanten-fixtures'

import { ApiContractError, ApiValidationError } from '../errors'
import {
  createCustomer,
  customersPath,
  debtorsPath,
  fetchCustomer,
  fetchCustomers,
  fetchDebtors,
  inviteCustomer,
  loginLabel,
  lookupVat,
  momentLabel,
  parsePercent,
  percentLabel,
  updateDebtor,
} from '../klanten'

const input = {
  name: 'Nieuw',
  email: null,
  phone: null,
  address: null,
  customer_group: 'particulier' as const,
  company_name: null,
  kvk_number: null,
  vat_number: null,
  payment_days: null,
  document_language: 'nl' as const,
}

describe('klanten api', () => {
  it('builds the list queries with only the filters that are set', () => {
    expect(customersPath()).toBe('/api/customers?page=1&per_page=25')
    expect(customersPath({ search: ' boer ', group: 'zakelijk', archive: 'alles', page: 2, perPage: 50 })).toBe(
      '/api/customers?q=boer&group=zakelijk&archive=alles&page=2&per_page=50',
    )
    expect(customersPath({ search: '  ', group: '', archive: 'verberg' })).toBe('/api/customers?page=1&per_page=25')
    expect(debtorsPath({ search: '1001' })).toBe('/api/debtors?q=1001&page=1&per_page=25')
  })

  it('reads customers, a card and debtors', async () => {
    const client = fakeApi({
      'GET /api/customers?page=1&per_page=25': [200, customerPage([customerPrivate, customerBusiness])],
      [`GET /api/customers/${customerBusiness.id}`]: [200, card(customerBusiness, { debtor: { id: debtor(1, 'x').id, number: 1000 } })],
      'GET /api/debtors?page=1&per_page=25': [200, debtorPage([debtor(1, 'Jan de Boer')])],
    })
    await expect(fetchCustomers({}, client)).resolves.toMatchObject({ total: 2 })
    await expect(fetchCustomer(customerBusiness.id, client)).resolves.toMatchObject({ debtor: { number: 1000 } })
    await expect(fetchDebtors({}, client)).resolves.toMatchObject({ data: [{ number: 1000 }] })
  })

  it('creates a customer and reports field errors', async () => {
    const created = fakeApi({ 'POST /api/customers': [201, { customer: customerPrivate }] })
    await expect(createCustomer(input, created)).resolves.toEqual(customerPrivate)
    const refused = fakeApi({ 'POST /api/customers': [422, { message: 'Ongeldig', errors: { name: ['Vul een naam in.'] } }] })
    await expect(createCustomer(input, refused)).rejects.toBeInstanceOf(ApiValidationError)
  })

  it('refuses an answer that does not match the contract', async () => {
    const client = fakeApi({ [`GET /api/customers/${customerPrivate.id}`]: [200, { customer: { id: 'x' } }] })
    await expect(fetchCustomer(customerPrivate.id, client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('looks up a VAT number, invites and changes a debtor', async () => {
    const row = debtor(1, 'Jan de Boer')
    const client = fakeApi({
      'GET /api/customers/vat-lookup?vat_number=NL123456789B01': [200, { vat_number: 'NL123456789B01', status: 'geldig', checked_at: '2026-12-10T10:00:00Z', name: 'X' }],
      [`POST /api/customers/${customerPrivate.id}/invite`]: [200, { ...card(customerPrivate), message: 'Uitnodiging verstuurd.' }],
      [`PUT /api/debtors/${row.id}`]: [200, { ...row, name: 'Jan' }],
    })
    await expect(lookupVat('NL123456789B01', client)).resolves.toMatchObject({ status: 'geldig' })
    await expect(inviteCustomer(customerPrivate.id, client)).resolves.toMatchObject({ message: 'Uitnodiging verstuurd.' })
    await expect(updateDebtor(row.id, { name: 'Jan', contact: null, address: null, email: null, phone: null, vat_number: null }, client)).resolves.toMatchObject({ name: 'Jan' })
  })

  it('labels the sign-in, percentages and moments in Dutch', () => {
    expect(loginLabel('actief')).toEqual({ label: 'Kan inloggen', tone: 'success' })
    expect(loginLabel('geen').label).toBe('Geen inlog')
    expect(percentLabel(1250)).toBe('12,5%')
    expect(parsePercent('12,5')).toBe(1250)
    expect(parsePercent('')).toBeNull()
    expect(parsePercent('veel')).toBeNull()
    expect(momentLabel(null)).toBe('')
    expect(momentLabel('2026-12-10T10:00:00Z')).toContain('11:00')
  })
})
