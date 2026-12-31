<script setup lang="ts">
import DescriptionEditor from '@/components/articles/DescriptionEditor.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'

import type { ArticleFormState } from './article-form'

/** The card with the shop stock display, delivery days on back-order and the description editor. */
defineProps<{
  isGroup: boolean
  priceErrors: Record<string, string>
  fieldError: (field: string) => string | undefined
  busy: boolean
}>()
const emit = defineEmits<{ submit: [] }>()
const form = defineModel<ArticleFormState>('form', { required: true })

/** How the shop shows the stock (Melding: TAK-0011); `auto` follows the stock. */
const STOCK_DISPLAYS = [
  { value: 'auto', label: 'Automatisch (volgens voorraad)' },
  { value: 'op_voorraad', label: 'Op voorraad' },
  { value: 'nalevering', label: 'In nalevering' },
  { value: 'niet_leverbaar', label: 'Niet leverbaar' },
]
</script>

<template>
  <form
    novalidate
    @submit.prevent="emit('submit')"
  >
    <UiCard title="Webshoptekst en weergave">
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Voorraadweergave in de webshop"
          :hint="isGroup ? 'Geldt ook voor de subartikelen die op automatisch staan.' : undefined"
          :error="fieldError('stock_display')"
        >
          <UiSelect
            :id="id"
            v-model="form.stockDisplay"
            :described-by="describedBy"
            :invalid="invalid"
            :options="STOCK_DISPLAYS"
          />
        </UiField>
        <UiField
          v-if="form.stockDisplay === 'nalevering'"
          v-slot="{ id, describedBy, invalid }"
          label="Levertijd bij nalevering (werkdagen)"
          :error="priceErrors.displayDays ?? fieldError('stock_display_days')"
        >
          <UiInput
            :id="id"
            v-model="form.stockDisplayDays"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Omschrijving"
          hint="Een lege regel begint een nieuwe alinea. Een regel die met *, - of • begint is een lijstpunt. Met ## maak je een tussenkop."
          :error="fieldError('description')"
        >
          <DescriptionEditor
            :id="id"
            v-model="form.description"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
    <div class="card-actions">
      <UiButton
        type="submit"
        variant="primary"
        :busy="busy"
      >
        Opslaan
      </UiButton>
    </div>
    </UiCard>
  </form>
</template>

<style scoped>
.card-actions {
  margin-top: 16px;
}
</style>
