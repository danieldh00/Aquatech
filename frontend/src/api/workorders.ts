import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * Werkorders (ADR 0080): list, detail, change and plan, booked hours and used material, the invoice from a work order
 * and the timesheet (Excel). Quantities of material travel as hundredths, never as floating-point numbers.
 */

export const WORK_ORDER_STATUSES = ['nieuw', 'gepland', 'onderweg', 'in_uitvoering', 'gereed', 'gesloten'] as const
export type WorkOrderStatus = (typeof WORK_ORDER_STATUSES)[number]
export type StatusFilter = WorkOrderStatus | 'open_all' | ''

export const HOUR_KINDS = ['werk', 'reistijd', 'meerwerk'] as const
export type HourKind = (typeof HOUR_KINDS)[number]

export const PER_PAGE = 50

const progressSchema = z.object({
  steps: z.int(),
  done: z.int(),
  pct: z.int(),
  hours: z.number(),
  actual_hours: z.number(),
  materials: z.int(),
  picked: z.int(),
})

const itemSchema = z.object({
  id: z.uuid(),
  number: z.string(),
  status: z.string(),
  status_label: z.string(),
  title: z.string(),
  customer_name: z.nullable(z.string()),
  address: z.nullable(z.string()),
  customer_id: z.nullable(z.uuid()),
  quote_id: z.nullable(z.uuid()),
  quote_number: z.nullable(z.string()),
  assignee_id: z.nullable(z.uuid()),
  assignee_name: z.nullable(z.string()),
  planned_date: z.nullable(z.string()),
  start_time: z.nullable(z.string()),
  end_time: z.nullable(z.string()),
  days: z.int(),
  summary: z.string(),
  progress: progressSchema,
  logged: z.object({ minutes: z.int(), materials: z.int() }),
  revision: z.int(),
  updated_at: z.nullable(z.string()),
  deleted_at: z.nullable(z.string()),
})
export type WorkOrderItem = z.infer<typeof itemSchema>

const stepSchema = z.object({
  id: z.string(),
  phase: z.string(),
  title: z.string(),
  details: z.string(),
  hours: z.number(),
  actual_hours: z.nullable(z.number()),
  done: z.boolean(),
})
export type WorkOrderStep = z.infer<typeof stepSchema>

const plannedMaterialSchema = z.object({
  id: z.string(),
  article_id: z.nullable(z.uuid()),
  code: z.string(),
  description: z.string(),
  quantity_hundredths: z.int(),
  unit: z.string(),
  picked: z.boolean(),
})
export type PlannedMaterial = z.infer<typeof plannedMaterialSchema>

const hourSchema = z.object({
  id: z.uuid(),
  user_id: z.nullable(z.uuid()),
  user_name: z.string(),
  work_date: z.string(),
  start_time: z.nullable(z.string()),
  end_time: z.nullable(z.string()),
  break_minutes: z.int(),
  minutes: z.int(),
  kind: z.string(),
  step_id: z.string(),
  note: z.string(),
  editable: z.boolean(),
})
export type WorkOrderHour = z.infer<typeof hourSchema>

const materialSchema = z.object({
  id: z.uuid(),
  user_id: z.nullable(z.uuid()),
  user_name: z.string(),
  used_on: z.string(),
  article_id: z.nullable(z.uuid()),
  code: z.string(),
  description: z.string(),
  unit: z.string(),
  quantity_hundredths: z.int(),
  note: z.string(),
  editable: z.boolean(),
})
export type WorkOrderMaterial = z.infer<typeof materialSchema>

const textOrEmpty = z.optional(z.nullable(z.string()))

export const workOrderSchema = z.extend(itemSchema, {
  owner_id: z.nullable(z.uuid()),
  plan_id: z.nullable(z.uuid()),
  plan_title: z.nullable(z.string()),
  customer: z.object({ name: textOrEmpty, contact: textOrEmpty, address: textOrEmpty, email: textOrEmpty, phone: textOrEmpty }),
  crew: z.nullable(z.string()),
  instructions: z.nullable(z.string()),
  site_notes: z.nullable(z.string()),
  internal_note: z.nullable(z.string()),
  data: z.object({
    steps: z.array(stepSchema),
    materials: z.array(plannedMaterialSchema),
    report: z.object({ notes: z.string(), completed_on: z.nullable(z.string()), signed_by: z.string() }),
  }),
  locked: z.boolean(),
  work_days: z.array(z.string()),
  hours: z.array(hourSchema),
  materials: z.array(materialSchema),
  invoices: z.nullable(z.array(z.object({ id: z.uuid(), number: z.nullable(z.string()), status: z.string(), kind: z.string(), total_cents: z.int(), credited: z.boolean() }))),
  created_at: z.nullable(z.string()),
})
export type WorkOrder = z.infer<typeof workOrderSchema>

