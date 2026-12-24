<script setup lang="ts">
import { computed } from 'vue'

import UiButton from '@/components/ui/UiButton.vue'
import UiFoldCard from '@/components/ui/UiFoldCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'
import WorkOrderNumber from './WorkOrderNumber.vue'

/** Block Werkstappen of the work order: the steps to tick off with planned and actual hours. */
const { PHASES, actualHours, addStep, isChangedPart, isWrongPart, plannedHours, removeStep, saving, stepList, stepsOf, toggleDone, workOrder } = useWorkOrderEditorContext()

const summary = computed(() => (stepList.value.length === 0
  ? 'Nog geen stappen'
  : `${String(stepList.value.filter((step) => step.done).length)} van ${String(stepList.value.length)} klaar`))
</script>

<template>
  <template v-if="workOrder">
    <UiFoldCard
      part="werkstappen"
      title="Werkstappen"
      :summary="summary"
      :changed="isChangedPart('werkstappen')"
      :error="isWrongPart('werkstappen')"
      right="werkorders.bewerken"
    >
      <template #actions>
        <span class="wo-sub">Gepland {{ plannedHours }} u · werkelijk {{ actualHours }} u</span>
      </template>
      <div
        v-for="phase in PHASES"
        :key="phase.key"
        class="wo-phase"
      >
        <h3>{{ phase.label }}</h3>
        <div
          class="wo-step wo-step--head"
          aria-hidden="true"
        >
          <span />
          <span>Werkstap</span>
          <span class="wo-step__num">Gepland</span>
          <span class="wo-step__num">Werkelijk</span>
          <span />
        </div>
        <div
          v-for="step in stepsOf(phase.key)"
          :key="step.id"
          class="wo-step"
        >
          <input
            v-model="step.done"
            type="checkbox"
            class="wo-tick"
            :aria-label="`Gedaan: ${step.title}`"
            :disabled="saving.busy.value || workOrder.locked"
            @change="toggleDone"
          >
          <div class="wo-step__text">
            <UiInput
              v-model="step.title"
              :aria-label="`Werkstap ${phase.label}`"
              :class="{ 'wo-done': step.done }"
            />
            <UiInput
              v-model="step.details"
              placeholder="Toelichting (optioneel)"
              aria-label="Toelichting"
            />
          </div>
          <WorkOrderNumber
            :model-value="step.hours === 0 ? null : Math.round(step.hours * 100)"
            nullable
            class="wo-hours"
            placeholder="–"
            aria-label="Geplande uren"
            @update:model-value="step.hours = ($event ?? 0) / 100"
          />
          <WorkOrderNumber
            :model-value="step.actual_hours === null ? null : Math.round(step.actual_hours * 100)"
            nullable
            class="wo-hours"
            placeholder="–"
            aria-label="Werkelijke uren"
            @update:model-value="step.actual_hours = $event === null ? null : $event / 100"
          />
          <UiButton
            variant="ghost"
            aria-label="Werkstap verwijderen"
            @click="removeStep(step.id)"
          >
            ×
          </UiButton>
        </div>
        <UiButton
          variant="secondary"
          @click="addStep(phase.key)"
        >
          + Stap {{ phase.label.toLowerCase() }}
        </UiButton>
      </div>
    </UiFoldCard>
  </template>
</template>
