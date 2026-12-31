import * as z from 'zod/mini'

import { partKind } from '@/part'
import { preloaded } from '@/preload'
import { inputToHundredths } from '@/utils/number-input'

import { api, type ApiClient } from './http'
import { planDrawingSchema } from './plan-drawing'
import { POST_KINDS, QUOTE_KINDS, type QuoteKind } from './quote-installation'
import { record } from './record'
import { sensitiveNullable, sensitiveNumber, sensitiveText } from './sensitive'

/**
 * Werkorders (ADR 0080): list, detail, change and plan, booked hours and used material, the invoice from a work order
 * and the timesheet (Excel). Quantities of material travel as hundredths, never as floating-point numbers.
 */

export const WORK_ORDER_STATUSES = ['open', 'gepland', 'bezig', 'gereed', 'geannuleerd'] as const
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
  id: z.guid(),
  number: z.string(),
  status: z.string(),
  status_label: z.string(),
  title: z.string(),
  customer_name: z.nullable(z.string()),
  address: z.nullable(z.string()),
  customer_id: z.nullable(z.guid()),
  quote_id: z.nullable(z.guid()),
  quote_number: z.nullable(z.string()),
  /** The sales order it was made from (ADR 0170); a copy kept for offline reading may still miss it. */
  web_order_id: z._default(z.nullable(z.guid()), null),
  web_order_number: z._default(z.nullable(z.string()), null),
  assignee_id: z.nullable(z.guid()),
  assignee_name: z.nullable(z.string()),
  planned_date: z.nullable(z.string()),
  start_time: z.nullable(z.string()),
  end_time: z.nullable(z.string()),
  days: z.int(),
  summary: z.string(),
  progress: progressSchema,
  /** Hours on site plus travel, what the planning reserves (Melding: TAK-0411); an offline copy may still miss it. */
  day_hours: z.optional(z.number()),
  logged: z.object({ minutes: z.int(), materials: z.int() }),
  revision: z.int(),
  updated_at: z.nullable(z.string()),
  deleted_at: z.nullable(z.string()),
  appointment_state: z.optional(z.string()),
  appointment_reason: z.optional(z.string()),
  archived: z.optional(z.boolean()),
  /** Handel or Installatie, only in the list (ADR 0172). */
  sales_kind: z.optional(z.enum(QUOTE_KINDS)),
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
  post_id: z._default(z.string(), ''),
})
export type WorkOrderStep = z.infer<typeof stepSchema>

const plannedMaterialSchema = z.object({
  id: z.string(),
  article_id: z.nullable(z.guid()),
  code: z.string(),
  description: z.string(),
  quantity_hundredths: z.int(),
  unit: z.string(),
  /** Sales price excl. VAT of a line that is not on a quote or order; left out without `gegevens.projectbedragen`. */
  unit_price_cents: sensitiveNullable(z.int()),
  vat_rate: z._default(z.nullable(z.int()), null),
  from_order: z._default(z.boolean(), false),
  picked: z.boolean(),
  /** The installation post it belongs to (ADR 0172), empty for none; only for our own people. */
  post_id: z._default(z.string(), ''),
  note: z._default(z.string(), ''),
  /** Prepared in the workshop (Melding: TAK-0417). */
  prefab: z._default(z.boolean(), false),
})
export type PlannedMaterial = z.infer<typeof plannedMaterialSchema>

/** A cost that is no material and no hours, such as hiring a machine. */
const otherCostSchema = z.object({
  id: z.string(),
  description: z.string(),
  quantity_hundredths: z.int(),
  unit_price_cents: sensitiveNumber(),
  vat_rate: z.int(),
  post_id: z._default(z.string(), ''),
})
export type OtherCost = z.infer<typeof otherCostSchema>

/** An installation post of the quote (ADR 0172): what to do, in which situation and in how many hours; never an amount. */
const workPostSchema = z.object({
  id: z.string(),
  name: z.string(),
  kind: z.enum(POST_KINDS),
  situation: z.string(),
  situation_text: z.string(),
  note: z.string(),
  normal_hours: z.number(),
  expected_hours: z.number(),
  reason: z.string(),
  no_material: z.boolean(),
})
export type WorkPost = z.infer<typeof workPostSchema>

