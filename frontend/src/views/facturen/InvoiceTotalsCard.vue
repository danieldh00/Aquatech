<script setup lang="ts">
import { GROUP_LABELS, type Invoice, type InvoicePreview, type RevenueGroup } from '@/api/invoices'
import UiCard from '@/components/ui/UiCard.vue'
import { formatCents } from '@/utils/money'

/** Totals as the server calculated them (preview of a draft, or the stored final invoice). */
defineProps<{ totals: Invoice | InvoicePreview; isDraft: boolean }>()
</script>

<template>
  <UiCard
    title="Totaal"
    :class="{ 'iv-totals-card': !isDraft }"
  >
    <div
      v-if="(totals.categories ?? []).length > 1"
      class="iv-categories"
    >
      <p class="iv-sub">
        Omzet per categorie (voor de boekhouding)
      </p>
      <dl class="iv-totals">
        <template
          v-for="row in totals.categories ?? []"
          :key="`${row.group}-${String(row.rate)}`"
        >
          <dt>{{ GROUP_LABELS[row.group as RevenueGroup] ?? row.group }} ({{ row.rate }}%)</dt>
          <dd>{{ formatCents(row.excl_cents) }}</dd>
        </template>
      </dl>
    </div>
    <dl class="iv-totals">
      <template v-if="totals.discount_total_cents !== 0">
        <dt>Subtotaal</dt>
        <dd>{{ formatCents(totals.subtotal_cents) }}</dd>
        <dt>Korting</dt>
        <dd>− {{ formatCents(totals.discount_total_cents) }}</dd>
      </template>
      <dt>Totaal excl. btw</dt>
      <dd>{{ formatCents(totals.excl_cents) }}</dd>
      <template
        v-for="row in totals.vat"
        :key="row.rate"
      >
        <dt>Btw {{ row.rate }}% over {{ formatCents(row.excl_cents) }}</dt>
        <dd>{{ formatCents(row.vat_cents) }}</dd>
      </template>
      <dt class="iv-strong">
        Totaal
      </dt>
      <dd class="iv-strong">
        {{ formatCents(totals.total_cents) }}
      </dd>
    </dl>
  </UiCard>
</template>
