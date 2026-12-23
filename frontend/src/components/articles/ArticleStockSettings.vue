<script setup lang="ts">
import { ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchStockArticle, updateStockSettings, type StockArticle } from '@/api/stock'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { UNREADABLE_NUMBER } from '@/utils/number-input'
import { inputToQuantity, quantityToInput } from '@/utils/quantity'

import LocationOptions from './LocationOptions.vue'

/**
 * Card "Voorraad en locatie" on the article screen, as in the old form: location, minimum stock and "bestellen tot".
 * It saves through the stock settings route (right voorraad); the stock figures themselves stay on the Voorraad screen.
 */

const props = defineProps<{ articleId: string }>()

const loaded = ref<StockArticle | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const location = ref('')
const minimum = ref('')
const reorder = ref('')
const saving = useSubmit()
const block = useDirtyBlock('Voorraad en locatie', () => [location.value, minimum.value, reorder.value])

/** Fills the three fields from the stock line. */
function fill(line: StockArticle): void {
  loaded.value = line
  location.value = line.location
  minimum.value = quantityToInput(line.min_qty)
  reorder.value = quantityToInput(line.reorder_qty)
  block.markClean()
}

watch(
  () => props.articleId,
  async (id) => {
    loadError.value = null
    notice.value = null
    try {
      fill(await fetchStockArticle(id))
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  },
  { immediate: true },
)

async function save(): Promise<void> {
  notice.value = null
  const min = inputToQuantity(minimum.value)
  const upTo = inputToQuantity(reorder.value)
  if (saving.refuse({ min_qty: min === undefined && UNREADABLE_NUMBER, reorder_qty: upTo === undefined && UNREADABLE_NUMBER })) return
  const ok = await saving.run(async () => {
    await updateStockSettings(props.articleId, {
      min_qty: min ?? '0',
      reorder_qty: upTo ?? null,
      location: location.value.trim() === '' ? null : location.value.trim(),
    })
  })
  if (ok) {
    fill(await fetchStockArticle(props.articleId))
    notice.value = 'De voorraadgegevens zijn opgeslagen.'
  }
}
</script>

<template>
  <UiCard title="Voorraad en locatie">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De voorraadgegevens konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <form
      v-else-if="loaded"
      novalidate
      @submit.prevent="save"
    >
      <p class="muted">
        Op voorraad {{ loaded.on_hand }}, gereserveerd {{ loaded.reserved }}, beschikbaar {{ loaded.available }} {{ loaded.unit }}.
      </p>
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <LocationOptions id="article-location-codes" />
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Locatie"
          :error="saving.fieldError('location')"
        >
          <UiInput
            :id="id"
            v-model="location"
            list="article-location-codes"
            maxlength="60"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Minimumvoorraad"
          :error="saving.fieldError('min_qty')"
        >
          <UiInput
            :id="id"
            v-model="minimum"
            inputmode="decimal"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Bestellen tot"
          hint="Het bestelvoorstel vult aan tot dit aantal; leeg = 2× het minimum."
          :error="saving.fieldError('reorder_qty')"
        >
          <UiInput
            :id="id"
            v-model="reorder"
            inputmode="decimal"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <UiButton
        type="submit"
        variant="primary"
        :busy="saving.busy.value"
      >
        Voorraadgegevens opslaan
      </UiButton>
    </form>
    <p v-else>
      Voorraadgegevens laden…
    </p>
  </UiCard>
</template>