/** "Gazon · klinkers · verwacht 8 u, normaal 6 u (veel wortels)": the situation and the hours of a post. */
export function postSummary(post: WorkPost): string {
  const text = (hours: number): string => `${hours.toLocaleString('nl-NL')} u`
  const hours = post.expected_hours === post.normal_hours
    ? text(post.expected_hours)
    : `verwacht ${text(post.expected_hours)}, normaal ${text(post.normal_hours)}${post.reason === '' ? '' : ` (${post.reason})`}`
  return [post.situation, post.situation_text, post.expected_hours > 0 ? hours : ''].filter((part) => part !== '').join(' · ')
}

/** Who comes along on which day; what it costs only for whoever sees the nacalculatie. */
const crewMemberSchema = z.object({
  id: z.string(),
  kind: z.enum(['hulp', 'bedrijf']),
  name: z.string(),
  days: z.array(z.int()),
  tempo_pct: z._default(z.int(), 0),
  cost_rate_cents: sensitiveNullable(z.int()),
  hours_hundredths: z.int(),
  hired_cents: sensitiveNullable(z.int()),
})
export type CrewMember = z.infer<typeof crewMemberSchema>

const hourSchema = z.object({
  id: z.guid(),
  user_id: z.nullable(z.guid()),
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
  id: z.guid(),
  user_id: z.nullable(z.guid()),
  user_name: z.string(),
  used_on: z.string(),
  article_id: z.nullable(z.guid()),
  code: z.string(),
  description: z.string(),
  unit: z.string(),
  quantity_hundredths: z.int(),
  unit_price_cents: sensitiveNullable(z.int()),
  vat_rate: z._default(z.nullable(z.int()), null),
  note: z.string(),
  editable: z.boolean(),
})
export type WorkOrderMaterial = z.infer<typeof materialSchema>

const textOrEmpty = z.optional(z.nullable(z.string()))

/** The appointment with the customer (ADR 0081): geen, niet_gedeeld, wacht, bevestigd or ander_moment, with the last answer. */
export const appointmentSchema = z.object({
  state: z.string(),
  response: z.nullable(
    z.object({ answer: z.string(), name: z.string(), at: z.string(), reason: z.string(), current: z.boolean() }),
  ),
})
export type AppointmentState = z.infer<typeof appointmentSchema>

const shareSchema = z.object({
  active: z.boolean(),
  url: z.nullable(z.string()),
  shared_at: z.nullable(z.string()),
  viewed_at: z.nullable(z.string()),
  sent_at: z.nullable(z.string()),
  sent_to: sensitiveNullable(z.string()),
})
export type AppointmentShare = z.infer<typeof shareSchema>

const designSchema = z.object({
  lawn_m2: z.number(),
  sprinklers: z.int(),
  zones: z.int(),
  pressure_bar: z.number(),
  flow_m3h: z.number(),
  main_pipe: z.string(),
  level: z.string(),
})

const zoneSchema = z.object({
  name: z.string(),
  kind: z.string(),
  parts: z.string(),
  flow_lph: z.int(),
  pipe_m: z.number(),
  pressure_bar: z.number(),
  required_bar: z.number(),
  ok: z.boolean(),
})

const headSchema = z.object({
  nr: z.int(),
  zone: z.string(),
  kind: z.string(),
  nozzle: z.string(),
  body: z.string(),
  sector: z.string(),
  arc: z.int(),
  r: z.number(),
  left: z.int(),
  left_text: z.string(),
  x: z.number(),
  y: z.number(),
})

/** What was booked after the invoice of booked hours and material was made; Meerwerk hours may be on it already. */
const invoiceLaterSchema = z.object({ hours_hundredths: z.int(), materials: z.int(), extra_hours_hundredths: z.int() })
export type InvoiceLater = z.infer<typeof invoiceLaterSchema>

