<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchOrder, formatDate, STATUS_LABELS, type Order } from '@/api/purchasing'
import PurchaseLogbookList from '@/components/purchasing/PurchaseLogbookList.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { can, moduleOn } from '@/session'
import { statusTone } from '@/views/inkoop/order-status'
import OrderPhotosCard from '@/views/orderpick/OrderPhotosCard.vue'

import { usePwaActions } from '../in-pwa'

import {
  DATE_FIELDS,
  DATE_LABELS,
  fetchTimeline,
  isActive,
  MILESTONE_FIELDS,
  MILESTONES,
  reachMilestone,
  updateDates,
  type DateField,
  type Milestone,
  type Timeline,
} from '@/api/order-timeline'
import UiEditArea from '@/components/ui/UiEditArea.vue'

/*
 * One purchase order in the mobile app (Melding: TAK-0036, screen proposal 2): the status buttons Bevestigd, Gereed
 * and Verzonden (one tap sets today), the dates of the order with "Nieuwe datum van leverancier", photos of the
 * packing slip, the CMR and damage, and the logbook in which every change keeps the old date.
 */
const props = defineProps<{ id: string }>()

const MILESTONE_LABELS: Record<Milestone, string> = { bevestigd: 'Bevestigd', gereed: 'Gereed', verzonden: 'Verzonden' }
const FIELD_OPTIONS = DATE_FIELDS.map((field) => ({ value: field, label: DATE_LABELS[field] }))

const allowed = computed(() => can('mobiel.inkoop') && moduleOn('voorraad'))
const order = ref<Order | null>(null)
const timeline = ref<Timeline | null>(null)
const failure = ref('')
const actionError = ref('')
const busy = ref<string>('')
const editing = ref(false)
const field = ref<string>('expected_on')
const day = ref('')
const note = ref('')

const active = computed(() => timeline.value !== null && isActive(timeline.value.status))
const reached = computed(() => {
  const current = timeline.value?.milestone ?? null
  return current === null ? -1 : MILESTONES.indexOf(current)
})

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

async function load(): Promise<void> {
  try {
    const [loadedOrder, loadedTimeline] = await Promise.all([fetchOrder(props.id), fetchTimeline(props.id)])
    order.value = loadedOrder
    timeline.value = loadedTimeline
    failure.value = ''
  } catch (error) {
    failure.value = errorText(error)
  }
}

/** One tap on a status button: its date becomes today (the server decides "today" in Europe/Amsterdam). */
async function press(milestone: Milestone): Promise<void> {
  busy.value = milestone
  actionError.value = ''
  try {
    timeline.value = await reachMilestone(props.id, milestone)
  } catch (error) {
    actionError.value = errorText(error)
  }
  busy.value = ''
}

/** Opens the form for a new date from the supplier, filled with the current value of the chosen date. */
function startEdit(): void {
  editing.value = true
  day.value = timeline.value?.dates[field.value as DateField] ?? ''
  note.value = ''
}

// Main actions in the bar above the tab bar, within thumb reach.
usePwaActions(() => order.value !== null && active.value && !editing.value
  ? [
      { label: 'Gesprek', to: { name: 'pwa-conversation', query: { order: order.value.id } } },
      { label: 'Nieuwe datum', primary: true, run: startEdit },
    ]
  : [])

function onFieldChange(value: string): void {
  field.value = value
  day.value = timeline.value?.dates[value as DateField] ?? ''
}

async function saveDate(): Promise<void> {
  busy.value = 'dates'
  actionError.value = ''
  try {
    timeline.value = await updateDates(props.id, { [field.value]: day.value === '' ? null : day.value }, note.value.trim())
    editing.value = false
  } catch (error) {
    actionError.value = errorText(error)
  }
  busy.value = ''
}

/** Reloads the logbook after a photo was added, so its line shows. */
async function reloadTimeline(): Promise<void> {
  try {
    timeline.value = await fetchTimeline(props.id)
  } catch (error) {
    actionError.value = errorText(error)
  }
}

onMounted(() => {
  if (allowed.value) void load()
})
</script>

