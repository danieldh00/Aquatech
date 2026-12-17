<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { downloadInvoicePdf, fetchInvoice, type Invoice } from '@/api/invoices'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { can, moduleOn } from '@/session'
import { formatCents } from '@/utils/money'

import { shortDayLabel } from '../dates'
import { usePwaActions } from '../in-pwa'
import PwaMaybeLink from '../PwaMaybeLink.vue'
import { screenAllowed } from '../pwa-screens'

/*
 * One invoice in the mobile app (Melding: TAK-0150): number, customer (opens the customer when that part is on), dates,
 * lines and totals exactly as the API calculated them, and the PDF. Reading only: paying, crediting and reminding stay
 * on the pc.
 */
const props = defineProps<{ id: string }>()

const allowed = computed(() => screenAllowed('/facturen', can, moduleOn))
const customersOpen = computed(() => screenAllowed('/klanten', can, moduleOn))
const invoice = ref<Invoice | null>(null)
const failure = ref('')
const busy = ref(false)

/** Opens the PDF in a new tab. The tab opens on the tap itself (phones block one opened after the wait) and gets the file when it arrives. */
async function openPdf(): Promise<void> {
  busy.value = true
  const tab = window.open('', '_blank')
  try {
    const file = await downloadInvoicePdf(props.id)
    const url = URL.createObjectURL(file.blob)
    if (tab === null) window.location.assign(url)
    else tab.location.href = url
    setTimeout(() => { URL.revokeObjectURL(url) }, 60_000)
  } catch (error) {
    tab?.close()
    failure.value = error instanceof ApiError ? error.userMessage : 'De pdf kon niet worden geopend.'
  }
  busy.value = false
}

usePwaActions(() => (invoice.value === null ? [] : [{ label: 'PDF openen', primary: true, disabled: busy.value, run: () => void openPdf() }]))

onMounted(async () => {
  if (!allowed.value) return
  try {
    invoice.value = await fetchInvoice(props.id)
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'De factuur kon niet worden geladen.'
  }
})
</script>

<template>
  <div class="pwa-page">
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot facturen in de mobiele app.
    </UiAlert>
    <UiAlert
      v-else-if="failure && invoice === null"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <p
      v-else-if="invoice === null"
      aria-busy="true"
    >
      Laden…
    </p>
    <template v-else>
      <h1 class="pwa-title">
        {{ invoice.kind_label }} {{ invoice.number ?? 'Concept' }}
      </h1>
      <UiAlert
        v-if="failure"
        tone="error"
      >
        {{ failure }}
      </UiAlert>
      <UiCard>
        <PwaMaybeLink
          class="pwa-invoice-customer"
          :to="customersOpen && invoice.customer_id ? `/klanten/${invoice.customer_id}` : null"
        >
          <strong>{{ invoice.customer_name }}</strong>
        </PwaMaybeLink>
        <p class="pwa-muted">
          Datum {{ shortDayLabel(invoice.invoice_date) }} · vervalt {{ shortDayLabel(invoice.due_date) }}
          <UiPill
            v-if="invoice.overdue"
            tone="danger"
          >Te laat</UiPill>
          <UiPill v-else>{{ invoice.status_label }}</UiPill>
        </p>
        <p
          v-if="invoice.reference"
          class="pwa-muted"
        >
          Referentie {{ invoice.reference }}
        </p>
      </UiCard>
      <ul class="pwa-items">
        <li
          v-for="line in invoice.lines"
          :key="line.id"
          class="pwa-item"
        >
          <span class="pwa-item-main">
            <strong>{{ line.description }}</strong>
            <span class="pwa-muted">{{ line.quantity }} {{ line.unit ?? '' }} · {{ formatCents(line.unit_price_cents) }}</span>
          </span>
          <span class="pwa-item-side"><strong>{{ formatCents(line.amount_cents) }}</strong></span>
        </li>
      </ul>
      <UiCard>
        <dl class="pwa-invoice-totals">
          <dt>Excl. btw</dt>
          <dd>{{ formatCents(invoice.excl_cents) }}</dd>
          <dt>Btw</dt>
          <dd>{{ formatCents(invoice.vat_cents) }}</dd>
          <dt><strong>Totaal</strong></dt>
          <dd><strong>{{ formatCents(invoice.total_cents) }}</strong></dd>
        </dl>
      </UiCard>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-invoice-customer {
  display: block;
  min-height: 44px;
  color: var(--color-accent);
}

.pwa-invoice-totals {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 6px 12px;
  margin: 0;
}

.pwa-invoice-totals dd {
  margin: 0;
  text-align: right;
}
</style>
