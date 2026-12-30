<script setup lang="ts">
import { computed } from 'vue'

import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import WerkorderAfspraak from './WerkorderAfspraak.vue'
import { RouterLink } from 'vue-router'
import { can } from '@/session'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Planning of the work order: dates, times and who does it. To read, with the form after Bewerken; a new work order starts with the form. */
const { canPlan, cancelEdit, editing, fill, form, isNew, save, saveTyped, saving, staff, staffOptions, workOrder } = useWorkOrderEditorContext()

const dayFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
const day = computed(() => {
  const text = form.plannedDate === '' ? '' : dayFormat.format(new Date(`${form.plannedDate}T00:00:00Z`))
  return text.charAt(0).toUpperCase() + text.slice(1)
})
/** "08:00 tot 12:00, 1 werkdag". */
const times = computed(() => {
  const hours = [form.startTime === '' ? '' : `${form.endTime === '' ? 'vanaf ' : ''}${form.startTime}`, form.endTime === '' ? '' : `tot ${form.endTime}`].filter((part) => part !== '').join(' ')
  return [hours, form.days === '1' ? '1 werkdag' : `${form.days} werkdagen`].filter((part) => part !== '').join(', ')
})
const assignee = computed(() => {
  if (form.assigneeId === '') return ''
  const listed = staff.value.find((member) => member.id === form.assigneeId)?.name
  return listed ?? (workOrder.value?.assignee_id === form.assigneeId ? workOrder.value.assignee_name : null) ?? 'Onbekend'
})
</script>

<template>
  <UiCard
    id="planning"
    title="Planning"
  >
    <template v-if="!isNew && !editing.planning">
      <div class="wo-read">
        <p>
          <strong v-if="day">{{ day }}</strong>
          <strong
            v-else
            class="wo-read__open"
          >Nog geen datum</strong>
        </p>
        <p>{{ times }}</p>
        <p>
          Uitvoerder:
          <template v-if="assignee">
            {{ assignee }}
          </template>
          <strong
            v-else
            class="wo-read__open"
          >nog niemand</strong>
        </p>
        <p v-if="form.crew">
          Ploeg: {{ form.crew }}
        </p>
      </div>
      <div
        v-if="can('werkorders.bewerken')"
        class="wo-actions"
      >
        <UiButton
          aria-label="Planning bewerken"
          @click="editing.planning = true"
        >
          Bewerken
        </UiButton>
      </div>
    </template>
    <div
      v-else
      class="wo-fields"
    >
      <UiField
        v-if="!isNew"
        v-slot="{ id: fieldId, describedBy, invalid }"
        label="Titel"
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
          :status="canPlan ? undefined : 'Inplannen vraagt het recht Planning.'"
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
      <div
        v-if="!isNew"
        class="wo-actions"
      >
        <UiButton
          variant="primary"
          :busy="saving.busy.value"
          @click="save"
        >
          Opslaan
        </UiButton>
        <UiButton
          :disabled="saving.busy.value"
          @click="cancelEdit('planning')"
        >
          Annuleren
        </UiButton>
      </div>
    </div>
    <p
      v-if="workOrder && (workOrder.quote_id || workOrder.web_order_id || workOrder.plan_id)"
      class="wo-sub"
    >
      <template v-if="workOrder.quote_id">
        Uit offerte <RouterLink :to="{ name: 'quote', params: { id: workOrder.quote_id } }">
          {{ workOrder.quote_number }}
        </RouterLink>
      </template>
      <template v-if="workOrder.web_order_id">
        {{ workOrder.quote_id ? '· uit' : 'Uit' }} bestelling <RouterLink
          v-if="can('verkooporders.inzien')"
          :to="{ name: 'order', params: { id: workOrder.web_order_id } }"
        >
          {{ workOrder.web_order_number }}
        </RouterLink>
        <template v-else>
          {{ workOrder.web_order_number }}
        </template>
        <template v-if="!workOrder.order_material">
          (de bestelling levert en factureert het materiaal zelf)
        </template>
      </template>
      <template v-if="workOrder.plan_id">
        · plan {{ workOrder.plan_title }}
      </template>
    </p>
    <UiEditArea
      v-if="workOrder"
      right="werkorders.bewerken"
    >
      <WerkorderAfspraak
        class="wo-appt"
        :work-order="workOrder"
        :can-plan="canPlan"
        :save-typed="saveTyped"
        @updated="fill"
      />
    </UiEditArea>
  </UiCard>
</template>
