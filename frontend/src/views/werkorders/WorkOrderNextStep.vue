<script setup lang="ts">
import { computed, nextTick } from 'vue'

import { today } from '@/api/workorders'
import UiButton from '@/components/ui/UiButton.vue'
import { can } from '@/session'

import { nextStep } from './next-step'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Volgende stap on top of the work order: one sentence and the button that brings the user to it (Melding: TAK-0472). */
const { canCost, canInvoice, canPlan, editing, extrasWaiting, form, offlineSince, openParts, save, saving, workOrder } = useWorkOrderEditorContext()

// Without a connection nothing but hours and material can be saved.
const step = computed(() => (workOrder.value === null || offlineSince.value !== null
  ? null
  : nextStep(workOrder.value, { edit: can('werkorders.bewerken'), plan: canPlan, cost: canCost, invoice: canInvoice }, extrasWaiting.value, today())))

/** Opens the part of the step and moves the focus there. */
async function go(): Promise<void> {
  const target = step.value?.target
  if (target === undefined) return
  if (target === 'gereed') {
    form.status = 'gereed'
    await save()
    return
  }
  const planning = target === 'uitvoerder' || target === 'datum'
  if (planning) editing.planning = true
  else openParts.add(target)
  await nextTick()
  const place = document.getElementById(planning ? 'planning' : target)
  place?.scrollIntoView({ block: 'start' })
  place?.querySelector<HTMLElement>(target === 'uitvoerder' ? 'select' : target === 'datum' ? 'input[type="date"]' : 'button')?.focus({ preventScroll: true })
}
</script>

<template>
  <section
    v-if="step"
    class="wo-next"
    aria-label="Volgende stap"
  >
    <div class="wo-next__text">
      <p class="wo-sub">
        Volgende stap
      </p>
      <p class="wo-next__step">
        {{ step.text }}
      </p>
    </div>
    <UiButton
      variant="primary"
      :busy="step.target === 'gereed' && saving.busy.value"
      @click="go"
    >
      {{ step.button }}
    </UiButton>
  </section>
</template>

<style scoped>
.wo-next {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 16px;
  padding: 14px 16px;
  border: 1px solid color-mix(in srgb, var(--at-teal) 45%, var(--color-surface));
  border-radius: var(--radius-md);
  background: color-mix(in srgb, var(--at-teal) 12%, var(--color-surface));
}

.wo-next__text {
  flex: 1 1 240px;
  min-width: 0;
}

.wo-next p {
  margin: 0;
}

.wo-next__step {
  color: var(--at-navy);
  font-size: 1.125rem;
  font-weight: 700;
}
</style>
