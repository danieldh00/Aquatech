<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import {
  addHours,
  addMaterial,
  fetchPhotos,
  fetchWorkOrder,
  HOUR_KINDS,
  KIND_LABELS,
  photoUrl,
  postSummary,
  PHOTO_KINDS,
  removeHours,
  removeMaterial,
  updateWorkOrder,
  uploadPhoto,
  type HourKind,
  type PhotoKind,
  type PlannedMaterial,
  type WorkOrder,
  type WorkOrderHour,
  type WorkOrderMaterial,
  type WorkOrderPhoto,
} from '@/api/workorders'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { hoursLabel, jobTime, preparedLine } from '@/views/werkorders/job-time'
import WorkOrderExtrasCard from '@/views/werkorders/WorkOrderExtrasCard.vue'
import DraftNotice from '@/offline/DraftNotice.vue'
import { keepBooking, pending, sendPending, userId } from '@/offline/pending'
import { useDraft } from '@/offline/useDraft'
import { cachedWorkOrder, isOffline, rememberWorkOrder } from '@/offline/werkorders-offline'
import { can, moduleOn } from '@/session'
import { formatQuantity } from '@/utils/quantity'
import { resizedImage, THUMB_SIDE } from '@/utils/resize-image'

import { attemptKeys } from '../attempt-keys'
import { dayLabel, todayIso } from '../dates'
import { usePwaActions } from '../in-pwa'
import PwaSignaturePad from '../PwaSignaturePad.vue'
import { screenAllowed } from '../pwa-screens'
import PlanDrawing from '@/components/plan/PlanDrawing.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { inputToHundredths, inputToInt, UNREADABLE_NUMBER } from '@/utils/number-input'

/*
 * Werkbon afmelden in the mobile app (Melding: TAK-0036): what to do and where, tick off the steps, book hours and
 * material, add photos, let the customer sign and close the work order (status Gereed with the report). Everything goes
 * through the existing work order API, so the pc screen shows the same; a closed work order is read-only here, except
 * Meerwerk (ADR 0170), which stays open until the nacalculatie is final.
 */
const props = defineProps<{ id: string }>()

const allowed = computed(() => screenAllowed('/werkbonnen', can, moduleOn))
const order = ref<WorkOrder | null>(null)
const photos = ref<WorkOrderPhoto[]>([])
const failure = ref('')
const notice = ref('')
const closed = computed(() => order.value === null || order.value.locked || order.value.status === 'gereed' || order.value.status === 'geannuleerd')

// One key per booking, so a retry after a lost answer never books twice.
const keys = attemptKeys()

/** The report as the server had it: what the user typed since stays when the work order is read again. */
const loadedReport = ref({ notes: '', signedBy: '' })
/** The moment of the copy on the screen, when the work order could not be fetched. */
const offlineSince = ref<string | null>(null)

async function load(): Promise<void> {
  const id = props.id
  try {
    const [found, list] = await Promise.all([fetchWorkOrder(id), fetchPhotos(id).catch(() => null)])
    if (userId() !== '') rememberWorkOrder(userId(), found)
    // Another work order was opened meanwhile: this answer is stale.
    if (id !== props.id) return
    // The same work order was saved meanwhile (afgemeld): this older version must not come back over it.
    if (order.value !== null && found.revision < order.value.revision) return
    offlineSince.value = null
    photos.value = list?.data ?? []
    show(found)
  } catch (error) {
    if (id !== props.id) return
    if (isOffline(error)) {
      // Without a connection what is on the screen stays; a work order opened just now shows its last copy (ADR 0082).
      const copy = userId() === '' ? null : cachedWorkOrder(userId(), id)
      if (order.value === null && copy !== null) {
        offlineSince.value = copy.at
        show(copy.value)
      }
      if (order.value !== null) return
    }
    failure.value = error instanceof ApiError ? error.userMessage : 'De werkbon kon niet worden geladen.'
  }
}

