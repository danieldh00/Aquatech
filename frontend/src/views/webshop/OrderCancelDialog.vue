<script setup lang="ts">
import { ref, watch } from 'vue'

import { cancelOrder, type Order } from '@/api/webshop'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Cancelling an order, asked once: the stock is freed and the order cannot come back. The customer gets a mail with the
 * reason, unless staff untick it (Melding: TAK-0544).
 */
const props = defineProps<{ order: Order }>()
const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ cancelled: [order: Order, message: string] }>()

const sendMail = ref(true)
const reason = ref('')
const cancelling = useSubmit()

watch(open, (shown) => {
  if (!shown) return
  sendMail.value = true
  reason.value = ''
  cancelling.error.value = null
})

async function confirm(): Promise<void> {
  const mail = props.order.email !== '' && sendMail.value
  const done: { result: Awaited<ReturnType<typeof cancelOrder>> | null } = { result: null }
  const ok = await cancelling.run(async () => {
    done.result = await cancelOrder(props.order.id, mail ? { send_mail: true, reason: reason.value.trim() } : { send_mail: false })
  })
  if (!ok || done.result === null) return
  open.value = false
  emit('cancelled', done.result.order, done.result.mailed
    ? `De bestelling is geannuleerd. De klant krijgt een mail op ${props.order.email}.`
    : mail ? 'De bestelling is geannuleerd, maar de klant kreeg geen mail: mail versturen is nog niet ingesteld bij Beheer > Koppelingen.' : 'De bestelling is geannuleerd. De klant kreeg geen mail.')
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Bestelling annuleren"
  >
    <p>De voorraad komt weer vrij. Een geannuleerde bestelling kan niet terug.</p>
    <template v-if="order.email !== ''">
      <label class="wo-partial">
        <input
          v-model="sendMail"
          type="checkbox"
        >
        Klant een mail sturen
      </label>
      <UiField
        v-if="sendMail"
        v-slot="{ id, describedBy }"
        label="Reden (niet verplicht)"
        hint="De klant leest dit in de mail."
      >
        <UiTextarea
          :id="id"
          v-model="reason"
          :described-by="describedBy"
          :maxlength="500"
          :rows="3"
        />
      </UiField>
    </template>
    <UiAlert
      v-if="cancelling.error.value"
      tone="error"
    >
      {{ cancelling.error.value }}
    </UiAlert>
    <template #actions>
      <UiButton @click="open = false">
        Niet annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="cancelling.busy.value"
        @click="confirm"
      >
        Annuleren
      </UiButton>
    </template>
  </UiDialog>
</template>
