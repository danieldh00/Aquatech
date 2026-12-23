<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { can } from '@/session'

import { useWorkOrderEditorContext } from './useWorkOrderEditor'
import WorkOrderNumber from './WorkOrderNumber.vue'

/** Block Overige kosten of the work order (Melding: TAK-0353), such as hiring a machine; only for who sees project amounts. */
const { addOtherCost, otherCostList, removeOtherCost, workOrder } = useWorkOrderEditorContext()

const VAT_OPTIONS = [21, 9, 0].map((rate) => ({ value: String(rate), label: `${String(rate)}% btw` }))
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
      <WorkOrderNumber
        :model-value="cost.quantity_hundredths"
        aria-label="Aantal"
        @update:model-value="cost.quantity_hundredths = $event ?? 0"
      />
      <WorkOrderNumber
        :model-value="cost.unit_price_cents"
        money
        aria-label="Prijs per stuk excl. btw"
        placeholder="Prijs excl."
        @update:model-value="cost.unit_price_cents = $event ?? 0"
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