/** Puts the work order on the screen; the first time with the report that was still being typed. */
function show(found: WorkOrder): void {
  const first = order.value === null
  order.value = found
  const fresh = { notes: found.data.report.notes, signedBy: found.data.report.signed_by }
  if (report.value.notes === loadedReport.value.notes) report.value.notes = fresh.notes
  if (report.value.signedBy === loadedReport.value.signedBy) report.value.signedBy = fresh.signedBy
  loadedReport.value = fresh
  failure.value = ''
  if (first && !closed.value) draft.open(`werkbon:${found.id}`)
}

/** The error text of a failed save, shown at the top of the screen: goes there, or a button lower down seems to do nothing. */
function fail(error: unknown, fallback: string): void {
  notice.value = ''
  failure.value = error instanceof ApiError ? error.userMessage : fallback
  // On a phone the screen scrolls inside `.app-main`, on a wide tablet the page itself does.
  document.querySelector('.app-main')?.scrollTo({ top: 0 })
  window.scrollTo({ top: 0 })
}

const mapsUrl = computed(() => {
  const address = order.value?.customer.address ?? order.value?.address ?? ''
  return address === '' ? '' : `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}`
})
const phone = computed(() => order.value?.customer.phone ?? '')

/** What to prepare in the workshop and how long the job takes on site (Melding: TAK-0411, TAK-0417). */
const time = computed(() => (order.value === null ? null : jobTime(order.value.data, order.value.days)))
const prepared = computed(() => order.value?.data.materials.filter((line) => line.prefab) ?? [])

/** The planned material of an installation post. */
function materialOf(postId: string): PlannedMaterial[] {
  return order.value?.data.materials.filter((line) => line.post_id === postId) ?? []
}

// Steps: a tap ticks a step off or on.
const savingStep = ref(false)
async function toggleStep(stepId: string): Promise<void> {
  const current = order.value
  if (current === null || closed.value) return
  savingStep.value = true
  const steps = current.data.steps.map((step) => (step.id === stepId ? { ...step, done: !step.done } : step))
  try {
    const saved = await updateWorkOrder(current.id, { data: { steps }, revision: current.revision })
    // Another work order was opened while saving: never show this answer on it.
    if (props.id === current.id && order.value?.id === current.id) order.value = saved
  } catch (error) {
    // First the steps as they are, then the error: loading clears it.
    if (props.id === current.id) await load()
    if (props.id === current.id) fail(error, 'De stap kon niet worden opgeslagen.')
  }
  savingStep.value = false
}

/** Said after a booking that waits on this phone; the list at the top of the screen shows it until it is sent. */
const KEPT = 'Bewaard op je telefoon. Het wordt vanzelf geboekt zodra er weer verbinding is.'

// A booking that waited was sent: show it in the list.
watch(() => pending.bookings.filter((booking) => booking.workOrderId === props.id).length, (now, before) => {
  if (now < before && order.value !== null) void load()
})

// Hours of today (or another day).
/** The empty booking of hours on this day. */
function emptyHours(date: string): { date: string; start: string; end: string; pause: string; kind: HourKind } {
  return { date, start: '', end: '', pause: '0', kind: 'werk' }
}

const hourKinds = HOUR_KINDS.map((value) => ({ value, label: KIND_LABELS[value] }))
const hours = ref(emptyHours(todayIso()))
const savingHours = ref(false)
async function bookHours(): Promise<void> {
  const pause = inputToInt(hours.value.pause)
  if (pause === undefined) return
  savingHours.value = true
  const booking = { work_date: hours.value.date, start_time: hours.value.start || null, end_time: hours.value.end || null, break_minutes: pause ?? 0, kind: hours.value.kind }
  const attempt = [props.id, booking]
  try {
    await addHours(props.id, { ...booking, client_id: keys.of(attempt) })
    keys.done(attempt)
    hours.value = emptyHours(hours.value.date)
    notice.value = 'Uren geboekt.'
    await load()
  } catch (error) {
    if (order.value !== null && keepBooking(error, { kind: 'hours', clientId: keys.of(attempt), workOrderId: order.value.id, workOrderNumber: order.value.number, input: booking })) {
      keys.done(attempt)
      hours.value = emptyHours(hours.value.date)
      failure.value = ''
      notice.value = KEPT
    } else fail(error, 'De uren konden niet worden geboekt.')
  }
  savingHours.value = false
}