export const workOrderSchema = z.extend(itemSchema, {
  owner_id: z.nullable(z.guid()),
  plan_id: z.nullable(z.guid()),
  plan_title: z.nullable(z.string()),
  customer: z.object({ name: textOrEmpty, contact: textOrEmpty, address: textOrEmpty, email: textOrEmpty, phone: textOrEmpty }),
  crew: z.nullable(z.string()),
  instructions: z.nullable(z.string()),
  site_notes: z.nullable(z.string()),
  internal_note: z.nullable(z.string()),
  data: z.object({
    design: z.optional(z.nullable(designSchema)),
    zones: z.optional(z.array(zoneSchema)),
    heads: z.optional(z.array(headSchema)),
    steps: z.array(stepSchema),
    materials: z.array(plannedMaterialSchema),
    other_costs: z._default(z.array(otherCostSchema), []),
    posts: z._default(z.array(workPostSchema), []),
    /** Travel per working day and the installers in the price of the quote; such a job also has a crew per day. */
    travel: z._default(z.nullable(z.object({ km_hundredths: z.int(), minutes_hundredths: z.int(), installers: z._default(z.int(), 1) })), null),
    /** The part of the planned hours that is spent in the workshop; null = not filled in. */
    workshop_hours: z._default(z.nullable(z.number()), null),
    crew_days: z._default(z.array(crewMemberSchema), []),
    report: z.object({ notes: z.string(), completed_on: z.nullable(z.string()), signed_by: z.string() }),
  }),
  drawing: z._default(z.nullable(planDrawingSchema), null),
  locked: z.boolean(),
  /** Whether the sales order handed its material over; if not, that order delivers and invoices it. */
  order_material: z._default(z.boolean(), false),
  /** After a final nacalculatie nobody registers any more. */
  costing_final: z._default(z.boolean(), false),
  work_days: z.array(z.string()),
  hours: z.array(hourSchema),
  materials: z.array(materialSchema),
  invoices: z.nullable(z.array(z.object({ id: z.guid(), number: z.nullable(z.string()), status: z.string(), kind: z.string(), total_cents: z.int(), credited: z.boolean(), later: z.optional(z.nullable(invoiceLaterSchema)) }))),
  created_at: z.nullable(z.string()),
  appointment: z.optional(appointmentSchema),
  share: z.optional(shareSchema),
  photo_count: z.optional(z.int()),
})
export type WorkOrder = z.infer<typeof workOrderSchema>

/** The tiles above the list: per status, planned in the next 7 days and without a customer record. */
export const countsSchema = z.object({
  open: z.int(),
  gepland: z.int(),
  bezig: z.int(),
  gereed: z.int(),
  geannuleerd: z.int(),
  soon: z.int(),
  unlinked: z.int(),
})
export type WorkOrderCounts = z.infer<typeof countsSchema>

const pageSchema = z.object({
  data: z.array(itemSchema),
  total: z.int().check(z.nonnegative()),
  counts: z.optional(countsSchema),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type WorkOrderPage = z.infer<typeof pageSchema>

const deletedSchema = z.object({ data: z.array(itemSchema) })

const staffSchema = z.object({ data: z.array(z.object({ id: z.guid(), name: z.string() })) })
export type StaffMember = z.infer<typeof staffSchema>['data'][number]

const invoiceResultSchema = z.object({ invoice_id: z.guid(), warnings: z.array(z.string()) })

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
  /** Only for a new one: made from this accepted quote, or from this sales order. */
  quote_id?: string
  order_id?: string
  title?: string
  customer?: { name?: string; contact?: string; address?: string; email?: string; phone?: string }
  customer_id?: string | null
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
  data?: { steps?: WorkOrderStep[]; materials?: PlannedMaterial[]; other_costs?: OtherCost[]; posts?: WorkPost[]; crew_days?: CrewMember[]; workshop_hours?: number | null; report?: WorkOrder['data']['report'] }
  revision?: number
}

export interface HoursInput {
  work_date: string
  start_time?: string | null
  end_time?: string | null
  break_minutes?: number
  minutes?: number | null
  kind?: HourKind
  step_id?: string
  note?: string
  client_id?: string
  /** Books for a colleague (right planning). */
  user_id?: string | null
}

export interface MaterialInput {
  used_on: string
  article_id?: string | null
  code?: string
  description?: string
  unit?: string
  quantity_hundredths: number
  unit_price_cents?: number | null
  vat_rate?: number | null
  note?: string
  client_id?: string
}

export type ArchiveMode = 'verberg' | 'toon' | 'alleen'

export interface WorkOrderQuery {
  search?: string
  status?: StatusFilter
  mine?: boolean
  /** A period of planned dates (agenda); a work order of more days counts on every day it covers. */
  from?: string
  to?: string
  /** Only open work orders without a date (agenda: In te plannen). */
  unplanned?: boolean
  /** Only work orders without a customer record. */
  unlinked?: boolean
  /** The archive: hidden (default), shown with the rest, or only the archive. */
  archive?: ArchiveMode
  salesKind?: QuoteKind | ''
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
  if (query.from) params.set('from', query.from)
  if (query.to) params.set('to', query.to)
  if (query.unplanned) params.set('unplanned', '1')
  if (query.unlinked) params.set('unlinked', '1')
  if (query.salesKind) params.set('sales_kind', query.salesKind)
  if (query.archive && query.archive !== 'verberg') params.set('archief', query.archive)
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? PER_PAGE))
  return `${base}?${params.toString()}`
}

