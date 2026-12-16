<script setup lang="ts">
import { ref, watch } from 'vue'

import { downloadLabels, fetchLabelTemplates, type LabelConfig } from '@/api/articleLabels'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { saveFile } from '@/utils/save-file'

/**
 * Dialog "Etiketten printen" for the chosen articles: a template (label size) and a number of labels per article,
 * one PDF with one label per page. Article groups are skipped: labels are printed per sub-article.
 */
const props = defineProps<{ ids: readonly string[] }>()
const open = defineModel<boolean>('open', { default: false })

/** The server prints at most this many labels per article (as on the article screen) and this many pages in all. */
const MAX_PER_ARTICLE = 500

const config = ref<LabelConfig | null>(null)
const template = ref('')
const quantity = ref('1')
const busy = ref(false)
const error = ref<string | null>(null)

watch(open, async (isOpen) => {
  if (!isOpen || config.value !== null) return
  try {
    config.value = await fetchLabelTemplates()
    template.value = config.value.default_key
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
})

/** Fetches the PDF and opens it in a new tab (the print dialog of the browser); when blocked, it is downloaded. */
async function print(): Promise<void> {
  error.value = null
  const count = Number(quantity.value)
  if (!Number.isInteger(count) || count < 1 || count > MAX_PER_ARTICLE) {
    error.value = `Kies een aantal van 1 tot ${String(MAX_PER_ARTICLE)}.`
    return
  }
  // Opened before the request: a tab opened after a wait is blocked by many phones.
  const opened = window.open('', '_blank')
  busy.value = true
  try {
    const file = await downloadLabels(props.ids.map((id) => ({ id, qty: count })), template.value)
    if (opened === null) {
      saveFile(file.blob, file.filename)
    } else {
      const url = URL.createObjectURL(file.blob)
      opened.location.href = url
      setTimeout(() => {
        URL.revokeObjectURL(url)
      }, 60_000)
    }
    open.value = false
  } catch (caught) {
    opened?.close()
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Etiketten printen"
  >
    <form
      id="article-bulk-labels-form"
      novalidate
      @submit.prevent="print"
    >
      <p>{{ ids.length }} {{ ids.length === 1 ? 'artikel' : 'artikelen' }} gekozen (artikelgroepen worden overgeslagen: print per subartikel).</p>
      <UiFormGrid v-if="config">
        <UiField
          v-slot="{ id, describedBy }"
          label="Sjabloon"
          hint="De maat van het etiket en wat erop staat."
        >
          <UiSelect
            :id="id"
            v-model="template"
            :described-by="describedBy"
            :options="config.templates.map((entry) => ({ value: entry.key, label: `${entry.name} (${String(entry.width_mm)} × ${String(entry.height_mm)} mm)` }))"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Etiketten per artikel"
        >
          <UiInput
            :id="id"
            v-model="quantity"
            inputmode="numeric"
            autocomplete="off"
            :described-by="describedBy"
          />
        </UiField>
      </UiFormGrid>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
    </form>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        type="submit"
        form="article-bulk-labels-form"
        variant="primary"
        :busy="busy"
        :disabled="config === null || ids.length === 0"
      >
        Etiketten maken
      </UiButton>
    </template>
  </UiDialog>
</template>
