<script setup lang="ts">
import type { PlanEvent } from '@/api/payment-plans'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { formatCents } from '@/utils/money'
import { inputToBp } from '@/utils/number-input'
import { computed } from 'vue'

import { ACCEPTED, freeEvents, MAX_ROWS, newRow, ON_DATE, planProblem, trimEvents, validDays, type RowForm } from './payment-rows'

/** The instalments of a quote or a payment schedule: percentage, moment and what happens around it (Melding: TAK-0402). */
const props = withDefaults(
  defineProps<{
    moments: readonly { key: string; name: string; own: boolean }[]
    /** The amount per instalment, calculated by the server; absent in a schedule. */
    amounts?: readonly number[]
    /** Ids of instalments that are invoiced: their percentage and moment are fixed. */
    fixed?: readonly string[]
    /** A schedule has no date of its own; the date follows on the quote. */
    dates?: boolean
  }>(),
  { amounts: undefined, fixed: () => [], dates: true },
)
const rows = defineModel<RowForm[]>({ required: true })
const emit = defineEmits<{ change: [] }>()

const EVENT_NAMES: Record<PlanEvent['type'], string> = { mail: 'Betaalverzoek automatisch mailen', notice: 'Seintje aan ons vooraf', reminder: 'Herinnering aan de klant' }
const START_DAYS: Record<PlanEvent['type'], string> = { mail: '0', notice: '7', reminder: '7' }

const problem = computed(() => planProblem(rows.value, props.dates))
const ownKeys = computed(() => new Set(props.moments.filter((moment) => moment.own).map((moment) => moment.key)))

/** The choices of a row; a moment that was removed from the settings stays readable. */
function options(row: RowForm): { value: string; label: string }[] {
  const list = props.moments.map((moment) => ({ value: moment.key, label: moment.name }))
  return list.some((option) => option.value === row.moment) ? list : [...list, { value: row.moment, label: `${row.moment} (verwijderd)` }]
}

function isFixed(row: RowForm): boolean {
  return row.id !== null && props.fixed.includes(row.id)
}

function changed(): void {
  emit('change')
}

function changeMoment(row: RowForm): void {
  row.events = row.events.filter((event) => event.auto !== true)
  trimEvents(row, ownKeys.value.has(row.moment))
  // In an own schedule the request at the acceptance mails itself, unless someone removes the event.
  if (!props.dates && row.moment === ACCEPTED && !row.events.some((event) => event.type === 'mail')) row.events.unshift({ type: 'mail', days: START_DAYS.mail, auto: true })
  changed()
}

function addEvent(row: RowForm, select: HTMLSelectElement): void {
  const type = freeEvents(row, ownKeys.value.has(row.moment)).find((candidate) => candidate === select.value)
  select.value = ''
  if (type === undefined) return
  row.events.push({ type, days: START_DAYS[type] })
  changed()
}

function removeEvent(row: RowForm, index: number): void {
  row.events.splice(index, 1)
  changed()
}

function addRow(): void {
  rows.value.push(newRow(rows.value))
  changed()
}

function removeRow(index: number): void {
  rows.value.splice(index, 1)
  changed()
}
</script>