/** The first page the Werkorders screen shows: everything still open. */
export const FIRST_PAGE_PATH = workOrdersPath({ status: 'open_all' })

export function fetchWorkOrders(query: WorkOrderQuery = {}, client: ApiClient = api, signal?: AbortSignal): Promise<WorkOrderPage> {
  return client.request(workOrdersPath(query), { schema: pageSchema, signal })
}

/** The list as Excel: the same filters, no paging. */
export function downloadWorkOrderList(query: WorkOrderQuery = {}, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(workOrdersPath(query).replace(base, `${base}.xlsx`))
}

/** The planning of a period as an Excel file: a row per work day, optionally for one installer (or 'none'). */
export function downloadPlanning(from: string, to: string, assignee = '', client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  const query = new URLSearchParams({ from, to })
  if (assignee !== '') query.set('assignee_id', assignee)
  return client.download(`/api/planning.xlsx?${query.toString()}`)
}

const archiveResultSchema = z.object({ changed: z.int(), skipped: z.int(), held_back: z.optional(z.int()) })

/** Puts finished work orders in the archive, or brings them back (right beheer). */
export function archiveWorkOrders(ids: readonly string[], restore: boolean, client: ApiClient = api): Promise<z.infer<typeof archiveResultSchema>> {
  return client.request(`${base}/archive`, { method: 'POST', body: { ids, restore }, schema: archiveResultSchema })
}

const linkResultSchema = z.object({ linked: z.int(), ambiguous: z.int(), unmatched: z.int(), unlinked: z.int() })

/** Links work orders without a customer record to the customer whose name fits exactly one. */
export function linkWorkOrderCustomers(client: ApiClient = api): Promise<z.infer<typeof linkResultSchema>> {
  return client.request(`${base}/link-customers`, { method: 'POST', schema: linkResultSchema })
}

/** The deleted work orders, newest first; a plain list without pages. */
export function fetchDeletedWorkOrders(client: ApiClient = api): Promise<z.infer<typeof deletedSchema>> {
  return client.request('/api/workorders-deleted', { schema: deletedSchema })
}

export function fetchWorkOrder(id: string, client: ApiClient = api, signal?: AbortSignal): Promise<WorkOrder> {
  return client.request(one(id), { schema: workOrderSchema, signal })
}

const sourceSchema = z.object({
  data: z.array(z.object({ id: z.guid(), number: z.string(), title: z.string(), customer_name: z.nullable(z.string()), date: z.nullable(z.string()) })),
})
export type WorkOrderSource = z.infer<typeof sourceSchema>['data'][number]

/** What a new work order can be made from: accepted quotes or open sales orders without a work order, newest first. */
export function fetchWorkOrderSources(kind: 'quotes' | 'orders', search: string, client: ApiClient = api): Promise<WorkOrderSource[]> {
  return client.request(`/api/workorder-sources/${kind}?${new URLSearchParams({ q: search.trim() }).toString()}`, { schema: sourceSchema }).then((result) => result.data)
}

/** Makes a work order; a sales order that has one already answers with that one. */
export function createWorkOrder(input: WorkOrderInput, client: ApiClient = api): Promise<WorkOrder> {
  return client.request(base, { method: 'POST', body: input, schema: workOrderSchema })
}

