<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { formatHundredths, parseHundredths } from '@/api/workorders'
import { can } from '@/session'
import { centsToInput, inputToCents } from '@/utils/money'

import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Overige kosten of the work order (Melding: TAK-0353), such as hiring a machine; only for who sees project amounts. */
const { addOtherCost, otherCostList, removeOtherCost, workOrder } = useWorkOrderEditorContext()

const VAT_OPTIONS = [21, 9, 0].map((rate) => ({ value: String(rate), label: `${String(rate)}% btw` }))

const textOf = (event: Event): string => (event.target as HTMLInputElement).value
</script>

<template>
  <UiCard
    v-if="workOrder && can('gegevens.projectbedragen')"
    title="Overige kosten"
  >
    <p
      v-if="otherCostList.length === 0"
      class="wo-sub"
    >
      Bijvoorbeeld huur van een machine of parkeerkosten. Komt op de factuur.
    </p>
    <div
      v-for="cost in otherCostList"
      :key="cost.id"
      class="wo-other"
    >
      <UiInput
        v-model="cost.description"
        class="wo-other__text"
        aria-label="Omschrijving van de kosten"
        placeholder="Omschrijving"
      />
      <UiInput
        :model-value="formatHundredths(cost.quantity_hundredths)"
        inputmode="decimal"
        aria-label="Aantal"
        @change="cost.quantity_hundredths = Math.max(0, parseHundredths(textOf($event)) ?? cost.quantity_hundredths)"
      />
      <UiInput
        :model-value="centsToInput(cost.unit_price_cents)"
        inputmode="decimal"
        aria-label="Prijs per stuk excl. btw"
        placeholder="Prijs excl."
        @change="cost.unit_price_cents = inputToCents(textOf($event)) ?? cost.unit_price_cents"
      />
      <UiSelect
        :model-value="String(cost.vat_rate)"
        aria-label="Btw-tarief"
        :options="VAT_OPTIONS"
        @update:model-value="cost.vat_rate = Number($event)"
      />
      <UiButton
        variant="ghost"
        aria-label="Kosten verwijderen"
        @click="removeOtherCost(cost.id)"
      >
        ×
      </UiButton>
    </div>
    <UiButton @click="addOtherCost">
      + Overige kosten
    </UiButton>
  </UiCard>
</template>

<style scoped>
.wo-other {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 80px 110px 120px 44px;
  gap: 8px;
  align-items: center;
  padding: 8px 0;
  border-bottom: 1px solid var(--color-border);
}

@media (max-width: 600px) {
  .wo-other {
    grid-template-columns: 64px minmax(0, 1fr) minmax(0, 1fr) 44px;
  }

  .wo-other__text {
    grid-column: 1 / -1;
  }
}
</style>