/** The planned times of this work order; on one of its own days that day stays, else it becomes the first planned day. */
function asPlanned(): void {
  const current = order.value
  if (current?.planned_date == null || current.start_time === null || current.end_time === null) return
  const date = current.work_days.includes(hours.value.date) ? hours.value.date : current.planned_date
  hours.value = { ...hours.value, date, start: current.start_time, end: current.end_time }
}

const removing = ref(false)
/** A line the user booked himself and that may still change. */
function removable(line: WorkOrderHour | WorkOrderMaterial): boolean {
  return !closed.value && line.editable && line.user_id !== null && line.user_id === userId()
}

/** Takes back a line the user booked himself, after a question. */
async function takeBack(what: string, remove: (id: string) => Promise<void>): Promise<void> {
  const id = props.id
  if (!await askConfirm({ title: 'Boeking weghalen', text: `${what} weghalen van deze werkbon?`, confirm: 'Weghalen', danger: true })) return
  removing.value = true
  try {
    await remove(id)
    if (id === props.id) notice.value = `${what} weggehaald.`
    await load()
  } catch (error) {
    if (id === props.id) fail(error, 'Weghalen is niet gelukt.')
  }
  removing.value = false
}

/** "7:30 uur". */
function minutesLabel(minutes: number): string {
  return `${String(Math.floor(minutes / 60))}:${String(minutes % 60).padStart(2, '0')} uur`
}

// Material: from the planned list with one tap, or a free line.
const emptyMaterial = { description: '', quantity: '1', unit: 'st' }
const material = ref({ ...emptyMaterial })
const savingMaterial = ref(false)

/** Books a line of material; false when that failed. */
async function useMaterial(line: { article_id?: string | null; code?: string; description: string; unit: string; quantity_hundredths: number }): Promise<boolean> {
  savingMaterial.value = true
  let booked = false
  const booking = { ...line, used_on: todayIso() }
  const attempt = [props.id, booking]
  try {
    await addMaterial(props.id, { ...booking, client_id: keys.of(attempt) })
    keys.done(attempt)
    booked = true
    notice.value = `${line.description} geboekt.`
    await load()
  } catch (error) {
    booked = order.value !== null && keepBooking(error, { kind: 'material', clientId: keys.of(attempt), workOrderId: order.value.id, workOrderNumber: order.value.number, input: booking })
    if (booked) {
      keys.done(attempt)
      failure.value = ''
      notice.value = KEPT
    } else fail(error, 'Het materiaal kon niet worden geboekt.')
  }
  savingMaterial.value = false
  return booked
}

async function addFreeMaterial(): Promise<void> {
  const quantity = inputToHundredths(material.value.quantity)
  if (typeof quantity !== 'number' || quantity <= 0 || material.value.description.trim() === '') {
    fail(null, 'Vul een omschrijving en een aantal groter dan 0 in (hoogstens twee decimalen).')
    return
  }
  const booked = await useMaterial({ description: material.value.description.trim(), unit: material.value.unit.trim() || 'st', quantity_hundredths: quantity })
  if (booked) material.value = { ...emptyMaterial }
}

// Photos.
const photoKind = ref<PhotoKind>('oplevering')
const uploading = ref(false)
const kindOptions = Object.entries(PHOTO_KINDS).map(([value, label]) => ({ value, label }))

