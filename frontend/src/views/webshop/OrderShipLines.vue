<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { api } from '@/api/http'
import { pickedByColleague, pickOrder, type BackorderChoice, type BackorderReason, type PickLine, type PickOrder } from '@/api/orderpick'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can, session } from '@/session'

/**
 * Ships an order from the admin order screen, per line (Melding: TAK-0085, as TAK-0023 in the picker app): "Te leveren
 * nu" starts at what can be delivered; less than the remainder asks a reason, and "voorraad klopte niet" corrects the
 * stock to the real quantity first. It sends the same pick request as the orderpick screen, so there is one shipping
 * flow. The history of what stayed behind, and why, is listed under the lines.
 */
const props = defineProps<{ order: PickOrder }>()
const emit = defineEmits<{ shipped: [] }>()

const submit = useSubmit()
const quantities = ref<Record<string, string>>({})
const reasons = ref<Record<string, BackorderReason>>({})
const actualStock = ref<Record<string, string>>({})
const trackingCode = ref('')

// Only someone with the right Correctie boeken may correct the stock; otherwise a line can only be short of stock.
const reasonOptions = can('voorraad.correctie')
  ? [
      { value: 'onvoldoende_voorraad', label: 'Onvoldoende voorraad' },
      { value: 'voorraad_klopte_niet', label: 'Voorraad klopte niet (voorraad corrigeren)' },
    ]
  : [{ value: 'onvoldoende_voorraad', label: 'Onvoldoende voorraad' }]

const openLines = computed(() => props.order.lines.filter((line) => line.remaining > 0))

watch(
  () => props.order,
  (order, before) => {
    // Something else on the screen changed (a tracking code, partial delivery): what was typed for a line stays as long as
    // that line has the same open and available pieces (Melding: TAK-0529).
    const known = new Map(before?.id === order.id ? before.lines.map((line) => [line.id, line]) : [])
    const same = openLines.value.filter((line) => known.get(line.id)?.remaining === line.remaining && known.get(line.id)?.ready === line.ready)
    const kept = new Set(same.map((line) => line.id))
    const keep = <T,>(typed: Record<string, T>): Record<string, T> => Object.fromEntries(Object.entries(typed).filter(([id]) => kept.has(id)))
    quantities.value = { ...Object.fromEntries(openLines.value.map((line) => [line.id, String(Math.min(line.ready, line.remaining))])), ...keep(quantities.value) }
    reasons.value = keep(reasons.value)
    actualStock.value = keep(actualStock.value)
    if (before?.id !== order.id || before.shipment_count !== order.shipment_count) trackingCode.value = ''
  },
  { immediate: true },
)

/** A number input may hand over a number instead of a string; this always gives trimmed text. */
function typedText(value: string | number | undefined): string {
  return typeof value === 'string' ? value.trim() : typeof value === 'number' ? String(value) : ''
}

/** The typed quantity as a whole number between 0 and the remainder; NaN when it is not valid. */
function quantityOf(line: PickLine): number {
  const text = typedText(quantities.value[line.id])
  if (!/^\d+$/.test(text)) return Number.NaN
  return Number(text)
}

function isValid(line: PickLine): boolean {
  const quantity = quantityOf(line)
  return Number.isInteger(quantity) && quantity >= 0 && quantity <= line.remaining
}

const shortLines = computed(() => openLines.value.filter((line) => isValid(line) && quantityOf(line) < line.remaining))
const shippedPieces = computed(() => openLines.value.reduce((sum, line) => sum + (isValid(line) ? quantityOf(line) : 0), 0))

function reasonOf(line: PickLine): BackorderReason {
  return reasons.value[line.id] ?? 'onvoldoende_voorraad'
}

function actualOf(line: PickLine): number | null {
  const text = typedText(actualStock.value[line.id])
  return /^\d+$/.test(text) ? Number(text) : null
}

const choices = computed<BackorderChoice[]>(() =>
  shortLines.value.map((line) => {
    const actual = actualOf(line)
    return reasonOf(line) === 'voorraad_klopte_niet' && actual !== null
      ? { line_id: line.id, reason: 'voorraad_klopte_niet', actual_stock: actual }
      : { line_id: line.id, reason: 'onvoldoende_voorraad' }
  }),
)

const complete = computed(
  () =>
    openLines.value.every(isValid) &&
    shippedPieces.value > 0 &&
    props.order.supplement_unpaid !== true &&
    shortLines.value.every((line) => reasonOf(line) !== 'voorraad_klopte_niet' || actualOf(line) !== null) &&
    (props.order.allow_partial || shortLines.value.length === 0),
)

/** The colleague who is picking this order now, or null: shipping it here means taking it over. */
const colleague = computed(() => pickedByColleague(props.order.picking, session.user?.id ?? ''))

