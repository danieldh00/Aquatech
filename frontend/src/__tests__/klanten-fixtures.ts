import type { Customer, CustomerCard, Debtor } from '@/api/klanten'

/** Customers and debtors as the API returns them, for the Klanten tests. */
export function customer(index: number, name: string, extra: Partial<Customer> = {}): Customer {
  return {
    id: `0193a1c2-7d4e-7f00-8a00-0000000d${String(index).padStart(4, '0')}`,
    name,
    company_name: null,
    email: `klant${String(index)}@example.com`,
    phone: '0612345678',
    address: 'Voorbeeldstraat 1\n1234 AB Nunspeet',
    customer_group: 'particulier',
    kvk_number: null,
    vat_number: null,
    vat_check: null,
    business_requested: false,
    wholesale: false,
    wholesale_discount_bp: 0,
    payment_days: null,
    document_language: 'nl',
    reminders_off: false,
    auto_invoice: true,
    login: 'geen',
    archived: false,
    anonymized: false,
    archived_at: null,
    created_at: '2026-12-01T09:00:00Z',
    ...extra,
  }
}

export const customerPrivate = customer(1, 'Jan de Boer', { login: 'actief' })
export const customerBusiness = customer(2, 'Tuinen van Dijk', {
  company_name: 'Tuinen van Dijk B.V.',
  customer_group: 'zakelijk',
  kvk_number: '12345678',
  vat_number: 'NL123456789B01',
  vat_check: { status: 'geldig', checked_at: '2026-12-10T10:00:00Z', name: 'TUINEN VAN DIJK B.V.' },
  wholesale: true,
  wholesale_discount_bp: 1250,
})

export function customerPage(rows: Customer[], total = rows.length) {
  return { data: rows, total, page: 1, per_page: 25 }
}

export function card(row: Customer, extra: Partial<CustomerCard> = {}): CustomerCard {
  return { customer: row, debtor: null, may_manage: true, ...extra }
}

export function debtor(index: number, name: string, extra: Partial<Debtor> = {}): Debtor {
  return {
    id: `0193a1c2-7d4e-7f00-8a00-0000000e${String(index).padStart(4, '0')}`,
    number: 999 + index,
    name,
    contact: null,
    address: null,
    email: `klant${String(index)}@example.com`,
    phone: null,
    vat_number: null,
    customer_id: null,
    source: 'factuur',
    source_label: 'Factuur',
    created_at: '2026-12-01T09:00:00Z',
    updated_at: '2026-12-01T09:00:00Z',
    ...extra,
  }
}

export function debtorPage(rows: Debtor[], total = rows.length) {
  return { data: rows, total, page: 1, per_page: 25 }
}