export function updateWorkOrder(id: string, input: WorkOrderInput, client: ApiClient = api): Promise<WorkOrder> {
  return client.request(one(id), { method: 'PUT', body: input, schema: workOrderSchema })
}

/** Takes over the zones, the design and the nozzle settings from the plan again; also gives the plan's points of attention. */
export function refreshZones(id: string, client: ApiClient = api): Promise<WorkOrder & { warnings: string[] }> {
  return client.request(`${one(id)}/rezones`, { method: 'POST', schema: z.extend(workOrderSchema, { warnings: z.array(z.string()) }) })
}

/** Takes over the planned material from the quote again; own changes and ticks are lost. */
export function refreshMaterials(id: string, client: ApiClient = api): Promise<WorkOrder> {
  return client.request(`${one(id)}/rematerials`, { method: 'POST', schema: workOrderSchema })
}

/** Deletes a work order; with booked hours or material the server wants the work order number as `confirm`. */
export function deleteWorkOrder(id: string, confirm?: string, client: ApiClient = api): Promise<void> {
  return client.request(confirm ? `${one(id)}?confirm=${encodeURIComponent(confirm)}` : one(id), { method: 'DELETE' })
}

/** Wipes a work order for good, with photos, hours and material (right beheer). */
export function purgeWorkOrder(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/admin/workorders/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export function restoreWorkOrder(id: string, client: ApiClient = api): Promise<WorkOrderItem> {
  return client.request(`${one(id)}/restore`, { method: 'POST', schema: itemSchema })
}

export function invoiceWorkOrder(id: string, client: ApiClient = api): Promise<z.infer<typeof invoiceResultSchema>> {
  return client.request(`${one(id)}/invoice`, { method: 'POST', schema: invoiceResultSchema })
}

export function fetchStaff(client: ApiClient = api, signal?: AbortSignal): Promise<StaffMember[]> {
  return client.request('/api/workorder-staff', { schema: staffSchema, signal }).then((result) => result.data)
}

export function addHours(id: string, input: HoursInput, client: ApiClient = api): Promise<WorkOrderHour> {
  return client.request(`${one(id)}/hours`, { method: 'POST', body: input, schema: hourSchema })
}

/** Changes a booked hours line. */
export function updateHours(id: string, entryId: string, input: HoursInput, client: ApiClient = api): Promise<WorkOrderHour> {
  return client.request(`${one(id)}/hours/${encodeURIComponent(entryId)}`, { method: 'PUT', body: input, schema: hourSchema })
}

export function removeHours(id: string, entryId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${one(id)}/hours/${encodeURIComponent(entryId)}`, { method: 'DELETE' })
}

export function addMaterial(id: string, input: MaterialInput, client: ApiClient = api): Promise<WorkOrderMaterial> {
  return client.request(`${one(id)}/materials`, { method: 'POST', body: input, schema: materialSchema })
}

const stockRowSchema = z.object({
  article_id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  planned: z.string(),
  used: z.string(),
  reserved: z.string(),
  on_hand: z.string(),
  free: z.string(),
  booked_off: z.boolean(),
})
export type StockRow = z.infer<typeof stockRowSchema>

const unreservedLineSchema = z.object({ code: z.string(), description: z.string(), quantity: z.string(), unit: z.string() })
export type UnreservedLine = z.infer<typeof unreservedLineSchema>

/** The stock picture of a work order: per planned article planned, booked off, reserved and in the warehouse, plus the lines that reserve nothing. */
export function fetchStockPanel(
  id: string,
  client: ApiClient = api,
  signal?: AbortSignal,
): Promise<{ rows: StockRow[]; notInStock: UnreservedLine[]; chooseSubItem: UnreservedLine[] }> {
  const schema = z.object({
    data: z.array(stockRowSchema),
    not_in_stock: z.array(unreservedLineSchema),
    choose_sub_item: z.array(unreservedLineSchema),
  })
  return client.request(`${one(id)}/stock`, { schema, signal }).then((result) => ({ rows: result.data, notInStock: result.not_in_stock, chooseSubItem: result.choose_sub_item }))
}

/** Changes a booked material line. */
export function updateMaterial(id: string, entryId: string, input: MaterialInput, client: ApiClient = api): Promise<WorkOrderMaterial> {
  return client.request(`${one(id)}/materials/${encodeURIComponent(entryId)}`, { method: 'PUT', body: input, schema: materialSchema })
}

export function removeMaterial(id: string, entryId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${one(id)}/materials/${encodeURIComponent(entryId)}`, { method: 'DELETE' })
}

