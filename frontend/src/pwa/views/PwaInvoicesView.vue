<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchInvoices, type InvoiceListRow } from '@/api/invoices'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { can, moduleOn } from '@/session'
import { formatCents } from '@/utils/money'

import { shortDayLabel } from '../dates'
import PwaMaybeLink from '../PwaMaybeLink.vue'
import { screenAllowed } from '../pwa-screens'

/*
 * Openstaande facturen in the mobile app (Melding: TAK-0036): final invoices that are not paid yet, overdue first, with
 * customer, due date and amount; the count and the total are those of the API. Reading only: paying, reminding and
 * crediting stay on the pc. A tap on the customer opens the customer when that part is on.
 */
const allowed = computed(() => screenAllowed('/facturen', can, moduleOn))
const customersOpen = computed(() => screenAllowed('/klanten', can, moduleOn))
const invoices = ref<InvoiceListRow[]>([])
const total = ref(0)
const openCents = ref(0)
const loaded = ref(false)
const failure = ref('')

const overdue = computed(() => invoices.value.filter((invoice) => invoice.overdue))
const sorted = computed(() => [...invoices.value].sort((left, right) => Number(right.overdue) - Number(left.overdue) || left.due_date.localeCompare(right.due_date)))

onMounted(async () => {
  if (!allowed.value) return
  try {
    const page = await fetchInvoices({ status: 'open', sort: { key: 'due', direction: 'asc' }, perPage: 300 })
    invoices.value = page.data
    total.value = page.total
    openCents.value = page.open_cents
    failure.value = ''
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'De facturen konden niet worden geladen.'
  }
  loaded.value = true
})
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      Openstaande facturen
    </h1>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot facturen in de mobiele app.
    </UiAlert>
    <UiAlert
      v-else-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <p
      v-else-if="!loaded"
      aria-busy="true"
    >
      Laden…
    </p>
    <UiCard v-else-if="invoices.length === 0">
      <UiEmpty>Geen openstaande facturen.</UiEmpty>
    </UiCard>
    <template v-else>
      <p class="pwa-muted">
        {{ total }} open, samen {{ formatCents(openCents) }}<template v-if="overdue.length > 0">, waarvan {{ overdue.length }} te laat</template>.
      </p>
      <ul class="pwa-items">
        <li
          v-for="invoice in sorted"
          :key="invoice.id"
        >
          <PwaMaybeLink
            class="pwa-item"
            :to="customersOpen && invoice.customer_id ? `/klanten/${invoice.customer_id}` : null"
          >
            <span class="pwa-item-main">
              <strong>{{ invoice.customer_name }}</strong>
              <span class="pwa-muted">{{ invoice.number ?? 'Concept' }} · vervalt {{ shortDayLabel(invoice.due_date) }}</span>
            </span>
            <span class="pwa-item-side">
              <strong>{{ formatCents(invoice.total_cents) }}</strong>
              <UiPill
                v-if="invoice.overdue"
                tone="danger"
              >Te laat</UiPill>
            </span>
          </PwaMaybeLink>
        </li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
</style>
