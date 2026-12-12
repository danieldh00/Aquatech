<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  addHours,
  addMaterial,
  createWorkOrder,
  deleteWorkOrder,
  fetchStaff,
  fetchWorkOrder,
  formatHundredths,
  formatMinutes,
  HOUR_KINDS,
  invoiceWorkOrder,
  KIND_LABELS,
  parseHundredths,
  removeHours,
  removeMaterial,
  spanMinutes,
  STATUS_LABELS,
  statusTone,
  today,
  updateWorkOrder,
  WORK_ORDER_STATUSES,
  workOrderDate,
  type HourKind,
  type StaffMember,
  type WorkOrder,
  type WorkOrderInput,
} from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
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

import WerkorderAfspraak from './WerkorderAfspraak.vue'
import WerkorderFotos from './WerkorderFotos.vue'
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
const canCost = can('nacalculatie') && moduleOn('nacalculatie')
// Costing has its own data and is only for the right `nacalculatie`: its own chunk, loaded when shown.
const WerkorderNacalculatie = defineAsyncComponent(() => import('./WerkorderNacalculatie.vue'))
// Reload the costing when anything it counts changes: the work order, a booking (also an edited one) or an invoice.
const costingKey = computed(() => {
  const current = workOrder.value
  if (current === null) return ''
  const hours = current.hours.map((hour) => `${hour.id}:${String(hour.minutes)}`).join(',')
  const materials = current.materials.map((material) => `${material.id}:${String(material.quantity_hundredths)}`).join(',')
  const invoices = (current.invoices ?? []).map((invoice) => `${invoice.id}:${invoice.status}`).join(',')
  return `${String(current.revision)}|${hours}|${materials}|${invoices}`
})

