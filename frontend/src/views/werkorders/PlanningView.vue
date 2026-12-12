<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import {
  APPOINTMENT_LABELS,
  appointmentTone,
  fetchStaff,
  fetchWorkOrders,
  scheduleWorkOrder,
  today,
  workDays,
  type StaffMember,
  type WorkOrderItem,
} from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

import './workorders.css'

/**
 * Planning (ADR 0081): the agenda of the work orders per day (installers as columns), work week or month, and the
 * open work orders without a date. Drag a work order onto a day (or an installer) to plan it; on a phone, plan with
 * the date field. A work order of more days shows on every work day it covers. Cancelled ones are left out.
 */
type View = 'dag' | 'week' | 'maand'

const VIEWS = [
  { value: 'week', label: 'Werkweek' },
  { value: 'dag', label: 'Dag' },
  { value: 'maand', label: 'Maand' },
] as const
const NO_ONE = 'niemand'

const view = ref<View>('week')
const anchor = ref(today())
const staffFilter = ref('')
const items = ref<WorkOrderItem[]>([])
const unplanned = ref<WorkOrderItem[]>([])
const staff = ref<StaffMember[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const dragging = ref<string | null>(null)
const planDates = ref<Record<string, string>>({})
const planning = useSubmit()

/** A date "YYYY-MM-DD" moved by a number of days. */
function shift(date: string, days: number): string {
  const moment = new Date(`${date}T00:00:00Z`)
  moment.setUTCDate(moment.getUTCDate() + days)
  return moment.toISOString().slice(0, 10)
}

/** Monday of the week of a date. */
function monday(date: string): string {
  const weekday = new Date(`${date}T00:00:00Z`).getUTCDay()
  return shift(date, -((weekday + 6) % 7))
}

const days = computed<string[]>(() => {
  if (view.value === 'dag') return [anchor.value]
  if (view.value === 'week') {
    const start = monday(anchor.value)
    return [0, 1, 2, 3, 4].map((offset) => shift(start, offset))
  }
  const first = `${anchor.value.slice(0, 8)}01`
  const start = monday(first)
  const out: string[] = []
  for (let day = start; out.length < 42; day = shift(day, 1)) {
    out.push(day)
    if (out.length % 7 === 0 && shift(day, 1).slice(0, 7) !== first.slice(0, 7) && day >= first) break
  }
  return out
})

const period = computed(() => ({ from: days.value[0] ?? anchor.value, to: days.value[days.value.length - 1] ?? anchor.value }))

const headFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short' })
const monthFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', month: 'long', year: 'numeric' })
const longFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })

function label(date: string, format: Intl.DateTimeFormat): string {
  return format.format(new Date(`${date}T00:00:00Z`))
}

const title = computed(() => {
  if (view.value === 'dag') return label(anchor.value, longFormat)
  if (view.value === 'maand') return label(`${anchor.value.slice(0, 8)}01`, monthFormat)
  return `${label(period.value.from, headFormat)} – ${label(period.value.to, headFormat)}`
})

const staffOptions = computed(() => [{ value: '', label: 'Iedereen' }, ...staff.value.map((member) => ({ value: member.id, label: member.name }))])

const visible = computed(() =>
  items.value.filter((item) => item.status !== 'geannuleerd' && (staffFilter.value === '' || item.assignee_id === staffFilter.value)),
)

/** Work orders per day, sorted on start time and number. */
const byDay = computed(() => {
  const map = new Map<string, WorkOrderItem[]>()
  for (const item of visible.value) {
    if (item.planned_date === null) continue
    for (const day of workDays(item.planned_date, item.days)) {
      const list = map.get(day) ?? []
      list.push(item)
      map.set(day, list)
    }
  }
  for (const list of map.values()) {
    list.sort((left, right) => (left.start_time ?? '99').localeCompare(right.start_time ?? '99') || left.number.localeCompare(right.number))
  }
  return map
})

/** Day view: a column per installer (and one for nobody), each with the work orders of that day. */
const columns = computed(() => {
  const list = byDay.value.get(anchor.value) ?? []
  const people = staffFilter.value === '' ? staff.value : staff.value.filter((member) => member.id === staffFilter.value)
  const out = people.map((member) => ({ id: member.id, name: member.name, items: list.filter((item) => item.assignee_id === member.id) }))
  const nobody = list.filter((item) => item.assignee_id === null || !staff.value.some((member) => member.id === item.assignee_id))
  if (staffFilter.value === '' || nobody.length > 0) out.push({ id: NO_ONE, name: 'Niet toegewezen', items: nobody })
  return out
})

