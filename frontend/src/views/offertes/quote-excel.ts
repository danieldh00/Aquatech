import type { Quote } from '@/api/quotes'
import { loadExcel, XLSX_TYPE } from '@/planner/excel'

import { contentText } from './post-contents'

/** The cell and row parts of ExcelJS this file uses (the shared typing only covers what the planner needs). */
interface Cell {
  font: Record<string, unknown>
  alignment: Record<string, unknown>
  numFmt: string
  fill: Record<string, unknown>
}
interface Row {
  font: Record<string, unknown>
  getCell: (index: number) => Cell
  eachCell: (callback: (cell: Cell) => void) => void
}
interface Sheet {
  columns: { width: number }[]
  addRow: (values: unknown[]) => Row
}
interface Book {
  addWorksheet: (name: string) => Sheet
  xlsx: { writeBuffer: () => Promise<ArrayBuffer> }
}

/**
 * The quote as an Excel file for the customer's own administration: header data, the lines per section and the totals
 * exactly as the server calculated them (cents / 100 for display). Internal notes and line notes never go in.
 */
export async function quoteWorkbook(quote: Quote): Promise<{ blob: Blob; filename: string }> {
  const ExcelJS = await loadExcel()
  const workbook = new ExcelJS.Workbook() as unknown as Book
  const sheet = workbook.addWorksheet('Offerte')
  sheet.columns = [{ width: 14 }, { width: 58 }, { width: 10 }, { width: 8 }, { width: 13 }, { width: 8 }, { width: 14 }]
  const euro = '€ #,##0.00'
  const bold = { bold: true }

  const info: [string, string | null][] = [
    ['Offerte', quote.number], ['Datum', quote.quote_date], ['Geldig tot', quote.valid_until], ['Klant', quote.customer.name ?? null],
    ['T.a.v.', quote.customer.contact ?? null], ['Adres', quote.customer.address?.replace(/\n/g, ', ') ?? null],
    [quote.kind === 'installatie' ? 'Werkadres' : 'Afleveradres', quote.delivery_same ? null : (quote.delivery_address?.replace(/\n/g, ', ') ?? null)],
    ['E-mail', quote.customer.email ?? null], ['Telefoon', quote.customer.phone ?? null], ['Uw referentie', quote.reference], ['Omschrijving', quote.title],
    ['Status', quote.status_label],
  ]
  for (const [label, value] of info) {
    if (value === null || value === '') continue
    const row = sheet.addRow([label, value])
    row.getCell(1).font = bold
    row.getCell(2).alignment = { horizontal: 'left' }
  }
  sheet.addRow([])

  const head = sheet.addRow(['Artikelcode', 'Omschrijving', 'Aantal', 'Eenheid', 'Prijs', 'Btw %', 'Totaal'])
  head.font = { bold: true, color: { argb: 'FFFFFFFF' } }
  head.eachCell((cell) => {
    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1B3768' } }
  })
  const sections = [...new Set(quote.lines.map((line) => line.section))]
  for (const section of sections) {
    const lines = quote.lines.filter((line) => line.section === section)
    sheet.addRow([lines[0]?.section_label ?? section]).font = bold
    for (const line of lines) {
      const row = sheet.addRow([
        line.code ?? '', `${line.optional ? 'Optie: ' : ''}${line.description}`, Number(line.quantity.replace(',', '.')), line.unit ?? '',
        line.unit_price_cents / 100, quote.vat_reverse_charge ? 0 : line.vat_rate, line.amount_cents / 100,
      ])
      row.getCell(5).numFmt = euro
      row.getCell(7).numFmt = euro
      for (const content of line.contents) sheet.addRow(['', `– ${contentText(content)}`])
    }
    const total = quote.sections.find((row) => row.section === section)
    if (total) {
      const row = sheet.addRow(['', `Totaal ${(lines[0]?.section_label ?? section).toLowerCase()}`, '', '', '', '', total.amount_cents / 100])
      row.font = bold
      row.getCell(7).numFmt = euro
    }
  }
  sheet.addRow([])
  const totals: [string, number][] = [['Subtotaal', quote.subtotal_cents]]
  if (quote.discount_total_cents !== 0) totals.push([`Korting${quote.discount_note ? ` (${quote.discount_note})` : ''}`, -quote.discount_total_cents])
  totals.push(['Totaal excl. btw', quote.excl_cents])
  for (const row of quote.vat) totals.push([`Btw ${String(row.rate)}%`, row.vat_cents])
  totals.push(['Totaal incl. btw', quote.total_cents])
  for (const [label, cents] of totals) {
    const row = sheet.addRow(['', label, '', '', '', '', cents / 100])
    row.getCell(7).numFmt = euro
    if (label.startsWith('Totaal')) row.font = bold
  }
  return { blob: new Blob([await workbook.xlsx.writeBuffer()], { type: XLSX_TYPE }), filename: `offerte_${quote.number}.xlsx` }
}
