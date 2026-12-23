<script setup lang="ts">
import { ref } from 'vue'

import { fetchOrderTerms, orderMoment, type AgreedTerms, type OrderDetail } from '@/api/webshop'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import { useSubmit } from '@/composables/useSubmit'

/** When the customer agreed to the terms at the checkout and which version applied, with those texts (Melding: TAK-0372). */

const props = defineProps<{ orderId: string; terms: NonNullable<OrderDetail['terms']> }>()

const open = ref(false)
const agreed = ref<AgreedTerms | null>(null)
const loading = useSubmit()

async function show(): Promise<void> {
  open.value = true
  if (agreed.value !== null) return
  await loading.run(async () => {
    agreed.value = await fetchOrderTerms(props.orderId)
  })
}
</script>

<template>
  <p class="wo-muted">
    Akkoord met de voorwaarden op {{ orderMoment(terms.accepted_at) }}<template v-if="terms.version !== null">
      (versie {{ terms.version }})
    </template>
  </p>
  <UiButton
    v-if="terms.version !== null"
    @click="show"
  >
    Voorwaarden bekijken
  </UiButton>
  <UiDialog
    v-model:open="open"
    :title="`Voorwaarden versie ${terms.version ?? ''}`"
  >
    <UiAlert
      v-if="loading.error.value"
      tone="error"
    >
      {{ loading.error.value }}
    </UiAlert>
    <p v-else-if="agreed === null">
      Laden…
    </p>
    <template
      v-for="text in agreed?.texts ?? []"
      :key="text.title"
    >
      <h3>{{ text.title }}</h3>
      <p class="order-terms-text">
        {{ text.text }}
      </p>
    </template>
    <template #actions>
      <UiButton @click="open = false">
        Sluiten
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
/* Plain text from the API: its line breaks are the paragraphs. */
.order-terms-text {
  white-space: pre-line;
  overflow-wrap: anywhere;
}
</style>