const pageSchema = z.object({
  data: z.array(itemSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type WorkOrderPage = z.infer<typeof pageSchema>

const staffSchema = z.object({ data: z.array(z.object({ id: z.uuid(), name: z.string() })) })
export type StaffMember = z.infer<typeof staffSchema>['data'][number]

const invoiceResultSchema = z.object({ invoice_id: z.uuid(), warnings: z.array(z.string()) })

const timesheetSchema = z.object({
  from: z.string(),
  to: z.string(),
  hours: z.number(),
  hour_lines: z.int(),
  material_lines: z.int(),
  truncated: z.boolean(),
  sheets: z.array(z.object({ name: z.string(), header: z.array(z.string()), rows: z.array(z.array(z.union([z.string(), z.number(), z.null()]))) })),
})
export type Timesheet = z.infer<typeof timesheetSchema>

/** What the detail screen sends: only the fields it changes, plus the revision it started from. */
export interface WorkOrderInput {
  title?: string
  customer?: { name?: string; contact?: string; address?: string; email?: string; phone?: string }
  assignee_id?: string | null
  status?: WorkOrderStatus
  planned_date?: string | null
  start_time?: string | null
  end_time?: string | null
  days?: number
  crew?: string | null
  instructions?: string | null
  site_notes?: string | null
  internal_note?: string | null
  data?: { steps?: WorkOrderStep[]; materials?: PlannedMaterial[]; report?: WorkOrder['data']['report'] }
  revision?: number
}

export interface HoursInput {
  work_date: string
  start_time?: string | null
  end_time?: string | null
  break_minutes?: number
  minutes?: number | null
  kind?: HourKind
  note?: string
  client_id?: string
}

export interface MaterialInput {
  used_on: string
  article_id?: string | null
  code?: string
  description?: string
  unit?: string
  quantity_hundredths: number
  note?: string
  client_id?: string
}

export interface WorkOrderQuery {
  search?: string
  status?: StatusFilter
  mine?: boolean
  page?: number
  perPage?: number
}

const base = '/api/workorders'
const one = (id: string): string => `${base}/${encodeURIComponent(id)}`

export function workOrdersPath(query: WorkOrderQuery = {}): string {
  const params = new URLSearchParams()
  const search = query.search?.trim() ?? ''
  if (search !== '') params.set('q', search)
  if (query.status) params.set('status', query.status)
  if (query.mine) params.set('mine', '1')
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? PER_PAGE))
  return `${base}?${params.toString()}`
}

/** The first page the Werkorders screen shows: everything still open. */
export const FIRST_PAGE_PATH = workOrdersPath({ status: 'open_all' })

export function fetchWorkOrders(query: WorkOrderQuery = {}, client: ApiClient = api): Promise<WorkOrderPage> {
  return client.request(workOrdersPath(query), { schema: pageSchema })
}

export function fetchDeletedWorkOrders(client: ApiClient = api): Promise<WorkOrderPage> {
  return client.request('/api/workorders-deleted', { schema: pageSchema })
}

export function fetchWorkOrder(id: string, client: ApiClient = api): Promise<WorkOrder> {
  return client.request(one(id), { schema: workOrderSchema })
}

export function createWorkOrder(input: WorkOrderInput, client: ApiClient = api): Promise<WorkOrder> {
  return client.request(base, { method: 'POST', body: input, schema: workOrderSchema })
}

export function updateWorkOrder(id: string, input: WorkOrderInput, client: ApiClient = api): Promise<WorkOrder> {
  return client.request(one(id), { method: 'PUT', body: input, schema: workOrderSchema })
}

export function deleteWorkOrder(id: string, client: ApiClient = api): Promise<void> {
  return client.request(one(id), { method: 'DELETE' })
}

export function restoreWorkOrder(id: string, client: ApiClient = api): Promise<WorkOrderItem> {
  return client.request(`${one(id)}/restore`, { method: 'POST', schema: itemSchema })
}

export function invoiceWorkOrder(id: string, client: ApiClient = api): Promise<z.infer<typeof invoiceResultSchema>> {
  return client.request(`${one(id)}/invoice`, { method: 'POST', schema: invoiceResultSchema })
}

export function fetchStaff(client: ApiClient = api): Promise<StaffMember[]> {
  return client.request('/api/workorder-staff', { schema: staffSchema }).then((result) => result.data)
}

export function addHours(id: string, input: HoursInput, client: ApiClient = api): Promise<WorkOrderHour> {
  return client.request(`${one(id)}/hours`, { method: 'POST', body: input, schema: hourSchema })
}

export function removeHours(id: string, entryId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${one(id)}/hours/${encodeURIComponent(entryId)}`, { method: 'DELETE' })
}

export function addMaterial(id: string, input: MaterialInput, client: ApiClient = api): Promise<WorkOrderMaterial> {
  return client.request(`${one(id)}/materials`, { method: 'POST', body: input, schema: materialSchema })
}

export function removeMaterial(id: string, entryId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${one(id)}/materials/${encodeURIComponent(entryId)}`, { method: 'DELETE' })
}