async function addPhoto(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file === undefined) return
  uploading.value = true
  try {
    const [image, thumb] = await Promise.all([resizedImage(file), resizedImage(file, THUMB_SIDE)])
    const attempt = [props.id, file.name, file.size, file.lastModified, photoKind.value]
    await uploadPhoto(props.id, { image, thumb, kind: photoKind.value, caption: '', customerVisible: photoKind.value === 'oplevering', takenAt: null }, undefined, keys.of(attempt))
    keys.done(attempt)
    photos.value = (await fetchPhotos(props.id)).data
    notice.value = 'Foto toegevoegd.'
  } catch (error) {
    fail(error, 'De foto kon niet worden toegevoegd.')
  }
  uploading.value = false
}

// Report, signature and closing.
const report = ref({ notes: '', signedBy: '' })
/** What is typed for closing is back after the app was closed (Melding: TAK-0542); a drawn signature is not kept. */
const draft = useDraft({
  read: () => (order.value === null || closed.value || JSON.stringify(report.value) === JSON.stringify(loadedReport.value) ? null : { ...report.value }),
  restore: (value) => { report.value = value },
})
function clearReport(): void {
  report.value = { ...loadedReport.value }
  draft.clear()
}

const signature = ref<{ toBlob(): Promise<Blob | null>; clear(): void } | null>(null)
const signed = ref(false)
const closing = ref(false)
/** The signature went up already: a retry after a failed close must not add it a second time. */
const signatureSent = ref(false)
/** Counts the drawings, so each one has a key of its own. */
let drawing = 0

/**
 * The pad changed: a new or wiped drawing must be sent again on the next close.
 *
 * @param empty whether the pad is empty now
 */
function signChanged(empty: boolean): void {
  drawing++
  signed.value = !empty
  signatureSent.value = false
}

async function close(): Promise<void> {
  const current = order.value
  if (current === null) return
  if (signed.value && report.value.signedBy.trim() === '') {
    fail(null, 'Vul de naam in van wie tekent.')
    return
  }
  if (closing.value) return
  closing.value = true
  try {
    // A closed work order takes no bookings any more: what still waits on this phone goes first.
    await sendPending()
    if (pending.bookings.some((booking) => booking.workOrderId === current.id && booking.error === undefined)) {
      fail(null, 'Er wachten nog boekingen van deze werkbon op verbinding. Meld de werkbon af zodra die zijn verstuurd.')
      closing.value = false
      return
    }
    const drawn = signatureSent.value ? null : await signature.value?.toBlob()
    if (drawn) {
      // The signature is kept as a delivery photo the customer also sees in the hand-over file.
      const image = new File([drawn], 'handtekening.png', { type: 'image/png' })
      const thumb = await resizedImage(image, THUMB_SIDE)
      await uploadPhoto(current.id, { image, thumb, kind: 'oplevering', caption: `Handtekening voor akkoord: ${report.value.signedBy.trim()}`, customerVisible: true, takenAt: null }, undefined, keys.of([current.id, 'handtekening', drawing, report.value.signedBy.trim()]))
      signatureSent.value = true
    }
    const updated = await updateWorkOrder(current.id, {
      status: 'gereed',
      data: { report: { notes: report.value.notes, completed_on: todayIso(), signed_by: report.value.signedBy.trim() } },
      revision: current.revision,
    })
    // Another work order was opened meanwhile: do not show this answer on its screen.
    if (current.id === props.id) {
      order.value = updated
      draft.clear()
      photos.value = (await fetchPhotos(current.id)).data
      failure.value = ''
      notice.value = 'Werkbon afgemeld.'
    }
  } catch (error) {
    fail(error, 'Afmelden is niet gelukt.')
  }
  closing.value = false
}