<template>
  <div class="pwa-page">
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot inkoop in de mobiele app.
    </UiAlert>
    <UiAlert
      v-else-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <p
      v-else-if="!order || !timeline"
      aria-busy="true"
    >
      Laden…
    </p>
    <template v-else>
      <div class="pwa-head">
        <div class="pwa-head-main">
          <h1 class="pwa-title">
            {{ order.number }}
          </h1>
          <p class="pwa-muted">
            {{ order.supplier.name }}
          </p>
        </div>
        <UiPill :tone="statusTone(timeline.status)">
          {{ STATUS_LABELS[timeline.status] }}
        </UiPill>
      </div>
      <UiAlert
        v-if="actionError"
        tone="error"
      >
        {{ actionError }}
      </UiAlert>
      <UiAlert
        v-if="!active"
        tone="info"
      >
        Statusknoppen en datums zijn er alleen voor een besteld order dat nog niet helemaal binnen is.
      </UiAlert>

      <UiEditArea right="inkoop.bewerken" note>
        <UiCard title="Status">
          <div
            class="pwa-status"
            role="group"
            aria-label="Status"
          >
            <button
              v-for="(milestone, index) in MILESTONES"
              :key="milestone"
              type="button"
              class="pwa-status-button"
              :class="{ 'is-reached': index <= reached }"
              :aria-pressed="index <= reached"
              :disabled="!active || busy !== ''"
              @click="press(milestone)"
            >
              <strong>{{ MILESTONE_LABELS[milestone] }}</strong>
              <span>{{ formatDate(timeline.dates[MILESTONE_FIELDS[milestone]]) }}</span>
            </button>
          </div>
        </UiCard>
      </UiEditArea>

      <UiEditArea right="inkoop.bewerken">
        <UiCard
          title="Datums"
          start-open
        >
          <dl class="pwa-details">
            <template
              v-for="dateField in DATE_FIELDS"
              :key="dateField"
            >
              <dt>{{ DATE_LABELS[dateField] }}</dt>
              <dd>{{ formatDate(timeline.dates[dateField]) }}</dd>
            </template>
          </dl>
          <form
            v-if="editing"
            class="pwa-form"
            @submit.prevent="saveDate"
          >
            <UiField
              v-slot="{ id: fieldId }"
              label="Welke datum"
            >
              <UiSelect
                :id="fieldId"
                :model-value="field"
                :options="FIELD_OPTIONS"
                @update:model-value="onFieldChange"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Nieuwe datum"
              hint="Leeg laten wist de datum."
            >
              <UiInput
                :id="fieldId"
                v-model="day"
                :described-by="describedBy"
                type="date"
              />
            </UiField>
            <UiField
              v-slot="{ id: fieldId, describedBy }"
              label="Opmerking"
              hint="Bijvoorbeeld wat de leverancier zei."
            >
              <UiTextarea
                :id="fieldId"
                v-model="note"
                :described-by="describedBy"
                :maxlength="500"
                :rows="3"
              />
            </UiField>
            <div class="pwa-actions">
              <UiButton
                type="submit"
                variant="primary"
                :busy="busy === 'dates'"
              >
                Opslaan
              </UiButton>
              <UiButton @click="editing = false">
                Annuleren
              </UiButton>
            </div>
          </form>
        </UiCard>
      </UiEditArea>

      <UiEditArea right="inkoop.bewerken">
        <OrderPhotosCard
          :order-id="order.id"
          base="order"
          @added="reloadTimeline"
        />
      </UiEditArea>

      <UiCard
        title="Logboek"
        start-open
      >
        <PurchaseLogbookList
          :events="timeline.events"
          :order-id="order.id"
        />
      </UiCard>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

/* Title and supplier left, the status pill right; the pill drops below on a narrow phone. */
.pwa-head {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  align-items: flex-start;
  justify-content: space-between;
}

.pwa-head-main {
  min-width: 0;
}

.pwa-head-main p {
  margin: 0;
  overflow-wrap: anywhere;
}

.pwa-status {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
}

.pwa-status-button {
  display: flex;
  flex-direction: column;
  gap: 4px;
  align-items: center;
  justify-content: center;
  min-height: 72px;
  padding: 8px 4px;
  font: inherit;
  color: var(--color-text);
  background: var(--color-surface);
  border: 2px solid var(--color-border-strong);
  border-radius: 8px;
  cursor: pointer;
}

.pwa-status-button span {
  font-size: 13px;
}

.pwa-status-button.is-reached {
  color: var(--color-inverse-text);
  background: var(--color-inverse-bg);
  border-color: var(--color-inverse-bg);
}

.pwa-status-button:disabled {
  cursor: default;
  opacity: 0.6;
}

.pwa-details {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 8px 16px;
  margin: 0 0 12px;
}

.pwa-details dt {
  color: var(--color-text-muted);
}

.pwa-details dd {
  margin: 0;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.pwa-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
