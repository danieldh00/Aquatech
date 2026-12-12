/**
 * ExcelJS for the exports and imports of the planner screens (plan list, sprinkler library, bill of materials).
 * The library is large, so it is a local vendor file (frontend/public/vendor, same file as the old app, no CDN and no
 * npm package) that loads only on the first use.
 */

/** The small part of ExcelJS the screens use. */
export interface ExcelCell {
  value: unknown
}
export interface ExcelRow {
  font: Record<string, unknown>
  alignment: Record<string, unknown>
  values: unknown[]
}
export interface ExcelSheet {
  columns: { header: string; key?: string; width?: number }[]
  addRow: (values: unknown[] | Record<string, unknown>) => ExcelRow
  getRow: (index: number) => ExcelRow
  getColumn: (index: number) => { width?: number }
  eachRow: (callback: (row: ExcelRow, rowNumber: number) => void) => void
  views: unknown[]
  name: string
}
export interface ExcelWorkbook {
  addWorksheet: (name: string) => ExcelSheet
  worksheets: ExcelSheet[]
  xlsx: { writeBuffer: () => Promise<ArrayBuffer>; load: (data: ArrayBuffer) => Promise<unknown> }
}
export interface ExcelLibrary {
  Workbook: new () => ExcelWorkbook
}

declare global {
  interface Window {
    ExcelJS?: ExcelLibrary
  }
}

let loading: Promise<ExcelLibrary> | null = null

/** Loads ExcelJS once; a failed load can be tried again. */
export function loadExcel(): Promise<ExcelLibrary> {
  if (window.ExcelJS !== undefined) return Promise.resolve(window.ExcelJS)
  loading ??= new Promise<ExcelLibrary>((resolve, reject) => {
    const script = document.createElement('script')
    script.src = `${import.meta.env.BASE_URL}vendor/exceljs.min.js`
    script.async = true
    script.onload = () => {
      if (window.ExcelJS === undefined) reject(new Error('Excel kon niet worden geladen.'))
      else resolve(window.ExcelJS)
    }
    script.onerror = () => {
      loading = null
      reject(new Error('Excel kon niet worden geladen.'))
    }
    document.head.append(script)
  })
  return loading
}

export const XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
