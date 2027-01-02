<script setup lang="ts">
import UiAlert from '@/components/ui/UiAlert.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'

/** Supplier PDF to read into a receipt, and the freight of a receipt without order. */
defineProps<{
  direct: boolean
  readingBusy: boolean
  readingError: string | null
  documentNotice: string | null
}>()
const emit = defineEmits<{ document: [event: Event] }>()
const freight = defineModel<string>('freight', { required: true })
const freightNote = defineModel<string>('freightNote', { required: true })
</script>

<template>
  <UiFormGrid v-if="direct">
    <UiField
      v-slot="{ id, describedBy }"
      label="Document inlezen (PDF)"
      hint="Orderbevestiging, proforma of factuur van de leverancier. Je controleert alles voor je boekt; het document blijft bij de ontvangst bewaard."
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
.file {
  box-sizing: border-box;
  max-width: 100%;
  min-height: var(--target-min);
  padding: 8px 0;
}
</style>
