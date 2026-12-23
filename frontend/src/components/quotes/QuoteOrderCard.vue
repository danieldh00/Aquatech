<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { convertQuoteToOrder, fetchQuoteOrders, type QuoteOpenLine, type QuoteOrders } from '@/api/quoteOrders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

/**
 * The sales orders of an accepted quote (ADR 0129, TAK-0144): links to every order made from it and, for an
 * administrator, "Offerte omzetten naar bestelling" with a checkbox and quantity per material line (partial allowed,
 * the rest stays open on the quote; labour goes to the work order). A quote with a discount converts only as a whole.
 * The server checks everything and says why it refuses; that text is shown here.
 */

const props = defineProps<{ quoteId: string; accepted: boolean }>()

const data = ref<QuoteOrders | null>(null)
const loaded = ref(false)
const notice = ref<string | null>(null)
const converting = useSubmit()
/** Per quote line: chosen, and the quantity to convert (in units, as typed). */
const chosen = ref<Record<string, boolean>>({})
const amounts = ref<Record<string, string | number>>({}) // a number input hands back a number
const mailCustomer = ref(true)

const orders = computed(() => data.value?.orders ?? (data.value?.order ? [{ ...data.value.order, total_incl_cents: 0 }] : []))
const open = computed(() => data.value?.open ?? null)
const lines = computed<QuoteOpenLine[]>(() => open.value?.lines ?? [])
const discounted = computed(() => open.value?.discounted === true)
const anyOpen = computed(() => lines.value.some((line) => (discounted.value || line.to_order) && line.open_hundredths > 0))
const canConvert = computed(() => props.accepted && can('offertes.bewerken+verkooporders.bewerken') && anyOpen.value && (!discounted.value || orders.value.every((order) => order.status === 'geannuleerd')))

/** A quantity in hundredths as Dutch text ("2,5"). */
function quantity(hundredths: number): string {
  return (hundredths / 100).toLocaleString('nl-NL', { maximumFractionDigits: 2 })
}

/** Loads the orders and the open lines; every open line starts chosen with its whole open quantity. */
async function load(): Promise<void> {
  loaded.value = false
  try {
    data.value = await fetchQuoteOrders(props.quoteId)
    const nextChosen: Record<string, boolean> = {}
    const nextAmounts: Record<string, string> = {}
    for (const line of data.value.open?.lines ?? []) {
      nextChosen[line.id] = line.open_hundredths > 0 && (line.to_order || data.value.open?.discounted === true)
      nextAmounts[line.id] = String(line.open_hundredths / 100)
    }
    chosen.value = nextChosen
    amounts.value = nextAmounts
    loaded.value = true
  } catch {
    data.value = null
  }
}

// Also at the moment the quote is accepted: only then there is something to order (Melding: TAK-0409).
watch(() => [props.quoteId, props.accepted], () => void load(), { immediate: true })

/** The chosen lines in hundredths; a discounted quote always sends everything. */
function picks(): { line_id: string; quantity_hundredths: number }[] | undefined {
  if (discounted.value) return undefined
  const result: { line_id: string; quantity_hundredths: number }[] = []
  for (const line of lines.value) {
    if (!line.to_order || chosen.value[line.id] !== true) continue
    const typed = Number(String(amounts.value[line.id] ?? '').replace(',', '.'))
    const hundredths = line.whole ? Math.round(typed * 100) : line.open_hundredths
    if (Number.isFinite(hundredths) && hundredths > 0) result.push({ line_id: line.id, quantity_hundredths: hundredths })
  }
  return result
}

/** Converts the chosen lines and shows how many articles wait for stock. */
async function convert(): Promise<void> {
  notice.value = null
  const result: { waiting: number; number: string } = { waiting: 0, number: '' }
  const ok = await converting.run(async () => {
    const lines = picks()
    const made = await convertQuoteToOrder(props.quoteId, { ...(lines === undefined ? {} : { lines }), mail: mailCustomer.value })
    result.waiting = made.shortages.length
    result.number = made.order.number
  })
  if (!ok) return
  await load()
  notice.value = `Verkooporder ${result.number} is aangemaakt. ${result.waiting > 0 ? `${String(result.waiting)} artikel(en) wachten op voorraad (backorder).` : 'Alle artikelen zijn gereserveerd.'}`
}
</script>

