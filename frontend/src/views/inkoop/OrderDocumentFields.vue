<script setup lang="ts">
import { orderDocumentPath, type Order } from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'

/** Supplier PDF to read into a receipt, freight of a receipt without order, and the document kept with the order. */
defineProps<{
  direct: boolean
  order: Order | null
  readingBusy: boolean
  readingError: string | null
  storingBusy: boolean
  storingError: string | null
  documentNotice: string | null
}>()
const emit = defineEmits<{ document: [event: Event]; keep: [event: Event] }>()
const freight = defineModel<string>('freight', { required: true })
const freightNote = defineModel<string>('freightNote', { required: true })
</script>

<template>
  <UiFormGrid v-if="direct">
    <UiField
      v-slot="{ id, describedBy }"
      label="Document inlezen (PDF)"
      hint="Orderbevestiging, proforma of factuur van de leverancier. Je controleert alles voor je boekt."
    >
      <input
        :id="id"
        class="file"
        type="file"
        accept="application/pdf"
        :aria-describedby="describedBy"
        :disabled="readingBusy"
        @change="emit('document', $event)"
      >
    </UiField>
    <UiField
      v-slot="{ id, describedBy }"
      label="Vrachtkosten (€, excl. btw)"
      hint="Wordt over de artikelen verdeeld; een vrachtfactuur vervangt het later."
    >
      <UiInput
        :id="id"
        v-model="freight"
        inputmode="decimal"
        :described-by="describedBy"
        autocomplete="off"
      />
    </UiField>
    <UiField
      v-slot="{ id, describedBy }"
      label="Omschrijving vracht"
    >
      <UiInput
        :id="id"
        v-model="freightNote"
        :described-by="describedBy"
        autocomplete="off"
      />
    </UiField>
  </UiFormGrid>
  <UiFormGrid v-if="order !== null && order.status !== 'geannuleerd'">
    <UiField
      v-slot="{ id, describedBy }"
      label="Document van de leverancier"
      :hint="order.document ? 'Een nieuw bestand vervangt het bewaarde document.' : 'Orderbevestiging, proforma of factuur (PDF), bewaard bij deze order.'"
    >
      <p
        v-if="order.document"
        class="doc-link"
      >
        <a
          :href="orderDocumentPath(order.id)"
          target="_blank"
          rel="noopener"
        >{{ order.document.name }}</a>
      </p>
      <input
        :id="id"
        class="file"
        type="file"
        accept="application/pdf"
        :aria-describedby="describedBy"
        :disabled="storingBusy"
        @change="emit('keep', $event)"
      >
    </UiField>
  </UiFormGrid>
  <UiAlert
    v-if="storingError"
    tone="error"
  >
    {{ storingError }}
  </UiAlert>
  <UiAlert
    v-if="readingError"
    tone="error"
  >
    {{ readingError }}
  </UiAlert>
  <UiAlert
    v-if="documentNotice"
    tone="info"
  >
    {{ documentNotice }}
  </UiAlert>
</template>

<style scoped>
.doc-link {
  margin: 0 0 8px;
}

.file {
  box-sizing: border-box;
  max-width: 100%;
  min-height: var(--target-min);
  padding: 8px 0;
}
</style>