const workOrder = ref<WorkOrder | null>(null)
const staff = ref<StaffMember[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const saved = ref<string | null>(null)
const confirmDelete = ref(false)
/** Set while the screen shows the last saved copy because the server cannot be reached (ADR 0082). */
const offlineSince = ref<string | null>(null)
const queued = ref<QueuedBooking[]>([])
const userId = (): string => session.user?.id ?? ''

const form = reactive({
  title: '',
  customerName: '',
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

const hoursForm = reactive({ date: today(), start: '', end: '', pause: '0', minutes: '', kind: 'werk', note: '' })
const materialForm = reactive({ date: today(), code: '', description: '', unit: '', quantity: '', note: '' })

const saving = useSubmit()
const booking = useSubmit()
const acting = useSubmit()

const statusOptions = WORK_ORDER_STATUSES.map((status) => ({ value: status, label: STATUS_LABELS[status] }))
const kindOptions = HOUR_KINDS.map((kind) => ({ value: kind, label: KIND_LABELS[kind] }))
const staffOptions = computed(() => [{ value: '', label: 'Niemand' }, ...staff.value.map((member) => ({ value: member.id, label: member.name }))])
const plannedOptions = computed(() => [
  { value: '', label: 'Kies uit het geplande materiaal' },
  ...(workOrder.value?.data.materials ?? []).filter((material) => material.code !== '').map((material) => ({ value: material.code, label: `${material.code} · ${material.description}` })),
])
const plannedPick = ref('')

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
const plannedColumns = [
  { key: 'article', label: 'Artikel' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
]

const hoursPreview = computed(() => spanMinutes(hoursForm.start, hoursForm.end, Number(hoursForm.pause) || 0))
const loggedMinutes = computed(() => (workOrder.value?.hours ?? []).reduce((sum, hour) => sum + hour.minutes, 0))

/** Puts the work order in the form; one from the server is also kept for offline reading (`remember`). */
function fill(current: WorkOrder, remember = true): void {
  workOrder.value = current
  offlineSince.value = null
  if (remember && userId() !== '') rememberWorkOrder(userId(), current)
  form.title = current.title
  form.customerName = current.customer.name ?? ''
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
}

async function load(): Promise<void> {
  loading.value = true
  loadError.value = null
  try {
    const [current, members] = await Promise.all([isNew.value ? Promise.resolve(null) : fetchWorkOrder(id.value), fetchStaff().catch(() => [])])
    staff.value = members
    if (current) fill(current)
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
    customer: { name: form.customerName, address: form.customerAddress, phone: form.customerPhone },
    status: WORK_ORDER_STATUSES.find((status) => status === form.status) ?? 'open',
    crew: form.crew,
    instructions: form.instructions,
    site_notes: form.siteNotes,
    internal_note: form.internalNote,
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

async function toggleStep(stepId: string, checked: boolean): Promise<void> {
  const current = workOrder.value
  if (!current) return
  const steps = current.data.steps.map((step) => (step.id === stepId ? { ...step, done: checked } : step))
  await saving.run(async () => {
    fill(await updateWorkOrder(current.id, { data: { steps }, revision: current.revision }))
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
    note: hoursForm.note,
  }
  const done = await booking.run(async () => {
    try {
      await addHours(current.id, { ...input, client_id: clientId })
    } catch (error) {
      if (!isOffline(error) || userId() === '') throw error
      enqueueBooking(userId(), { kind: 'hours', clientId, workOrderId: current.id, workOrderNumber: current.number, input, queuedAt: new Date().toISOString() })
      refreshQueue()
      return
    }
    fill(await fetchWorkOrder(current.id))
  })
  if (done) Object.assign(hoursForm, { start: '', end: '', pause: '0', minutes: '', note: '' })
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
  const done = await booking.run(async () => {
    try {
      await addMaterial(current.id, { ...input, client_id: clientId })
    } catch (error) {
      if (!isOffline(error) || userId() === '') throw error
      enqueueBooking(userId(), { kind: 'material', clientId, workOrderId: current.id, workOrderNumber: current.number, input, queuedAt: new Date().toISOString() })
      refreshQueue()
      return
    }
    fill(await fetchWorkOrder(current.id))
  })
  if (done) {
    Object.assign(materialForm, { code: '', description: '', unit: '', quantity: '', note: '' })
    plannedPick.value = ''
  }
}

async function dropHours(entryId: string): Promise<void> {
  const current = workOrder.value
  if (!current) return
  await booking.run(async () => {
    await removeHours(current.id, entryId)
    fill(await fetchWorkOrder(current.id))
  })
}

async function dropMaterial(entryId: string): Promise<void> {
  const current = workOrder.value
  if (!current) return
  await booking.run(async () => {
    await removeMaterial(current.id, entryId)
    fill(await fetchWorkOrder(current.id))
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

async function remove(): Promise<void> {
  const current = workOrder.value
  if (!current) return
  const done = await acting.run(() => deleteWorkOrder(current.id))
  confirmDelete.value = false
  if (done) await router.push({ name: 'workorders' })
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
  <p class="wo-back">
    <RouterLink :to="{ name: 'workorders' }">
      Terug naar werkorders
    </RouterLink>
  </p>

  <UiPageHeader
    :title="isNew ? 'Nieuwe werkorder' : `Werkorder ${workOrder?.number ?? ''}`"
    :subtitle="workOrder?.quote_number ? `Uit offerte ${workOrder.quote_number}` : 'Werkorder zonder offerte.'"
  >
    <template
      v-if="workOrder"
      #actions
    >
      <UiPill :tone="statusTone(workOrder.status)">
        {{ workOrder.status_label }}
      </UiPill>
    </template>
  </UiPageHeader>

  <div class="wo-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De werkorder kon niet worden geladen: {{ loadError }}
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
      <UiCard title="Gegevens">
        <UiFormGrid :columns="2">
          <UiField
            v-slot="{ id: fieldId, describedBy, invalid }"
            label="Omschrijving"
            :error="saving.fieldError('title')"
            class="full"
          >
            <UiInput
              :id="fieldId"
              v-model="form.title"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id: fieldId, describedBy }"
            label="Klant"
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
            label="Werkadres"
            class="full"
          >
            <UiInput
              :id="fieldId"
              v-model="form.customerAddress"
              :described-by="describedBy"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id: fieldId, describedBy }"
            label="Status"
          >
            <UiSelect
              :id="fieldId"
              v-model="form.status"
              :described-by="describedBy"
              :options="statusOptions"
            />
          </UiField>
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
            label="Aantal werkdagen"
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
          <UiField
            v-slot="{ id: fieldId, describedBy, invalid }"
            label="Begintijd"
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
            label="Eindtijd"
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
          <UiField
            v-slot="{ id: fieldId, describedBy }"
            label="Ploeg"
            class="full"
          >
            <UiInput
              :id="fieldId"
              v-model="form.crew"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id: fieldId, describedBy }"
            label="Instructies"
            class="full"
          >
            <UiTextarea
              :id="fieldId"
              v-model="form.instructions"
              :described-by="describedBy"
              :rows="4"
              :maxlength="4000"
            />
          </UiField>
          <UiField
            v-slot="{ id: fieldId, describedBy }"
            label="Notities van de locatie"
          >
            <UiTextarea
              :id="fieldId"
              v-model="form.siteNotes"
              :described-by="describedBy"
              :rows="3"
              :maxlength="2000"
            />
          </UiField>
          <UiField
            v-slot="{ id: fieldId, describedBy }"
            label="Interne notitie"
            hint="Nooit zichtbaar voor de klant."
          >
            <UiTextarea
              :id="fieldId"
              v-model="form.internalNote"
              :described-by="describedBy"
              :rows="3"
              :maxlength="2000"
            />
          </UiField>
        </UiFormGrid>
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
        <UiAlert
          v-if="saved"
          tone="success"
        >
          {{ saved }}
        </UiAlert>
        <div class="wo-actions">
          <UiButton
            variant="primary"
            :busy="saving.busy.value"
            @click="save"
          >
            {{ isNew ? 'Werkorder maken' : 'Opslaan' }}
          </UiButton>
          <UiButton
            v-if="workOrder"
            variant="danger"
            @click="confirmDelete = true"
          >
            Verwijderen
          </UiButton>
        </div>
      </UiCard>

      <template v-if="workOrder">
        <WerkorderAfspraak
          :work-order="workOrder"
          :can-plan="canPlan"
          @updated="fill"
        />

        <UiCard title="Werkstappen">
          <p
            v-if="workOrder.data.steps.length === 0"
            class="wo-sub"
          >
            Geen werkstappen.
          </p>
          <ul
            v-else
            class="wo-steps"
          >
            <li
              v-for="step in workOrder.data.steps"
              :key="step.id"
            >
              <label class="wo-check">
                <input
                  type="checkbox"
                  :checked="step.done"
                  :disabled="saving.busy.value || workOrder.locked"
                  @change="toggleStep(step.id, ($event.target as HTMLInputElement).checked)"
                >
                <span>
                  <span class="wo-name">{{ step.title }}</span>
                  <span class="wo-sub">{{ step.hours }} uur gepland<template v-if="step.details"> · {{ step.details }}</template></span>
                </span>
              </label>
            </li>
          </ul>
        </UiCard>

        <UiCard
          v-if="workOrder.data.materials.length > 0"
          title="Gepland materiaal"
        >
          <UiTable
            :columns="plannedColumns"
            :rows="workOrder.data.materials"
            :row-key="(material) => material.id"
            caption="Gepland materiaal"
            empty="Geen materiaal gepland."
          >
            <template #cell-article="{ row }">
              <span class="wo-name">{{ row.description }}</span>
              <span class="wo-sub">{{ row.code }}</span>
            </template>
            <template #cell-quantity="{ row }">
              {{ formatHundredths(row.quantity_hundredths) }} {{ row.unit }}
            </template>
          </UiTable>
        </UiCard>

        <UiCard title="Uren">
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
              v-slot="{ id: fieldId, describedBy }"
              label="Notitie"
              class="span-2"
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
              Uren boeken
            </UiButton>
          </div>
        </UiCard>

        <UiCard title="Materiaalverbruik">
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
              Materiaal boeken
            </UiButton>
          </div>
        </UiCard>

        <WerkorderFotos :work-order-id="workOrder.id" />

        <WerkorderNacalculatie
          v-if="canCost && offlineSince === null && workOrder.id"
          :key="costingKey"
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

  <UiDialog
    v-model:open="confirmDelete"
    title="Werkorder verwijderen?"
  >
    <p>De werkorder verdwijnt uit de lijst. Het nummer komt niet terug; iemand met het recht Planning kan hem terugzetten.</p>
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
</template>