<template>
  <UiCard
    v-if="loaded && (orders.length > 0 || canConvert)"
    title="Bestelling"
  >
    <ul
      v-if="orders.length > 0"
      class="qo-orders"
    >
      <li
        v-for="order in orders"
        :key="order.id"
      >
        <RouterLink
          v-if="can('verkooporders.inzien')"
          :to="{ name: 'order', params: { id: order.id } }"
        >
          Verkooporder {{ order.number }}
        </RouterLink>
        <span v-else>Verkooporder {{ order.number }}</span>
        <span
          v-if="order.status === 'geannuleerd'"
          class="qo-muted"
        > (geannuleerd)</span>
      </li>
    </ul>
    <template v-if="canConvert">
      <p class="qo-muted">
        <template v-if="discounted">
          Deze offerte heeft een korting en wordt in zijn geheel omgezet, arbeid inbegrepen.
        </template>
        <template v-else>
          Kies de regels en aantallen voor de bestelling. Wat je niet omzet, blijft open op de offerte. Arbeid gaat naar de werkorder.
        </template>
      </p>
      <div class="qo-scroll">
        <table class="grid qo-table">
          <thead>
            <tr>
              <th>Omzetten</th>
              <th>Regel</th>
              <th class="num">
                Offerte
              </th>
              <th class="num">
                Al besteld
              </th>
              <th class="num">
                Nu omzetten
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="line in lines"
              :key="line.id"
            >
              <td>
                <input
                  v-if="line.to_order || discounted"
                  v-model="chosen[line.id]"
                  type="checkbox"
                  :disabled="discounted || line.open_hundredths === 0"
                  :aria-label="`${line.description} omzetten`"
                >
              </td>
              <td>{{ line.code !== '' ? `${line.code} ` : '' }}{{ line.description }}</td>
              <td class="num">
                {{ quantity(line.quantity_hundredths) }} {{ line.unit }}
              </td>
              <td class="num">
                {{ line.converted_hundredths > 0 ? quantity(line.converted_hundredths) : '' }}
              </td>
              <td class="num">
                <span
                  v-if="!line.to_order && !discounted"
                  class="qo-muted"
                >naar werkorder</span>
                <span v-else-if="line.open_hundredths === 0">-</span>
                <input
                  v-else-if="line.whole && !discounted"
                  v-model="amounts[line.id]"
                  class="qo-qty"
                  type="number"
                  inputmode="numeric"
                  min="1"
                  step="1"
                  :max="line.open_hundredths / 100"
                  :disabled="chosen[line.id] !== true"
                  :aria-label="`Aantal ${line.description}`"
                >
                <span v-else>{{ quantity(line.open_hundredths) }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="form-actions qo-actions">
        <label class="chk"><input
          v-model="mailCustomer"
          type="checkbox"
        > Orderbevestiging mailen naar klant</label>
        <UiButton
          variant="primary"
          :busy="converting.busy.value"
          @click="convert"
        >
          Omzetten naar bestelling
        </UiButton>
      </div>
    </template>
    <UiAlert
      v-if="converting.error.value"
      tone="error"
    >
      {{ converting.error.value }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
  </UiCard>
</template>

<style scoped>
.qo-muted {
  color: var(--color-text-muted);
}

.qo-orders {
  margin: 0;
  padding-left: 1.2rem;
}

.qo-scroll {
  overflow-x: auto;
}

.qo-table {
  width: 100%;
}

.qo-table .num {
  text-align: right;
  white-space: nowrap;
}

.qo-qty {
  width: 5.5rem;
  text-align: right;
}

.qo-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  align-items: center;
  justify-content: flex-end;
}
</style>