/** What the agenda sends when a work order is dragged or planned: the date (null = unplan) and optionally time and who. */
export interface ScheduleInput {
  planned_date: string | null
  start_time?: string | null
  end_time?: string | null
  days?: number
  assignee_id?: string | null
}

export function scheduleWorkOrder(id: string, input: ScheduleInput, client: ApiClient = api): Promise<WorkOrderItem> {
  return client.request(`${one(id)}/schedule`, { method: 'POST', body: input, schema: itemSchema })
}

export function shareAppointment(id: string, client: ApiClient = api): Promise<WorkOrder> {
  return client.request(`${one(id)}/share`, { method: 'POST', schema: workOrderSchema })
}

export function unshareAppointment(id: string, client: ApiClient = api): Promise<WorkOrder> {
  return client.request(`${one(id)}/share`, { method: 'DELETE', schema: workOrderSchema })
}

const draftSchema = z.object({ to: z.string(), subject: z.string(), text: z.string() })
export type AppointmentDraft = z.infer<typeof draftSchema>

export function fetchAppointmentDraft(id: string, client: ApiClient = api): Promise<AppointmentDraft> {
  return client.request(`${one(id)}/appointment-mail`, { schema: draftSchema })
}

export function sendAppointment(id: string, input: { to: string; subject: string; message: string }, client: ApiClient = api): Promise<WorkOrder> {
  return client.request(`${one(id)}/send`, { method: 'POST', body: input, schema: workOrderSchema })
}

const photoSchema = z.object({
  id: z.guid(),
  work_order_id: z.guid(),
  kind: z.string(),
  caption: z.string(),
  customer_visible: z.boolean(),
  width: z.nullable(z.int()),
  height: z.nullable(z.int()),
  taken_at: z.nullable(z.string()),
  created_at: z.nullable(z.string()),
  uploaded_by: z.optional(z.nullable(z.object({ id: z.guid(), name: z.string() }))),
})
export type WorkOrderPhoto = z.infer<typeof photoSchema>

const photoListSchema = z.object({ data: z.array(photoSchema), max: z.int(), kinds: record(z.string()) })
export type PhotoList = z.infer<typeof photoListSchema>

export const PHOTO_KINDS = { voor: 'Voor', tijdens: 'Tijdens', oplevering: 'Oplevering' } as const
export type PhotoKind = keyof typeof PHOTO_KINDS

export function fetchPhotos(id: string, client: ApiClient = api): Promise<PhotoList> {
  return client.request(`${one(id)}/photos`, { schema: photoListSchema })
}

/** Uploads a photo the browser already made smaller, with its thumbnail. */
export function uploadPhoto(
  id: string,
  photo: { image: Blob; thumb: Blob; kind: PhotoKind; caption: string; customerVisible: boolean; takenAt: string | null },
  client: ApiClient = api,
  /** The same key for a retry after a lost answer, so the photo is added once. */
  idempotencyKey?: string,
): Promise<WorkOrderPhoto> {
  const form = new FormData()
  form.append('photo', photo.image, 'foto.jpg')
  form.append('thumb', photo.thumb, 'mini.jpg')
  form.append('kind', photo.kind)
  if (photo.caption !== '') form.append('caption', photo.caption)
  form.append('customer_visible', photo.customerVisible ? '1' : '0')
  if (photo.takenAt !== null) form.append('taken_at', photo.takenAt)
  const headers = idempotencyKey === undefined ? undefined : { 'Idempotency-Key': idempotencyKey }
  return client.request(`${one(id)}/photos`, { method: 'POST', body: form, schema: photoSchema, headers })
}

export function updatePhoto(id: string, photoId: string, input: { kind?: PhotoKind; caption?: string; customer_visible?: boolean }, client: ApiClient = api): Promise<WorkOrderPhoto> {
  return client.request(`${one(id)}/photos/${encodeURIComponent(photoId)}`, { method: 'PATCH', body: input, schema: photoSchema })
}

