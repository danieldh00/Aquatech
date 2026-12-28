import { computed, inject, type InjectionKey, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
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
  type CrewMember,
  type OtherCost,
  type PlannedMaterial,
  type StaffMember,
  type WorkOrderHour,
  type WorkOrderMaterial,
  type StockRow,
  type UnreservedLine,
  type WorkOrder,
  type WorkOrderInput,
  type WorkOrderStep,
  type WorkPost,
} from '@/api/workorders'
import type { ExtraArticle } from '@/api/workorder-extras'
import type { SortState } from '@/components/ui/sort'
import { useLeaveSignal } from '@/composables/useLeaveSignal'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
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
import { attemptKeys } from '@/pwa/attempt-keys'
import { can, moduleOn, session } from '@/session'
import { centsToInput, inputToCents, numberToInput } from '@/utils/money'
import { readNumber } from '@/utils/number-input'
import { saveFile } from '@/utils/save-file'

import { describeBooking } from './booking-text'

/**
 * One work order (ADR 0080): its details and planning, the steps to tick off, the planned material, booked hours and
 * used material, and the invoice. "nieuw" makes a work order without a quote. A change sends the revision it started
 * from; when someone else saved in between the server answers 409 and the screen asks to reload.
 */

/** The part of the screen each saved field stands in. */
const FIELD_PARTS: readonly (readonly [string, string])[] = [
  ['customer', 'klant'], ['customer_id', 'klant'],
  ['title', 'planning'], ['planned_date', 'planning'], ['start_time', 'planning'], ['end_time', 'planning'], ['days', 'planning'], ['assignee_id', 'planning'], ['crew', 'planning'],
  ['instructions', 'werkinstructies'], ['site_notes', 'locatie'], ['internal_note', 'notitie'],
  ['data.steps', 'werkstappen'], ['data.materials', 'materialen'], ['data.posts', 'materialen'], ['data.crew_days', 'ploeg'],
  ['data.other_costs', 'kosten'], ['data.report', 'oplevering'], ['data.workshop_hours', 'tijd'],
]

