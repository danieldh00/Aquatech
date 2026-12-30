<script setup lang="ts">
import { computed } from 'vue'

import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiFoldCard from '@/components/ui/UiFoldCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatHundredths, formatMinutes, KIND_LABELS, workOrderDate, type HourKind } from '@/api/workorders'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Uren en materiaalverbruik of the work order: book, change and remove hours and used material. */
const { bookHours, bookMaterial, bookTab, booking, bookingNotice, bookingTyped, canPlan, canPrice, cancelHours, cancelMaterial, dropHours, dropMaterial, editHours, editMaterial, editingHours, editingMaterial, hourColumns, hoursForm, hoursPreview, kindOptions, loggedMinutes, materialColumns, materialForm, plannedHours, plannedOptions, plannedPick, stepOptions, stepTitle, whoOptions, workOrder } = useWorkOrderEditorContext()

const summary = computed(() => {
  const lines = workOrder.value?.materials.length ?? 0
  const parts = [loggedMinutes.value > 0 ? `${formatMinutes(loggedMinutes.value)} geboekt` : '', lines > 0 ? `${String(lines)} ${lines === 1 ? 'materiaalregel' : 'materiaalregels'}` : '']
  return parts.filter((part) => part !== '').join(', ') || 'Nog niets geboekt'
})
</script>

<template>
  <template v-if="workOrder">
    <UiFoldCard
      part="uren"
      title="Uren en materiaalverbruik"
      :summary="summary"
      :changed="bookingTyped"
      :error="booking.error.value !== null"
      right="werkorders.bewerken"
    >
      <p class="wo-lead">
        Boek per dag de gewerkte uren en het materiaal dat je hebt verbruikt of retour neemt.
      </p>
      <UiAlert
        v-if="bookingNotice"
        tone="warning"
      >
        {{ bookingNotice }}
      </UiAlert>
      <UiStats
        :items="[
          { value: formatMinutes(loggedMinutes), label: `uur geboekt van ${plannedHours} gepland` },
          { value: workOrder.materials.length, label: 'materiaalregels' },
        ]"
      />
      <div
        class="wo-tabs"
        role="tablist"
        aria-label="Uren of materiaal"
      >
        <button
          id="wo-tab-hours"
          type="button"
          role="tab"
          class="wo-tab"
          :aria-selected="bookTab === 'hours'"
          aria-controls="wo-panel-hours"
          @click="bookTab = 'hours'"
        >
          Uren
        </button>
        <button
          id="wo-tab-material"
          type="button"
          role="tab"
          class="wo-tab"
          :aria-selected="bookTab === 'material'"
          aria-controls="wo-panel-material"
          @click="bookTab = 'material'"
        >
          Materiaal
        </button>
      </div>
      <div
        v-show="bookTab === 'hours'"
        id="wo-panel-hours"
        role="tabpanel"
        aria-labelledby="wo-tab-hours"
      >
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
            v-if="row.step_id && stepTitle(row.step_id)"
            class="wo-sub"
          >{{ stepTitle(row.step_id) }}</span>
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
            @click="editHours(row)"
          >
            Wijzigen
          </UiButton>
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
          :status="hoursPreview ? `Volgens de tijden: ${formatMinutes(hoursPreview)}` : undefined"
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
          v-if="canPlan"
          v-slot="{ id: fieldId, describedBy }"
          label="Medewerker"
        >
          <UiSelect
            :id="fieldId"
            v-model="hoursForm.userId"
            :described-by="describedBy"
            :options="whoOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id: fieldId, describedBy }"
          label="Werkstap (optioneel)"
          class="span-2"
        >
          <UiSelect
            :id="fieldId"
            v-model="hoursForm.stepId"
            :described-by="describedBy"
            :options="stepOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id: fieldId, describedBy }"
          label="Notitie"
          class="full"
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
          {{ editingHours ? 'Wijziging opslaan' : 'Uren boeken' }}
        </UiButton>
        <UiButton
          v-if="editingHours"
          variant="ghost"
          @click="cancelHours"
        >
          Annuleren
        </UiButton>
      </div>
      </div>
      <div
        v-show="bookTab === 'material'"
        id="wo-panel-material"
        role="tabpanel"
        aria-labelledby="wo-tab-material"
      >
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
            @click="editMaterial(row)"
          >
            Wijzigen
          </UiButton>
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
          hint="De voorraad wordt afgeboekt bij de nacalculatie."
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
          v-if="canPrice && materialForm.code.trim() === ''"
          v-slot="{ id: fieldId, describedBy }"
          label="Prijs excl. btw"
          hint="Voor los materiaal zonder artikel."
        >
          <UiInput
            :id="fieldId"
            v-model="materialForm.price"
            inputmode="decimal"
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
      <div class="wo-actions">
        <UiButton
          variant="primary"
          :busy="booking.busy.value"
          @click="bookMaterial"
        >
          {{ editingMaterial ? 'Wijziging opslaan' : 'Materiaal boeken' }}
        </UiButton>
        <UiButton
          v-if="editingMaterial"
          variant="ghost"
          @click="cancelMaterial"
        >
          Annuleren
        </UiButton>
      </div>
      </div>
      <UiAlert
        v-if="booking.error.value"
        tone="error"
      >
        {{ booking.error.value }}
      </UiAlert>
    </UiFoldCard>
  </template>
</template>
