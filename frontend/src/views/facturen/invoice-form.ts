import type { RevenueGroup } from '@/api/invoices'

/** One editable invoice line. `key` is a stable id for v-for (lines have no server id until saved). */
export interface LineForm {
  key: number
  article_id: string | null
  code: string
  description: string
  quantity: string
  price: string
  unit: string
  vat_rate: string
  revenue_group: RevenueGroup
  /** The deposit taken off by the server; goes back unchanged when saving. */
  is_deposit: boolean
}

/** The editable header fields of a draft invoice. */
export interface InvoiceForm {
  customer_id: string | null
  name: string
  contact: string
  address: string
  email: string
  phone: string
  vat_number: string
  invoice_date: string
  due_date: string
  payment_days: string
  reference: string
  language: string
  intro: string
  notes: string
  prices_incl: boolean
  vat_reverse_charge: boolean
  discount_type: string
  discount_value: string
  discount_note: string
}

let nextKey = 1

/** A fresh key for a line row. */
export function newLineKey(): number {
  return nextKey++
}

export function blankLine(): LineForm {
  return { key: newLineKey(), article_id: null, code: '', description: '', quantity: '1', price: '', unit: '', vat_rate: '21', revenue_group: 'producten', is_deposit: false }
}

/** Whether a line goes to the server: only a row nobody typed in stays behind; one without a description is refused there. */
export function filled(line: LineForm): boolean {
  return line.article_id !== null || [line.code, line.description, line.price, line.unit].some((text) => text.trim() !== '') || !['', '1'].includes(line.quantity.trim())
}
