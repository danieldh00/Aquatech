<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Werkstappen of the work order: the steps to tick off with planned and actual hours. */
const { PHASES, actualHours, addStep, hoursOf, plannedHours, removeStep, saving, stepsOf, toggleDone, workOrder } = useWorkOrderEditorContext()
</script>

<template>
  <template v-if="workOrder">
    <UiCard title="Werkstappen">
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
          <UiInput
            :model-value="String(step.hours || '')"
            inputmode="decimal"
            class="wo-hours"
            placeholder="–"
            aria-label="Geplande uren"
            @update:model-value="step.hours = hoursOf($event) ?? 0"
          />
          <UiInput
            :model-value="step.actual_hours === null ? '' : String(step.actual_hours)"
            inputmode="decimal"
            class="wo-hours"
            placeholder="–"
            aria-label="Werkelijke uren"
            @update:model-value="step.actual_hours = hoursOf($event)"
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
    </UiCard>
  </template>
</template>
