<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { formatHundredths, type PlannedMaterial } from '@/api/workorders'
import { centsToInput, inputToCents } from '@/utils/money'
import WorkOrderArticleSearch from './WorkOrderArticleSearch.vue'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Materialen of the work order: the planned material. */
const { addPlannedMaterial, canPrice, hoursOf, materialList, pickedCount, removePlannedMaterial, saving, toggleDone, workOrder } = useWorkOrderEditorContext()

/** A loose line on a work order without a quote has no price of its own yet; anything else is priced by the article, quote or order. */
function priced(material: PlannedMaterial): boolean {
  return canPrice && material.article_id === null && !material.from_order && workOrder.value?.quote_id === null
}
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
          <span
            v-if="priced(material)"
            class="wo-mat__price"
          >
            €
            <UiInput
              :model-value="centsToInput(material.unit_price_cents)"
              inputmode="decimal"
              :aria-label="`Prijs excl. btw ${material.description}`"
              placeholder="Prijs excl. btw"
              @change="material.unit_price_cents = inputToCents(($event.target as HTMLInputElement).value) ?? null"
            />
          </span>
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
      <div class="wo-mat__add">
        <WorkOrderArticleSearch
          label="+ Artikel"
          hint="Wordt gereserveerd zodra je opslaat."
          :work-order-id="workOrder.id"
          @pick="addPlannedMaterial"
        />
        <UiButton @click="addPlannedMaterial()">
          + Los materiaal
        </UiButton>
      </div>
    </UiCard>
  </template>
</template>