const todayDate = today()

async function load(): Promise<void> {
  loading.value = true
  try {
    const [page, open] = await Promise.all([
      fetchWorkOrders({ from: period.value.from, to: period.value.to, perPage: 500 }),
      fetchWorkOrders({ unplanned: true, perPage: 200 }),
    ])
    items.value = page.data
    unplanned.value = open.data
    loadError.value = null
  } catch {
    loadError.value = 'De planning kon niet worden geladen.'
  } finally {
    loading.value = false
  }
}

function move(step: number): void {
  if (view.value === 'dag') anchor.value = shift(anchor.value, step)
  else if (view.value === 'week') anchor.value = shift(anchor.value, step * 7)
  else {
    const [year, month] = anchor.value.split('-').map(Number)
    const next = new Date(Date.UTC(year ?? 2026, (month ?? 1) - 1 + step, 1))
    anchor.value = next.toISOString().slice(0, 10)
  }
}

function setView(value: string): void {
  if (value === 'dag' || value === 'week' || value === 'maand') view.value = value
}

function openDay(day: string): void {
  anchor.value = day
  view.value = 'dag'
}

/** Plans a work order on a day (keeps its time and length); in the day view a column also sets the installer. */
async function plan(id: string, day: string | null, assignee?: string): Promise<void> {
  const input: Parameters<typeof scheduleWorkOrder>[1] = { planned_date: day }
  if (assignee !== undefined) input.assignee_id = assignee === NO_ONE ? null : assignee
  const ok = await planning.run(async () => {
    await scheduleWorkOrder(id, input)
  })
  if (ok) await load()
}

function onDragStart(event: DragEvent, id: string): void {
  dragging.value = id
  event.dataTransfer?.setData('text/plain', id)
  if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move'
}

function onDrop(event: DragEvent, day: string, assignee?: string): void {
  const id = event.dataTransfer?.getData('text/plain') || dragging.value
  dragging.value = null
  if (id) void plan(id, day, assignee)
}

function time(item: WorkOrderItem): string {
  if (!item.start_time) return ''
  return item.end_time ? `${item.start_time}–${item.end_time}` : item.start_time
}

watch([view, anchor], () => {
  void load()
})

onMounted(() => {
  void Promise.all([
    load(),
    fetchStaff().then((list) => { staff.value = list }).catch(() => undefined),
  ])
})
</script>

