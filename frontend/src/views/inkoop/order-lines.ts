import type { ArticleSummary } from '@/api/articles'
import { formatQuantity, type DocumentLine, type OrderLine, type SupplierPack } from '@/api/purchasing'
import { centsToInput } from '@/utils/money'
import { quantityToInput } from '@/utils/quantity'

/** One line of the order form; the received columns are only filled for a saved order. */
export interface LineRow {
  key: string
  articleId: string
  code: string
  name: string
  unit: string
  sku: string
  quantity: string
  price: string
  line: OrderLine | null
  receiveNow: string
  /** Purchase pack of the line (quantity and price stay per piece); null = loose pieces. */
  pack: { name: string; qty: number } | null
  /** Packs of the supplier to choose from, only for a line added by hand; packChoice '' = loose pieces. */
  packChoices: SupplierPack[]
  packChoice: string
  /** The line of the supplier document this row was read from; its quantity and price are never replaced. */
  document: DocumentLine | null
}

let addedRows = 0

/** A row for an article chosen by hand. An empty price and number mean: those of the supplier (the server fills them in). */
export function rowOfArticle(article: Pick<ArticleSummary, 'id' | 'code' | 'name' | 'unit'>): LineRow {
  return {
    key: `new-${String(++addedRows)}`,
    articleId: article.id,
    code: article.code,
    name: article.name,
    unit: article.unit,
    sku: '',
    quantity: '1',
    price: '',
    line: null,
    receiveNow: '',
    pack: null,
    packChoices: [],
    packChoice: '',
    document: null,
  }
}

const PIECES = ['', 'st', 'stk', 'stuk', 'stuks', 'pcs', 'pce', 'pc']

/** A unit without case, dots and spelling variants of "stuk". */
function plainUnit(unit: string): string {
  const plain = unit.toLowerCase().replace(/[.\s]/g, '')
  return PIECES.includes(plain) ? 'st' : plain
}

/** A row read from a supplier document; when the document counts in one pack of the supplier, that pack is chosen. */
export function rowOfDocument(line: DocumentLine & { article_id: string; article_code: string }): LineRow {
  const row: LineRow = {
    ...rowOfArticle({ id: line.article_id, code: line.article_code, name: line.article_name ?? '', unit: line.article_unit ?? '' }),
    packChoices: line.packs ?? [],
    document: line,
  }
  const unit = plainUnit(line.unit)
  const matching = unit === plainUnit(row.unit) ? [] : row.packChoices.flatMap((pack, index) => (plainUnit(pack.name) === unit ? [index] : []))
  choosePack(row, matching.length === 1 ? String(matching[0]) : '')
  return row
}

/** What the document said when it counts in another unit than the article; empty when nothing has to be checked. */
export function documentText(row: LineRow): string {
  if (row.document === null || plainUnit(row.document.unit) === plainUnit(row.unit)) return ''
  const read = `Document: ${formatQuantity(row.document.quantity ?? '1')} ${row.document.unit}.`
  return row.pack === null
    ? `${read} Deze regel telt per ${row.unit}: controleer het aantal en de prijs.`
    : `${read} Omgerekend naar ${row.unit}.`
}

/**
 * The user chose another supplier: prices, numbers and packs of the old one no longer apply. What was typed or read
 * from a document stays; back at the supplier of the saved order (`ownSupplier`) its own values return.
 */
export function changeSupplier(row: LineRow, ownSupplier: boolean): void {
  const saved = row.line === null ? null : rowOf(row.line)
  row.packChoices = []
  row.packChoice = ''
  row.pack = ownSupplier && saved !== null ? saved.pack : null
  if (saved === null) return
  if (ownSupplier) {
    if (row.price === '') row.price = saved.price
    if (row.sku === '') row.sku = saved.sku
    return
  }
  if (row.price === saved.price) row.price = ''
  if (row.sku === saved.sku) row.sku = ''
}

/** Describes the purchase pack of a line: "2 × zak van 10 stuks" (count only when whole packs). */
export function packText(row: LineRow): string {
  if (row.pack === null) return ''
  const count = row.line?.pack?.count ?? null
  const inner = `${row.pack.name} van ${String(row.pack.qty)} ${row.unit}`
  return count === null ? `Verpakking: ${inner}` : `${formatQuantity(count)} × ${inner}`
}

export function rowOf(line: OrderLine): LineRow {
  const open = Number(line.open_quantity) > 0
  return {
    key: line.id,
    articleId: line.article_id,
    code: line.code,
    name: line.name,
    unit: line.unit,
    sku: line.supplier_sku ?? '',
    quantity: formatQuantity(line.quantity),
    price: centsToInput(line.unit_cost_cents),
    line,
    receiveNow: open ? formatQuantity(line.open_quantity) : '',
    pack: line.pack ? { name: line.pack.name, qty: line.pack.qty } : null,
    packChoices: [],
    packChoice: '',
    document: null,
  }
}

/** The options of the pack choice: loose pieces and every pack of the supplier. */
export function packOptions(row: LineRow): { value: string; label: string }[] {
  return [
    { value: '', label: `Los (per ${row.unit})` },
    ...row.packChoices.map((pack, index) => ({ value: String(index), label: `${pack.name} van ${String(pack.qty)} ${row.unit}` })),
  ]
}

/**
 * Puts a line in a pack or back to loose pieces. In a pack the supplier number and the price per piece come from the
 * pack (the server fills them in), and the quantity starts at one pack. A row of a supplier document keeps what the
 * document says; the server already counted it per pack.
 */
export function choosePack(row: LineRow, value: string): void {
  row.packChoice = value
  const pack = value === '' ? undefined : row.packChoices[Number(value)]
  if (row.document !== null) {
    const counted = pack === undefined ? row.document : (row.document.packs?.[Number(value)] ?? row.document)
    row.pack = pack === undefined ? null : { name: pack.name, qty: pack.qty }
    row.sku = row.document.supplier_sku
    row.price = centsToInput(counted.unit_cost_cents)
    row.quantity = quantityToInput(counted.quantity) || String(pack?.qty ?? 1)
    return
  }
  if (pack === undefined) {
    row.pack = null
    return
  }
  row.pack = { name: pack.name, qty: pack.qty }
  row.sku = ''
  row.price = ''
  row.quantity = String(pack.qty)
}
