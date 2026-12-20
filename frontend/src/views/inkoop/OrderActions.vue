<script setup lang="ts">
import type { Order } from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'

/** The confirmation text and the buttons below the lines: save, order, delete, receive, cancel, close. */
defineProps<{
  order: Order | null
  direct: boolean
  editable: boolean
  receiving: boolean
  confirming: 'delete' | 'cancel' | 'close' | null
  saveBusy: boolean
  receiveBusy: boolean
}>()
const emit = defineEmits<{ save: []; place: []; confirm: [action: 'delete' | 'cancel' | 'close']; receive: [] }>()
</script>

<template>
  <UiAlert
    v-if="confirming"
    tone="warning"
  >
    <template v-if="confirming === 'delete'">
      Het concept wordt weggegooid. Klik nogmaals om te bevestigen.
  </template>
  <template v-else-if="confirming === 'cancel'">
    De bestelling wordt geannuleerd. Klik nogmaals om te bevestigen.
  </template>
  <template v-else>
    De order wordt afgesloten; wat nog open staat komt niet meer. Klik nogmaals om te bevestigen.
  </template>
</UiAlert>

<div class="buttons">
  <template v-if="editable">
    <UiButton
      variant="primary"
      :busy="saveBusy"
      @click="emit('save')"
    >
      {{ direct ? 'Ontvangst boeken' : 'Opslaan' }}
    </UiButton>
    <UiButton
      v-if="!direct"
      :busy="saveBusy"
      @click="emit('place')"
    >
      Bestellen
    </UiButton>
    <UiButton
      v-if="order"
      :variant="confirming === 'delete' ? 'danger' : 'secondary'"
      :busy="saveBusy"
      @click="emit('confirm', 'delete')"
    >
      {{ confirming === 'delete' ? 'Ja, weggooien' : 'Weggooien' }}
    </UiButton>
  </template>
  <template v-if="receiving">
    <UiButton
      variant="primary"
      :busy="receiveBusy"
      @click="emit('receive')"
    >
      Ontvangst boeken
    </UiButton>
    <UiButton
      v-if="order?.status === 'besteld'"
      :variant="confirming === 'cancel' ? 'danger' : 'secondary'"
      :busy="saveBusy"
      @click="emit('confirm', 'cancel')"
    >
      {{ confirming === 'cancel' ? 'Ja, annuleren' : 'Annuleren' }}
    </UiButton>
    <UiButton
      v-if="order?.status === 'deels_ontvangen'"
      :variant="confirming === 'close' ? 'danger' : 'secondary'"
      :busy="saveBusy"
      @click="emit('confirm', 'close')"
    >
      {{ confirming === 'close' ? 'Ja, afsluiten' : 'Afsluiten' }}
    </UiButton>
  </template>
</div>
</template>

<style scoped>
.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 8px;
}
</style>
