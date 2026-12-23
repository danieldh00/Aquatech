<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchReservations, reservationsPreload, type Reservation } from '@/api/stock'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatQuantity } from '@/utils/quantity'

/**
 * Artikelen > Gereserveerd: what work orders and webshop orders hold of the stock. Work orders and orders come to the
 * new app in a later wave; until then the holder shows by kind only.
 */

const reservations = ref<Reservation[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const page = ref(1)
const pageSize = ref(50)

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
    const result = await fetchReservations(page.value)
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

watch(page, () => {
  void load()
})

onMounted(async () => {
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
    subtitle="Voorraad die werkorders en webshopbestellingen vasthouden."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De reserveringen konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <div :aria-busy="loading ? 'true' : 'false'">
        <UiTable
          :columns="columns"
          :rows="reservations"
          :row-key="(reservation) => reservation.id"
          caption="Reserveringen"
          :empty="loading ? 'Reserveringen laden…' : 'Er is niets gereserveerd.'"
        >
          <template #cell-code="{ row }">
            {{ row.code ?? '–' }}
          </template>
          <template #cell-name="{ row }">
            {{ row.name ?? '–' }}
          </template>
          <template #cell-owner="{ row }">
            {{ row.owner === 'werkorder' ? 'Werkorder' : 'Webshopbestelling' }}
            <template v-if="row.part_of">
              (onderdeel van {{ row.part_of }})
            </template>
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