export function deletePhoto(id: string, photoId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${one(id)}/photos/${encodeURIComponent(photoId)}`, { method: 'DELETE' })
}

/** Address of the picture (the session cookie goes along, so an <img> can show it). */
export function photoUrl(id: string, photoId: string, thumb: boolean): string {
  return `${one(id)}/photos/${encodeURIComponent(photoId)}${thumb ? '?thumb=1' : ''}`
}

const myDayItemSchema = z.extend(itemSchema, {
  day_number: z.int(),
  total_days: z.int(),
  contact: z.string(),
  phone: sensitiveText(),
  instructions: z.nullable(z.string()),
  site_notes: z.nullable(z.string()),
  photos: z.int(),
})
export type MyDayItem = z.infer<typeof myDayItemSchema>

const myDaySchema = z.object({ date: z.string(), today: z.string(), all: z.boolean(), items: z.array(myDayItemSchema), next: z.nullable(itemSchema) })
export type MyDay = z.infer<typeof myDaySchema>

export function fetchMyDay(query: { date?: string; all?: boolean } = {}, client: ApiClient = api): Promise<MyDay> {
  const params = new URLSearchParams()
  if (query.date) params.set('date', query.date)
  if (query.all) params.set('all', '1')
  const text = params.toString()
  return client.request(`/api/my-day${text === '' ? '' : `?${text}`}`, { schema: myDaySchema })
}

export const APPOINTMENT_LABELS: Record<string, string> = {
  geen: 'Nog geen datum',
  niet_gedeeld: 'Niet gedeeld',
  wacht: 'Wacht op klant',
  bevestigd: 'Bevestigd',
  ander_moment: 'Ander moment gevraagd',
}

/** Tone of the appointment pill. */
export function appointmentTone(state: string): 'neutral' | 'success' | 'info' | 'warning' {
  if (state === 'bevestigd') return 'success'
  if (state === 'ander_moment') return 'warning'
  if (state === 'wacht') return 'info'
  return 'neutral'
}

/** The work days of a planned period: the start day and then weekdays only (as the server counts them). */
export function workDays(date: string, days: number): string[] {
  const out = [date]
  const current = new Date(`${date}T00:00:00Z`)
  if (Number.isNaN(current.getTime())) return []
  while (out.length < Math.max(1, Math.min(20, days))) {
    current.setUTCDate(current.getUTCDate() + 1)
    const weekday = current.getUTCDay()
    if (weekday !== 0 && weekday !== 6) out.push(current.toISOString().slice(0, 10))
  }
  return out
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
export const workOrdersPreload = preloaded(() => fetchWorkOrders({ status: 'open_all', salesKind: partKind() }), partKind)

export const STATUS_LABELS: Record<WorkOrderStatus, string> = {
  open: 'Nieuw',
  gepland: 'Gepland',
  bezig: 'In uitvoering',
  gereed: 'Gereed',
  geannuleerd: 'Geannuleerd',
}

export const STATUS_FILTERS: { value: StatusFilter; label: string }[] = [
  { value: 'open_all', label: 'Alle open' },
  { value: '', label: 'Alle statussen' },
  ...WORK_ORDER_STATUSES.map((status) => ({ value: status, label: STATUS_LABELS[status] })),
]

export const KIND_LABELS: Record<HourKind, string> = { werk: 'Werk', reistijd: 'Reistijd', meerwerk: 'Meerwerk' }

/** Tone of the status pill, as in the old app: planned blue, busy orange, done green, cancelled red. */
export function statusTone(status: string): 'neutral' | 'success' | 'info' | 'warning' | 'danger' {
  if (status === 'gereed') return 'success'
  if (status === 'gepland') return 'info'
  if (status === 'bezig') return 'warning'
  if (status === 'geannuleerd') return 'danger'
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

/** "2,5", "2.5", "1.250" or "3" as hundredths; empty or not a number with at most two decimals gives null. */
export function parseHundredths(text: string): number | null {
  return inputToHundredths(text) ?? null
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

/** Downloads one work order as an Excel file (data, steps, zones, material, booked hours and material). */
export function downloadWorkOrder(id: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`${one(id)}.xlsx`)
}
