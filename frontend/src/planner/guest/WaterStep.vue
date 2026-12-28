<script setup lang="ts">
import { computed } from 'vue'

import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

import { AVERAGE_FLOW, tapFlow, type GardenForm } from './garden'

/** Third step: the water of the tap, from the bucket test or as an average. */
const form = defineModel<GardenForm>({ required: true })
const emit = defineEmits<{ next: [] }>()

const flow = computed(() => tapFlow(form.value))
const flowText = (value: number): string => value.toLocaleString('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 2 })
const error = computed(() => (form.value.tapKnown && form.value.seconds !== '' && flow.value === null ? 'Vul 4 tot 180 seconden in.' : undefined))

function typed(seconds: string): void {
  form.value.seconds = seconds
  form.value.tapKnown = true
}
</script>

<template>
  <form
    class="guest-step"
    novalidate
    @submit.prevent="flow !== null && emit('next')"
  >
    <div class="guest-main">
      <h1 tabindex="-1">Hoeveel water geeft je buitenkraan?</h1>
      <p>Zet een emmer van 10 liter onder de kraan en draai hem helemaal open. Na hoeveel seconden is hij vol?</p>
      <UiField
        v-slot="field"
        label="Seconden"
        :error="error"
      >
        <UiInput
          v-bind="field"
          :model-value="form.tapKnown ? form.seconds : ''"
          inputmode="decimal"
          @update:model-value="typed"
        />
      </UiField>
      <label class="guest-choice">
        <input
          type="checkbox"
          :checked="!form.tapKnown"
          @change="form.tapKnown = !form.tapKnown"
        >
        <span><strong>Weet ik niet</strong><small>We rekenen met een gemiddelde kraan en zetten dat bij het resultaat.</small></span>
      </label>
      <div
        class="guest-note"
        role="status"
        :hidden="flow === null"
      >
        <template v-if="flow !== null">
          <strong>{{ flowText(flow) }} m³ per uur{{ flow === AVERAGE_FLOW && !form.tapKnown ? ' (gemiddelde kraan)' : '' }}.</strong>
          De planner verdeelt je tuin zo dat elke zone genoeg water krijgt.
        </template>
      </div>
    </div>
    <div class="guest-foot">
      <button
        class="guest-button guest-button--primary"
        type="submit"
        :disabled="flow === null"
      >
        Bekijk mijn plan
      </button>
    </div>
  </form>
</template>