<template>
  <div class="wo-stack">
    <UiPageHeader title="Planning" />

    <div class="pl-toolbar">
      <div class="pl-toolbar__nav">
        <UiButton
          aria-label="Vorige"
          @click="move(-1)"
        >
          ‹
        </UiButton>
        <UiButton @click="anchor = todayDate">
          Vandaag
        </UiButton>
        <UiButton
          aria-label="Volgende"
          @click="move(1)"
        >
          ›
        </UiButton>
        <h2 class="pl-title">
          {{ title }}
        </h2>
      </div>
      <div class="pl-toolbar__filters">
        <UiField
          v-slot="{ id: fieldId }"
          label="Weergave"
        >
          <UiSelect
            :id="fieldId"
            :model-value="view"
            :options="VIEWS"
            @update:model-value="setView"
          />
        </UiField>
        <UiField
          v-slot="{ id: fieldId }"
          label="Uitvoerder"
        >
          <UiSelect
            :id="fieldId"
            v-model="staffFilter"
            :options="staffOptions"
          />
        </UiField>
      </div>
    </div>

    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="planning.error.value"
      tone="error"
    >
      {{ planning.error.value }}
    </UiAlert>

    <div class="pl-layout">
      <UiCard
        title="In te plannen"
        class="pl-open"
      >
        <p
          v-if="unplanned.length === 0"
          class="wo-sub"
        >
          Alles is ingepland.
        </p>
        <ul
          v-else
          class="pl-open__list"
        >
          <li
            v-for="item in unplanned"
            :key="item.id"
            class="pl-item"
            draggable="true"
            @dragstart="onDragStart($event, item.id)"
          >
            <RouterLink
              :to="{ name: 'workorder', params: { id: item.id } }"
              class="wo-name"
            >
              {{ item.number }} · {{ item.title || 'Zonder omschrijving' }}
            </RouterLink>
            <span
              v-if="item.customer_name"
              class="wo-sub"
            >{{ item.customer_name }}</span>
            <form
              class="pl-item__plan"
              @submit.prevent="planDates[item.id] && plan(item.id, planDates[item.id] ?? null)"
            >
              <UiInput
                :model-value="planDates[item.id] ?? ''"
                type="date"
                :aria-label="`Datum voor ${item.number}`"
                @update:model-value="(value: string) => { planDates[item.id] = value }"
              />
              <UiButton
                type="submit"
                :disabled="!planDates[item.id]"
                :busy="planning.busy.value"
              >
                Plannen
              </UiButton>
            </form>
          </li>
        </ul>
      </UiCard>

      <div
        class="pl-calendar"
        :aria-busy="loading ? 'true' : undefined"
      >
        <div
          v-if="view === 'dag'"
          class="pl-columns"
        >
          <section
            v-for="column in columns"
            :key="column.id"
            class="pl-column"
            :aria-label="column.name"
            @dragover.prevent
            @drop.prevent="onDrop($event, anchor, column.id)"
          >
            <h3 class="pl-column__head">
              {{ column.name }}
            </h3>
            <p
              v-if="column.items.length === 0"
              class="wo-sub"
            >
              Niets gepland.
            </p>
            <RouterLink
              v-for="item in column.items"
              :key="item.id"
              :to="{ name: 'workorder', params: { id: item.id } }"
              class="pl-card"
              :class="{ 'pl-card--done': item.status === 'gereed' }"
              draggable="true"
              @dragstart="onDragStart($event, item.id)"
            >
              <span class="pl-card__time">{{ time(item) || 'Hele dag' }}</span>
              <span class="wo-name">{{ item.number }} · {{ item.title || 'Zonder omschrijving' }}</span>
              <span
                v-if="item.customer_name || item.address"
                class="wo-sub"
              >{{ [item.customer_name, item.address].filter(Boolean).join(' · ') }}</span>
              <UiPill
                v-if="item.appointment_state && item.appointment_state !== 'niet_gedeeld' && item.appointment_state !== 'geen'"
                :tone="appointmentTone(item.appointment_state)"
              >
                {{ APPOINTMENT_LABELS[item.appointment_state] ?? item.appointment_state }}
              </UiPill>
            </RouterLink>
          </section>
        </div>

        <div
          v-else
          class="pl-grid"
          :class="view === 'maand' ? 'pl-grid--month' : 'pl-grid--week'"
        >
          <section
            v-for="day in days"
            :key="day"
            class="pl-day"
            :class="{ 'pl-day--today': day === todayDate, 'pl-day--other': view === 'maand' && day.slice(0, 7) !== anchor.slice(0, 7) }"
            :aria-label="label(day, longFormat)"
            @dragover.prevent
            @drop.prevent="onDrop($event, day)"
          >
            <button
              type="button"
              class="pl-day__head"
              @click="openDay(day)"
            >
              {{ label(day, headFormat) }}
            </button>
            <RouterLink
              v-for="item in byDay.get(day) ?? []"
              :key="item.id"
              :to="{ name: 'workorder', params: { id: item.id } }"
              class="pl-card"
              :class="{ 'pl-card--done': item.status === 'gereed', 'pl-card--compact': view === 'maand' }"
              draggable="true"
              @dragstart="onDragStart($event, item.id)"
            >
              <span
                v-if="time(item)"
                class="pl-card__time"
              >{{ time(item) }}</span>
              <span class="wo-name">{{ item.number }}<template v-if="view !== 'maand'"> · {{ item.title || 'Zonder omschrijving' }}</template></span>
              <span
                v-if="view !== 'maand' && (item.customer_name || item.assignee_name)"
                class="wo-sub"
              >{{ [item.customer_name, item.assignee_name].filter(Boolean).join(' · ') }}</span>
              <UiPill
                v-if="view !== 'maand' && item.appointment_state && item.appointment_state !== 'niet_gedeeld' && item.appointment_state !== 'geen'"
                :tone="appointmentTone(item.appointment_state)"
              >
                {{ APPOINTMENT_LABELS[item.appointment_state] ?? item.appointment_state }}
              </UiPill>
            </RouterLink>
          </section>
        </div>
      </div>
    </div>
  </div>
</template>
