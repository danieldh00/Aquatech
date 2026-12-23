<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchStaff, fetchWorkOrders, scheduleWorkOrder, workDays, type StaffMember, type WorkOrderItem } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { can, moduleOn } from '@/session'

import { addDays, dayLabel, todayIso, weekStart } from '../dates'
import { usePwaActions } from '../in-pwa'
import PwaMaybeLink from '../PwaMaybeLink.vue'
import { screenAllowed } from '../pwa-screens'

/*
 * Planning in the mobile app (Melding: TAK-0036): the work orders of a day or a week, per day, with time, customer,
 * address and who does it. Everyone with the part sees it; only the right Planning (beheerder, planner) may move a work
 * order or plan one from "In te plannen". The API checks the same rights. A tap opens the werkbon when that part is on.
 */
const allowed = computed(() => screenAllowed('/planning', can, moduleOn))
const mayPlan = computed(() => can('planning.bewerken'))
const mayOpen = computed(() => screenAllowed('/werkbonnen', can, moduleOn))

const mode = ref<'dag' | 'week'>('dag')
const anchor = ref(todayIso())
const orders = ref<WorkOrderItem[]>([])
const unplanned = ref<WorkOrderItem[]>([])
const loaded = ref(false)
const failure = ref('')

const from = computed(() => (mode.value === 'dag' ? anchor.value : weekStart(anchor.value)))
const to = computed(() => (mode.value === 'dag' ? anchor.value : addDays(from.value, 6)))

/**
 * The days of the period with their work orders, each on its first work day in the period. The API also answers with orders
 * that started up to 30 days earlier, because they may take several days; one that is over does not show.
 */
const days = computed(() => {
  const list: { date: string; items: WorkOrderItem[] }[] = []
  for (let date = from.value; date <= to.value; date = addDays(date, 1)) list.push({ date, items: [] })
  for (const order of orders.value) {
    if (order.status === 'geannuleerd' || order.planned_date === null) continue
    const date = workDays(order.planned_date, order.days).find((day) => day >= from.value)
    list.find((day) => day.date === date)?.items.push(order)
  }
  for (const day of list) day.items.sort((left, right) => (left.start_time ?? '99').localeCompare(right.start_time ?? '99'))
  // A week without work on Saturday and Sunday leaves those days out.
  return list.filter((day, index) => mode.value === 'dag' || index < 5 || day.items.length > 0)
})

// Only the answer of the newest request counts, so quick browsing never shows the work of another day.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  try {
    const [page, open] = await Promise.all([
      fetchWorkOrders({ from: from.value, to: to.value, perPage: 500 }),
      mayPlan.value ? fetchWorkOrders({ unplanned: true, perPage: 100 }) : Promise.resolve(null),
    ])
    if (current !== requestNumber) return
    orders.value = page.data
    unplanned.value = open?.data ?? []
    failure.value = ''
  } catch (error) {
    if (current !== requestNumber) return
    failure.value = error instanceof ApiError ? error.userMessage : 'De planning kon niet worden geladen.'
  }
  loaded.value = true
}

watch([from, to], () => void load())

function move(days: number): void {
  anchor.value = addDays(anchor.value, mode.value === 'dag' ? days : days * 7)
}

/** "08:00–12:00", "vanaf 08:00" or "Hele dag". */
function timeOf(order: WorkOrderItem): string {
  if (order.start_time !== null && order.end_time !== null) return `${order.start_time}–${order.end_time}`
  if (order.start_time !== null) return `vanaf ${order.start_time}`
  return 'Hele dag'
}

// Moving or planning one work order (right Planning only).
const editing = ref<string | null>(null)
const form = ref({ date: '', start: '', end: '', assignee: '' })
const staff = ref<StaffMember[]>([])
const saving = ref(false)
const formError = ref('')
const staffOptions = computed(() => [{ value: '', label: 'Niemand' }, ...staff.value.map((member) => ({ value: member.id, label: member.name }))])

async function edit(order: WorkOrderItem): Promise<void> {
  editing.value = order.id
  formError.value = ''
  form.value = { date: order.planned_date ?? anchor.value, start: order.start_time ?? '', end: order.end_time ?? '', assignee: order.assignee_id ?? '' }
  if (staff.value.length === 0) staff.value = await fetchStaff().catch(() => [])
}

async function save(order: WorkOrderItem, unplan = false): Promise<void> {
  saving.value = true
  formError.value = ''
  try {
    await scheduleWorkOrder(order.id, {
      planned_date: unplan ? null : form.value.date || null,
      start_time: form.value.start || null,
      end_time: form.value.end || null,
      assignee_id: form.value.assignee || null,
    })
    editing.value = null
    await load()
  } catch (error) {
    formError.value = error instanceof ApiError ? error.userMessage : 'Opslaan is niet gelukt.'
  }
  saving.value = false
}

usePwaActions(() => [
  { label: 'Vorige', run: () => { move(-1) } },
  { label: 'Vandaag', disabled: anchor.value === todayIso(), run: () => { anchor.value = todayIso() } },
  { label: 'Volgende', run: () => { move(1) } },
  { label: mode.value === 'dag' ? 'Week' : 'Dag', primary: true, run: () => { mode.value = mode.value === 'dag' ? 'week' : 'dag' } },
])

onMounted(() => {
  if (allowed.value) void load()
})
</script>