// Typed but not booked or closed: leaving the screen asks first (Melding: TAK-0534). A closed work order has no forms left.
const typedParts: [string, () => boolean][] = [
  ['Uren', () => JSON.stringify(hours.value) !== JSON.stringify(emptyHours(hours.value.date))],
  ['Materiaal', () => JSON.stringify(material.value) !== JSON.stringify(emptyMaterial)],
  ['Afmelden', () => signed.value || report.value.notes !== loadedReport.value.notes || report.value.signedBy !== loadedReport.value.signedBy],
]
for (const [label, typed] of typedParts) useDirtyBlock(label, () => !closed.value && typed()).markClean()

usePwaActions(() => {
  const actions = []
  if (phone.value !== '') actions.push({ label: 'Bellen', run: () => { window.location.href = `tel:${phone.value}` } })
  if (mapsUrl.value !== '') actions.push({ label: 'Route', run: () => { window.open(mapsUrl.value, '_blank', 'noopener') } })
  if (!closed.value) actions.push({ label: 'Afmelden', primary: true, disabled: closing.value, run: () => void close() })
  return actions
})

onMounted(() => {
  if (allowed.value) void load()
})

// The router reuses this view when only the id changes: start fresh for the other work order.
watch(() => props.id, () => {
  draft.close()
  order.value = null
  offlineSince.value = null
  photos.value = []
  report.value = { notes: '', signedBy: '' }
  loadedReport.value = { notes: '', signedBy: '' }
  hours.value = emptyHours(todayIso())
  material.value = { ...emptyMaterial }
  failure.value = ''
  notice.value = ''
  signed.value = false
  signatureSent.value = false
  signature.value?.clear()
  if (allowed.value) void load()
})
</script>

