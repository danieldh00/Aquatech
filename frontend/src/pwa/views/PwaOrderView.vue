<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { ORDER_PHOTO_KINDS, orderPhotoUrl } from '@/api/order-photos'
import { fetchOrder, formatDate, STATUS_LABELS, type Order } from '@/api/purchasing'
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

import { TOPIC_LABELS } from '../conversation-text'

import {
  DATE_FIELDS,
  DATE_LABELS,
  fetchTimeline,
  isActive,
  MILESTONE_FIELDS,
  MILESTONES,
  reachMilestone,
  updateDates,
  type DateChange,
  type DateField,
  type Milestone,
  type Timeline,
} from '../api/timeline'

/*
 * One purchase order in the mobile app (Melding: TAK-0036, screen proposal 2): the status buttons Bevestigd, Gereed
 * and Verzonden (one tap sets today), the dates of the order with "Nieuwe datum van leverancier", photos of the
 * packing slip, the CMR and damage, and the logbook in which every change keeps the old date.
 */
const props = defineProps<{ id: string }>()

const MILESTONE_LABELS: Record<Milestone, string> = { bevestigd: 'Bevestigd', gereed: 'Gereed', verzonden: 'Verzonden' }
const FIELD_OPTIONS = DATE_FIELDS.map((field) => ({ value: field, label: DATE_LABELS[field] }))
const timeFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })

const allowed = computed(() => can('pwa.inkoop') && moduleOn('voorraad'))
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

const CHANNEL_LABELS: Record<string, string> = { whatsapp: 'WhatsApp', plakken: 'geplakt', handmatig: 'getypt' }

/** Reloads the logbook after a photo was added, so its line shows. */
async function reloadTimeline(): Promise<void> {
  try {
    timeline.value = await fetchTimeline(props.id)
  } catch (error) {
    actionError.value = errorText(error)
  }
}

/** The heading of a conversation or photo line: "Gesprek · Nieuwe datum · WhatsApp", "Foto · Schade"; empty for other lines. */
function conversationTitle(event: Timeline['events'][number]): string {
  if (event.kind === 'foto') return `Foto · ${(ORDER_PHOTO_KINDS as Record<string, string>)[event.topic] ?? event.topic}`
  if (event.kind !== 'gesprek') return ''
  const topic = (TOPIC_LABELS as Record<string, string>)[event.topic] ?? ''
  return ['Gesprek', topic, CHANNEL_LABELS[event.channel] ?? ''].filter((part) => part !== '').join(' · ')
}

/** "Aankomst: 18 dec 2026 (was 12 dec 2026)". */
function changeText(change: DateChange): string {
  const label = (DATE_LABELS as Record<string, string>)[change.field] ?? change.field
  const was = change.from === null ? '' : ` (was ${formatDate(change.from)})`
  return `${label}: ${change.to === null ? 'leeg' : formatDate(change.to)}${was}`
}

onMounted(() => {
  if (allowed.value) void load()
})
</script>

<template>
  <div class="pwa-page">
    <RouterLink
      class="pwa-back"
      :to="{ name: 'pwa-orders' }"
    >
      ← Inkooporders
    </RouterLink>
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
    <template v-else-if="order && timeline">
      <header class="pwa-head">
        <h1>{{ order.number }}</h1>
        <p>{{ order.supplier.name }}</p>
        <UiPill :tone="statusTone(timeline.status)">
          {{ STATUS_LABELS[timeline.status] }}
        </UiPill>
      </header>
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

      <section
        class="pwa-status"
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
      </section>

      <UiCard
        title="Datums"
        start-open
      >
        <dl class="pwa-dates">
          <template
            v-for="dateField in DATE_FIELDS"
            :key="dateField"
          >
            <dt>{{ DATE_LABELS[dateField] }}</dt>
            <dd>{{ formatDate(timeline.dates[dateField]) }}</dd>
          </template>
        </dl>
        <UiButton
          v-if="active && !editing"
          variant="primary"
          @click="startEdit"
        >
          Nieuwe datum van leverancier
        </UiButton>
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
            v-slot="{ id: fieldId }"
            label="Nieuwe datum"
            hint="Leeg laten wist de datum."
          >
            <UiInput
              :id="fieldId"
              v-model="day"
              type="date"
            />
          </UiField>
          <UiField
            v-slot="{ id: fieldId }"
            label="Opmerking"
            hint="Bijvoorbeeld wat de leverancier zei."
          >
            <UiTextarea
              :id="fieldId"
              v-model="note"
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

      <RouterLink
        v-if="active"
        class="pwa-conversation"
        :to="{ name: 'pwa-conversation', query: { order: order.id } }"
      >
        + Gesprek vastleggen
      </RouterLink>

      <OrderPhotosCard
        :order-id="order.id"
        base="order"
        @added="reloadTimeline"
      />

      <UiCard
        title="Logboek"
        start-open
      >
        <p
          v-if="timeline.events.length === 0"
          class="pwa-muted"
        >
          Nog niets vastgelegd.
        </p>
        <ol
          v-else
          class="pwa-log"
        >
          <li
            v-for="event in timeline.events"
            :key="event.id"
          >
            <span class="pwa-muted">{{ timeFormat.format(new Date(event.occurred_at)) }}<template v-if="event.by"> · {{ event.by }}</template></span>
            <strong v-if="conversationTitle(event)">{{ conversationTitle(event) }}</strong>
            <span v-if="event.body">{{ event.body }}</span>
            <a
              v-if="event.photo_id"
              class="pwa-log-photo"
              :href="orderPhotoUrl('order', props.id, event.photo_id, false)"
              target="_blank"
              rel="noopener"
            ><img
              :src="orderPhotoUrl('order', props.id, event.photo_id, true)"
              :alt="conversationTitle(event)"
              loading="lazy"
            ></a>
            <span
              v-for="change in event.changes"
              :key="change.field"
            >{{ changeText(change) }}</span>
          </li>
        </ol>
      </UiCard>

      <a
        class="pwa-back"
        :href="`/app/inkooporders/${encodeURIComponent(order.id)}`"
      >Openen in het volledige scherm</a>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.pwa-back {
  display: inline-flex;
  align-items: center;
  min-height: 44px;
  color: var(--color-accent);
}

.pwa-head h1 {
  margin: 0;
  font-size: 20px;
}

.pwa-head p {
  margin: 2px 0 6px;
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

.pwa-dates {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 6px 16px;
  margin: 0 0 12px;
}

.pwa-dates dt {
  color: var(--color-text-muted);
}

.pwa-dates dd {
  margin: 0;
  font-weight: 600;
}

.pwa-form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.pwa-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.pwa-log {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.pwa-log li {
  display: flex;
  flex-direction: column;
  gap: 2px;
  overflow-wrap: anywhere;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--color-border);
}

.pwa-log li:last-child {
  padding-bottom: 0;
  border-bottom: 0;
}

.pwa-log-photo img {
  display: block;
  width: 96px;
  height: 96px;
  margin-top: 4px;
  object-fit: cover;
  border: 1px solid var(--color-border);
  border-radius: 6px;
}

.pwa-conversation {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 48px;
  font-weight: 600;
  color: var(--color-accent);
  text-decoration: none;
  border: 1px dashed var(--color-border-strong);
  border-radius: 8px;
}

.pwa-muted {
  margin: 0;
  font-size: 13px;
  color: var(--color-text-muted);
}
</style>
