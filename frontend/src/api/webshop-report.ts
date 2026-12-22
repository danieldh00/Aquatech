import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { sensitiveNullable, sensitiveNumber } from './sensitive'

/** The sales report of the webshop: revenue, FIFO purchase value, profit and margin per period, article and category. */

const bucketShape = {
  revenue_cents: z.int(),
  cost_cents: sensitiveNumber(),
  known_revenue_cents: z.int(),
  qty: z.number(),
  unknown_qty: z.number(),
  profit_cents: sensitiveNumber(),
  margin_pct: sensitiveNullable(z.number()),
}

const reportSchema = z.object({
  from: z.string(),
  to: z.string(),
  interval: z.enum(['day', 'week', 'month']),
  truncated: z.boolean(),
  totals: z.object({ ...bucketShape, orders: z.int(), return_lines: z.int() }),
  series: z.array(z.object({ start: z.string(), ...bucketShape })),
  items: z.array(z.object({ article_id: z.nullable(z.string()), code: z.string(), name: z.string(), category: z.string(), ...bucketShape })),
  categories: z.array(z.object({ name: z.string(), ...bucketShape })),
  stock: z.object({ value_cents: sensitiveNumber(), unknown_items: z.int() }),
})
export type SalesReportData = z.infer<typeof reportSchema>

export interface ReportQuery {
  from: string
  to: string
  interval?: 'day' | 'week' | 'month' | ''
}

function reportPath(extension: '' | '.xlsx', query: ReportQuery): string {
  const params = new URLSearchParams({ from: query.from, to: query.to })
  if (query.interval) params.set('interval', query.interval)
  return `/api/webshop/report${extension}?${params.toString()}`
}

export function fetchSalesReport(query: ReportQuery, client: ApiClient = api): Promise<SalesReportData> {
  return client.request(reportPath('', query), { schema: reportSchema })
}

export function downloadSalesReport(query: ReportQuery, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(reportPath('.xlsx', query))
}
