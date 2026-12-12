<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  cancelOrder,
  fetchOrder,
  orderMoment,
  paymentLabel,
  shippingLabel,
  STATUS_LABELS,
  type OrderAddress,
  type OrderDetail,
} from '@/api/webshop'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'

import './web-orders.css'

/**
 * One webshop order (ADR 0046): customer, addresses, lines, totals and payment attempts. A new, unpaid order can be
 * cancelled here; a paid order needs a refund, which follows with returns.
 */

const route = useRoute()

const detail = ref<OrderDetail | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)

const order = computed(() => detail.value?.order ?? null)
const canCancel = computed(() => order.value !== null && order.value.status === 'nieuw' && order.value.pay_status !== 'betaald')

const lineColumns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Omschrijving' },
  { key: 'qty', label: 'Aantal', align: 'right' as const },
  { key: 'price', label: 'Prijs', align: 'right' as const },
  { key: 'total', label: 'Bedrag', align: 'right' as const },
]

async function load(id: string): Promise<void> {
  loading.value = true
  try {
    detail.value = await fetchOrder(id)
    loadError.value = null
  } catch (error) {
    detail.value = null
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

watch(
  () => route.params.id,
  (id) => {
    if (typeof id === 'string') void load(id)
  },
  { immediate: true },
)

/** An address as lines of text. */
function addressLines(address: OrderAddress): string[] {
  return [
    address.company ?? '',
    address.name,
    `${address.street} ${address.house_number}`,
    `${address.postcode} ${address.city}`,
    address.country === 'NL' ? '' : address.country,
  ].filter((line) => line.trim() !== '')
}

// Cancel: asked once, because the stock is freed and the order cannot be placed again.
const confirmOpen = ref(false)
const cancelling = useSubmit()

async function confirmCancel(): Promise<void> {
  const current = order.value
  if (current === null || detail.value === null) return
  const result: { order: OrderDetail['order'] | null } = { order: null }
  const ok = await cancelling.run(async () => {
    result.order = await cancelOrder(current.id)
  })
  if (!ok || result.order === null) return
  detail.value = { ...detail.value, order: result.order }
  confirmOpen.value = false
}
</script>

<template>
  <UiPageHeader
    :title="order ? `Bestelling ${order.number}` : 'Bestelling'"
    :subtitle="order ? orderMoment(order.created_at) : undefined"
  />

  <p class="wo-back">
    <RouterLink :to="{ name: 'orders' }">
      Terug naar bestellingen
    </RouterLink>
  </p>

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De bestelling kon niet worden geladen: {{ loadError }}
  </UiAlert>
  <p
    v-else-if="loading && !order"
    aria-busy="true"
  >
    Bestelling laden…
  </p>

  <div
    v-if="order"
    class="wo-stack"
  >
    <div class="wo-cards">
      <UiCard title="Klant">
        <p class="wo-strong">
          {{ order.name }}
        </p>
        <p>{{ order.email }}</p>
        <p v-if="order.phone">
          {{ order.phone }}
        </p>
        <p class="wo-muted">
          {{ order.guest ? 'Gast (zonder account)' : order.customer_group === 'zakelijk' ? 'Zakelijke klant' : 'Particuliere klant' }}
          <template v-if="order.wholesale">
            · groothandel
          </template>
        </p>
        <p v-if="order.customer_id">
          <RouterLink :to="{ name: 'customer', params: { id: order.customer_id } }">
            Klantkaart
          </RouterLink>
        </p>
      </UiCard>
      <UiCard title="Afleveradres">
        <p
          v-for="line in addressLines(order.address)"
          :key="line"
        >
          {{ line }}
        </p>
        <p class="wo-muted">
          {{ shippingLabel(order.shipping_method) }}
        </p>
      </UiCard>
      <UiCard title="Factuuradres">
        <template v-if="order.billing_address">
          <p
            v-for="line in addressLines(order.billing_address)"
            :key="line"
          >
            {{ line }}
          </p>
        </template>
        <p
          v-else
          class="wo-muted"
        >
          Zelfde als afleveradres
        </p>
      </UiCard>
      <UiCard title="Status">
        <p class="wo-strong">
          {{ STATUS_LABELS[order.status] }}
        </p>
        <p>{{ paymentLabel(order) }}</p>
        <p
          v-if="order.paid_at"
          class="wo-muted"
        >
          Betaald op {{ orderMoment(order.paid_at) }}
        </p>
        <p
          v-if="order.cancelled_at"
          class="wo-muted"
        >
          Geannuleerd op {{ orderMoment(order.cancelled_at) }}
        </p>
        <UiButton
          v-if="canCancel"
          variant="danger"
          @click="confirmOpen = true"
        >
          Annuleren
        </UiButton>
      </UiCard>
    </div>

    <UiCard title="Regels">
      <UiTable
        :columns="lineColumns"
        :rows="order.lines"
        :row-key="(line) => String(line.position)"
        caption="Regels van de bestelling"
      >
        <template #cell-qty="{ row }">
          {{ row.qty }} {{ row.unit }}
        </template>
        <template #cell-price="{ row }">
          {{ formatCents(order.prices_excl ? row.unit_excl_cents : row.unit_incl_cents) }}
        </template>
        <template #cell-total="{ row }">
          {{ formatCents(order.prices_excl ? row.line_excl_cents : row.line_incl_cents) }}
        </template>
      </UiTable>
      <dl class="wo-totals">
        <dt>Verzendkosten (excl. btw)</dt>
        <dd>{{ formatCents(order.shipping_excl_cents) }}</dd>
        <dt>Totaal excl. btw</dt>
        <dd>{{ formatCents(order.excl_cents) }}</dd>
        <dt>Btw</dt>
        <dd>{{ formatCents(order.vat_cents) }}</dd>
        <dt class="wo-strong">
          Totaal incl. btw
        </dt>
        <dd class="wo-strong">
          {{ formatCents(order.total_incl_cents) }}
        </dd>
      </dl>
      <p
        v-if="order.note"
        class="wo-note"
      >
        Opmerking van de klant: {{ order.note }}
      </p>
    </UiCard>

    <UiCard
      v-if="detail && detail.payments.length > 0"
      title="Betaalpogingen"
    >
      <ul class="wo-payments">
        <li
          v-for="payment in detail.payments"
          :key="payment.provider_id"
        >
          {{ orderMoment(payment.created_at) }} · {{ payment.status }} · {{ formatCents(payment.amount_cents) }}
        </li>
      </ul>
    </UiCard>
  </div>

  <UiDialog
    v-model:open="confirmOpen"
    title="Bestelling annuleren"
  >
    <p>De voorraad komt weer vrij. Een geannuleerde bestelling kan niet terug.</p>
    <UiAlert
      v-if="cancelling.error.value"
      tone="error"
    >
      {{ cancelling.error.value }}
    </UiAlert>
    <template #actions>
      <UiButton @click="confirmOpen = false">
        Niet annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="cancelling.busy.value"
        @click="confirmCancel"
      >
        Annuleren
      </UiButton>
    </template>
  </UiDialog>
</template>
