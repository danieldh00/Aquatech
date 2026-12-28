<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import {
  APPOINTMENT_LABELS,
  downloadPlanning,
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
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'

import { HOUR_PX, layoutBlocks, lengthOf, minuteAt, movedStart, timeRange, toMinutes, toPixels, toTime, weekNumber } from './planningGrid'
import './workorders.css'
import { useLeaveSignal } from '@/composables/useLeaveSignal'
import { can } from '@/session'
import { askConfirm } from '@/components/ui/ask-confirm'
import ChoiceSwitch from '@/components/ChoiceSwitch.vue'
import { dayField, flagField, useListAddress } from '@/composables/useListAddress'

/**
 * Planning (ADR 0081): the agenda like the old app: a time grid per day (installers as columns) or work week, a month
 * grid, tiles, the side panels "Klant vraagt ander moment" and "In te plannen", drag to move a work order to a time
 * (same length), and on a phone tap a work order in the side panel and then a slot. Cancelled ones are left out.
 */
type View = 'dag' | 'week' | 'maand'

const VIEWS = [
  { value: 'dag', label: 'Dag' },
  { value: 'week', label: 'Werkweek' },
  { value: 'maand', label: 'Maand' },
] as const
const NO_ONE = 'niemand'
const COLORS = ['#1b3768', '#37bac8', '#1a9f5b', '#b26a00', '#7b3fa0', '#c2185b', '#00796b', '#5d4037']
const DOT: Record<string, string> = { wacht: '#ef6c00', bevestigd: '#2e7d32', ander_moment: '#c62828' }
const WHO_KEY = 'aquatech_planning_who'
const VIEW_KEY = 'aquatech_planning_view'

function stored(key: string): string {
  try {
    return window.localStorage.getItem(key) ?? ''
  } catch {
    return ''
  }
}

const savedView = stored(VIEW_KEY)
const view = ref<View>(savedView === 'dag' || savedView === 'week' || savedView === 'maand' ? savedView : 'week')
const anchor = ref(today())
const staffFilter = ref(stored(WHO_KEY))
const weekend = ref(false)
const items = ref<WorkOrderItem[]>([])
const unplanned = ref<WorkOrderItem[]>([])
const staff = ref<StaffMember[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const dragging = ref<string | null>(null)
/** The day of the agenda the dragged work order was picked up on; null from the list "In te plannen". */
const draggedDay = ref<string | null>(null)
const picked = ref<string | null>(null)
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

const dayCount = computed(() => (weekend.value ? 7 : 5))

const days = computed<string[]>(() => {
  if (view.value === 'dag') return [anchor.value]
  if (view.value === 'week') {
    const start = monday(anchor.value)
    return Array.from({ length: dayCount.value }, (_, offset) => shift(start, offset))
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

const period = computed(() => {
  const first = days.value[0] ?? anchor.value
  const last = days.value[days.value.length - 1] ?? anchor.value
  return { from: first, to: view.value === 'week' && !weekend.value ? shift(last, 2) : last }
})

const headFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short' })
const shortFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', day: 'numeric', month: 'short' })
const monthFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', month: 'long', year: 'numeric' })
const longFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
const yearFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', year: 'numeric' })

function label(date: string, format: Intl.DateTimeFormat): string {
  return format.format(new Date(`${date}T00:00:00Z`))
}

const title = computed(() => {
  if (view.value === 'dag') return label(anchor.value, longFormat)
  if (view.value === 'maand') return label(`${anchor.value.slice(0, 8)}01`, monthFormat)
  const first = days.value[0] ?? anchor.value
  const last = days.value[days.value.length - 1] ?? anchor.value
  return `Week ${String(weekNumber(first))} · ${label(first, shortFormat)} – ${label(last, shortFormat)} ${label(last, yearFormat)}`
})

const staffOptions = computed(() => [
  { value: '', label: 'Alle uitvoerders' },
  ...staff.value.map((member) => ({ value: member.id, label: member.name })),
])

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

interface Column {
  key: string
  day: string
  assignee: string | undefined
  name: string
  sub: string
  items: WorkOrderItem[]
}

/** Day view: a column per installer (and one for nobody when it has work); week view: a column per day. */
const columns = computed<Column[]>(() => {
  if (view.value === 'week') {
    return days.value.map((day) => ({ key: day, day, assignee: undefined, name: label(day, headFormat), sub: '', items: byDay.value.get(day) ?? [] }))
  }
  const list = byDay.value.get(anchor.value) ?? []
  const people = staffFilter.value === '' ? staff.value : staff.value.filter((member) => member.id === staffFilter.value)
  const out: Column[] = people.map((member) => ({
    key: member.id,
    day: anchor.value,
    assignee: member.id,
    name: member.name,
    sub: '',
    items: list.filter((item) => item.assignee_id === member.id),
  }))
  const nobody = list.filter((item) => item.assignee_id === null || !staff.value.some((member) => member.id === item.assignee_id))
  if (nobody.length > 0) out.push({ key: NO_ONE, day: anchor.value, assignee: NO_ONE, name: 'Niet toegewezen', sub: '', items: nobody })
  return out
})

const range = computed(() => timeRange(columns.value.flatMap((column) => column.items)))
const hours = computed(() => {
  const out: number[] = []
  for (let minute = range.value.start; minute < range.value.end; minute += 60) out.push(minute)
  return out
})
const gridHeight = computed(() => `${String(((range.value.end - range.value.start) / 60) * HOUR_PX)}px`)

const todayDate = today()
const nowMinutes = computed(() => {
  const now = new Date()
  return now.getHours() * 60 + now.getMinutes()
})

function colorOf(assigneeId: string | null): string {
  const index = staff.value.findIndex((member) => member.id === assigneeId)
  return index < 0 ? '#6b7a86' : (COLORS[index % COLORS.length] ?? '#6b7a86')
}

function blocksOf(column: Column): ReturnType<typeof layoutBlocks> {
  return layoutBlocks(column.items)
}

function withoutTime(column: Column): WorkOrderItem[] {
  return column.items.filter((item) => toMinutes(item.start_time) === null)
}

function blockStyle(block: ReturnType<typeof layoutBlocks>[number]): Record<string, string> {
  return {
    top: `${String(toPixels(block.start, range.value.start))}px`,
    height: `${String(Math.max(24, ((block.end - block.start) / 60) * HOUR_PX - 2))}px`,
    left: `calc(${String((block.lane / block.lanes) * 100)}% + 2px)`,
    width: `calc(${String(100 / block.lanes)}% - 4px)`,
    borderLeftColor: colorOf(block.workOrder.assignee_id),
  }
}

/** Counts for the tiles from what is loaded for the period. */
const counts = computed(() => {
  const planned = visible.value.filter((item) => item.planned_date !== null)
  const open = planned.filter((item) => item.status !== 'gereed')
  const state = (value: string): number => open.filter((item) => item.appointment_state === value).length
  return {
    period: planned.length,
    confirmed: state('bevestigd'),
    waiting: state('wacht'),
    unsent: open.filter((item) => item.appointment_state === undefined || item.appointment_state === 'geen' || item.appointment_state === 'niet_gedeeld').length,
    toPlan: unplanned.value.length,
  }
})

const periodLabel = computed(() => (view.value === 'dag' ? 'deze dag' : view.value === 'week' ? 'deze week' : 'deze maand'))

const anotherMoment = computed(() => visible.value.filter((item) => item.appointment_state === 'ander_moment' && item.status !== 'gereed'))

/** Aborts the loads of this screen when the user leaves it. */
const leaveSignal = useLeaveSignal()

// Only the answer of the newest request counts: clicking on to the next week leaves the slower answer of the previous one.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const [page, open] = await Promise.all([
      fetchWorkOrders({ from: period.value.from, to: period.value.to, perPage: 500 }, undefined, leaveSignal),
      fetchWorkOrders({ unplanned: true, perPage: 200 }, undefined, leaveSignal),
    ])
    if (current !== requestNumber) return
    items.value = page.data
    unplanned.value = open.data
    loadError.value = null
  } catch {
    if (current === requestNumber) loadError.value = 'De planning kon niet worden geladen.'
  } finally {
    if (current === requestNumber) loading.value = false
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
  if (value === 'dag' || value === 'week' || value === 'maand') {
    view.value = value
    try {
      window.localStorage.setItem(VIEW_KEY, value)
    } catch {
      /* private mode: the view is simply not remembered */
    }
  }
}

function setWho(value: string): void {
  staffFilter.value = value
  try {
    window.localStorage.setItem(WHO_KEY, value)
  } catch {
    /* not remembered */
  }
}

function setDate(value: string): void {
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) anchor.value = value
}

function openDay(day: string): void {
  anchor.value = day
  setView('dag')
}

/**
 * Plans a work order on a day, optionally for an installer: at a time (keeps its length), without a time (null) or with the
 * times it has. `grabbed` is the day it was picked up on: a job of several days moves as a whole.
 */
async function plan(id: string, day: string, assignee: string | undefined, minute?: number | null, grabbed: string | null = null): Promise<void> {
  const item = items.value.find((entry) => entry.id === id) ?? unplanned.value.find((entry) => entry.id === id)
  if (!item) return
  if (item.appointment_state === 'bevestigd' && !await askConfirm({ title: 'Afspraak verplaatsen', text: 'De klant heeft dit moment bevestigd. Toch verplaatsen?', confirm: 'Verplaatsen' })) return
  const input: Parameters<typeof scheduleWorkOrder>[1] = { planned_date: movedStart(item, grabbed, day) }
  if (assignee !== undefined) input.assignee_id = assignee === NO_ONE ? null : assignee
  // With the filter on one installer a job without anybody is meant for him; otherwise it would leave the screen for nobody.
  else if (staffFilter.value !== '' && item.assignee_id === null) input.assignee_id = staffFilter.value
  if (minute === null) {
    input.start_time = null
    input.end_time = null
  } else if (minute !== undefined) {
    input.start_time = toTime(minute)
    input.end_time = toTime(minute + lengthOf(item, toMinutes(item.start_time) ?? minute))
  }
  const ok = await planning.run(async () => {
    await scheduleWorkOrder(id, input)
  })
  picked.value = null
  if (ok) await load()
}

function onDragStart(event: DragEvent, id: string, day: string | null = null): void {
  dragging.value = id
  draggedDay.value = day
  event.dataTransfer?.setData('text/plain', id)
  if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move'
}

function minuteFrom(event: MouseEvent | DragEvent): number {
  const target = (event.currentTarget as HTMLElement).getBoundingClientRect()
  return minuteAt(event.clientY - target.top, range.value.start)
}

function onDropSlot(event: DragEvent, column: Column): void {
  const id = event.dataTransfer?.getData('text/plain') || dragging.value
  dragging.value = null
  if (id) void plan(id, column.day, column.assignee, minuteFrom(event), draggedDay.value)
}

function onDropDay(event: DragEvent, day: string): void {
  const id = event.dataTransfer?.getData('text/plain') || dragging.value
  dragging.value = null
  if (id) void plan(id, day, undefined, undefined, draggedDay.value)
}

/** The row "Geen tijd": the work order keeps the day and loses its time. */
function onDropNoTime(event: DragEvent, column: Column): void {
  const id = event.dataTransfer?.getData('text/plain') || dragging.value
  dragging.value = null
  if (id) void plan(id, column.day, column.assignee, null, draggedDay.value)
}

function onTapNoTime(column: Column): void {
  if (picked.value !== null) void plan(picked.value, column.day, column.assignee, null)
}

function onTapSlot(event: MouseEvent, column: Column): void {
  if (picked.value !== null) void plan(picked.value, column.day, column.assignee, minuteFrom(event))
}

function onTapDay(day: string): void {
  if (picked.value !== null) void plan(picked.value, day, undefined)
}

function time(item: WorkOrderItem): string {
  if (!item.start_time) return ''
  return item.end_time ? `${item.start_time}–${item.end_time}` : item.start_time
}

function showPill(item: WorkOrderItem): boolean {
  return item.appointment_state !== undefined && item.appointment_state !== 'niet_gedeeld' && item.appointment_state !== 'geen'
}

async function exportExcel(): Promise<void> {
  try {
    const file = await downloadPlanning(period.value.from, period.value.to, staffFilter.value)
    saveFile(file.blob, file.filename)
  } catch {
    loadError.value = 'Exporteren mislukt.'
  }
}

// Going back from a work order returns to the same week; the view and the installer are remembered per device.
const anchorField = dayField(anchor)
useListAddress({ dag: { ...anchorField, accepts: (text) => text !== '' && anchorField.accepts(text) }, weekend: flagField(weekend) })

watch([view, anchor, weekend], () => {
  void load()
})

onMounted(() => {
  void Promise.all([
    load(),
    fetchStaff(undefined, leaveSignal).then((list) => { staff.value = list }).catch(() => undefined),
  ])
})
</script>

<template>
  <div class="wo-stack">
    <UiPageHeader title="Planning" />
    <p class="wo-intro">
      Plan werkorders in de agenda: sleep een werkorder naar een tijdstip, of kies hem rechts en tik op een moment. Een afspraak
      die de klant moet bevestigen, kleurt mee.
    </p>

    <div class="wo-tiles">
      <div class="wo-tile">
        <b>{{ counts.period }}</b><span>Werkorders {{ periodLabel }}</span>
      </div>
      <div class="wo-tile">
        <b>{{ counts.confirmed }}</b><span>Bevestigd door de klant</span>
      </div>
      <div class="wo-tile">
        <b>{{ counts.waiting }}</b><span>Wachten op de klant</span>
      </div>
      <div class="wo-tile">
        <b>{{ counts.unsent }}</b><span>Nog niet naar de klant</span>
      </div>
      <div class="wo-tile">
        <b>{{ counts.toPlan }}</b><span>Nog in te plannen</span>
      </div>
    </div>

    <div class="pl-toolbar">
      <div class="pl-toolbar__nav">
        <ChoiceSwitch
          label="Weergave"
          :options="VIEWS"
          :model-value="view"
          @update:model-value="setView"
        />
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
        <div class="pl-date">
          <UiInput
            :model-value="anchor"
            type="date"
            aria-label="Ga naar datum"
            @update:model-value="setDate"
          />
        </div>
        <div class="pl-who">
          <UiSelect
            :model-value="staffFilter"
            :options="staffOptions"
            aria-label="Uitvoerder"
            @update:model-value="setWho"
          />
        </div>
        <label
          v-if="view === 'week'"
          class="wo-plain"
        ><input
          v-model="weekend"
          type="checkbox"
        > Weekend</label>
        <UiButton @click="exportExcel">
          Exporteer naar Excel
        </UiButton>
        <RouterLink
          :to="{ name: 'workorders' }"
          class="pl-link"
        >
          Werkorders
        </RouterLink>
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
      <div
        class="pl-calendar"
        :aria-busy="loading ? 'true' : undefined"
      >
        <div
          v-if="view !== 'maand'"
          class="pg"
          :style="{ '--cols': String(Math.max(1, columns.length)) }"
        >
          <div class="pg-row pg-head">
            <div class="pg-label" />
            <div
              v-for="column in columns"
              :key="column.key"
              class="pg-cell pg-colhead"
              :class="{ 'pg-today': column.day === todayDate && view === 'week' }"
            >
              <button
                v-if="view === 'week'"
                type="button"
                class="pl-day__head"
                @click="openDay(column.day)"
              >
                {{ column.name }}
              </button>
              <template v-else>
                {{ column.name }}
              </template>
            </div>
          </div>
          <p
            v-if="columns.length === 0"
            class="wo-sub pg-empty"
          >
            Geen uitvoerders om te tonen.
          </p>
          <div class="pg-row pg-notime">
            <div class="pg-label">
              Geen tijd
            </div>
            <div
              v-for="column in columns"
              :key="column.key"
              class="pg-cell"
              @dragover.prevent
              @drop.prevent="onDropNoTime($event, column)"
              @click="onTapNoTime(column)"
            >
              <RouterLink
                v-for="item in withoutTime(column)"
                :key="item.id"
                :to="{ name: 'workorder', params: { id: item.id } }"
                class="pg-chip"
                :style="{ borderLeftColor: colorOf(item.assignee_id) }"
                :draggable="can('planning.bewerken')"
                @dragstart="onDragStart($event, item.id, column.day)"
                @click.stop
              >
                {{ item.number }} · {{ item.title || 'Zonder omschrijving' }}
              </RouterLink>
            </div>
          </div>
          <div class="pg-row pg-body">
            <div
              class="pg-label pg-times"
              :style="{ height: gridHeight }"
            >
              <span
                v-for="hour in hours"
                :key="hour"
                :style="{ top: `${String(toPixels(hour, range.start))}px` }"
              >{{ toTime(hour) }}</span>
            </div>
            <div
              v-for="column in columns"
              :key="column.key"
              class="pg-cell pg-col"
              :class="{ 'pg-today': column.day === todayDate && view === 'week', 'pg-pick': picked !== null }"
              :style="{ height: gridHeight }"
              role="group"
              :aria-label="column.name"
              @dragover.prevent
              @drop.prevent="onDropSlot($event, column)"
              @click="onTapSlot($event, column)"
            >
              <div
                v-for="hour in hours"
                :key="hour"
                class="pg-line"
                :style="{ top: `${String(toPixels(hour, range.start))}px` }"
              />
              <div
                v-if="column.day === todayDate && nowMinutes >= range.start && nowMinutes < range.end"
                class="pg-now"
                :style="{ top: `${String(toPixels(nowMinutes, range.start))}px` }"
              />
              <RouterLink
                v-for="block in blocksOf(column)"
                :key="block.workOrder.id"
                :to="{ name: 'workorder', params: { id: block.workOrder.id } }"
                class="pg-block"
                :class="{ 'pg-block--done': block.workOrder.status === 'gereed' }"
                :style="blockStyle(block)"
                :draggable="can('planning.bewerken')"
                @dragstart="onDragStart($event, block.workOrder.id, column.day)"
                @click.stop
              >
                <span class="pg-block__time">
                  <i
                    v-if="showPill(block.workOrder)"
                    class="pg-dot"
                    :style="{ background: DOT[block.workOrder.appointment_state ?? ''] ?? '#6b7a86' }"
                  />{{ time(block.workOrder) }}
                </span>
                <span class="wo-name">{{ block.workOrder.number }} · {{ block.workOrder.title || 'Zonder omschrijving' }}</span>
                <span
                  v-if="block.workOrder.customer_name"
                  class="wo-sub"
                >{{ block.workOrder.customer_name }}</span>
              </RouterLink>
            </div>
          </div>
        </div>

        <div
          v-else
          class="pl-grid pl-grid--month"
        >
          <section
            v-for="day in days"
            :key="day"
            class="pl-day"
            :class="{ 'pl-day--today': day === todayDate, 'pl-day--other': day.slice(0, 7) !== anchor.slice(0, 7) }"
            :aria-label="label(day, longFormat)"
            @dragover.prevent
            @drop.prevent="onDropDay($event, day)"
            @click="onTapDay(day)"
          >
            <button
              type="button"
              class="pl-day__head"
              @click.stop="openDay(day)"
            >
              {{ label(day, headFormat) }}
            </button>
            <RouterLink
              v-for="item in (byDay.get(day) ?? []).slice(0, 4)"
              :key="item.id"
              :to="{ name: 'workorder', params: { id: item.id } }"
              class="pl-card pl-card--compact"
              :class="{ 'pl-card--done': item.status === 'gereed' }"
              :style="{ borderLeftColor: colorOf(item.assignee_id) }"
              :draggable="can('planning.bewerken')"
              @dragstart="onDragStart($event, item.id, day)"
              @click.stop
            >
              <span class="wo-name">
                <i
                  v-if="showPill(item)"
                  class="pg-dot"
                  :style="{ background: DOT[item.appointment_state ?? ''] ?? '#6b7a86' }"
                />{{ item.start_time ?? '' }} {{ item.number }}
              </span>
            </RouterLink>
            <button
              v-if="(byDay.get(day) ?? []).length > 4"
              type="button"
              class="pl-day__head"
              @click.stop="openDay(day)"
            >
              +{{ (byDay.get(day) ?? []).length - 4 }} meer
            </button>
          </section>
        </div>

        <ul class="pl-legend">
          <li
            v-for="(text, state) in { wacht: APPOINTMENT_LABELS.wacht ?? 'Wacht op klant', bevestigd: APPOINTMENT_LABELS.bevestigd ?? 'Bevestigd', ander_moment: APPOINTMENT_LABELS.ander_moment ?? 'Ander moment' }"
            :key="state"
          >
            <i
              class="pg-dot"
              :style="{ background: DOT[state] }"
            />{{ text }}
          </li>
        </ul>
      </div>

      <aside class="pl-side">
        <section
          v-if="anotherMoment.length > 0"
          class="pl-panel pl-panel--alert"
        >
          <h3>Klant vraagt ander moment</h3>
          <ul>
            <li
              v-for="item in anotherMoment"
              :key="item.id"
            >
              <RouterLink
                :to="{ name: 'workorder', params: { id: item.id } }"
                class="wo-name"
              >
                {{ item.number }} · {{ item.customer_name ?? item.title }}
              </RouterLink>
              <q
                v-if="item.appointment_reason"
                class="wo-sub"
              >{{ item.appointment_reason }}</q>
            </li>
          </ul>
        </section>
        <section class="pl-panel">
          <h3>In te plannen</h3>
          <p
            v-if="unplanned.length === 0"
            class="wo-sub"
          >
            Alles is ingepland.
          </p>
          <ul v-else>
            <li
              v-for="item in unplanned"
              :key="item.id"
              class="pl-item"
              :class="{ 'pl-item--picked': picked === item.id }"
              :draggable="can('planning.bewerken')"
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
              <UiButton
                v-if="can('planning.bewerken')"
                :aria-pressed="picked === item.id"
                @click="picked = picked === item.id ? null : item.id"
              >
                {{ picked === item.id ? 'Tik op een moment…' : 'Kies' }}
              </UiButton>
            </li>
          </ul>
        </section>
      </aside>
    </div>
  </div>
</template>
