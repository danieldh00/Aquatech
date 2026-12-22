import type { Customer, CustomerInput } from '@/api/klanten'
import { DEFAULT_KIND, type QuoteKind } from '@/api/quote-installation'

/** The customer form as plain text fields; `toCustomerInput` turns it into API input. */
export interface CustomerForm {
  name: string
  email: string
  phone: string
  address: string
  customer_group: 'particulier' | 'zakelijk'
  company_name: string
  kvk_number: string
  vat_number: string
  payment_days: string
  document_language: 'nl' | 'en'
  quote_kind: QuoteKind
}

/** An empty form for a new customer. */
export function emptyCustomerForm(): CustomerForm {
  return {
    name: '',
    email: '',
    phone: '',
    address: '',
    customer_group: 'particulier',
    company_name: '',
    kvk_number: '',
    vat_number: '',
    payment_days: '',
    document_language: 'nl',
    quote_kind: DEFAULT_KIND,
  }
}

/** The form filled with a customer. */
export function customerToForm(customer: Customer): CustomerForm {
  return {
    name: customer.name,
    email: customer.email ?? '',
    phone: customer.phone ?? '',
    address: customer.address ?? '',
    customer_group: customer.customer_group,
    company_name: customer.company_name ?? '',
    kvk_number: customer.kvk_number ?? '',
    vat_number: customer.vat_number ?? '',
    payment_days: customer.payment_days === null ? '' : String(customer.payment_days),
    document_language: customer.document_language,
    quote_kind: customer.quote_kind ?? DEFAULT_KIND,
  }
}

const orNull = (value: string): string | null => (value.trim() === '' ? null : value)

/**
 * The form as API input. Business fields are dropped for a private customer. A payment term that is not a whole
 * number is sent as typed, so the server answers with its own message.
 */
export function toCustomerInput(form: CustomerForm): CustomerInput {
  const business = form.customer_group === 'zakelijk'
  const days = form.payment_days.trim()
  return {
    name: form.name,
    email: orNull(form.email),
    phone: orNull(form.phone),
    address: orNull(form.address),
    customer_group: form.customer_group,
    company_name: business ? orNull(form.company_name) : null,
    kvk_number: business ? orNull(form.kvk_number) : null,
    vat_number: business ? orNull(form.vat_number) : null,
    payment_days: days === '' ? null : /^\d+$/.test(days) ? Number(days) : days,
    document_language: form.document_language,
    quote_kind: form.quote_kind,
  }
}
