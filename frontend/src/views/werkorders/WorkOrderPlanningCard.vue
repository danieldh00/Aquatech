<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import WerkorderAfspraak from './WerkorderAfspraak.vue'
import { RouterLink } from 'vue-router'
import { can } from '@/session'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Planning of the work order: dates, times, executors and status. */
const { canPlan, fill, form, isNew, saveTyped, saving, staffOptions, workOrder } = useWorkOrderEditorContext()
</script>

<template>
  <UiCard title="Planning">
    <div class="wo-fields">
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
      <div
        v-if="workOrder"
        class="wo-progress"
      >
        <span
          class="wo-bar wo-bar--wide"
          :title="`${workOrder.progress.done} van ${workOrder.progress.steps} stappen klaar`"
        ><span :style="{ width: `${workOrder.progress.pct}%` }" /></span>
        <span class="wo-sub">{{ workOrder.progress.done }} van {{ workOrder.progress.steps }} stappen klaar</span>
      </div>
      <WerkorderAfspraak
        v-if="workOrder"
        class="wo-appt"
        :work-order="workOrder"
        :can-plan="canPlan"
        :save-typed="saveTyped"
        @updated="fill"
      />
    </div>
  </UiCard>
</template>
