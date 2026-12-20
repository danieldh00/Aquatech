import { formatQuantity, type OrderLine, type SupplierPack } from '@/api/purchasing'
import { centsToInput } from '@/utils/money'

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
 * pack (the server fills them in), and the quantity starts at one pack.
 */
export function choosePack(row: LineRow, value: string): void {
  row.packChoice = value
  const pack = value === '' ? undefined : row.packChoices[Number(value)]
  if (pack === undefined) {
    row.pack = null
    return
  }
  row.pack = { name: pack.name, qty: pack.qty }
  row.sku = ''
  row.price = ''
  row.quantity = String(pack.qty)
}
