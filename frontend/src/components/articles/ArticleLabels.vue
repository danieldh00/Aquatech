<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { downloadLabels, fetchLabelTemplates, type LabelConfig } from '@/api/articleLabels'
import type { Article } from '@/api/articles'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'

import { allMessages } from './submit-errors'

/**
 * Card "Etiketten": a PDF with labels for this article, one label per page on the size of the template, to print on a
 * label printer through the normal print dialog. Not for an article group (labels are printed per sub-article).
 */

const props = defineProps<{ article: Article }>()

const MAX_LABELS = 500

const config = ref<LabelConfig | null>(null)
const loadError = ref<string | null>(null)
const template = ref('')
const quantity = ref('1')
const quantityError = ref<string | null>(null)
const submit = useSubmit()

onMounted(async () => {
  try {
    config.value = await fetchLabelTemplates()
    template.value = config.value.default_key
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** Opens the PDF in a new tab (the print dialog of the browser); when the browser blocks that, it is downloaded. */
async function print(): Promise<void> {
  quantityError.value = null
  const count = Number(quantity.value)
  if (!Number.isInteger(count) || count < 1 || count > MAX_LABELS) {
    quantityError.value = `Kies een aantal van 1 tot ${String(MAX_LABELS)}.`
    return
  }
  // Opened before the request: a tab opened after a wait is blocked by many phones.
  const opened = window.open('', '_blank')
  const ok = await submit.run(async () => {
    const file = await downloadLabels([{ id: props.article.id, qty: count }], template.value)
    if (opened === null) {
      saveFile(file.blob, file.filename)
      return
    }
    const url = URL.createObjectURL(file.blob)
    opened.location.href = url
    setTimeout(() => {
      URL.revokeObjectURL(url)
    }, 60_000)
  })
  if (!ok) opened?.close()
}
</script>

<template>
  <UiCard
    v-if="!article.is_group"
    title="Etiketten"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De etiketsjablonen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <form
      v-else-if="config"
      novalidate
      @submit.prevent="print"
    >
      <UiAlert
        v-for="message in allMessages(submit.error.value, submit.fieldErrors.value)"
        :key="message"
        tone="error"
      >
        {{ message }}
      </UiAlert>
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy }"
          label="Sjabloon"
          hint="De maat van het etiket en wat erop staat. Een beheerder past sjablonen aan onder Beheer > Etiketten."
        >
          <UiSelect
            :id="id"
            v-model="template"
            :described-by="describedBy"
            :options="config.templates.map((entry) => ({ value: entry.key, label: `${entry.name} (${String(entry.width_mm)} × ${String(entry.height_mm)} mm)` }))"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Aantal etiketten"
          :error="quantityError ?? undefined"
        >
          <UiInput
            :id="id"
            v-model="quantity"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
      </UiFormGrid>
      <div class="labels__action">
        <UiButton
          type="submit"
          variant="primary"
          :busy="submit.busy.value"
        >
          Etiketten afdrukken
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>

<style scoped>
.labels__action {
  margin-top: 16px;
}
</style>
