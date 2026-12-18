import { bpToPercent } from '@/api/webshop-settings'
import { parsePercent, type AgreementInput, type CustomerAgreement } from '@/api/price-agreements'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'

/**
 * The editable lines of the custom agreements on the customer card, and their conversion to and from the API.
 */

export interface AgreementRow {
  key: number
  target: 'categorie' | 'artikel'
  category_id: string
  article_code: string
  article_name: string | null
  kind: 'korting' | 'opslag' | 'netto'
  value: string
  project: string
  valid_until: string
  note: string
  expired: boolean
  /** What the price group alone would give, already in words ("−15%", "€ 14,42"). */
  group: string
}

let nextKey = 0

export function emptyRow(): AgreementRow {
  nextKey += 1
  return { key: nextKey, target: 'categorie', category_id: '', article_code: '', article_name: null, kind: 'korting', value: '', project: '', valid_until: '', note: '', expired: false, group: '' }
}

/** The group comparison of one line in words. */
function groupText(agreement: CustomerAgreement): string {
  if (agreement.group_price_cents !== null) return formatCents(agreement.group_price_cents)
  if (agreement.group_bp === null) return agreement.target === 'categorie' ? 'normaal' : ''
  const percent = bpToPercent(Math.abs(agreement.group_bp))
  return agreement.group_bp < 0 ? `−${percent}%` : agreement.group_bp > 0 ? `+${percent}%` : '0%'
}

export function toRow(agreement: CustomerAgreement): AgreementRow {
  nextKey += 1
  return {
    key: nextKey,
    target: agreement.target,
    category_id: agreement.category_id ?? '',
    article_code: agreement.article_code ?? '',
    article_name: agreement.article_name,
    kind: agreement.kind,
    value: agreement.kind === 'netto' ? centsToInput(agreement.net_price_cents) : bpToPercent(agreement.value_bp ?? 0),
    project: agreement.project ?? '',
    valid_until: agreement.valid_until ?? '',
    note: agreement.note ?? '',
    expired: agreement.expired,
    group: groupText(agreement),
  }
}

/** The line for the API, or a Dutch message when the value cannot be read. */
export function toInput(row: AgreementRow): AgreementInput | string {
  const text = (value: string): string | null => (value.trim() === '' ? null : value.trim())
  let valueBp: number | null = null
  let netCents: number | null = null
  if (row.kind === 'netto') {
    const cents = inputToCents(row.value)
    if (typeof cents !== 'number' || cents <= 0) return 'Vul bij een nettoprijs een bedrag in, bijvoorbeeld 12,50.'
    netCents = cents
  } else {
    valueBp = parsePercent(row.value, row.kind === 'korting' ? 9000 : 10000)
    if (valueBp === null) return 'Een korting is 0,01 tot 90%, een opslag 0,01 tot 100%.'
  }
  return {
    category_id: row.target === 'categorie' ? text(row.category_id) : null,
    article_code: row.target === 'artikel' ? text(row.article_code) : null,
    kind: row.kind,
    value_bp: valueBp,
    net_price_cents: netCents,
    project: text(row.project),
    valid_until: text(row.valid_until),
    note: text(row.note),
  }
}
