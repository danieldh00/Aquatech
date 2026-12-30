<script setup lang="ts">
import { computed, useTemplateRef } from 'vue'

import type { QuoteKind } from '@/api/quote-installation'
import { downloadQuoteTermsFile, TERMS_MAX_BYTES, uploadQuoteTermsFile, type QuoteTermsFiles } from '@/api/quote-terms'
import { quoteDate } from '@/api/quotes'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'

/**
 * "Algemene voorwaarden (PDF)" of a kind of quote (ADR 0175): the file in use and Vervangen. It is stored right away,
 * apart from the Opslaan button of the screen, because every version is kept.
 */
const props = defineProps<{ kind: QuoteKind; mayEdit: boolean }>()
const files = defineModel<QuoteTermsFiles>({ required: true })

const input = useTemplateRef<HTMLInputElement>('input')
const submit = useSubmit()
const file = computed(() => files.value[props.kind])

async function choose(event: Event): Promise<void> {
  const field = event.target as HTMLInputElement
  const chosen = field.files?.[0]
  field.value = ''
  if (chosen === undefined) return
  if (chosen.size > TERMS_MAX_BYTES) {
    submit.error.value = 'Deze PDF is te groot. Kies een bestand van hoogstens 2 MB, anders past het niet in de mail.'
    return
  }
  await submit.run(async () => {
    files.value = await uploadQuoteTermsFile(props.kind, chosen)
  })
}

async function open(): Promise<void> {
  const current = file.value
  if (current === null) return
  await submit.run(async () => {
    const download = await downloadQuoteTermsFile(current.id)
    saveFile(download.blob, download.filename)
  })
}
</script>

<template>
  <div class="terms">
    <UiHelp
      :id="`terms-${kind}-hint`"
      text="Gaat mee met elke offertemail en staat bij de online offerte. Wie al akkoord gaf, houdt de versie van dat moment."
    >
      <span class="terms-title">Algemene voorwaarden (PDF)</span>
    </UiHelp>
    <p
      v-if="file"
      class="terms-file"
    >
      <button
        type="button"
        class="qt-textlink"
        @click="open"
      >
        {{ file.name }}
      </button>
      <span class="qt-sub">versie {{ file.version }}{{ file.uploaded_at ? ` · ${quoteDate(file.uploaded_at)}` : '' }}</span>
    </p>
    <p
      v-else
      class="qt-sub"
    >
      Nog geen bestand. De offerte gaat dan zonder algemene voorwaarden naar de klant.
    </p>
    <UiAlert
      v-if="submit.error.value"
      tone="error"
    >
      {{ submit.fieldError('file') ?? submit.error.value }}
    </UiAlert>
    <template v-if="mayEdit">
      <UiButton
        :busy="submit.busy.value"
        :aria-describedby="`terms-${kind}-hint`"
        @click="input?.click()"
      >
        {{ file ? 'Vervangen' : 'PDF kiezen' }}
      </UiButton>
      <input
        ref="input"
        type="file"
        accept="application/pdf"
        hidden
        :aria-label="`Algemene voorwaarden (PDF) ${kind}`"
        @change="choose"
      >
    </template>
  </div>
</template>

<style scoped>
.terms {
  display: grid;
  gap: 8px;
  justify-items: start;
  margin-top: 16px;
}

.terms-title {
  margin: 0;
  font-weight: 500;
}

.terms-file {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  align-items: baseline;
  margin: 0;
}
</style>
