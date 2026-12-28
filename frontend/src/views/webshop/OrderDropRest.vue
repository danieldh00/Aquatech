<script setup lang="ts">
import { computed, ref } from 'vue'

import type { PickOrder } from '@/api/orderpick'
import { dropOrderRest, type DroppedRest, type Order } from '@/api/webshop'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { formatCents } from '@/utils/money'

/**
 * "Rest laten vervallen" (Melding: TAK-0529): a partly shipped order whose rest will never be delivered ends with what
 * went out. The server drops the open articles, frees their stock, credits what was invoiced for them and pays back what was
 * paid online. Shown only when there is something to drop and, for a paid order, to who may pay back.
 */
const props = defineProps<{ order: Order; pick: PickOrder }>()
const emit = defineEmits<{ dropped: [message: string] }>()

const open = ref(false)
const dropping = useSubmit()

const paid = computed(() => props.order.pay_status === 'betaald')
/** The articles that go; a line without an article (work, a free line) is not stock and stays. */
const rest = computed(() => {
  const articles = new Set(props.order.lines.filter((line) => line.article_id !== null).map((line) => line.id))
  return props.pick.lines.filter((line) => line.remaining > 0 && articles.has(line.id))
})
const shown = computed(() => can('verkooporders.volledig') && (!paid.value || can('verkooporders.terugbetalen'))
  && props.order.status === 'nieuw' && props.pick.shipments.length > 0 && rest.value.length > 0)

function resultText(result: DroppedRest): string {
  const parts = ['De rest van de bestelling is vervallen.']
  if (result.refund_cents > 0) parts.push(`${formatCents(result.refund_cents)} gaat terug naar de klant.`)
  if (result.by_hand_cents > 0) parts.push(`Betaal zelf nog ${formatCents(result.by_hand_cents)} terug: dat is niet online betaald.`)
  if (result.already_cents > 0) parts.push(`${formatCents(result.already_cents)} was al eerder terugbetaald en is eraf gehaald.`)
  return parts.join(' ')
}

async function confirm(): Promise<void> {
  const done: { result: DroppedRest | null } = { result: null }
  const ok = await dropping.run(async () => {
    done.result = await dropOrderRest(props.order.id)
  })
  if (!ok || done.result === null) return
  open.value = false
  emit('dropped', resultText(done.result))
}
</script>

<template>
  <div v-if="shown">
    <UiButton @click="open = true">
      Rest laten vervallen
    </UiButton>
    <UiDialog
      v-model:open="open"
      title="Rest laten vervallen"
    >
      <p>Deze artikelen worden niet meer geleverd. De bestelling eindigt met wat al verzonden is.</p>
      <ul>
        <li
          v-for="line in rest"
          :key="line.id"
        >
          {{ line.remaining }} {{ line.unit }} {{ line.name }}
        </li>
      </ul>
      <p v-if="paid">
        De bestelling is betaald: er komt een creditfactuur en het bedrag voor deze artikelen gaat terug naar de klant.
      </p>
      <p>De verzendkosten blijven staan. Dit kan niet worden teruggedraaid.</p>
      <UiAlert
        v-if="dropping.error.value"
        tone="error"
      >
        {{ dropping.error.value }}
      </UiAlert>
      <template #actions>
        <UiButton @click="open = false">
          Niet laten vervallen
        </UiButton>
        <UiButton
          variant="danger"
          :busy="dropping.busy.value"
          @click="confirm"
        >
          Rest laten vervallen
        </UiButton>
      </template>
    </UiDialog>
  </div>
</template>