<template>
  <div class="pwa-page">
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot werkbonnen in de mobiele app.
    </UiAlert>
    <template v-else>
      <UiAlert
        v-if="failure"
        tone="error"
      >
        {{ failure }}
      </UiAlert>
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="offlineSince !== null"
        tone="info"
      >
        Geen verbinding: je ziet de laatst opgehaalde versie. Uren en materiaal boeken kan wel.
      </UiAlert>
      <DraftNotice
        v-if="!closed"
        :at="draft.restoredAt.value"
        @clear="clearReport"
      />
      <p
        v-if="order === null && !failure"
        aria-busy="true"
      >
        Laden…
      </p>
      <template v-if="order !== null">
        <div>
          <h1 class="pwa-title">
            {{ order.customer.name || order.title }}
          </h1>
          <p class="pwa-muted">
            {{ order.number }} · {{ order.title }}
          </p>
        </div>
        <UiCard title="Wat en waar">
          <p>
            <UiPill :tone="order.status === 'gereed' ? 'success' : 'neutral'">
              {{ order.status_label }}
            </UiPill>
            <template v-if="order.planned_date">
              {{ dayLabel(order.planned_date) }}<template v-if="order.start_time">
                , {{ order.start_time }}<template v-if="order.end_time">
                  –{{ order.end_time }}
                </template>
              </template>
            </template>
          </p>
          <p v-if="order.customer.address">
            Werkadres:
            <a
              :href="mapsUrl"
              target="_blank"
              rel="noopener"
            >{{ order.customer.address }}</a>
          </p>
          <p v-if="order.customer.phone">
            <a :href="`tel:${order.customer.phone}`">{{ order.customer.phone }}</a>
          </p>
          <p
            v-if="order.instructions"
            class="pwa-pre"
          >
            {{ order.instructions }}
          </p>
          <p
            v-if="order.site_notes"
            class="pwa-pre pwa-muted"
          >
            {{ order.site_notes }}
          </p>
        </UiCard>

        <UiCard
          v-if="time !== null && time.expected > 0 && (time.travel > 0 || time.workshop > 0)"
          title="Tijd"
        >
          <ul class="pwa-lines">
            <li><span>Verwacht</span><strong>{{ hoursLabel(time.expected) }} u</strong></li>
            <li v-if="time.workshop > 0">
              <span>In de werkplaats</span><strong>{{ hoursLabel(time.workshop) }} u</strong>
            </li>
            <li><span>Op locatie</span><strong>{{ hoursLabel(time.onsite) }} u</strong></li>
            <li v-if="time.travel > 0">
              <span>Reistijd</span><strong>{{ hoursLabel(time.travel) }} u</strong>
            </li>
            <li><span>Totaal voor de planning</span><strong>{{ hoursLabel(time.total) }} u</strong></li>
          </ul>
        </UiCard>

        <UiCard
          v-if="prepared.length > 0 || (time !== null && time.workshop > 0)"
          :title="`Voorbereiden in werkplaats${time !== null && time.workshop > 0 ? ` (${hoursLabel(time.workshop)} u)` : ''}`"
        >
          <ul
            v-if="prepared.length > 0"
            class="pwa-lines"
          >
            <li
              v-for="line in prepared"
              :key="line.id"
            >
              <span>{{ preparedLine(line) }}</span>
            </li>
          </ul>
          <p
            v-else
            class="pwa-muted"
          >
            Geen onderdelen aangevinkt.
          </p>
        </UiCard>

        <UiCard
          v-if="order.data.posts.length > 0"
          title="Per post"
        >
          <section
            v-for="post in order.data.posts"
            :key="post.id"
           
          >
            <h3>{{ post.name }}</h3>
            <p
              v-if="postSummary(post) !== ''"
              class="pwa-muted"
            >
              {{ postSummary(post) }}
            </p>
            <p
              v-if="post.note"
              class="pwa-pre"
            >
              {{ post.note }}
            </p>
            <ul
              v-if="materialOf(post.id).length > 0"
              class="pwa-lines"
            >
              <li
                v-for="line in materialOf(post.id)"
                :key="line.id"
              >
                <span>{{ line.description }}<template v-if="line.note"> · {{ line.note }}</template></span>
                <strong>{{ formatQuantity(String(line.quantity_hundredths / 100)) }} {{ line.unit }}</strong>
              </li>
            </ul>
          </section>
        </UiCard>

        <UiCard
          v-if="order.drawing"
          title="Tekening"
        >
          <PlanDrawing :drawing="order.drawing" />
        </UiCard>

        <UiEditArea v-if="order.data.steps.length > 0" right="werkorders.bewerken">
          <UiCard
            title="Werkstappen"
          >
            <ul class="pwa-checks">
              <li
                v-for="step in order.data.steps"
                :key="step.id"
              >
                <label>
                  <input
                    type="checkbox"
                    :checked="step.done"
                    :disabled="closed || savingStep"
                    @change="toggleStep(step.id)"
                  >
                  <span>{{ step.title }}</span>
                </label>
              </li>
            </ul>
          </UiCard>
        </UiEditArea>

        <UiEditArea right="werkorders.bewerken" note>
          <UiCard title="Uren">
            <ul
              v-if="order.hours.length > 0"
              class="pwa-lines"
            >
              <li
                v-for="line in order.hours"
                :key="line.id"
              >
                <span>{{ line.user_name }} · {{ dayLabel(line.work_date) }}<template v-if="line.kind !== 'werk'"> · {{ KIND_LABELS[line.kind as HourKind] ?? line.kind }}</template></span>
                <strong>{{ minutesLabel(line.minutes) }}</strong>
                <UiButton
                  v-if="removable(line)"
                  variant="ghost"
                  :disabled="removing"
                  :aria-label="`Uren ${dayLabel(line.work_date)} weghalen`"
                  @click="takeBack(`${minutesLabel(line.minutes)} op ${dayLabel(line.work_date)}`, (id) => removeHours(id, line.id))"
                >
                  Weghalen
                </UiButton>
              </li>
            </ul>
            <form
              v-if="!closed"
              class="pwa-form"
              @submit.prevent="bookHours"
            >
              <UiField
                v-slot="field"
                label="Datum"
              >
                <UiInput
                  v-bind="field"
                  v-model="hours.date"
                  type="date"
                />
              </UiField>
              <UiField
                v-slot="field"
                label="Soort uren"
              >
                <UiSelect
                  v-bind="field"
                  v-model="hours.kind"
                  :options="hourKinds"
                />
              </UiField>
              <UiButton
                v-if="order.planned_date && order.start_time && order.end_time"
                @click="asPlanned"
              >
                Volgens planning ({{ order.start_time }}–{{ order.end_time }})
              </UiButton>
              <div class="pwa-row2">
                <UiField
                  v-slot="field"
                  label="Van"
                >
                  <UiInput
                    v-bind="field"
                    v-model="hours.start"
                    type="time"
                  />
                </UiField>
                <UiField
                  v-slot="field"
                  label="Tot"
                >
                  <UiInput
                    v-bind="field"
                    v-model="hours.end"
                    type="time"
                  />
                </UiField>
              </div>
              <UiField
                v-slot="field"
                label="Pauze (minuten)"
                :error="inputToInt(hours.pause) === undefined ? UNREADABLE_NUMBER : undefined"
              >
                <UiInput
                  v-bind="field"
                  v-model="hours.pause"
                  inputmode="numeric"
                />
              </UiField>
              <UiButton
                type="submit"
                variant="primary"
                :busy="savingHours"
              >
                Uren boeken
              </UiButton>
            </form>
          </UiCard>
        </UiEditArea>

        <UiEditArea right="werkorders.bewerken">
          <UiCard title="Materiaal">
            <ul
              v-if="order.materials.length > 0"
              class="pwa-lines"
            >
              <li
                v-for="line in order.materials"
                :key="line.id"
              >
                <span>{{ line.description }}</span>
                <strong>{{ formatQuantity(String(line.quantity_hundredths / 100)) }} {{ line.unit }}</strong>
                <UiButton
                  v-if="removable(line)"
                  variant="ghost"
                  :disabled="removing"
                  :aria-label="`${line.description} weghalen`"
                  @click="takeBack(line.description, (id) => removeMaterial(id, line.id))"
                >
                  Weghalen
                </UiButton>
              </li>
            </ul>
            <template v-if="!closed">
              <p class="pwa-muted">
                Boek alleen wat anders ging. De rest telt als gebruikt zoals gepland.
              </p>
              <p
                v-if="order.data.materials.length > 0"
                class="pwa-muted"
              >
                Gepland, tik om als gebruikt te boeken:
              </p>
              <div class="pwa-chips">
                <button
                  v-for="line in order.data.materials"
                  :key="line.id"
                  type="button"
                  class="pwa-chip"
                  :disabled="savingMaterial"
                  @click="useMaterial({ article_id: line.article_id, code: line.code, description: line.description, unit: line.unit, quantity_hundredths: line.quantity_hundredths })"
                >
                  {{ formatQuantity(String(line.quantity_hundredths / 100)) }} {{ line.unit }} {{ line.description }}
                </button>
              </div>
              <form
                class="pwa-form"
                @submit.prevent="addFreeMaterial"
              >
                <UiField
                  v-slot="field"
                  label="Ander materiaal"
                >
                  <UiInput
                    v-bind="field"
                    v-model="material.description"
                    placeholder="Omschrijving"
                  />
                </UiField>
                <div class="pwa-row2">
                  <UiField
                    v-slot="field"
                    label="Aantal"
                  >
                    <UiInput
                      v-bind="field"
                      v-model="material.quantity"
                      inputmode="decimal"
                    />
                  </UiField>
                  <UiField
                    v-slot="field"
                    label="Eenheid"
                  >
                    <UiInput
                      v-bind="field"
                      v-model="material.unit"
                    />
                  </UiField>
                </div>
                <UiButton
                  type="submit"
                  :busy="savingMaterial"
                >
                  Materiaal boeken
                </UiButton>
              </form>
            </template>
          </UiCard>
        </UiEditArea>

        <UiEditArea right="werkorders.bewerken">
          <WorkOrderExtrasCard
            :work-order="order"
            scan
          />
        </UiEditArea>

        <UiEditArea right="werkorders.bewerken">
          <UiCard title="Foto's">
            <div
              v-if="photos.length > 0"
              class="pwa-photos"
            >
              <a
                v-for="photo in photos"
                :key="photo.id"
                :href="photoUrl(order.id, photo.id, false)"
                target="_blank"
                rel="noopener"
              >
                <img
                  :src="photoUrl(order.id, photo.id, true)"
                  :alt="photo.caption || PHOTO_KINDS[photo.kind as PhotoKind] || 'Foto'"
                  loading="lazy"
                >
              </a>
            </div>
            <div
              v-if="!closed"
              class="pwa-form"
            >
              <UiField
                v-slot="field"
                label="Soort foto"
              >
                <UiSelect
                  v-bind="field"
                  v-model="photoKind"
                  :options="kindOptions"
                />
              </UiField>
              <label class="pwa-file">
                {{ uploading ? 'Bezig…' : 'Foto maken' }}
                <input
                  type="file"
                  accept="image/*"
                  capture="environment"
                  :disabled="uploading"
                  @change="addPhoto"
                >
              </label>
            </div>
          </UiCard>
        </UiEditArea>

        <UiEditArea right="werkorders.bewerken">
          <UiCard title="Afmelden">
            <p v-if="closed && order.data.report.completed_on">
              Afgemeld op {{ dayLabel(order.data.report.completed_on) }}<template v-if="order.data.report.signed_by">
                , getekend door {{ order.data.report.signed_by }}
              </template>.
            </p>
            <form
              v-if="!closed"
              class="pwa-form"
              @submit.prevent="close"
            >
              <UiField
                v-slot="field"
                label="Opmerkingen voor het werkrapport"
              >
                <UiTextarea
                  v-bind="field"
                  v-model="report.notes"
                  :rows="3"
                  grow
                />
              </UiField>
              <UiField
                v-slot="field"
                label="Naam van wie tekent"
              >
                <UiInput
                  v-bind="field"
                  v-model="report.signedBy"
                  autocomplete="off"
                />
              </UiField>
              <PwaSignaturePad
                ref="signature"
                @change="signChanged($event)"
              />
              <UiButton
                type="submit"
                variant="primary"
                :busy="closing"
              >
                Werkbon afmelden
              </UiButton>
            </form>
          </UiCard>
        </UiEditArea>
      </template>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-pre {
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.pwa-checks,
.pwa-lines {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0 0 12px;
  padding: 0;
  list-style: none;
}

.pwa-checks label {
  display: flex;
  gap: 12px;
  align-items: center;
  min-height: 44px;
}

.pwa-checks input {
  width: 22px;
  height: 22px;
}

.pwa-lines li {
  display: flex;
  gap: 12px;
  align-items: center;
  justify-content: space-between;
  overflow-wrap: anywhere;
}

.pwa-lines li > span {
  flex: 1;
  min-width: 0;
}

.pwa-lines li > :not(span) {
  flex-shrink: 0;
  overflow-wrap: normal;
}

.pwa-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 12px;
}

.pwa-chip {
  min-height: 44px;
  padding: 6px 12px;
  font: inherit;
  font-size: 14px;
  color: var(--color-text);
  text-align: left;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 22px;
}

.pwa-photos {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(88px, 1fr));
  gap: 8px;
  margin-bottom: 12px;
}

.pwa-photos img {
  display: block;
  width: 100%;
  aspect-ratio: 1;
  object-fit: cover;
  border: 1px solid var(--color-border);
  border-radius: 6px;
}

.pwa-file {
  position: relative;
  padding: 0 16px;
  font-weight: 600;
  color: var(--color-text);
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 44px;
  overflow: hidden;
}

.pwa-file input {
  position: absolute;
  inset: 0;
  opacity: 0;
}
</style>