<template>
  <div class="pwa-planning">
    <h1 class="pwa-title">
      Planning
    </h1>
    <p class="pwa-muted">
      {{ mode === 'dag' ? dayLabel(from) : `Week van ${dayLabel(from)}` }}
    </p>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot de planning in de mobiele app.
    </UiAlert>
    <UiAlert
      v-else-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <p
      v-else-if="!loaded"
      aria-busy="true"
    >
      Laden…
    </p>
    <template v-else>
      <section
        v-for="day in days"
        :key="day.date"
        :aria-label="dayLabel(day.date)"
      >
        <h2
          v-if="mode === 'week'"
          class="pwa-subtitle"
        >
          {{ dayLabel(day.date) }}
        </h2>
        <UiCard v-if="day.items.length === 0">
          <UiEmpty>Niets gepland.</UiEmpty>
        </UiCard>
        <ul
          v-else
          class="pwa-items"
        >
          <li
            v-for="order in day.items"
            :key="order.id"
            class="pwa-plan"
          >
            <PwaMaybeLink
              class="pwa-item"
              :to="mayOpen ? `/werkbonnen/${order.id}` : null"
            >
              <span class="pwa-item-main">
                <strong>{{ timeOf(order) }} · {{ order.customer_name ?? order.title }}</strong>
                <span>{{ order.title }}</span>
                <span
                  v-if="order.address"
                  class="pwa-muted"
                >{{ order.address }}</span>
              </span>
              <span class="pwa-item-side">
                <span>{{ order.assignee_name ?? 'Niemand' }}</span>
                <span class="pwa-muted">{{ order.number }}<template v-if="order.days > 1"> · {{ order.days }} dagen</template></span>
              </span>
            </PwaMaybeLink>
            <button
              v-if="mayPlan && editing !== order.id"
              type="button"
              class="pwa-plan-move"
              @click="edit(order)"
            >
              Verzetten
            </button>
            <form
              v-if="editing === order.id"
              class="pwa-form pwa-plan-form"
              @submit.prevent="save(order)"
            >
              <UiField
                v-slot="field"
                label="Datum"
              >
                <UiInput
                  v-bind="field"
                  v-model="form.date"
                  type="date"
                />
              </UiField>
              <div class="pwa-row2">
                <UiField
                  v-slot="field"
                  label="Van"
                >
                  <UiInput
                    v-bind="field"
                    v-model="form.start"
                    type="time"
                  />
                </UiField>
                <UiField
                  v-slot="field"
                  label="Tot"
                >
                  <UiInput
                    v-bind="field"
                    v-model="form.end"
                    type="time"
                  />
                </UiField>
              </div>
              <UiField
                v-slot="field"
                label="Wie"
              >
                <UiSelect
                  v-bind="field"
                  v-model="form.assignee"
                  :options="staffOptions"
                />
              </UiField>
              <UiAlert
                v-if="formError"
                tone="error"
              >
                {{ formError }}
              </UiAlert>
              <div class="pwa-plan-buttons">
                <UiButton
                  variant="primary"
                  type="submit"
                  :busy="saving"
                >
                  Opslaan
                </UiButton>
                <UiButton
                  v-if="order.planned_date !== null"
                  :disabled="saving"
                  @click="save(order, true)"
                >
                  Uit planning
                </UiButton>
                <UiButton
                  variant="ghost"
                  @click="editing = null"
                >
                  Annuleren
                </UiButton>
              </div>
            </form>
          </li>
        </ul>
      </section>
      <section
        v-if="mayPlan && unplanned.length > 0"
        aria-labelledby="pwa-unplanned"
      >
        <h2
          id="pwa-unplanned"
          class="pwa-subtitle"
        >
          In te plannen
        </h2>
        <ul class="pwa-items">
          <li
            v-for="order in unplanned"
            :key="order.id"
            class="pwa-plan"
          >
            <div class="pwa-item">
              <span class="pwa-item-main">
                <strong>{{ order.customer_name ?? order.title }}</strong>
                <span>{{ order.title }}</span>
              </span>
              <span class="pwa-item-side pwa-muted">{{ order.number }}</span>
            </div>
            <button
              v-if="editing !== order.id"
              type="button"
              class="pwa-plan-move"
              @click="edit(order)"
            >
              Inplannen
            </button>
            <form
              v-else
              class="pwa-form pwa-plan-form"
              @submit.prevent="save(order)"
            >
              <UiField
                v-slot="field"
                label="Datum"
              >
                <UiInput
                  v-bind="field"
                  v-model="form.date"
                  type="date"
                />
              </UiField>
              <UiField
                v-slot="field"
                label="Wie"
              >
                <UiSelect
                  v-bind="field"
                  v-model="form.assignee"
                  :options="staffOptions"
                />
              </UiField>
              <UiAlert
                v-if="formError"
                tone="error"
              >
                {{ formError }}
              </UiAlert>
              <div class="pwa-plan-buttons">
                <UiButton
                  variant="primary"
                  type="submit"
                  :busy="saving"
                >
                  Inplannen
                </UiButton>
                <UiButton
                  variant="ghost"
                  @click="editing = null"
                >
                  Annuleren
                </UiButton>
              </div>
            </form>
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>

<style scoped>
.pwa-planning {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.pwa-plan {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.pwa-plan-move {
  align-self: flex-end;
  min-height: 36px;
  padding: 0 12px;
  font: inherit;
  font-size: 14px;
  font-weight: 600;
  color: var(--at-navy);
  background: none;
  border: 0;
}

.pwa-plan-form {
  padding: 12px;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 8px;
}

.pwa-plan-buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
