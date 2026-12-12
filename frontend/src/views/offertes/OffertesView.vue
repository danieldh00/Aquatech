<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchQuotes, PER_PAGE, quoteDate, quotesPreload, STATUS_FILTERS, statusTone, type QuoteStatus, type QuoteSummary } from '@/api/quotes'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatCents } from '@/utils/money'

import './quotes.css'

/** Offertes (ADR 0070): all quotes, newest first, with search, status filter and the archive. */

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300

const router = useRouter()

const quotes = ref<QuoteSummary[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
const status = ref<QuoteStatus | ''>('')
const archived = ref(false)
const page = ref(1)
const pageSize = ref(PER_PAGE)

const columns = [
  { key: 'number', label: 'Nummer' },
  { key: 'customer', label: 'Klant' },
  { key: 'status', label: 'Status' },
  { key: 'valid', label: 'Geldig tot' },
  { key: 'total', label: 'Totaal', align: 'right' as const },
]

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer search.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchQuotes({ search: search.value, status: status.value, archived: archived.value, page: page.value })
    if (current !== requestNumber) return
    quotes.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, SEARCH_DELAY_MS)
})
watch([status, archived], () => {
  if (page.value === 1) void load()
  else page.value = 1
})
watch(page, () => {
  void load()
})

onMounted(async () => {
  const current = ++requestNumber
  try {
    const firstPage = await quotesPreload.take()
    if (current !== requestNumber) return
    quotes.value = firstPage.data
    total.value = firstPage.total
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})
</script>

<template>
  <UiPageHeader
    title="Offertes"
    subtitle="Offertes voor klanten. Totalen en btw rekent de server."
  >
    <template #actions>
      <UiButton @click="router.push({ name: 'quote-settings' })">
        Instellingen
      </UiButton>
      <UiButton
        variant="primary"
        @click="router.push({ name: 'quote', params: { id: 'nieuw' } })"
      >
        Nieuwe offerte
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="qt-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De offertes konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy }"
          label="Zoeken"
        >
          <UiInput
            :id="id"
            v-model="search"
            type="search"
            :described-by="describedBy"
            placeholder="Nummer, klant of titel"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Status"
        >
          <UiSelect
            :id="id"
            v-model="status"
            :described-by="describedBy"
            :options="STATUS_FILTERS"
          />
        </UiField>
        <label class="qt-check">
          <input
            v-model="archived"
            type="checkbox"
          >
          Archief tonen
        </label>
      </UiFormGrid>

      <div
        class="qt-list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          :columns="columns"
          :rows="quotes"
          :row-key="(quote) => quote.id"
          caption="Offertes"
          :empty="loading ? 'Offertes laden…' : 'Geen offertes gevonden.'"
        >
          <template #cell-number="{ row }">
            <RouterLink
              class="qt-name"
              :to="{ name: 'quote', params: { id: row.id } }"
            >
              {{ row.number }}
            </RouterLink>
            <span class="qt-sub">{{ row.title ?? '' }} {{ quoteDate(row.quote_date) }}</span>
          </template>
          <template #cell-customer="{ row }">
            <span class="qt-name">{{ row.customer_name || '–' }}</span>
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="statusTone(row)">
              {{ row.status === 'verzonden' && row.expired ? 'Verlopen' : row.status_label }}
            </UiPill>
            <span
              v-if="row.archived_at"
              class="qt-sub"
            >Gearchiveerd</span>
          </template>
          <template #cell-valid="{ row }">
            {{ quoteDate(row.valid_until) }}
          </template>
          <template #cell-total="{ row }">
            {{ formatCents(row.total_cents) }}
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
          :page-sizes="[PER_PAGE]"
        />
      </div>
    </UiCard>
  </div>
</template>
