<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { categoryLabels, fetchCatalogue } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { fetchCustomerPriceCard, saveCustomerPriceCard, type AgreementInput, type CustomerPriceCard } from '@/api/price-agreements'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

import AgreementLines from './AgreementLines.vue'
import PriceCheckTable from './PriceCheckTable.vue'
import { toInput, toRow, type AgreementRow } from './agreement-rows'

/**
 * Block "Prijsafspraken" on the customer card of a business customer (ADR 0150, Melding: TAK-0043): the price group,
 * custom agreements that go before it, and a check table. Only for the right beheer.
 */

const props = defineProps<{ customerId: string }>()

const card = ref<CustomerPriceCard | null>(null)
const groupId = ref('')
const rows = ref<AgreementRow[]>([])
const categories = ref<{ value: string; label: string }[]>([])
const loadError = ref<string | null>(null)
const formError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()

const groupOptions = computed(() => [
  { value: '', label: 'Geen (normale prijs)' },
  ...(card.value?.groups ?? []).map((group) => ({ value: group.id, label: group.name })),
])
const rowErrors = computed(() => rows.value.map((_, index) =>
  saving.fieldError(`agreements.${String(index)}.category_id`) ?? saving.fieldError(`agreements.${String(index)}.article_code`)
  ?? saving.fieldError(`agreements.${String(index)}.kind`) ?? saving.fieldError(`agreements.${String(index)}.value_bp`)
  ?? saving.fieldError(`agreements.${String(index)}.net_price_cents`) ?? saving.fieldError(`agreements.${String(index)}.valid_until`)))

function fill(next: CustomerPriceCard): void {
  card.value = next
  groupId.value = next.price_group_id ?? ''
  rows.value = next.agreements.map(toRow)
}

onMounted(async () => {
  try {
    const [next, catalogue] = await Promise.all([fetchCustomerPriceCard(props.customerId), fetchCatalogue()])
    const labels = categoryLabels(catalogue.categories)
    categories.value = catalogue.categories
      .filter((category) => !category.archived)
      .map((category) => ({ value: category.id, label: labels.get(category.id) ?? category.name }))
      .sort((left, right) => left.label.localeCompare(right.label, 'nl'))
    fill(next)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

async function save(): Promise<void> {
  notice.value = null
  formError.value = null
  const inputs: AgreementInput[] = []
  for (const row of rows.value) {
    const input = toInput(row)
    if (typeof input === 'string') {
      formError.value = input
      return
    }
    inputs.push(input)
  }
  const ok = await saving.run(async () => {
    fill(await saveCustomerPriceCard(props.customerId, groupId.value === '' ? null : groupId.value, inputs))
  })
  if (ok) notice.value = 'De prijsafspraken zijn opgeslagen.'
}
</script>

<template>
  <UiCard title="Prijsafspraken">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De prijsafspraken konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <form
      v-else-if="card"
      class="agreements"
      novalidate
      @submit.prevent="save"
    >
      <UiField
        v-slot="field"
        label="Prijsgroep"
        hint="Standaardkortingen of -opslagen per categorie (Beheer > Prijsafspraken)."
        :error="saving.fieldError('price_group_id')"
      >
        <UiSelect
          :id="field.id"
          v-model="groupId"
          :options="groupOptions"
          :described-by="field.describedBy"
          :invalid="field.invalid"
        />
      </UiField>
      <h3 class="agreements__title">
        Maatwerk voor deze klant (gaat voor de prijsgroep)
      </h3>
      <AgreementLines
        v-model="rows"
        :categories="categories"
        :errors="rowErrors"
      />
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="formError ?? saving.error.value"
        tone="error"
      >
        {{ formError ?? saving.error.value }}
      </UiAlert>
      <div class="agreements__actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
    </form>
    <p v-else>
      Laden…
    </p>
    <h3 class="agreements__title">
      Controle: prijs voor deze klant
    </h3>
    <PriceCheckTable :customer-id="customerId" />
  </UiCard>
</template>

<style scoped>
.agreements {
  display: grid;
  gap: 12px;
  min-width: 0;
}

.agreements__title {
  margin: 12px 0 4px;
  font-size: 1rem;
}

.agreements__actions {
  display: flex;
  justify-content: flex-end;
}
</style>