async function ship(): Promise<void> {
  const picker = colleague.value
  if (picker !== null && !(await askConfirm({ title: 'Bestelling overnemen?', text: `${picker} is deze bestelling aan het picken. Overleg eerst, en verzend alleen als jij de spullen hebt.`, confirm: 'Overnemen en verzenden' }))) return
  const lines = openLines.value.filter((line) => quantityOf(line) > 0).map((line) => ({ line_id: line.id, qty: quantityOf(line) }))
  const ok = await submit.run(() => pickOrder(props.order.id, lines, props.order.shipment_count, choices.value, undefined, api, typedText(trackingCode.value), picker !== null))
  if (ok) emit('shipped')
}

const dateFormat = new Intl.DateTimeFormat('nl-NL', { dateStyle: 'medium', timeStyle: 'short' })
</script>

<template>
  <div class="ship-lines">
    <UiAlert
      v-if="submit.error.value"
      tone="error"
    >
      {{ submit.error.value }}
    </UiAlert>
    <UiAlert
      v-if="order.supplement_unpaid"
      tone="warning"
    >
      Er staat nog een bijfactuur open bij deze bestelling. Verstuur hem pas als die is betaald.
    </UiAlert>
    <UiAlert
      v-if="colleague"
      tone="warning"
    >
      In picking door {{ colleague }}. Overleg eerst voor je hier verzendt.
    </UiAlert>
    <UiAlert
      v-if="!order.allow_partial && shortLines.length > 0"
      tone="warning"
    >
      Deellevering is niet toegestaan voor deze bestelling: lever alle regels volledig of zet "Deellevering toestaan" aan.
    </UiAlert>

    <div
      v-for="line in openLines"
      :key="line.id"
      class="ship-line"
    >
      <strong>{{ line.name }}</strong>
      <span>besteld {{ line.ordered }}, verzonden {{ line.shipped }}, nog {{ line.remaining }}, leverbaar {{ line.ready }} {{ line.unit }}</span>
      <UiField
        v-slot="{ id, describedBy }"
        label="Te leveren nu"
        :error="isValid(line) ? undefined : `Vul een aantal van 0 tot ${String(line.remaining)} in.`"
      >
        <UiInput
          :id="id"
          :model-value="quantities[line.id] ?? ''"
          :described-by="describedBy"
          type="number"
          inputmode="numeric"
          @update:model-value="quantities[line.id] = $event"
        />
      </UiField>
      <template v-if="isValid(line) && quantityOf(line) < line.remaining">
        <UiField
          v-slot="{ id, describedBy }"
          label="Reden backorder"
        >
          <UiSelect
            :id="id"
            :model-value="reasonOf(line)"
            :described-by="describedBy"
            :options="reasonOptions"
            @update:model-value="reasons[line.id] = $event === 'voorraad_klopte_niet' ? 'voorraad_klopte_niet' : 'onvoldoende_voorraad'"
          />
        </UiField>
        <UiField
          v-if="reasonOf(line) === 'voorraad_klopte_niet'"
          v-slot="{ id, describedBy }"
          label="Werkelijke voorraad"
          hint="De voorraad wordt hierop gecorrigeerd."
        >
          <UiInput
            :id="id"
            :model-value="actualStock[line.id] ?? ''"
            :described-by="describedBy"
            type="number"
            inputmode="numeric"
            @update:model-value="actualStock[line.id] = $event"
          />
        </UiField>
      </template>
    </div>

    <UiField
      v-slot="{ id, describedBy }"
      label="Volgcode (optioneel)"
      hint="Voor een pakket dat niet via een DPD-label gaat. De code staat in de verzendmail aan de klant."
    >
      <UiInput
        :id="id"
        v-model="trackingCode"
        :described-by="describedBy"
        maxlength="40"
      />
    </UiField>

    <div>
      <UiButton
        variant="primary"
        :busy="submit.busy.value"
        :disabled="!complete"
        @click="ship"
      >
        {{ shortLines.length > 0 ? 'Verzenden, rest op backorder' : 'Verzenden' }}
      </UiButton>
    </div>

    <section v-if="(order.backorder_log ?? []).length > 0">
      <h3>Backordergeschiedenis</h3>
      <ul>
        <li
          v-for="(entry, index) in order.backorder_log"
          :key="index"
        >
          {{ dateFormat.format(new Date(entry.at)) }} · {{ entry.actor_name }}: {{ entry.qty }} × {{ entry.line_name }} op backorder
          ({{ entry.reason === 'voorraad_klopte_niet' ? 'voorraad klopte niet' : 'onvoldoende voorraad' }}<template v-if="entry.stock_before !== null">, voorraad {{ entry.stock_before }} naar {{ entry.stock_after }}</template>)
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.ship-lines {
  display: grid;
  gap: 12px;
}

.ship-line {
  display: grid;
  gap: 6px;
  border: 1px solid var(--color-line, #d6dde6);
  border-radius: 6px;
  padding: 10px 12px;
  max-width: 480px;
}

h3 {
  margin: 0 0 6px;
}
</style>