/** All state and actions of the work order screen: load, save with revision, planning, steps, material, stock, bookings and dialogs. */
export function useWorkOrderEditor(typedParts: () => string[] = () => []) {
  const route = useRoute()
  /** Aborts the loads of this screen when the user leaves it. */
  const leaveSignal = useLeaveSignal()
  const router = useRouter()

  const id = computed(() => String(route.params.id))
  const isNew = computed(() => id.value === 'nieuw')
  const canPlan = can('planning.bewerken')
  const canInvoice = can('facturen.bewerken+werkorders.bewerken') && moduleOn('facturen')
  const canWipe = can('systeem.volledig')
  const canPrice = can('gegevens.projectbedragen')
  const canCost = can('gegevens.nacalculatie') && moduleOn('nacalculatie')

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
    const typedNow = (): string => [postcode.value, houseNumber.value, suffix.value].join('|')
    const asked = typedNow()
    try {
      const result = await lookupAddress(postcode.value, houseNumber.value, suffix.value)
      // Annuleren or another postcode in the meantime: this answer is not wanted any more.
      if (asked !== typedNow()) return
      if (result.found && result.text !== undefined) {
        form.customerAddress = result.text
        addressNote.value = 'Adres ingevuld uit het BAG.'
      } else {
        addressNote.value = result.message ?? 'Dit adres staat niet in het BAG.'
      }
    } catch (error) {
      if (asked !== typedNow()) return
      addressNote.value = error instanceof ApiError ? error.userMessage : 'Opzoeken mislukt.'
    }
  }

  /** Downloads this work order as an Excel file. */
  async function exportExcel(): Promise<void> {
    const current = workOrder.value
    if (!current) return
    await acting.run(async () => {
      const file = await downloadWorkOrder(current.id)
      saveFile(file.blob, file.filename)
    })
  }

  /** Opens the plan of this work order in the planner (still the old screen, next to this app). */
  function openPlanner(): void {
    const planId = workOrder.value?.plan_id
    if (planId) window.location.assign(`/app/beregening/?plan=${encodeURIComponent(planId)}`)
  }

  /** Werkbon: the browser prints the page (print or save as PDF), with what is on the screen. */
  async function printWorkOrder(): Promise<void> {
    acting.error.value = await saveTyped()
    if (acting.error.value !== null) return
    await nextTick()
    window.print()
  }

  const hoursForm = reactive({ date: today(), start: '', end: '', pause: '0', minutes: '', kind: 'werk', stepId: '', note: '', userId: '' })
  /** The booked line being changed (null = a new booking). */
  const editingHours = ref<string | null>(null)
  const editingMaterial = ref<string | null>(null)
  const reportForm = reactive({ notes: '', completedOn: '', signedBy: '' })
  const materialForm = reactive({ date: today(), code: '', description: '', unit: '', quantity: '', price: '', note: '' })

  const saving = useSubmit()
  const booking = useSubmit()
  const acting = useSubmit()
  const invoicing = useSubmit()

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
  ]

  const hoursPreview = computed(() => spanMinutes(hoursForm.start, hoursForm.end, Number(hoursForm.pause) || 0))
  const bookTab = ref<'hours' | 'material'>('hours')
  const loggedMinutes = computed(() => (workOrder.value?.hours ?? []).reduce((sum, hour) => sum + hour.minutes, 0))

  /** Puts the work order in the form; one from the server is also kept for offline reading (`remember`). */
  const stockRows = ref<StockRow[]>([])
  const notInStock = ref<UnreservedLine[]>([])
  const chooseSubItem = ref<UnreservedLine[]>([])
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
      const order = numeric ? (Number(a) || 0) - (Number(b) || 0) : String(a).localeCompare(String(b), 'nl')
      return sort?.direction === 'desc' ? -order : order
    })
    const from = (stockPage.value - 1) * stockPageSize.value
    return sorted.slice(from, from + stockPageSize.value)
  })
  const stepList = ref<WorkOrderStep[]>([])
  const materialList = ref<PlannedMaterial[]>([])
  const otherCostList = ref<OtherCost[]>([])
  const postList = ref<WorkPost[]>([])
  const crewList = ref<CrewMember[]>([])
  /** Time in the workshop in hundredths of an hour; null = not filled in (Melding: TAK-0417). */
  const workshopHours = ref<number | null>(null)
  /**
   * What Opslaan saves, for the question before leaving and the mark on a closed part (the key is that part);
   * ticking a step saves the steps and materials on its own.
   */
  const typed = {
    status: useDirtyBlock('Werkorder', () => form.status),
    klant: useDirtyBlock('Werkorder', () => [customerId.value, form.customerName, form.customerContact, form.customerEmail, form.customerAddress, form.customerPhone]),
    planning: useDirtyBlock('Werkorder', () => [form.title, form.plannedDate, form.startTime, form.endTime, form.days, form.assigneeId, form.crew]),
    werkinstructies: useDirtyBlock('Werkorder', () => form.instructions),
    locatie: useDirtyBlock('Werkorder', () => form.siteNotes),
    notitie: useDirtyBlock('Werkorder', () => form.internalNote),
    werkstappen: useDirtyBlock('Werkorder', () => stepList.value),
    materialen: useDirtyBlock('Werkorder', () => materialList.value),
    posten: useDirtyBlock('Werkorder', () => postList.value),
    ploeg: useDirtyBlock('Werkorder', () => crewList.value),
    kosten: useDirtyBlock('Werkorder', () => otherCostList.value),
    oplevering: useDirtyBlock('Werkorder', () => reportForm),
    tijd: useDirtyBlock('Werkorder', () => workshopHours.value),
  }
  function markClean(): void {
    for (const block of Object.values(typed)) block.markClean()
  }

  /** The fields of the form per part, to put typed input back after the work order was read again. */
  const PART_FIELDS: Partial<Record<keyof typeof typed, readonly (keyof typeof form)[]>> = {
    status: ['status'],
    klant: ['customerName', 'customerContact', 'customerEmail', 'customerAddress', 'customerPhone'],
    planning: ['title', 'plannedDate', 'startTime', 'endTime', 'days', 'assigneeId', 'crew'],
    werkinstructies: ['instructions'],
    locatie: ['siteNotes'],
    notitie: ['internalNote'],
  }

  /** Remembers the input of the parts that are not saved; the answer puts it back over what the server has now. */
  function keepTyped(): () => void {
    const kept = Object.entries(typed).filter(([, block]) => block.dirty.value).map(([part]) => part as keyof typeof typed)
    const fields = { ...form }
    const report = { ...reportForm }
    // Filling the form replaces these lists, so the typed ones stay as they are.
    const [customer, steps, materials, posts, crew, costs, workshop] = [customerId.value, stepList.value, materialList.value, postList.value, crewList.value, otherCostList.value, workshopHours.value]
    return () => {
      for (const part of kept) {
        for (const field of PART_FIELDS[part] ?? []) form[field] = fields[field]
        if (part === 'klant') customerId.value = customer
        if (part === 'klant' || part === 'planning') editing[part] = true
        if (part === 'werkstappen') stepList.value = steps
        if (part === 'materialen') materialList.value = materials
        if (part === 'posten') postList.value = posts
        if (part === 'ploeg') crewList.value = crew
        if (part === 'kosten') otherCostList.value = costs
        if (part === 'oplevering') Object.assign(reportForm, report)
        if (part === 'tijd') workshopHours.value = workshop
      }
    }
  }

  /** Whether something was typed since the last load or save. */
  const changed = computed(() => Object.values(typed).some((block) => block.dirty.value))

  /** The open lines of the screen; the cards Klant en adres and Planning show their form only while they are edited. */
  const openParts = reactive(new Set<string>(window.location.hash === '' ? [] : [window.location.hash.slice(1)]))
  const editing = reactive({ klant: false, planning: false })
  /** Meerwerk lines this user has to judge. */
  const extrasWaiting = ref(0)
  /** "Geen materiaal", Prefab and the time in the workshop are for the Beheerder only. */
  const canTickPost = can('beheer')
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
    stepList.value.push({ id: crypto.randomUUID().slice(0, 8), phase, title: '', details: '', hours: 0, actual_hours: null, done: false, post_id: '' })
  }

  /** Removes a step from the list (saved with Opslaan). */
  function removeStep(stepId: string): void {
    stepList.value = stepList.value.filter((step) => step.id !== stepId)
  }

  /** The fields of the plan that hold a text that is no number, with their part (WorkOrderNumber keeps this); saving waits for them. */
  const unreadableFields = reactive(new Map<string, string>())

  function hasUnreadable(): boolean {
    if (unreadableFields.size === 0) return false
    for (const part of unreadableFields.values()) openParts.add(part)
    saving.error.value = 'Niet opgeslagen: verbeter eerst het getal dat niet te lezen is.'
    return true
  }

  /** Adds a planned material: an article (reserved after saving), or an empty line; behind an installation post when one is given. */
  function addPlannedMaterial(article?: ExtraArticle, postId = ''): void {
    materialList.value.push({
      id: crypto.randomUUID().slice(0, 8), article_id: article?.id ?? null, code: article?.code ?? '', description: article?.name ?? '', quantity_hundredths: 100,
      unit: article?.unit ?? 'st', unit_price_cents: null, vat_rate: null, from_order: false, picked: false, post_id: postId, note: '', prefab: false,
    })
  }

  function addOtherCost(): void {
    otherCostList.value.push({ id: crypto.randomUUID().slice(0, 8), description: '', quantity_hundredths: 100, unit_price_cents: 0, vat_rate: 21, post_id: '' })
  }

  /** Removes a line of other costs (saved with Opslaan). */
  function removeOtherCost(costId: string): void {
    otherCostList.value = otherCostList.value.filter((cost) => cost.id !== costId)
  }

  /** Removes a planned material from the list (saved with Opslaan). */
  function removePlannedMaterial(materialId: string): void {
    materialList.value = materialList.value.filter((material) => material.id !== materialId)
  }

  // As text: a sum of hours like 0,5 + 0,42 is not exact.
  const hoursOfSteps = (hours: (step: WorkOrderStep) => number): string => formatHundredths(Math.round(stepList.value.reduce((sum, step) => sum + hours(step), 0) * 100))
  const plannedHours = computed(() => hoursOfSteps((step) => step.hours))
  const actualHours = computed(() => hoursOfSteps((step) => step.actual_hours ?? 0))
  const pickedCount = computed(() => materialList.value.filter((material) => material.picked).length)

  /** The status as the form shows it. */
  function shownStatus(current: WorkOrder): string {
    return (WORK_ORDER_STATUSES as readonly string[]).includes(current.status) ? current.status : 'open'
  }

  /** The part a refused field (422) stands in. */
  function partOf(field: string): string | undefined {
    return FIELD_PARTS.find(([prefix]) => field === prefix || field.startsWith(`${prefix}.`))?.[1]
  }
  const wrongParts = computed(() => new Set([...unreadableFields.values(), ...Object.keys(saving.fieldErrors.value).map(partOf)]))

  /** Whether a part holds input that Opslaan still has to save. */
  function isChangedPart(part: string): boolean {
    return typed[part as keyof typeof typed].dirty.value
  }

  /** Whether a part holds a field that stops saving. */
  function isWrongPart(part: string): boolean {
    return wrongParts.value.has(part)
  }

  /** Opens every part with a field the server refused, so its message is in view. */
  function openWrongParts(): void {
    for (const part of wrongParts.value) {
      if (part === 'klant' || part === 'planning') editing[part] = true
      else if (part !== undefined) openParts.add(part)
    }
  }

  function fillCustomer(current: WorkOrder): void {
    form.customerName = current.customer.name ?? ''
    form.customerContact = current.customer.contact ?? ''
    form.customerEmail = current.customer.email ?? ''
    customerId.value = current.customer_id
    form.customerAddress = current.customer.address ?? current.address ?? ''
    form.customerPhone = current.customer.phone ?? ''
    editing.klant = false
  }

  function fillPlanning(current: WorkOrder): void {
    form.title = current.title
    form.plannedDate = current.planned_date ?? ''
    form.startTime = current.start_time ?? ''
    form.endTime = current.end_time ?? ''
    form.days = String(current.days)
    form.assigneeId = current.assignee_id ?? ''
    form.crew = current.crew ?? ''
    editing.planning = false
  }

  /** Annuleren in Klant en adres or Planning: only that card goes back to what was saved. */
  function cancelEdit(part: 'klant' | 'planning'): void {
    if (workOrder.value === null) return
    if (part === 'klant') {
      fillCustomer(workOrder.value)
      customerSearch.value = ''
      postcode.value = ''
      houseNumber.value = ''
      suffix.value = ''
    } else {
      fillPlanning(workOrder.value)
    }
    typed[part].markClean()
    // Nothing is left to correct, so the refused save is over too; a conflict stays until the work order is read again.
    if (!changed.value && unreadableFields.size === 0 && !isConflict.value) {
      saving.error.value = null
      saving.fieldErrors.value = {}
    }
  }

  function fill(current: WorkOrder, remember = true, keepInput = false): void {
    // A tick or a booking can move the status on ("Bezig"); the form follows unless the user chose another one himself.
    const statusUntouched = workOrder.value !== null && form.status === shownStatus(workOrder.value)
    workOrder.value = current
    offlineSince.value = null
    if (remember && userId() !== '') rememberWorkOrder(userId(), current)
    // A tick or a booking refreshes the work order but keeps what is typed and not yet saved.
    if (keepInput) {
      if (statusUntouched) {
        form.status = shownStatus(current)
        // The status that moved on is not something the user typed.
        typed.status.markClean()
      }
      return
    }
    stepList.value = current.data.steps.map((step) => ({ ...step }))
    postList.value = current.data.posts.map((post) => ({ ...post }))
    crewList.value = current.data.crew_days.map((member) => ({ ...member, days: [...member.days] }))
    workshopHours.value = current.data.workshop_hours === null ? null : Math.round(current.data.workshop_hours * 100)
    materialList.value = current.data.materials.map((material) => ({ ...material }))
    otherCostList.value = current.data.other_costs.map((cost) => ({ ...cost }))
    fillCustomer(current)
    fillPlanning(current)
    form.status = shownStatus(current)
    form.instructions = current.instructions ?? ''
    form.siteNotes = current.site_notes ?? ''
    form.internalNote = current.internal_note ?? ''
    reportForm.notes = current.data.report.notes
    reportForm.completedOn = current.data.report.completed_on ?? ''
    reportForm.signedBy = current.data.report.signed_by
    markClean()
  }

  /**
   * Refreshes the bookings (hours, material) after a booking, but keeps the revision and the plan data the form is
   * based on: a save after a colleague's change then gets a conflict instead of silently undoing it.
   */
  async function refreshBookings(workOrderId: string): Promise<void> {
    const fresh = await fetchWorkOrder(workOrderId, undefined, leaveSignal)
    const base = workOrder.value
    if (base === null) {
      fill(fresh, true, true)
      return
    }
    fill({ ...fresh, revision: base.revision, data: base.data }, true, true)
  }

  /** Reads the stock picture; a failure leaves the panel empty. */
  async function loadStock(workOrderId: string): Promise<void> {
    const panel = await fetchStockPanel(workOrderId, undefined, leaveSignal).catch(() => ({ rows: [], notInStock: [], chooseSubItem: [] }))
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

  /** Counts the changes of Meerwerk, so the nacalculatie follows them. */
  const extrasVersion = ref(0)

  /** Meerwerk changed: the reservation, the invoices and the nacalculatie follow it. */
  async function extrasChanged(): Promise<void> {
    extrasVersion.value++
    const current = workOrder.value
    if (current) await Promise.all([refreshBookings(current.id).catch(() => undefined), loadStock(current.id)])
  }

  /** The nacalculatie was made final: the material is off the stock and nobody registers any more. */
  async function costingFinalized(): Promise<void> {
    const current = workOrder.value
    if (current) await Promise.all([refreshBookings(current.id).catch(() => undefined), loadStock(current.id)])
  }

  async function load(): Promise<void> {
    loading.value = true
    loadError.value = null
    try {
      const [current, members] = await Promise.all([isNew.value ? Promise.resolve(null) : fetchWorkOrder(id.value, undefined, leaveSignal), fetchStaff(undefined, leaveSignal).catch(() => [])])
      staff.value = members
      if (current) {
        fill(current)
        void loadStock(current.id)
      } else {
        markClean()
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
    if (result.sent === 0 || isNew.value) return
    const current = workOrder.value
    // What is typed and not yet saved stays; without that the whole work order is read again.
    if (current !== null && (changed.value || unreadableFields.size > 0)) await Promise.all([refreshBookings(current.id).catch(() => undefined), loadStock(current.id)])
    else await load()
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
    openParts.clear()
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
      ...(canPrice ? { other_costs: otherCostList.value } : {}),
      ...(canTickPost && postList.value.length > 0 ? { posts: postList.value } : {}),
      ...(canTickPost ? { workshop_hours: workshopHours.value === null ? null : workshopHours.value / 100 } : {}),
      ...(canCost && workOrder.value?.data.travel ? { crew_days: crewList.value } : {}),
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
    reloadNotice.value = null
    if (hasUnreadable()) return
    if (isNew.value) {
      const created = ref<WorkOrder | null>(null)
      const done = await saving.run(async () => {
        created.value = await createWorkOrder(input())
      })
      if (!done || !created.value) return
      markClean()
      await router.replace({ name: 'workorder', params: { id: created.value.id } })
      return
    }
    const current = workOrder.value
    if (!current) return
    const done = await saving.run(async () => {
      fill(await updateWorkOrder(current.id, { ...input(), revision: current.revision }))
      void loadStock(current.id)
    })
    if (done) saved.value = 'Opgeslagen.'
    else openWrongParts()
  }

  /**
   * Saves what was typed, before an action whose answer fills the whole form again. The text says why that did not work;
   * the action then does not go on.
   */
  async function saveTyped(): Promise<string | null> {
    if (hasUnreadable()) return saving.error.value
    if (!changed.value) return null
    // A save that is still running would make this one do nothing.
    if (saving.busy.value) return 'Er wordt nog opgeslagen. Probeer het zo opnieuw.'
    await save()
    return saving.error.value === null ? null : `Je wijzigingen zijn niet opgeslagen: ${saving.error.value}`
  }

  async function toggleDone(): Promise<void> {
    const current = workOrder.value
    if (!current || hasUnreadable()) return
    await saving.run(async () => {
      const saved = await updateWorkOrder(current.id, { data: { steps: stepList.value, materials: materialList.value }, revision: current.revision })
      fill(saved, true, true)
      // The lists are what was just saved (cleaned by the server); the revision always belongs to them.
      stepList.value = saved.data.steps.map((step) => ({ ...step }))
      materialList.value = saved.data.materials.map((material) => ({ ...material }))
      typed.werkstappen.markClean()
      typed.materialen.markClean()
    })
  }

  /** What happened to the typed input after "Opnieuw laden". */
  const reloadNotice = ref<string | null>(null)
  /** Counts "Opnieuw laden", for the parts that read their own data. */
  const reloads = ref(0)

  /** After a conflict: reads the work order again. What this user typed stays, so it can still be saved. */
  async function reload(): Promise<void> {
    const current = workOrder.value
    if (current === null || saving.busy.value) return
    const failed = ' Opnieuw laden is niet gelukt: '
    const conflict = saving.error.value?.split(failed)[0] ?? ''
    const reading = await saving.run(async () => {
      const fresh = await fetchWorkOrder(current.id, undefined, leaveSignal)
      const putBack = keepTyped()
      fill(fresh)
      putBack()
    })
    if (!reading) {
      saving.error.value = `${conflict}${failed}${saving.error.value ?? ''}`.trim()
      return
    }
    reloads.value++
    extrasVersion.value++
    if (changed.value) reloadNotice.value = 'Opnieuw geladen. Wat je had ingevuld staat er nog. Controleer de onderdelen met ‘Niet opgeslagen’ en sla dan op.'
    await loadStock(current.id)
  }

  /** One key per booking, so a retry after a lost answer never books twice; other input is another booking. */
  const bookingKeys = attemptKeys()
  /** The booking is on the server, only the screen could not show it. */
  const bookingNotice = ref<string | null>(null)

  /** Shows the work order after a booking. The booking itself went well, so a failure here never looks like a failed booking. */
  async function showBookings(workOrderId: string): Promise<void> {
    try {
      await refreshBookings(workOrderId)
      bookingNotice.value = null
    } catch {
      bookingNotice.value = 'Verwerkt, maar het scherm kon niet worden ververst. Doe het niet opnieuw; de regels kloppen weer zodra je de werkorder opnieuw opent.'
    }
  }

  async function bookHours(): Promise<void> {
    const current = workOrder.value
    if (!current) return
    const hours = readNumber(hoursForm.minutes)
    if (hours === undefined || Number(hours) < 0) {
      booking.error.value = 'Vul een geldig aantal uren in, bijvoorbeeld 7,5.'
      return
    }
    const typed = Math.round(Number(hours) * 60)
    const input = {
      work_date: hoursForm.date,
      start_time: hoursForm.start || null,
      end_time: hoursForm.end || null,
      break_minutes: Number(hoursForm.pause) || 0,
      minutes: typed > 0 ? typed : null,
      kind: HOUR_KINDS.find((kind) => kind === hoursForm.kind) ?? 'werk',
      step_id: hoursForm.stepId,
      note: hoursForm.note,
      ...(canPlan && hoursForm.userId !== '' ? { user_id: hoursForm.userId } : {}),
    }
    const attempt = ['hours', current.id, input]
    const clientId = bookingKeys.of(attempt)
    const changing = editingHours.value
    const done = await booking.run(async () => {
      if (changing) {
        await updateHours(current.id, changing, input)
        await showBookings(current.id)
        return
      }
      try {
        await addHours(current.id, { ...input, client_id: clientId })
        bookingKeys.done(attempt)
      } catch (error) {
        if (!isOffline(error) || userId() === '') throw error
        enqueueBooking(userId(), { kind: 'hours', clientId, workOrderId: current.id, workOrderNumber: current.number, input, queuedAt: new Date().toISOString() })
        bookingKeys.done(attempt)
        refreshQueue()
        return
      }
      await showBookings(current.id)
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
      minutes: row.start_time && row.end_time ? '' : String(Math.round((row.minutes / 60) * 10000) / 10000).replace('.', ','),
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
      quantity: numberToInput(row.quantity_hundredths),
      price: centsToInput(row.unit_price_cents),
      note: row.note,
    })
  }

  /** Leaves change mode and empties the material form. */
  function cancelMaterial(): void {
    editingMaterial.value = null
    Object.assign(materialForm, { code: '', description: '', unit: '', quantity: '', price: '', note: '' })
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
    const price = inputToCents(materialForm.price)
    if (price === undefined) {
      booking.error.value = 'Vul een geldig bedrag in, bijvoorbeeld 12,50.'
      return
    }
    const input = {
      used_on: materialForm.date,
      code: materialForm.code,
      description: materialForm.description,
      unit: materialForm.unit,
      quantity_hundredths: quantity,
      // Only loose material gets a price of its own; an article has its sales price.
      ...(canPrice ? { unit_price_cents: materialForm.code.trim() === '' ? price : null } : {}),
      note: materialForm.note,
    }
    const attempt = ['material', current.id, input]
    const clientId = bookingKeys.of(attempt)
    const changing = editingMaterial.value
    const done = await booking.run(async () => {
      if (changing) {
        await updateMaterial(current.id, changing, input)
        await showBookings(current.id)
        return
      }
      try {
        await addMaterial(current.id, { ...input, client_id: clientId })
        bookingKeys.done(attempt)
      } catch (error) {
        if (!isOffline(error) || userId() === '') throw error
        enqueueBooking(userId(), { kind: 'material', clientId, workOrderId: current.id, workOrderNumber: current.number, input, queuedAt: new Date().toISOString() })
        bookingKeys.done(attempt)
        refreshQueue()
        return
      }
      await showBookings(current.id)
    })
    if (done) cancelMaterial()
  }

  async function dropHours(entryId: string): Promise<void> {
    const current = workOrder.value
    if (!current) return
    await booking.run(async () => {
      await removeHours(current.id, entryId)
      await showBookings(current.id)
    })
  }

  async function dropMaterial(entryId: string): Promise<void> {
    const current = workOrder.value
    if (!current) return
    await booking.run(async () => {
      await removeMaterial(current.id, entryId)
      await showBookings(current.id)
    })
  }

  /** Makes the draft invoice; `state` shows the error at the button that was used (the menu shows it at the top). */
  async function makeInvoice(state = acting): Promise<void> {
    const current = workOrder.value
    if (!current) return
    // The invoice is made from what is saved.
    state.error.value = await saveTyped()
    if (state.error.value !== null) return
    // Parts with a button of their own (hours, material, Meerwerk, nacalculatie, mail) are not saved with it. Asked now, not after the draft is there without them.
    const left = typedParts()
    if (left.length > 0) {
      state.error.value = `Nog niet verwerkt: ${left.join(', ')}. Boek of bewaar dit eerst, of maak de velden leeg.`
      return
    }
    const made = { id: '', warnings: [] as string[] }
    const done = await state.run(async () => {
      const result = await invoiceWorkOrder(current.id)
      made.id = result.invoice_id
      made.warnings = result.warnings
    })
    if (done) await router.push({ name: 'invoice', params: { id: made.id }, state: { warnings: made.warnings } })
  }

  /** Takes over zones, design and nozzle settings from the plan again. */
  async function reZones(): Promise<void> {
    const current = workOrder.value
    if (!current) return
    planWarnings.value = []
    acting.error.value = await saveTyped()
    if (acting.error.value !== null) return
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
    confirmMaterials.value = false
    acting.error.value = await saveTyped()
    if (acting.error.value !== null) return
    const done = await acting.run(async () => {
      fill(await refreshMaterials(current.id))
    })
    if (done) saved.value = 'Materialen bijgewerkt uit de offerte.'
  }

  /** Back to the overview after deleting: nothing typed on this work order can be saved any more. */
  async function leaveDeleted(): Promise<void> {
    markClean()
    cancelHours()
    cancelMaterial()
    // Takes the parts with input of their own (nacalculatie, Meerwerk, mail) off the screen.
    workOrder.value = null
    await nextTick()
    await router.push({ name: 'workorders' })
  }

  /** Wipes the work order for good and goes back to the overview. */
  async function wipe(): Promise<void> {
    const current = workOrder.value
    if (!current) return
    const done = await acting.run(() => purgeWorkOrder(current.id))
    confirmWipe.value = false
    if (done) await leaveDeleted()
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
    await leaveDeleted()
  }

  const offlineText = computed(() => (offlineSince.value === null ? '' : new Date(offlineSince.value).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' })))

  /** A booking that was typed but not booked: every field that starts empty. */
  const bookingTyped = computed(() => editingHours.value !== null || editingMaterial.value !== null
    || [hoursForm.start, hoursForm.end, hoursForm.minutes, hoursForm.stepId, hoursForm.note, hoursForm.userId, materialForm.code, materialForm.description, materialForm.quantity, materialForm.price].some((text) => text !== ''))
  useDirtyBlock('Uren en materiaalverbruik', () => bookingTyped.value).markClean()

  const isConflict = computed(() => saving.error.value !== null && saving.error.value.includes('gewijzigd'))

  return {
    changed,
    openParts,
    editing,
    cancelEdit,
    extrasWaiting,
    isChangedPart,
    isWrongPart,
    postList,
    crewList,
    canTickPost,
    workshopHours,
    route,
    router,
    id,
    isNew,
    canPlan,
    canInvoice,
    canWipe,
    canCost,
    canPrice,
    extrasVersion,
    extrasChanged,
    costingFinalized,
    workOrder,
    staff,
    loading,
    loadError,
    saved,
    confirmDelete,
    askNumber,
    typedNumber,
    confirmWipe,
    confirmMaterials,
    planWarnings,
    offlineSince,
    queued,
    userId,
    form,
    customerId,
    customerSearch,
    customerHits,
    menuOpen,
    postcode,
    houseNumber,
    suffix,
    addressNote,
    routeUrl,
    pickCustomer,
    findAddress,
    exportExcel,
    openPlanner,
    printWorkOrder,
    hoursForm,
    editingHours,
    editingMaterial,
    reportForm,
    materialForm,
    saving,
    booking,
    acting,
    invoicing,
    saveTyped,
    statusOptions,
    stepOptions,
    stepTitle,
    kindOptions,
    whoOptions,
    staffOptions,
    plannedOptions,
    plannedPick,
    headColumns,
    hourColumns,
    materialColumns,
    zoneColumns,
    stockColumns,
    hoursPreview,
    bookTab,
    loggedMinutes,
    stockRows,
    notInStock,
    chooseSubItem,
    stockSort,
    stockPage,
    stockPageSize,
    stockShown,
    stepList,
    materialList,
    otherCostList,
    addOtherCost,
    removeOtherCost,
    PHASES,
    stepsOf,
    addStep,
    removeStep,
    unreadableFields,
    addPlannedMaterial,
    removePlannedMaterial,
    plannedHours,
    actualHours,
    pickedCount,
    fill,
    refreshBookings,
    loadStock,
    shortageOf,
    stockState,
    stockSummary,
    load,
    refreshQueue,
    sendQueued,
    discard,
    onOnline,
    input,
    save,
    toggleDone,
    reload,
    bookHours,
    editHours,
    cancelHours,
    editMaterial,
    cancelMaterial,
    bookMaterial,
    dropHours,
    dropMaterial,
    makeInvoice,
    reZones,
    reMaterials,
    wipe,
    remove,
    offlineText,
    describe: describeBooking,
    bookingTyped,
    isConflict,
    reloadNotice,
    reloads,
    bookingNotice,
  }
}

/** The editor state of the open work order, shared with the parts of the screen. */
export type WorkOrderEditor = ReturnType<typeof useWorkOrderEditor>

export const WORK_ORDER_EDITOR: InjectionKey<WorkOrderEditor> = Symbol('WorkOrderEditor')

/** The editor state of the screen above (provided by the view). */
export function useWorkOrderEditorContext(): WorkOrderEditor {
  const editor = inject(WORK_ORDER_EDITOR)
  if (editor === undefined) throw new Error('useWorkOrderEditor is not provided')
  return editor
}