function periodQuery(period: { from: string; to: string; userId?: string }): string {
  const params = new URLSearchParams({ from: period.from, to: period.to })
  if (period.userId) params.set('user_id', period.userId)
  return params.toString()
}

export function fetchTimesheet(period: { from: string; to: string; userId?: string }, client: ApiClient = api): Promise<Timesheet> {
  return client.request(`/api/worklog?${periodQuery(period)}`, { schema: timesheetSchema })
}

export function downloadTimesheet(period: { from: string; to: string; userId?: string }, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/worklog.xlsx?${periodQuery(period)}`)
}

/** First data of the Werkorders screen. */
export const workOrdersPreload = preloaded(() => fetchWorkOrders({ status: 'open_all' }))

export const STATUS_LABELS: Record<WorkOrderStatus, string> = {
  nieuw: 'Nieuw',
  gepland: 'Gepland',
  onderweg: 'Onderweg',
  in_uitvoering: 'In uitvoering',
  gereed: 'Gereed',
  gesloten: 'Gesloten',
}

export const STATUS_FILTERS: { value: StatusFilter; label: string }[] = [
  { value: 'open_all', label: 'Alle open' },
  { value: '', label: 'Alle statussen' },
  ...WORK_ORDER_STATUSES.map((status) => ({ value: status, label: STATUS_LABELS[status] })),
]

export const KIND_LABELS: Record<HourKind, string> = { werk: 'Werk', reistijd: 'Reistijd', meerwerk: 'Meerwerk' }

/** Tone of the status pill: done green, busy blue, the rest neutral. */
export function statusTone(status: string): 'neutral' | 'success' | 'info' | 'warning' {
  if (status === 'gereed' || status === 'gesloten') return 'success'
  if (status === 'in_uitvoering' || status === 'onderweg') return 'info'
  if (status === 'gepland') return 'warning'
  return 'neutral'
}

/** Minutes as "3:45 u". */
export function formatMinutes(minutes: number): string {
  return `${String(Math.floor(minutes / 60))}:${String(minutes % 60).padStart(2, '0')} u`
}

/** Hundredths as Dutch text: 250 → "2,5". */
export function formatHundredths(hundredths: number): string {
  return new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 2 }).format(hundredths / 100)
}

/** "2,5", "2.5" or "3" as hundredths; empty or not a number with at most two decimals gives null. */
export function parseHundredths(text: string): number | null {
  const value = text.trim().replace(',', '.')
  const match = /^(-?)(\d+)(?:\.(\d{1,2}))?$/.exec(value)
  if (match === null) return null
  const whole = Number(match[2]) * 100 + Number((match[3] ?? '').padEnd(2, '0'))
  return match[1] === '-' ? -whole : whole
}

/** Minutes between two times "HH:MM" minus a break; null when the times do not give a positive span. */
export function spanMinutes(start: string, end: string, pause: number): number | null {
  const toMinutes = (time: string): number | null => {
    const match = /^(\d{2}):(\d{2})$/.exec(time)
    return match === null ? null : Number(match[1]) * 60 + Number(match[2])
  }
  const from = toMinutes(start)
  const until = toMinutes(end)
  if (from === null || until === null) return null
  const minutes = until - from - pause
  return minutes > 0 ? minutes : null
}

const dateFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', dateStyle: 'medium' })

/** A date of the API ("2026-03-01") as Dutch text ("1 mrt 2026"); empty for none. */
export function workOrderDate(value: string | null): string {
  if (value === null || value === '') return ''
  const date = new Date(`${value.slice(0, 10)}T00:00:00Z`)
  return Number.isNaN(date.getTime()) ? '' : dateFormat.format(date)
}

/** Today in Europe/Amsterdam as YYYY-MM-DD. */
export function today(now: Date = new Date()): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Amsterdam' }).format(now)
}
