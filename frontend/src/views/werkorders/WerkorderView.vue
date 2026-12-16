<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchCustomers, lookupAddress, type Customer } from '@/api/klanten'
import {
  addHours,
  addMaterial,
  downloadWorkOrder,
  createWorkOrder,
  deleteWorkOrder,
  fetchStaff,
  fetchStockPanel,
  fetchWorkOrder,
  formatHundredths,
  formatMinutes,
  HOUR_KINDS,
  invoiceWorkOrder,
  KIND_LABELS,
  parseHundredths,
  purgeWorkOrder,
  refreshMaterials,
  refreshZones,
  removeHours,
  removeMaterial,
  updateHours,
  updateMaterial,
  spanMinutes,
  STATUS_LABELS,
  today,
  updateWorkOrder,
  WORK_ORDER_STATUSES,
  workOrderDate,
  type HourKind,
  type PlannedMaterial,
  type StaffMember,
  type WorkOrderHour,
  type WorkOrderMaterial,
  type StockRow,
  type UnreservedLine,
  type WorkOrder,
  type WorkOrderInput,
  type WorkOrderStep,
} from '@/api/workorders'
/** The document chain loads on its own, so its chunk stays out of the main bundle's preload map. */
const DocumentChain = defineAsyncComponent(() => import('@/components/sales/DocumentChain.vue'))
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiTable from '@/components/ui/UiTable.vue'
import type { SortState } from '@/components/ui/sort'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import {
  cachedWorkOrder,
  dropBooking,
  enqueueBooking,
  flushBookings,
  isOffline,
  queuedBookings,
  rememberWorkOrder,
  type QueuedBooking,
} from '@/offline/werkorders-offline'
import { can, moduleOn, session } from '@/session'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

import WerkorderAfspraak from './WerkorderAfspraak.vue'
import WerkorderFotos from './WerkorderFotos.vue'

// Costing has its own data and is only for the right `nacalculatie`: its own chunk, loaded when shown.
const WerkorderPrint = defineAsyncComponent(() => import('./WerkorderPrint.vue'))
const WerkorderNacalculatie = defineAsyncComponent(() => import('./WerkorderNacalculatie.vue'))
import './workorders.css'

/**
 * One work order (ADR 0080): its details and planning, the steps to tick off, the planned material, booked hours and
 * used material, and the invoice. "nieuw" makes a work order without a quote. A change sends the revision it started
 * from; when someone else saved in between the server answers 409 and the screen asks to reload.
 */

const route = useRoute()
const router = useRouter()

const id = computed(() => String(route.params.id))
const isNew = computed(() => id.value === 'nieuw')
const canPlan = can('planning')
const canInvoice = can('facturen') && moduleOn('facturen')
const canWipe = can('beheer')
const canCost = can('nacalculatie') && moduleOn('nacalculatie')

