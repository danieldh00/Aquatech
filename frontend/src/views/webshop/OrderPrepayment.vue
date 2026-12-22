<script setup lang="ts">
import { computed, ref } from 'vue'

import { registerPayment, type OrderDetail } from '@/api/webshop'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { formatCents } from '@/utils/money'

/**
 * An order that is paid up front (ADR 0173, Melding: TAK-0371): what is still due, and registering a bank transfer as
 * paid. Registering asks for a second click, because the invoice is made and the order can then be picked.
 */

const props = defineProps<{ orderId: string; prepayment: NonNullable<OrderDetail['prepayment']>; open: boolean }>()
const emit = defineEmits<{ registered: [] }>()

/** False for an employee who may not see amounts: then the bank payment cannot be compared. */
const amountKnown = computed(() => !Number.isNaN(props.prepayment.due_cents))
const confirming = ref(false)
const saving = useSubmit()

async function register(): Promise<void> {
  if (!confirming.value) {
    confirming.value = true
    return
  }
  const ok = await saving.run(() => registerPayment(props.orderId, props.prepayment.due_cents))
  confirming.value = false
  if (ok) emit('registered')
}
</script>

<template>
  <p
    v-if="prepayment.registered_by"
    class="wo-muted"
  >
    Bankbetaling geregistreerd door {{ prepayment.registered_by }}
  </p>
  <template v-else-if="open">
    <p class="wo-muted">
      <template v-if="prepayment.due_cents === 0">
        De aanbetaling dekt deze bestelling. Picken kan zodra de aanbetaling betaald is.
      </template>
      <template v-else-if="amountKnown">
        Nog te betalen: {{ formatCents(prepayment.due_cents) }}. Picken kan pas na betaling.
      </template>
      <template v-else>
        Wacht op betaling. Een betaling registreren kan alleen als je bedragen mag zien.
      </template>
    </p>
    <UiAlert
      v-if="confirming"
      tone="warning"
    >
      {{ prepayment.due_cents === 0 ? 'Is de aanbetaling binnen?' : `Staat ${formatCents(prepayment.due_cents)} op de bankrekening?` }} De factuur wordt gemaakt en de bestelling kan gepickt worden. Klik nogmaals om te bevestigen.
    </UiAlert>
    <UiButton
      v-if="amountKnown && can('verkooporders.bewerken')"
      :busy="saving.busy.value"
      @click="register"
    >
      {{ confirming ? 'Ja, betaling ontvangen' : 'Betaling ontvangen' }}
    </UiButton>
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
  </template>
</template>
