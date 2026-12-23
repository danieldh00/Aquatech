<script setup lang="ts">
import { RouterLink } from 'vue-router'

import { QUOTE_KIND_LABELS } from '@/api/quote-installation'
import UiAlert from '@/components/ui/UiAlert.vue'

import { useQuoteEditorContext } from './useQuoteEditor'

/** Warns, before the quote goes to the customer, that its kind has no general terms (ADR 0175). */
const { quote } = useQuoteEditorContext()
</script>

<template>
  <UiAlert
    v-if="quote && !quote.terms_file_set && !quote.locked"
    tone="warning"
  >
    Geen algemene voorwaarden ingesteld voor {{ QUOTE_KIND_LABELS[quote.kind] }}.
    <RouterLink :to="{ name: 'quote-settings' }">
      Instellen bij Offerteteksten
    </RouterLink>
  </UiAlert>
</template>