const workOrder = ref<WorkOrder | null>(null)
useRecordLabel(() => workOrder.value?.number)
const staff = ref<StaffMember[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const saved = ref<string | null>(null)
const confirmDelete = ref(false)
const askNumber = ref(false)
const typedNumber = ref('')
const confirmWipe = ref(false)
const confirmMaterials = ref(false)
/** Points of attention of the plan after taking over the zones again. */
const planWarnings = ref<string[]>([])
/** Set while the screen shows the last saved copy because the server cannot be reached (ADR 0082). */
const offlineSince = ref<string | null>(null)
const queued = ref<QueuedBooking[]>([])
const userId = (): string => session.user?.id ?? ''

const form = reactive({
  title: '',
  customerName: '',
  customerContact: '',
  customerEmail: '',
  customerAddress: '',
  customerPhone: '',
  status: 'open',
  plannedDate: '',
  startTime: '',
  endTime: '',
  days: '1',
  assigneeId: '',
  crew: '',
  instructions: '',
  siteNotes: '',
  internalNote: '',
})

const customerId = ref<string | null>(null)
const customerSearch = ref('')
const customerHits = ref<Customer[]>([])
const menuOpen = ref(false)
const postcode = ref('')
const houseNumber = ref('')
const suffix = ref('')
const addressNote = ref('Vul postcode en huisnummer in, het adres volgt vanzelf.')

const routeUrl = computed(() => (form.customerAddress.trim() === '' ? '' : `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(form.customerAddress.replace(/\s*\n\s*/g, ', '))}`))

let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(customerSearch, (text) => {
  clearTimeout(searchTimer)
  if (text.trim().length < 2) {
    customerHits.value = []
    return
  }
  searchTimer = setTimeout(() => {
    void fetchCustomers({ search: text, perPage: 8 }).then((page) => { customerHits.value = page.data }).catch(() => { customerHits.value = [] })
  }, 250)
})

/** Links the work order to a customer record and fills name, address, phone and e-mail from it. */
function pickCustomer(hit: Customer): void {
  customerId.value = hit.id
  form.customerName = hit.company_name || hit.name
  form.customerContact = hit.company_name ? hit.name : form.customerContact
  form.customerAddress = hit.address ?? ''
  form.customerPhone = hit.phone ?? ''
  form.customerEmail = hit.email ?? ''
  customerSearch.value = ''
  customerHits.value = []
}

async function findAddress(): Promise<void> {
  if (postcode.value.trim() === '' || houseNumber.value.trim() === '') return
  try {
    const result = await lookupAddress(postcode.value, houseNumber.value, suffix.value)
    if (result.found && result.text !== undefined) {
      form.customerAddress = result.text
      addressNote.value = 'Adres ingevuld uit het BAG.'
    } else {
      addressNote.value = result.message ?? 'Dit adres staat niet in het BAG.'
    }
  } catch (error) {
    addressNote.value = error instanceof ApiError ? error.userMessage : 'Opzoeken mislukt.'
  }
}

/** Downloads this work order as an Excel file. */
async function exportExcel(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  await booking.run(async () => {
    const file = await downloadWorkOrder(current.id)
    saveFile(file.blob, file.filename)
  })
}

/** Opens the plan of this work order in the planner (still the old screen, next to this app). */
function openPlanner(): void {
  const planId = workOrder.value?.plan_id
  if (planId) window.location.assign(`/app/beregening/?plan=${encodeURIComponent(planId)}`)
}

/** Werkbon: the browser prints the page (print or save as PDF). */
function printWorkOrder(): void {
  window.print()
}

const hoursForm = reactive({ date: today(), start: '', end: '', pause: '0', minutes: '', kind: 'werk', stepId: '', note: '', userId: '' })
/** The booked line being changed (null = a new booking). */
const editingHours = ref<string | null>(null)
const editingMaterial = ref<string | null>(null)
const reportForm = reactive({ notes: '', completedOn: '', signedBy: '' })
const materialForm = reactive({ date: today(), code: '', description: '', unit: '', quantity: '', note: '' })

const saving = useSubmit()
const booking = useSubmit()
const acting = useSubmit()

const statusOptions = WORK_ORDER_STATUSES.map((status) => ({ value: status, label: STATUS_LABELS[status] }))
const stepOptions = computed(() => [{ value: '', label: '–' }, ...stepList.value.filter((step) => step.title.trim() !== '').map((step) => ({ value: step.id, label: step.title }))])
/** Title of a work step by id, for the list of booked hours. */
function stepTitle(stepId: string): string {
  return stepList.value.find((step) => step.id === stepId)?.title ?? ''
}
const kindOptions = HOUR_KINDS.map((kind) => ({ value: kind, label: KIND_LABELS[kind] }))
const whoOptions = computed(() => [{ value: '', label: 'Mijzelf' }, ...staff.value.map((member) => ({ value: member.id, label: member.name }))])
const staffOptions = computed(() => [{ value: '', label: 'Niemand' }, ...staff.value.map((member) => ({ value: member.id, label: member.name }))])
const plannedOptions = computed(() => [
  { value: '', label: 'Kies uit het geplande materiaal' },
  ...(workOrder.value?.data.materials ?? []).filter((material) => material.code !== '').map((material) => ({ value: material.code, label: `${material.code} · ${material.description}` })),
])
const plannedPick = ref('')

const headColumns = [
  { key: 'nr', label: 'Nr' },
  { key: 'zone', label: 'Zone' },
  { key: 'nozzle', label: 'Kop' },
  { key: 'sector', label: 'Sector' },
  { key: 'arc', label: 'Sproeihoek (°)', align: 'right' as const },
  { key: 'r', label: 'Worp (m)', align: 'right' as const },
  { key: 'left_text', label: 'Linkerrand' },
  { key: 'position', label: 'Positie (m)' },
]
const hourColumns = [
  { key: 'date', label: 'Datum' },
  { key: 'who', label: 'Medewerker' },
  { key: 'time', label: 'Tijd' },
  { key: 'minutes', label: 'Uren', align: 'right' as const },
  { key: 'actions', label: 'Acties' },
]
const materialColumns = [
  { key: 'date', label: 'Datum' },
  { key: 'article', label: 'Artikel' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'actions', label: 'Acties' },
]

const zoneColumns = [
  { key: 'zone', label: 'Zone' },
  { key: 'parts', label: 'Onderdelen' },
  { key: 'flow_lph', label: 'Debiet (l/u)', align: 'right' as const },
  { key: 'pipe_m', label: 'Leiding (m)', align: 'right' as const },
  { key: 'pressure_bar', label: 'Druk (bar)', align: 'right' as const },
  { key: 'required_bar', label: 'Nodig (bar)', align: 'right' as const },
  { key: 'state', label: 'Status' },
]
const stockColumns = [
  { key: 'article', label: 'Artikel', sortable: true },
  { key: 'planned', label: 'Gepland', align: 'right' as const, sortable: true },
  { key: 'used', label: 'Afgeboekt', align: 'right' as const, sortable: true },
  { key: 'reserved', label: 'Gereserveerd', align: 'right' as const, sortable: true },
  { key: 'free', label: 'Voorraad', align: 'right' as const, sortable: true },
  { key: 'state', label: 'Status' },
  { key: 'book', label: 'Boeken' },
]

const hoursPreview = computed(() => spanMinutes(hoursForm.start, hoursForm.end, Number(hoursForm.pause) || 0))
const bookTab = ref<'hours' | 'material'>('hours')
const loggedMinutes = computed(() => (workOrder.value?.hours ?? []).reduce((sum, hour) => sum + hour.minutes, 0))

/** Puts the work order in the form; one from the server is also kept for offline reading (`remember`). */
const stockRows = ref<StockRow[]>([])
const notInStock = ref<UnreservedLine[]>([])
const chooseSubItem = ref<UnreservedLine[]>([])
const stockQuantity = reactive<Record<string, string>>({})
const stockSort = ref<SortState | undefined>(undefined)
const stockPage = ref(1)
const stockPageSize = ref(25)

/** A new order, page size or number of lines starts again at page one, so the page is never out of range. */
watch([stockSort, stockPageSize, () => stockRows.value.length], () => { stockPage.value = 1 })

/** The stock lines in the chosen order (by code when nothing is chosen), cut to the current page. */
const stockShown = computed(() => {
  const sort = stockSort.value
  const key = sort === undefined || sort.key === 'article' ? 'code' : sort.key === 'free' ? 'on_hand' : sort.key
  const numeric = key !== 'code'
  const sorted = [...stockRows.value].sort((left, right) => {
    const a = left[key as keyof StockRow]
    const b = right[key as keyof StockRow]
    const order = numeric ? (parseHundredths(String(a)) ?? 0) - (parseHundredths(String(b)) ?? 0) : String(a).localeCompare(String(b), 'nl')
    return sort?.direction === 'desc' ? -order : order
  })
  const from = (stockPage.value - 1) * stockPageSize.value
  return sorted.slice(from, from + stockPageSize.value)
})
const stepList = ref<WorkOrderStep[]>([])
const materialList = ref<PlannedMaterial[]>([])
const PHASES = [
  { key: 'voorbereiding', label: 'Voorbereiding' },
  { key: 'uitvoering', label: 'Uitvoering' },
  { key: 'oplevering', label: 'Oplevering' },
] as const

/** The steps of one phase. */
function stepsOf(phase: string): WorkOrderStep[] {
  return stepList.value.filter((step) => step.phase === phase)
}

/** Adds an empty step to a phase. */
function addStep(phase: string): void {
  stepList.value.push({ id: crypto.randomUUID().slice(0, 8), phase, title: '', details: '', hours: 0, actual_hours: null, done: false })
}

/** Removes a step from the list (saved with Opslaan). */
function removeStep(stepId: string): void {
  stepList.value = stepList.value.filter((step) => step.id !== stepId)
}

/** Reads an hours field: empty is nothing, otherwise a number of hours. */
function hoursOf(value: string): number | null {
  const number = Number(value.replace(',', '.'))
  return value.trim() === '' || !Number.isFinite(number) ? null : Math.max(0, number)
}

/** Adds an empty planned material. */
function addPlannedMaterial(): void {
  materialList.value.push({ id: crypto.randomUUID().slice(0, 8), article_id: null, code: '', description: '', quantity_hundredths: 100, unit: 'st', picked: false })
}

/** Removes a planned material from the list (saved with Opslaan). */
function removePlannedMaterial(materialId: string): void {
  materialList.value = materialList.value.filter((material) => material.id !== materialId)
}

const plannedHours = computed(() => stepList.value.reduce((sum, step) => sum + step.hours, 0))
const actualHours = computed(() => stepList.value.reduce((sum, step) => sum + (step.actual_hours ?? 0), 0))
const pickedCount = computed(() => materialList.value.filter((material) => material.picked).length)

function fill(current: WorkOrder, remember = true, keepInput = false): void {
  workOrder.value = current
  offlineSince.value = null
  if (remember && userId() !== '') rememberWorkOrder(userId(), current)
  // A tick or a booking refreshes the work order but keeps what is typed and not yet saved.
  if (keepInput) return
  stepList.value = current.data.steps.map((step) => ({ ...step }))
  materialList.value = current.data.materials.map((material) => ({ ...material }))
  form.title = current.title
  form.customerName = current.customer.name ?? ''
  form.customerContact = current.customer.contact ?? ''
  form.customerEmail = current.customer.email ?? ''
  customerId.value = current.customer_id
  form.customerAddress = current.customer.address ?? current.address ?? ''
  form.customerPhone = current.customer.phone ?? ''
  form.status = (WORK_ORDER_STATUSES as readonly string[]).includes(current.status) ? (current.status) : 'open'
  form.plannedDate = current.planned_date ?? ''
  form.startTime = current.start_time ?? ''
  form.endTime = current.end_time ?? ''
  form.days = String(current.days)
  form.assigneeId = current.assignee_id ?? ''
  form.crew = current.crew ?? ''
  form.instructions = current.instructions ?? ''
  form.siteNotes = current.site_notes ?? ''
  form.internalNote = current.internal_note ?? ''
  reportForm.notes = current.data.report.notes
  reportForm.completedOn = current.data.report.completed_on ?? ''
  reportForm.signedBy = current.data.report.signed_by
}

/**
 * Refreshes the bookings (hours, material) after a booking, but keeps the revision and the plan data the form is
 * based on: a save after a colleague's change then gets a conflict instead of silently undoing it.
 */
async function refreshBookings(workOrderId: string): Promise<void> {
  const fresh = await fetchWorkOrder(workOrderId)
  const base = workOrder.value
  if (base === null) {
    fill(fresh, true, true)
    return
  }
  fill({ ...fresh, revision: base.revision, data: base.data }, true, true)
}

/** Reads the stock picture; a failure leaves the panel empty. */
async function loadStock(workOrderId: string): Promise<void> {
  const panel = await fetchStockPanel(workOrderId).catch(() => ({ rows: [], notInStock: [], chooseSubItem: [] }))
  stockRows.value = panel.rows
  notInStock.value = panel.notInStock
  chooseSubItem.value = panel.chooseSubItem
}

/** What a stock line still misses: planned minus booked off minus reserved (never negative). */
function shortageOf(row: StockRow): number {
  return Math.max(0, Number(row.planned) - Number(row.used) - Number(row.reserved))
}

/** The status of a stock line: shortage, booked off, reserved, extra or nothing. */
function stockState(row: StockRow): { label: string; tone: 'danger' | 'success' | 'info' | 'neutral' } {
  const planned = Number(row.planned)
  const shortage = shortageOf(row)
  if (shortage > 0) return { label: `Tekort ${shortage.toLocaleString('nl-NL', { maximumFractionDigits: 3 })}`, tone: 'danger' }
  if (planned > 0 && Number(row.used) >= planned) return { label: 'Afgeboekt', tone: 'success' }
  if (Number(row.reserved) > 0) return { label: 'Gereserveerd', tone: 'info' }
  if (planned === 0 && Number(row.used) > 0) return { label: 'Extra', tone: 'neutral' }
  return { label: '–', tone: 'neutral' }
}

const stockSummary = computed(() => {
  const reserved = stockRows.value.filter((row) => Number(row.reserved) > 0).length
  const short = stockRows.value.filter((row) => shortageOf(row) > 0).length
  const tail = short > 0 ? ` · tekort bij ${String(short)}` : ''
  return `${String(reserved)} van ${String(stockRows.value.length)} artikelen gereserveerd${tail}`
})

/** Books everything that is reserved off the stock, line by line. */
async function bookAllReserved(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  await booking.run(async () => {
    try {
      for (const row of stockRows.value) {
        const quantity = Math.round(Number(row.reserved) * 100)
        if (quantity <= 0) continue
        await addMaterial(current.id, { used_on: today(), code: row.code, description: row.name, unit: row.unit, quantity_hundredths: quantity, note: '', client_id: crypto.randomUUID() })
      }
    } finally {
      // After a half failure the lines that did get booked must show, or a retry books them twice.
      await refreshBookings(current.id)
      await loadStock(current.id)
    }
  })
}

/** Books a quantity off the stock (or back with `returned`) as material on this work order. */
async function bookStock(row: StockRow, returned: boolean): Promise<void> {
  const current = workOrder.value
  if (!current) return
  const quantity = parseHundredths(stockQuantity[row.article_id] ?? '') ?? 0
  if (quantity <= 0) {
    booking.error.value = 'Vul een aantal in, met hoogstens twee decimalen.'
    return
  }
  const done = await booking.run(async () => {
    await addMaterial(current.id, { used_on: today(), code: row.code, description: row.name, unit: row.unit, quantity_hundredths: returned ? -quantity : quantity, note: '', client_id: crypto.randomUUID() })
    await refreshBookings(current.id)
    await loadStock(current.id)
  })
  if (done) stockQuantity[row.article_id] = ''
}

async function load(): Promise<void> {
  loading.value = true
  loadError.value = null
  try {
    const [current, members] = await Promise.all([isNew.value ? Promise.resolve(null) : fetchWorkOrder(id.value), fetchStaff().catch(() => [])])
    staff.value = members
    if (current) {
      fill(current)
      void loadStock(current.id)
    }
  } catch (error) {
    const cached = isOffline(error) && !isNew.value ? cachedWorkOrder(userId(), id.value) : null
    if (cached) {
      fill(cached.value, false)
      offlineSince.value = cached.at
    } else {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  } finally {
    loading.value = false
    refreshQueue()
  }
}

/** Reads the bookings of this work order that wait for a connection. */
function refreshQueue(): void {
  queued.value = isNew.value || userId() === '' ? [] : queuedBookings(userId(), id.value)
}

/** Sends waiting bookings (all work orders of this user); reloads the work order when something went through. */
async function sendQueued(): Promise<void> {
  if (userId() === '' || queuedBookings(userId()).length === 0) return
  const result = await flushBookings(userId(), { hours: (workOrderId, input) => addHours(workOrderId, input), material: (workOrderId, input) => addMaterial(workOrderId, input) })
  refreshQueue()
  if (result.sent > 0 && !isNew.value) await load()
}

/** Throws away a booking that the server refused. */
function discard(clientId: string): void {
  dropBooking(userId(), clientId)
  refreshQueue()
}

const onOnline = (): void => {
  void sendQueued()
}

onMounted(async () => {
  window.addEventListener('online', onOnline)
  await load()
  await sendQueued()
})
onBeforeUnmount(() => {
  window.removeEventListener('online', onOnline)
})
watch(id, () => {
  saved.value = null
  void load()
})

/** The fields of the form as API input; planning fields only with the right `planning`. */
function input(): WorkOrderInput {
  const result: WorkOrderInput = {
    title: form.title,
    customer: { name: form.customerName, contact: form.customerContact, address: form.customerAddress, email: form.customerEmail, phone: form.customerPhone },
    customer_id: customerId.value,
    status: WORK_ORDER_STATUSES.find((status) => status === form.status) ?? 'open',
    crew: form.crew,
    instructions: form.instructions,
    site_notes: form.siteNotes,
    internal_note: form.internalNote,
  }
  if (!isNew.value) result.data = {
    steps: stepList.value,
    materials: materialList.value,
    report: { notes: reportForm.notes, completed_on: reportForm.completedOn || null, signed_by: reportForm.signedBy },
  }
  if (canPlan) {
    result.planned_date = form.plannedDate || null
    result.start_time = form.startTime || null
    result.end_time = form.endTime || null
    result.days = Math.max(1, Math.min(20, Number(form.days) || 1))
    result.assignee_id = form.assigneeId || null
  }
  return result
}

async function save(): Promise<void> {
  saved.value = null
  if (isNew.value) {
    const created = ref<WorkOrder | null>(null)
    const done = await saving.run(async () => {
      created.value = await createWorkOrder(input())
    })
    if (done && created.value) await router.replace({ name: 'workorder', params: { id: created.value.id } })
    return
  }
  const current = workOrder.value
  if (!current) return
  const done = await saving.run(async () => {
    fill(await updateWorkOrder(current.id, { ...input(), revision: current.revision }))
  })
  if (done) saved.value = 'Opgeslagen.'
}

async function toggleDone(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  await saving.run(async () => {
    const saved = await updateWorkOrder(current.id, { data: { steps: stepList.value, materials: materialList.value }, revision: current.revision })
    fill(saved, true, true)
    // The lists are what was just saved (cleaned by the server); the revision always belongs to them.
    stepList.value = saved.data.steps.map((step) => ({ ...step }))
    materialList.value = saved.data.materials.map((material) => ({ ...material }))
  })
}

async function reload(): Promise<void> {
  saving.error.value = null
  await load()
}

async function bookHours(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  const typed = hoursForm.minutes.trim() === '' ? null : Math.round(Number(hoursForm.minutes.replace(',', '.')) * 60)
  const clientId = crypto.randomUUID()
  const input = {
    work_date: hoursForm.date,
    start_time: hoursForm.start || null,
    end_time: hoursForm.end || null,
    break_minutes: Number(hoursForm.pause) || 0,
    minutes: typed !== null && Number.isFinite(typed) && typed > 0 ? typed : null,
    kind: HOUR_KINDS.find((kind) => kind === hoursForm.kind) ?? 'werk',
    step_id: hoursForm.stepId,
    note: hoursForm.note,
    ...(canPlan && hoursForm.userId !== '' ? { user_id: hoursForm.userId } : {}),
  }
  const changing = editingHours.value
  const done = await booking.run(async () => {
    if (changing) {
      await updateHours(current.id, changing, input)
      await refreshBookings(current.id)
      return
    }
    try {
      await addHours(current.id, { ...input, client_id: clientId })
    } catch (error) {
      if (!isOffline(error) || userId() === '') throw error
      enqueueBooking(userId(), { kind: 'hours', clientId, workOrderId: current.id, workOrderNumber: current.number, input, queuedAt: new Date().toISOString() })
      refreshQueue()
      return
    }
    await refreshBookings(current.id)
  })
  if (done) cancelHours()
}

/** Loads a booked hours line into the form to change it. */
function editHours(row: WorkOrderHour): void {
  editingHours.value = row.id
  Object.assign(hoursForm, {
    date: row.work_date,
    start: row.start_time ?? '',
    end: row.end_time ?? '',
    pause: String(row.break_minutes),
    minutes: row.start_time && row.end_time ? '' : String(row.minutes / 60),
    kind: row.kind,
    stepId: row.step_id,
    note: row.note,
    userId: row.user_id ?? '',
  })
}

/** Leaves change mode and empties the hours form. */
function cancelHours(): void {
  editingHours.value = null
  Object.assign(hoursForm, { start: '', end: '', pause: '0', minutes: '', stepId: '', note: '', userId: '' })
}

/** Loads a booked material line into the form to change it. */
function editMaterial(row: WorkOrderMaterial): void {
  editingMaterial.value = row.id
  Object.assign(materialForm, {
    date: row.used_on,
    code: row.code,
    description: row.description,
    unit: row.unit,
    quantity: formatHundredths(row.quantity_hundredths),
    note: row.note,
  })
}

/** Leaves change mode and empties the material form. */
function cancelMaterial(): void {
  editingMaterial.value = null
  Object.assign(materialForm, { code: '', description: '', unit: '', quantity: '', note: '' })
  plannedPick.value = ''
}

watch(plannedPick, (code) => {
  const material = workOrder.value?.data.materials.find((planned) => planned.code === code)
  if (!material) return
  materialForm.code = material.code
  materialForm.description = material.description
  materialForm.unit = material.unit
})

async function bookMaterial(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  const quantity = parseHundredths(materialForm.quantity)
  if (quantity === null || quantity === 0) {
    booking.error.value = 'Vul een aantal in, met hoogstens twee decimalen.'
    return
  }
  const clientId = crypto.randomUUID()
  const input = {
    used_on: materialForm.date,
    code: materialForm.code,
    description: materialForm.description,
    unit: materialForm.unit,
    quantity_hundredths: quantity,
    note: materialForm.note,
  }
  const changing = editingMaterial.value
  const done = await booking.run(async () => {
    if (changing) {
      await updateMaterial(current.id, changing, input)
      await refreshBookings(current.id)
      return
    }
    try {
      await addMaterial(current.id, { ...input, client_id: clientId })
    } catch (error) {
      if (!isOffline(error) || userId() === '') throw error
      enqueueBooking(userId(), { kind: 'material', clientId, workOrderId: current.id, workOrderNumber: current.number, input, queuedAt: new Date().toISOString() })
      refreshQueue()
      return
    }
    await refreshBookings(current.id)
  })
  if (done) cancelMaterial()
}

async function dropHours(entryId: string): Promise<void> {
  const current = workOrder.value
  if (!current) return
  await booking.run(async () => {
    await removeHours(current.id, entryId)
    await refreshBookings(current.id)
  })
}

async function dropMaterial(entryId: string): Promise<void> {
  const current = workOrder.value
  if (!current) return
  await booking.run(async () => {
    await removeMaterial(current.id, entryId)
    await refreshBookings(current.id)
  })
}

async function makeInvoice(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  let invoiceId = ''
  const done = await acting.run(async () => {
    invoiceId = (await invoiceWorkOrder(current.id)).invoice_id
  })
  if (done) await router.push({ name: 'invoice', params: { id: invoiceId } })
}

/** Takes over zones, design and nozzle settings from the plan again. */
async function reZones(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  planWarnings.value = []
  const done = await acting.run(async () => {
    const result = await refreshZones(current.id)
    fill(result)
    planWarnings.value = result.warnings
  })
  if (done) saved.value = 'Zone-indeling bijgewerkt uit het plan.'
}

/** Takes over the planned material from the quote again, after confirmation. */
async function reMaterials(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  const done = await acting.run(async () => {
    fill(await refreshMaterials(current.id))
  })
  confirmMaterials.value = false
  if (done) saved.value = 'Materialen bijgewerkt uit de offerte.'
}

/** Wipes the work order for good and goes back to the overview. */
async function wipe(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  const done = await acting.run(() => purgeWorkOrder(current.id))
  confirmWipe.value = false
  if (done) await router.push({ name: 'workorders' })
}

async function remove(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  const result = { deleted: false }
  await acting.run(async () => {
    try {
      await deleteWorkOrder(current.id, askNumber.value ? typedNumber.value.trim() : undefined)
      result.deleted = true
    } catch (error) {
      // Booked hours or material: ask for the work order number before deleting (old app FU-14).
      if (error instanceof ApiError && error.code === 'confirm_required' && !askNumber.value) askNumber.value = true
      else throw error
    }
  })
  if (!result.deleted) return
  confirmDelete.value = false
  await router.push({ name: 'workorders' })
}

const offlineText = computed(() => (offlineSince.value === null ? '' : new Date(offlineSince.value).toLocaleString('nl-NL', { dateStyle: 'short', timeStyle: 'short' })))

/** One line describing a waiting booking. */
function describe(booking: QueuedBooking): string {
  if (booking.kind === 'hours') {
    const time = booking.input.start_time && booking.input.end_time ? `${booking.input.start_time}-${booking.input.end_time}` : formatMinutes(booking.input.minutes ?? 0)
    return `Uren ${workOrderDate(booking.input.work_date)} · ${time}`
  }
  return `Materiaal ${workOrderDate(booking.input.used_on)} · ${formatHundredths(booking.input.quantity_hundredths)} × ${booking.input.code || booking.input.description || ''}`
}

const isConflict = computed(() => saving.error.value !== null && saving.error.value.includes('gewijzigd'))
</script>

<template>
  <div class="wo-head">
    <h1>{{ isNew ? 'Nieuwe werkorder' : `Werkorder ${workOrder?.number ?? ''}` }}</h1>
    <span
      v-if="saved"
      class="wo-sub"
    >{{ saved }}</span>
    <span class="wo-head__spacer" />
    <label
      v-if="workOrder || isNew"
      class="wo-head__status"
    >
      <span>Status</span>
      <UiSelect
        v-model="form.status"
        aria-label="Status"
        :options="statusOptions"
      />
    </label>
    <UiButton
      v-if="workOrder"
      variant="primary"
      @click="printWorkOrder"
    >
      Werkbon / PDF
    </UiButton>
    <div
      v-if="workOrder"
      class="wo-menu"
    >
      <UiButton
        aria-haspopup="true"
        :aria-expanded="menuOpen"
        aria-label="Meer acties"
        @click="menuOpen = !menuOpen"
      >
        ⋯
      </UiButton>
      <ul
        v-if="menuOpen"
        class="wo-menu__list"
      >
        <li v-if="canInvoice && workOrder.status !== 'geannuleerd'">
          <button
            type="button"
            @click="menuOpen = false; makeInvoice()"
          >
            Factuur maken
          </button>
        </li>
        <li>
          <button
            type="button"
            @click="menuOpen = false; exportExcel()"
          >
            Excel
          </button>
        </li>
        <li v-if="workOrder.plan_id">
          <button
            type="button"
            @click="menuOpen = false; openPlanner()"
          >
            Plan openen in de planner
          </button>
        </li>
        <li v-if="workOrder.plan_id">
          <button
            type="button"
            @click="menuOpen = false; reZones()"
          >
            Zones en afstelling opnieuw uit het plan
          </button>
        </li>
        <li v-if="workOrder.quote_id">
          <button
            type="button"
            @click="menuOpen = false; confirmMaterials = true"
          >
            Materialen opnieuw uit de offerte
          </button>
        </li>
        <li v-if="workOrder.quote_id">
          <button
            type="button"
            @click="menuOpen = false; router.push({ name: 'quote', params: { id: workOrder?.quote_id ?? '' } })"
          >
            Offerte openen
          </button>
        </li>
        <li>
          <button
            type="button"
            class="wo-menu__danger"
            @click="menuOpen = false; askNumber = false; typedNumber = ''; confirmDelete = true"
          >
            Verwijderen
          </button>
        </li>
        <li v-if="canWipe">
          <button
            type="button"
            class="wo-menu__danger"
            @click="menuOpen = false; confirmWipe = true"
          >
            Definitief wissen
          </button>
        </li>
      </ul>
    </div>
  </div>

  <DocumentChain
    v-if="workOrder && !isNew"
    :id="workOrder.id"
    kind="work_order"
  />

  <div class="wo-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De werkorder kon niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiAlert
      v-if="planWarnings.length > 0"
      tone="warning"
    >
      Aandachtspunten van het plan: {{ planWarnings.join(' ') }}
    </UiAlert>

    <UiAlert
      v-if="offlineSince"
      tone="warning"
    >
      Geen verbinding: je ziet de versie van {{ offlineText }}. Uren en materiaal boeken kan wel; ze gaan mee zodra er weer verbinding is.
    </UiAlert>

    <UiCard
      v-if="queued.length > 0"
      title="Wacht op verbinding"
    >
      <ul class="wo-steps">
        <li
          v-for="item in queued"
          :key="item.clientId"
          class="wo-queued"
        >
          <span>{{ describe(item) }}</span>
          <span
            v-if="item.error"
            class="wo-error"
          >Niet geboekt: {{ item.error }}</span>
          <UiButton
            v-if="item.error"
            variant="secondary"
            @click="discard(item.clientId)"
          >
            Weggooien
          </UiButton>
        </li>
      </ul>
    </UiCard>

    <p v-if="loading">
      Werkorder laden…
    </p>

    <template v-else-if="isNew || workOrder">
      <div class="wo-cols">
        <UiCard title="Klant en adres">
          <div class="wo-fields">
            <div class="wo-pick">
              <label for="wo-cust-search">Klant uit de klantenlijst</label>
              <UiInput
                id="wo-cust-search"
                v-model="customerSearch"
                type="search"
                autocomplete="off"
                placeholder="Zoek op naam, bedrijf, e-mail, telefoon of adres"
              />
              <ul
                v-if="customerHits.length > 0"
                class="wo-pick__list"
              >
                <li
                  v-for="hit in customerHits"
                  :key="hit.id"
                >
                  <button
                    type="button"
                    @click="pickCustomer(hit)"
                  >
                    <b>{{ hit.name }}</b>
                    <span class="wo-sub">{{ [hit.company_name, hit.address].filter(Boolean).join(' · ') }}</span>
                  </button>
                </li>
              </ul>
            </div>
            <div
              v-if="customerId"
              class="wo-chosen"
            >
              <span>{{ form.customerName }} · <RouterLink :to="{ name: 'customer', params: { id: customerId } }">Klantkaart</RouterLink></span>
              <UiButton @click="customerId = null">
                Ontkoppelen
              </UiButton>
            </div>
            <p
              v-else
              class="wo-sub"
            >
              Niet gekoppeld aan een klantrecord: de naam hieronder is alleen tekst. Kies een klant om hem te koppelen; adres, e-mail en telefoon worden dan ingevuld.
            </p>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Naam / bedrijf"
            >
              <UiInput
                :id="fieldId"
                v-model="form.customerName"
                :described-by="describedBy"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Contactpersoon"
            >
              <UiInput
                :id="fieldId"
                v-model="form.customerContact"
                :described-by="describedBy"
                autocomplete="off"
              />
            </UiField>
            <div class="wo-row3">
              <UiField
                v-slot="{ id: fieldId }"
                label="Postcode"
              >
                <UiInput
                  :id="fieldId"
                  v-model="postcode"
                  autocomplete="off"
                  placeholder="1234 AB"
                  @blur="findAddress"
                />
              </UiField>
              <UiField
                v-slot="{ id: fieldId }"
                label="Huisnr."
              >
                <UiInput
                  :id="fieldId"
                  v-model="houseNumber"
                  autocomplete="off"
                  placeholder="12"
                  @blur="findAddress"
                />
              </UiField>
              <UiField
                v-slot="{ id: fieldId }"
                label="Toev."
              >
                <UiInput
                  :id="fieldId"
                  v-model="suffix"
                  autocomplete="off"
                  placeholder="A"
                  @blur="findAddress"
                />
              </UiField>
            </div>
            <p class="wo-sub">
              {{ addressNote }}
            </p>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Adres van de klus"
            >
              <UiTextarea
                :id="fieldId"
                v-model="form.customerAddress"
                :described-by="describedBy"
                :rows="3"
                :maxlength="400"
              />
            </UiField>
            <div class="wo-row2">
              <UiField
                v-slot="{ id: fieldId, describedBy }"
                label="Telefoon"
              >
                <UiInput
                  :id="fieldId"
                  v-model="form.customerPhone"
                  type="tel"
                  :described-by="describedBy"
                  autocomplete="off"
                />
              </UiField>
              <UiField
                v-slot="{ id: fieldId, describedBy }"
                label="E-mail"
              >
                <UiInput
                  :id="fieldId"
                  v-model="form.customerEmail"
                  type="email"
                  :described-by="describedBy"
                  autocomplete="off"
                />
              </UiField>
            </div>
            <a
              v-if="routeUrl"
              :href="routeUrl"
              target="_blank"
              rel="noopener noreferrer"
            >Route naar dit adres</a>
          </div>
        </UiCard>

        <UiCard title="Planning">
          <div class="wo-fields">
            <UiField
              v-slot="{ id: fieldId, describedBy, invalid }"
              label="Omschrijving"
              :error="saving.fieldError('title')"
            >
              <UiInput
                :id="fieldId"
                v-model="form.title"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <div class="wo-row2">
              <UiField
                v-slot="{ id: fieldId, describedBy, invalid }"
                label="Datum"
                :error="saving.fieldError('planned_date')"
              >
                <UiInput
                  :id="fieldId"
                  v-model="form.plannedDate"
                  type="date"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :disabled="!canPlan"
                />
              </UiField>
              <UiField
                v-slot="{ id: fieldId, describedBy }"
                label="Werkdagen"
              >
                <UiInput
                  :id="fieldId"
                  v-model="form.days"
                  type="number"
                  inputmode="numeric"
                  :described-by="describedBy"
                  :disabled="!canPlan"
                />
              </UiField>
            </div>
            <div class="wo-row2">
              <UiField
                v-slot="{ id: fieldId, describedBy, invalid }"
                label="Van"
                :error="saving.fieldError('start_time')"
              >
                <UiInput
                  :id="fieldId"
                  v-model="form.startTime"
                  type="time"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :disabled="!canPlan"
                />
              </UiField>
              <UiField
                v-slot="{ id: fieldId, describedBy, invalid }"
                label="Tot"
                :error="saving.fieldError('end_time')"
              >
                <UiInput
                  :id="fieldId"
                  v-model="form.endTime"
                  type="time"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :disabled="!canPlan"
                />
              </UiField>
            </div>
            <div class="wo-row2">
              <UiField
                v-slot="{ id: fieldId, describedBy }"
                label="Uitvoerder"
                :hint="canPlan ? undefined : 'Inplannen vraagt het recht Planning.'"
              >
                <UiSelect
                  :id="fieldId"
                  v-model="form.assigneeId"
                  :described-by="describedBy"
                  :options="staffOptions"
                  :disabled="!canPlan"
                />
              </UiField>
              <UiField
                v-slot="{ id: fieldId, describedBy }"
                label="Ploeg / extra mensen"
              >
                <UiInput
                  :id="fieldId"
                  v-model="form.crew"
                  :described-by="describedBy"
                  placeholder="Bijv. Jan en Kees"
                />
              </UiField>
            </div>
            <p
              v-if="workOrder && (workOrder.quote_id || workOrder.plan_id)"
              class="wo-sub"
            >
              <template v-if="workOrder.quote_id">
                Uit offerte <RouterLink :to="{ name: 'quote', params: { id: workOrder.quote_id } }">
                  {{ workOrder.quote_number }}
                </RouterLink>
              </template>
              <template v-if="workOrder.plan_id">
                · plan {{ workOrder.plan_title }}
              </template>
            </p>
            <div
              v-if="workOrder"
              class="wo-progress"
            >
              <span
                class="wo-bar wo-bar--wide"
                :title="`${workOrder.progress.done} van ${workOrder.progress.steps} stappen klaar`"
              ><span :style="{ width: `${workOrder.progress.pct}%` }" /></span>
              <span class="wo-sub">{{ workOrder.progress.done }} van {{ workOrder.progress.steps }} stappen klaar</span>
            </div>
            <WerkorderAfspraak
              v-if="workOrder"
              class="wo-appt"
              :work-order="workOrder"
              :can-plan="canPlan"
              @updated="fill"
            />
          </div>
        </UiCard>
      </div>

      <div class="wo-cols">
        <UiCard title="Werkinstructies">
          <UiTextarea
            v-model="form.instructions"
            aria-label="Werkinstructies"
            :rows="4"
            :maxlength="4000"
            placeholder="Wat moet de ploeg weten over de uitvoering: afwijkingen van het plan, afspraken met de klant, volgorde."
          />
        </UiCard>
        <UiCard title="Bijzonderheden locatie">
          <UiTextarea
            v-model="form.siteNotes"
            aria-label="Bijzonderheden locatie"
            :rows="4"
            :maxlength="2000"
            placeholder="Bereikbaarheid, parkeren, sleutel, honden, kabels en leidingen, grondsoort."
          />
        </UiCard>
      </div>

      <UiCard title="Interne notitie">
        <UiTextarea
          v-model="form.internalNote"
          aria-label="Interne notitie"
          :rows="3"
          :maxlength="2000"
          placeholder="Alleen voor het kantoor (nooit zichtbaar voor de klant)."
        />
        <UiAlert
          v-if="saving.error.value"
          tone="error"
        >
          {{ saving.error.value }}
          <UiButton
            v-if="isConflict"
            variant="ghost"
            @click="reload"
          >
            Opnieuw laden
          </UiButton>
        </UiAlert>
        <div class="wo-actions">
          <UiButton
            variant="primary"
            :busy="saving.busy.value"
            @click="save"
          >
            {{ isNew ? 'Werkorder maken' : 'Opslaan' }}
          </UiButton>
        </div>
      </UiCard>

      <template v-if="workOrder">

        <UiCard
          v-if="(workOrder.data.zones ?? []).length > 0 || workOrder.data.design"
          title="Omzetting en zone-indeling"
        >
          <p
            v-if="workOrder.data.design"
            class="wo-sub"
          >
            {{ workOrder.data.design.lawn_m2 }} m² gazon · {{ workOrder.data.design.sprinklers }} sproeiers · {{ workOrder.data.design.zones }} zones ·
            {{ workOrder.data.design.pressure_bar }} bar · {{ workOrder.data.design.flow_m3h }} m³/u<template v-if="workOrder.data.design.main_pipe"> · hoofdleiding {{ workOrder.data.design.main_pipe }}</template>
          </p>
          <UiTable
            :columns="zoneColumns"
            :rows="workOrder.data.zones ?? []"
            :row-key="(zone) => zone.name"
            caption="Zone-indeling"
          >
            <template #cell-zone="{ row }">
              <span class="wo-name">{{ row.name }}</span>
              <span class="wo-sub">{{ row.kind }}</span>
            </template>
            <template #cell-state="{ row }">
              <UiPill :tone="row.ok ? 'success' : 'warning'">
                {{ row.ok ? 'Druk is genoeg' : 'Te weinig druk' }}
              </UiPill>
            </template>
          </UiTable>
        </UiCard>

        <UiCard
          v-if="(workOrder.data.heads ?? []).length > 0"
          title="Afstelling koppen"
        >
          <UiTable
            :columns="headColumns"
            :rows="workOrder.data.heads ?? []"
            :row-key="(head) => String(head.nr)"
            caption="Afstelling van de sproeikoppen"
          >
            <template #cell-nozzle="{ row }">
              {{ row.nozzle || row.kind }}
              <span
                v-if="row.body"
                class="wo-sub"
              >{{ row.body }}</span>
            </template>
            <template #cell-position="{ row }">
              {{ row.x }} ; {{ row.y }}
            </template>
          </UiTable>
        </UiCard>

        <UiCard title="Werkstappen">
          <template #actions>
            <span class="wo-sub">Gepland {{ plannedHours }} u · werkelijk {{ actualHours }} u</span>
          </template>
          <div
            v-for="phase in PHASES"
            :key="phase.key"
            class="wo-phase"
          >
            <h3>{{ phase.label }}</h3>
            <div
              class="wo-step wo-step--head"
              aria-hidden="true"
            >
              <span />
              <span>Werkstap</span>
              <span class="wo-step__num">Gepland</span>
              <span class="wo-step__num">Werkelijk</span>
              <span />
            </div>
            <div
              v-for="step in stepsOf(phase.key)"
              :key="step.id"
              class="wo-step"
            >
              <input
                v-model="step.done"
                type="checkbox"
                class="wo-tick"
                :aria-label="`Gedaan: ${step.title}`"
                :disabled="saving.busy.value || workOrder.locked"
                @change="toggleDone"
              >
              <div class="wo-step__text">
                <UiInput
                  v-model="step.title"
                  :aria-label="`Werkstap ${phase.label}`"
                  :class="{ 'wo-done': step.done }"
                />
                <UiInput
                  v-model="step.details"
                  placeholder="Toelichting (optioneel)"
                  aria-label="Toelichting"
                />
              </div>
              <UiInput
                :model-value="String(step.hours || '')"
                inputmode="decimal"
                class="wo-hours"
                placeholder="–"
                aria-label="Geplande uren"
                @update:model-value="step.hours = hoursOf($event) ?? 0"
              />
              <UiInput
                :model-value="step.actual_hours === null ? '' : String(step.actual_hours)"
                inputmode="decimal"
                class="wo-hours"
                placeholder="–"
                aria-label="Werkelijke uren"
                @update:model-value="step.actual_hours = hoursOf($event)"
              />
              <UiButton
                variant="ghost"
                aria-label="Werkstap verwijderen"
                @click="removeStep(step.id)"
              >
                ×
              </UiButton>
            </div>
            <UiButton
              variant="secondary"
              @click="addStep(phase.key)"
            >
              + Stap {{ phase.label.toLowerCase() }}
            </UiButton>
          </div>
        </UiCard>

        <UiCard title="Materialen">
          <template #actions>
            <span class="wo-sub">{{ pickedCount }} van {{ materialList.length }} verzameld</span>
          </template>
          <p
            v-if="materialList.length === 0"
            class="wo-sub"
          >
            Geen materiaal gepland.
          </p>
          <div
            v-for="material in materialList"
            :key="material.id"
            class="wo-mat"
          >
            <input
              v-model="material.picked"
              type="checkbox"
              class="wo-tick"
              :aria-label="`Verzameld: ${material.description}`"
              :disabled="saving.busy.value || workOrder.locked"
              @change="toggleDone"
            >
            <div class="wo-step__text">
              <UiInput
                v-model="material.description"
                aria-label="Omschrijving materiaal"
                :class="{ 'wo-done': material.picked }"
              />
              <span class="wo-sub">{{ material.code }}</span>
            </div>
            <UiInput
              :model-value="formatHundredths(material.quantity_hundredths)"
              inputmode="decimal"
              class="wo-hours"
              aria-label="Aantal"
              @update:model-value="material.quantity_hundredths = Math.round((hoursOf($event) ?? 0) * 100)"
            />
            <UiInput
              v-model="material.unit"
              class="wo-hours"
              aria-label="Eenheid"
            />
            <UiButton
              variant="ghost"
              aria-label="Materiaal verwijderen"
              @click="removePlannedMaterial(material.id)"
            >
              ×
            </UiButton>
          </div>
          <UiButton
            variant="secondary"
            @click="addPlannedMaterial"
          >
            + Materiaal
          </UiButton>
        </UiCard>

        <UiCard
          v-if="stockRows.length > 0 || notInStock.length > 0 || chooseSubItem.length > 0"
          title="Voorraad"
        >
          <p class="wo-lead">
            {{ stockSummary }}
          </p>
          <UiTable
            v-if="stockRows.length > 0"
            v-model:sort="stockSort"
            :columns="stockColumns"
            :rows="stockShown"
            :row-key="(row) => row.article_id"
            caption="Voorraad bij deze werkorder"
          >
            <template #cell-article="{ row }">
              <span class="wo-name">{{ row.code }}</span>
              <span class="wo-sub">{{ row.name }}</span>
            </template>
            <template #cell-planned="{ row }">
              {{ row.planned }} {{ row.unit }}
            </template>
            <template #cell-state="{ row }">
              <UiPill :tone="stockState(row).tone">
                {{ stockState(row).label }}
              </UiPill>
            </template>
            <template #cell-free="{ row }">
              {{ row.on_hand }}
              <span class="wo-sub">vrij {{ row.free }}</span>
            </template>
            <template #cell-book="{ row }">
              <div class="wo-bookrow">
                <UiInput
                  v-model="stockQuantity[row.article_id]"
                  inputmode="decimal"
                  aria-label="Aantal"
                />
                <UiButton @click="bookStock(row, false)">
                  Afboeken
                </UiButton>
                <UiButton
                  variant="ghost"
                  @click="bookStock(row, true)"
                >
                  Retour
                </UiButton>
              </div>
            </template>
          </UiTable>
          <UiPager
            v-if="stockRows.length > 0"
            v-model:page="stockPage"
            v-model:page-size="stockPageSize"
            :total="stockRows.length"
          />
          <div
            v-if="stockRows.some((row) => Number(row.reserved) > 0)"
            class="wo-actions"
          >
            <UiButton
              :busy="booking.busy.value"
              @click="bookAllReserved"
            >
              Alles afboeken wat gereserveerd staat
            </UiButton>
          </div>
          <template
            v-for="group in [
              { key: 'not-in-stock', title: 'Niet op voorraad', lines: notInStock, hint: 'Geen voorraadartikel: hiervoor wordt niets gereserveerd.' },
              { key: 'choose-sub-item', title: 'Maat kiezen', lines: chooseSubItem, hint: 'Artikelgroep: kies eerst het subartikel, tot dan wordt niets gereserveerd.' },
            ]"
            :key="group.key"
          >
            <div
              v-if="group.lines.length > 0"
              :data-testid="`stock-${group.key}`"
            >
              <p class="wo-lead">
                <strong>{{ group.title }}</strong> · {{ group.hint }}
              </p>
              <ul class="wo-unreserved">
                <li
                  v-for="(line, index) in group.lines"
                  :key="`${line.code}-${String(index)}`"
                >
                  <span class="wo-name">{{ line.code }}</span>
                  <span class="wo-sub">{{ line.description }}</span>
                  {{ line.quantity }} {{ line.unit }}
                </li>
              </ul>
            </div>
          </template>
        </UiCard>

        <UiCard title="Uren en materiaalverbruik">
          <p class="wo-lead">
            Boek per dag de gewerkte uren en het materiaal dat je hebt verbruikt of retour neemt.
          </p>
          <UiStats
            :items="[
              { value: formatMinutes(loggedMinutes), label: `uur geboekt van ${plannedHours} gepland` },
              { value: workOrder.materials.length, label: 'materiaalregels' },
            ]"
          />
          <div
            class="wo-tabs"
            role="tablist"
            aria-label="Uren of materiaal"
          >
            <button
              id="wo-tab-hours"
              type="button"
              role="tab"
              class="wo-tab"
              :aria-selected="bookTab === 'hours'"
              aria-controls="wo-panel-hours"
              @click="bookTab = 'hours'"
            >
              Uren
            </button>
            <button
              id="wo-tab-material"
              type="button"
              role="tab"
              class="wo-tab"
              :aria-selected="bookTab === 'material'"
              aria-controls="wo-panel-material"
              @click="bookTab = 'material'"
            >
              Materiaal
            </button>
          </div>
          <div
            v-show="bookTab === 'hours'"
            id="wo-panel-hours"
            role="tabpanel"
            aria-labelledby="wo-tab-hours"
          >
          <UiTable
            :columns="hourColumns"
            :rows="workOrder.hours"
            :row-key="(hour) => hour.id"
            caption="Geboekte uren"
            empty="Nog geen uren geboekt."
          >
            <template #cell-date="{ row }">
              {{ workOrderDate(row.work_date) }}
              <span class="wo-sub">{{ KIND_LABELS[row.kind as HourKind] ?? row.kind }}</span>
            </template>
            <template #cell-who="{ row }">
              {{ row.user_name || '–' }}
              <span
                v-if="row.step_id && stepTitle(row.step_id)"
                class="wo-sub"
              >{{ stepTitle(row.step_id) }}</span>
              <span
                v-if="row.note"
                class="wo-sub"
              >{{ row.note }}</span>
            </template>
            <template #cell-time="{ row }">
              {{ row.start_time && row.end_time ? `${row.start_time}–${row.end_time}` : '–' }}
            </template>
            <template #cell-minutes="{ row }">
              {{ formatMinutes(row.minutes) }}
            </template>
            <template #cell-actions="{ row }">
              <UiButton
                v-if="row.editable"
                variant="ghost"
                :busy="booking.busy.value"
                @click="editHours(row)"
              >
                Wijzigen
              </UiButton>
              <UiButton
                v-if="row.editable"
                variant="ghost"
                :busy="booking.busy.value"
                @click="dropHours(row.id)"
              >
                Weghalen
              </UiButton>
            </template>
          </UiTable>
          <p class="wo-total">
            Totaal geboekt: {{ formatMinutes(loggedMinutes) }}
          </p>

          <UiFormGrid :columns="4">
            <UiField
              v-slot="{ id: fieldId, describedBy, invalid }"
              label="Datum"
              :error="booking.fieldError('work_date')"
            >
              <UiInput
                :id="fieldId"
                v-model="hoursForm.date"
                type="date"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Van"
            >
              <UiInput
                :id="fieldId"
                v-model="hoursForm.start"
                type="time"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Tot"
            >
              <UiInput
                :id="fieldId"
                v-model="hoursForm.end"
                type="time"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Pauze (minuten)"
            >
              <UiInput
                :id="fieldId"
                v-model="hoursForm.pause"
                type="number"
                inputmode="numeric"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy, invalid }"
              label="Of aantal uren"
              :hint="hoursPreview ? `Volgens de tijden: ${formatMinutes(hoursPreview)}` : undefined"
              :error="booking.fieldError('minutes')"
            >
              <UiInput
                :id="fieldId"
                v-model="hoursForm.minutes"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
                placeholder="bijv. 2,5"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Soort"
            >
              <UiSelect
                :id="fieldId"
                v-model="hoursForm.kind"
                :described-by="describedBy"
                :options="kindOptions"
              />
            </UiField>
            <UiField
              v-if="canPlan"
              v-slot="{ id: fieldId, describedBy }"
              label="Medewerker"
            >
              <UiSelect
                :id="fieldId"
                v-model="hoursForm.userId"
                :described-by="describedBy"
                :options="whoOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Werkstap (optioneel)"
              class="span-2"
            >
              <UiSelect
                :id="fieldId"
                v-model="hoursForm.stepId"
                :described-by="describedBy"
                :options="stepOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Notitie"
              class="full"
            >
              <UiInput
                :id="fieldId"
                v-model="hoursForm.note"
                :described-by="describedBy"
              />
            </UiField>
          </UiFormGrid>
          <div class="wo-actions">
            <UiButton
              variant="primary"
              :busy="booking.busy.value"
              @click="bookHours"
            >
              {{ editingHours ? 'Wijziging opslaan' : 'Uren boeken' }}
            </UiButton>
            <UiButton
              v-if="editingHours"
              variant="ghost"
              @click="cancelHours"
            >
              Annuleren
            </UiButton>
          </div>
          </div>
          <div
            v-show="bookTab === 'material'"
            id="wo-panel-material"
            role="tabpanel"
            aria-labelledby="wo-tab-material"
          >
          <UiTable
            :columns="materialColumns"
            :rows="workOrder.materials"
            :row-key="(material) => material.id"
            caption="Gebruikt materiaal"
            empty="Nog geen materiaal geboekt."
          >
            <template #cell-date="{ row }">
              {{ workOrderDate(row.used_on) }}
              <span class="wo-sub">{{ row.user_name }}</span>
            </template>
            <template #cell-article="{ row }">
              <span class="wo-name">{{ row.description }}</span>
              <span class="wo-sub">{{ row.code }}</span>
            </template>
            <template #cell-quantity="{ row }">
              {{ formatHundredths(row.quantity_hundredths) }} {{ row.unit }}
            </template>
            <template #cell-actions="{ row }">
              <UiButton
                v-if="row.editable"
                variant="ghost"
                :busy="booking.busy.value"
                @click="editMaterial(row)"
              >
                Wijzigen
              </UiButton>
              <UiButton
                v-if="row.editable"
                variant="ghost"
                :busy="booking.busy.value"
                @click="dropMaterial(row.id)"
              >
                Weghalen
              </UiButton>
            </template>
          </UiTable>

          <UiFormGrid :columns="4">
            <UiField
              v-if="plannedOptions.length > 1"
              v-slot="{ id: fieldId, describedBy }"
              label="Uit de planning"
              class="full"
            >
              <UiSelect
                :id="fieldId"
                v-model="plannedPick"
                :described-by="describedBy"
                :options="plannedOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Datum"
            >
              <UiInput
                :id="fieldId"
                v-model="materialForm.date"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy, invalid }"
              label="Artikelcode"
              hint="Een bekende code boekt de voorraad af."
              :error="booking.fieldError('code')"
            >
              <UiInput
                :id="fieldId"
                v-model="materialForm.code"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy, invalid }"
              label="Aantal"
              :error="booking.fieldError('quantity_hundredths')"
            >
              <UiInput
                :id="fieldId"
                v-model="materialForm.quantity"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Eenheid"
            >
              <UiInput
                :id="fieldId"
                v-model="materialForm.unit"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Omschrijving"
              class="full"
            >
              <UiInput
                :id="fieldId"
                v-model="materialForm.description"
                :described-by="describedBy"
              />
            </UiField>
          </UiFormGrid>
          <UiAlert
            v-if="booking.error.value"
            tone="error"
          >
            {{ booking.error.value }}
          </UiAlert>
          <div class="wo-actions">
            <UiButton
              variant="primary"
              :busy="booking.busy.value"
              @click="bookMaterial"
            >
              {{ editingMaterial ? 'Wijziging opslaan' : 'Materiaal boeken' }}
            </UiButton>
            <UiButton
              v-if="editingMaterial"
              variant="ghost"
              @click="cancelMaterial"
            >
              Annuleren
            </UiButton>
          </div>
          </div>
        </UiCard>

        <UiCard title="Oplevering">
          <UiFormGrid :columns="2">
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Opmerkingen na uitvoering"
              class="full"
            >
              <UiTextarea
                :id="fieldId"
                v-model="reportForm.notes"
                :described-by="describedBy"
                :rows="3"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Opgeleverd op"
            >
              <UiInput
                :id="fieldId"
                v-model="reportForm.completedOn"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Afgetekend door (klant)"
            >
              <UiInput
                :id="fieldId"
                v-model="reportForm.signedBy"
                :described-by="describedBy"
              />
            </UiField>
          </UiFormGrid>
        </UiCard>

        <WerkorderFotos :work-order-id="workOrder.id" />

        <WerkorderNacalculatie
          v-if="canCost && offlineSince === null && workOrder.id"
          :key="`${String(workOrder.revision)}-${String(workOrder.hours.length)}-${String(workOrder.materials.length)}`"
          :work-order-id="workOrder.id"
        />

        <UiCard
          v-if="canInvoice && workOrder.invoices !== null"
          title="Facturen"
        >
          <p
            v-if="workOrder.invoices.length === 0"
            class="wo-sub"
          >
            Nog geen factuur. Een concept volgt vanzelf als de werkorder gereed is, of maak hem nu.
          </p>
          <ul
            v-else
            class="wo-steps"
          >
            <li
              v-for="invoice in workOrder.invoices"
              :key="invoice.id"
            >
              <RouterLink :to="{ name: 'invoice', params: { id: invoice.id } }">
                {{ invoice.number ?? 'Concept' }}
              </RouterLink>
              <span class="wo-sub">{{ formatCents(invoice.total_cents) }}<template v-if="invoice.credited"> · gecrediteerd</template></span>
            </li>
          </ul>
          <UiAlert
            v-if="acting.error.value"
            tone="error"
          >
            {{ acting.error.value }}
          </UiAlert>
          <div class="wo-actions">
            <UiButton
              :busy="acting.busy.value"
              @click="makeInvoice"
            >
              Factuur maken
            </UiButton>
          </div>
        </UiCard>
      </template>
    </template>
  </div>

  <WerkorderPrint
    v-if="workOrder"
    :work-order="workOrder"
  />

  <UiDialog
    v-model:open="confirmDelete"
    title="Werkorder verwijderen?"
  >
    <p>De werkorder verdwijnt uit de lijst. Het nummer komt niet terug; iemand met het recht Planning kan hem terugzetten.</p>
    <UiField
      v-if="askNumber"
      v-slot="{ id: fieldId, describedBy }"
      :label="`Er zijn uren of materiaal geboekt. Typ ${workOrder?.number ?? 'het nummer'} om te bevestigen`"
    >
      <UiInput
        :id="fieldId"
        v-model="typedNumber"
        :described-by="describedBy"
        autocomplete="off"
      />
    </UiField>
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>
    <template #actions>
      <UiButton @click="confirmDelete = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="acting.busy.value"
        @click="remove"
      >
        Verwijderen
      </UiButton>
    </template>
  </UiDialog>
  <UiDialog
    v-model:open="confirmWipe"
    title="Werkorder definitief wissen?"
  >
    <p>Werkorder {{ workOrder?.number }} wordt definitief gewist, inclusief klantgegevens, foto's, uren en materiaal. Dit kan niet ongedaan worden gemaakt. Het nummer komt niet terug.</p>
    <template #actions>
      <UiButton @click="confirmWipe = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="acting.busy.value"
        @click="wipe"
      >
        Definitief wissen
      </UiButton>
    </template>
  </UiDialog>
  <UiDialog
    v-model:open="confirmMaterials"
    title="Materialen opnieuw uit de offerte?"
  >
    <p>De materiaallijst wordt opnieuw uit de offerte overgenomen. Eigen wijzigingen en afvinkingen in de materialen gaan verloren.</p>
    <template #actions>
      <UiButton @click="confirmMaterials = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="acting.busy.value"
        @click="reMaterials"
      >
        Overnemen
      </UiButton>
    </template>
  </UiDialog>
</template>