<template>
  <ol class="plan-rows">
    <li
      v-for="(row, index) in rows"
      :key="row.key"
      class="plan-row"
      :aria-label="`Termijn ${index + 1}`"
    >
      <div class="plan-row__main">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Percentage"
          :error="inputToBp(row.percentage) === undefined ? 'Geen geldig getal.' : undefined"
        >
          <UiInput
            :id="id"
            v-model="row.percentage"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
            :disabled="isFixed(row)"
            @update:model-value="changed"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Betaalmoment"
        >
          <UiSelect
            :id="id"
            v-model="row.moment"
            :described-by="describedBy"
            :options="options(row)"
            :disabled="isFixed(row)"
            @update:model-value="changeMoment(row)"
          />
        </UiField>
        <UiField
          v-if="dates && row.moment === ON_DATE"
          v-slot="{ id, describedBy, invalid }"
          label="Datum"
          :error="row.due_on === '' ? 'Kies een datum.' : undefined"
        >
          <UiInput
            :id="id"
            v-model="row.due_on"
            type="date"
            :described-by="describedBy"
            :invalid="invalid"
            :disabled="isFixed(row)"
            @update:model-value="changed"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Omschrijving"
          info="Komt achter het nummer van de termijn op de factuur en in het betaalverzoek. Mag leeg blijven."
        >
          <UiInput
            :id="id"
            v-model="row.description"
            :described-by="describedBy"
            @update:model-value="changed"
          />
        </UiField>
        <p
          v-if="amounts"
          class="plan-row__amount"
        >
          {{ amounts[index] === undefined ? '…' : formatCents(amounts[index]) }}
        </p>
      </div>
      <ul
        v-if="row.events.length > 0"
        class="plan-events"
      >
        <li
          v-for="(event, eventIndex) in row.events"
          :key="event.type"
          class="plan-event"
        >
          <span v-if="event.type === 'mail'">{{ EVENT_NAMES.mail }}</span>
          <label v-else>
            {{ EVENT_NAMES[event.type] }}
            <input
              v-model="event.days"
              class="plan-event__days"
              inputmode="numeric"
              :aria-invalid="validDays(event.days) ? undefined : 'true'"
              @input="changed"
            >
            {{ event.type === 'notice' ? 'dagen ervoor' : 'dagen na de vervaldatum' }}
          </label>
          <UiButton
            variant="secondary"
            :aria-label="`${EVENT_NAMES[event.type]} verwijderen bij termijn ${index + 1}`"
            @click="removeEvent(row, eventIndex)"
          >
            ×
          </UiButton>
        </li>
      </ul>
      <div class="plan-row__actions">
        <select
          v-if="freeEvents(row, ownKeys.has(row.moment)).length > 0"
          class="plan-row__add"
          :aria-label="`Gebeurtenis toevoegen bij termijn ${index + 1}`"
          @change="addEvent(row, $event.target as HTMLSelectElement)"
        >
          <option value="">
            + Gebeurtenis
          </option>
          <option
            v-for="type in freeEvents(row, ownKeys.has(row.moment))"
            :key="type"
            :value="type"
          >
            {{ EVENT_NAMES[type] }}
          </option>
        </select>
        <UiButton
          v-if="!isFixed(row)"
          variant="secondary"
          :aria-label="`Termijn ${index + 1} verwijderen`"
          @click="removeRow(index)"
        >
          Verwijderen
        </UiButton>
      </div>
    </li>
  </ol>
  <p
    v-if="problem && rows.length > 0"
    class="plan-problem"
    role="alert"
  >
    {{ problem }}
  </p>
  <div>
    <UiButton
      v-if="rows.length < MAX_ROWS"
      variant="secondary"
      @click="addRow"
    >
      + Termijn
    </UiButton>
  </div>
</template>

<style scoped>
.plan-rows,
.plan-events {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.plan-events {
  gap: 6px;
}

.plan-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 8px;
  min-width: 0;
  padding: 12px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
}

.plan-row__main {
  display: grid;
  grid-template-columns: 110px repeat(auto-fit, minmax(150px, 1fr));
  gap: 8px 12px;
  align-items: start;
}

.plan-row__amount {
  margin: 0;
  padding-top: 30px;
  font-weight: 600;
  text-align: right;
}

.plan-event,
.plan-row__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.plan-event {
  flex-wrap: nowrap;
}

/* The remove button stays on the right, also without the list of events next to it. */
.plan-row__actions > :last-child {
  margin-left: auto;
}

.plan-row__actions > .plan-row__add:last-child {
  margin-left: 0;
}

.plan-event__days {
  width: 56px;
  padding: 5px 8px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
}

.plan-event__days[aria-invalid='true'] {
  border-color: var(--color-danger);
}

.plan-row__add {
  max-width: 100%;
  padding: 7px 10px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
}

.plan-problem {
  margin: 0;
  color: var(--color-danger);
}

@media (width <= 600px) {
  .plan-row__main {
    grid-template-columns: minmax(0, 1fr);
  }

  .plan-row__amount {
    padding-top: 0;
    text-align: left;
  }
}
</style>
