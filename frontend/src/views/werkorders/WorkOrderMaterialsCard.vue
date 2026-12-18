<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { formatHundredths } from '@/api/workorders'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Materialen of the work order: the planned material. */
const { addPlannedMaterial, hoursOf, materialList, pickedCount, removePlannedMaterial, saving, toggleDone, workOrder } = useWorkOrderEditorContext()
</script>

<template>
  <template v-if="workOrder">
    <UiCard title="Materialen">
      <template #actions>
        <span class="wo-sub">{{ pickedCount }} van {{ materialList.length }} verzameld</span>
      </template>
      <p
        v-if="materialList.length === 0"
        class="wo-sub"
      >
        Geen materiaal gepland.
      </p>
      <div
        v-for="material in materialList"
        :key="material.id"
        class="wo-mat"
      >
        <input
          v-model="material.picked"
          type="checkbox"
          class="wo-tick"
          :aria-label="`Verzameld: ${material.description}`"
          :disabled="saving.busy.value || workOrder.locked"
          @change="toggleDone"
        >
        <div class="wo-step__text">
          <UiInput
            v-model="material.description"
            aria-label="Omschrijving materiaal"
            :class="{ 'wo-done': material.picked }"
          />
          <span class="wo-sub">{{ material.code }}</span>
        </div>
        <UiInput
          :model-value="formatHundredths(material.quantity_hundredths)"
          inputmode="decimal"
          class="wo-hours"
          aria-label="Aantal"
          @update:model-value="material.quantity_hundredths = Math.round((hoursOf($event) ?? 0) * 100)"
        />
        <UiInput
          v-model="material.unit"
          class="wo-hours"
          aria-label="Eenheid"
        />
        <UiButton
          variant="ghost"
          aria-label="Materiaal verwijderen"
          @click="removePlannedMaterial(material.id)"
        >
          ×
        </UiButton>
      </div>
      <UiButton
        variant="secondary"
        @click="addPlannedMaterial"
      >
        + Materiaal
      </UiButton>
    </UiCard>
  </template>
</template>
