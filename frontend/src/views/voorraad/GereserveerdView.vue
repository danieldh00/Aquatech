<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchReservations, reservationsPreload, type Reservation } from '@/api/stock'
import ReservationOwner from '@/components/stock/ReservationOwner.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatQuantity } from '@/utils/quantity'
import type { SortState } from '@/components/ui/sort'
import { rowSortField, textField, useListAddress } from '@/composables/useListAddress'

/**
 * Artikelen > Gereserveerd: what work orders and orders hold of the stock, with a link to them and their customer, and a
 * search on the article (Melding: TAK-0543).
 */

const reservations = ref<Reservation[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const page = ref(1)
const pageSize = ref(50)
const sort = ref<SortState | undefined>(undefined)
const search = ref('')
const columns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Omschrijving' },
  { key: 'owner', label: 'Voor' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'updated_at', label: 'Bijgewerkt' },
]

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchReservations(page.value, search.value)
    if (current !== requestNumber) return
    reservations.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

const { filtered } = useListAddress({
  zoek: textField(search),
  sorteer: rowSortField(sort, () => columns),
}, { page, load })

onMounted(async () => {
  // The page loaded ahead is the plain first page.
  if (filtered) {
    await load()
    return
  }
  const current = ++requestNumber
  try {
    const first = await reservationsPreload.take()
    if (current !== requestNumber) return
    reservations.value = first.data
    total.value = first.total
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
})

function date(value: string | null): string {
  return value === null ? '–' : new Date(value).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Amsterdam' })
}
</script>

<template>
  <UiPageHeader
    title="Gereserveerd"
    subtitle="Voorraad die werkorders en orders vasthouden."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De reserveringen konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <div class="art-filters">
      <UiInput
        v-model="search"
        class="grow"
        type="search"
        aria-label="Zoeken op artikel"
        placeholder="Code, omschrijving, EAN of oud nummer"
        autocomplete="off"
      />
    </div>

    <UiCard>
      <div :aria-busy="loading ? 'true' : 'false'">
        <UiTable
          v-model:row-sort="sort"
          :columns="columns"
          :rows="reservations"
          :row-key="(reservation) => reservation.id"
          caption="Reserveringen"
          :empty="loading ? 'Reserveringen laden…' : search.trim() === '' ? 'Er is niets gereserveerd.' : 'Van dit artikel is niets gereserveerd.'"
        >
          <template #cell-code="{ row }">
            {{ row.code ?? '–' }}
          </template>
          <template #cell-name="{ row }">
            {{ row.name ?? '–' }}
          </template>
          <template #cell-owner="{ row }">
            <ReservationOwner :reservation="row" />
          </template>
          <template #cell-quantity="{ row }">
            {{ formatQuantity(row.quantity) }} {{ row.unit ?? '' }}
          </template>
          <template #cell-updated_at="{ row }">
            {{ date(row.updated_at) }}
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
          :page-sizes="[50]"
        />
      </div>
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}
</style>
