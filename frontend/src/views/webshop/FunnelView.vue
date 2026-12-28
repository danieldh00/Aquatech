<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { downloadFunnel, fetchFunnel, type FunnelReport } from '@/api/webshop-insights'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'

import SalesTabs from '../sales/SalesTabs.vue'
import { WEBSHOP_SUBTITLE, webshopTabs, WEBSHOP_TITLE } from './webshop-tabs'

import '../sales/sales.css'
import './web-orders.css'
import { shortDay } from '@/utils/day'
import { choiceField, useListAddress } from '@/composables/useListAddress'

/** Webshopbestellingen > Funnel: how far visitors get, from product page to order, for a chosen period. */

const periods = [
  { value: '7', label: 'Laatste 7 dagen' },
  { value: '30', label: 'Laatste 30 dagen' },
  { value: '90', label: 'Laatste 90 dagen' },
  { value: '365', label: 'Laatste 12 maanden' },
]

const days = ref('30')
const report = ref<FunnelReport | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const exporting = useSubmit()
let requestId = 0

const total = computed(() => (report.value ? [...report.value.steps, ...report.value.extra].reduce((sum, step) => sum + step.count, 0) : 0))

const stepColumns = [
  { key: 'label', label: 'Stap' },
  { key: 'count', label: 'Aantal', align: 'right' as const },
  { key: 'share', label: 'Ten opzichte van de vorige stap', align: 'right' as const },
]
const extraColumns = [
  { key: 'label', label: 'Ook geteld' },
  { key: 'count', label: 'Aantal', align: 'right' as const },
]

/** A number in Dutch notation. */
function number(value: number): string {
  return value.toLocaleString('nl-NL')
}

/** Loads the funnel of the chosen period; a slower older answer never replaces a newer one. */
async function load(): Promise<void> {
  const current = ++requestId
  loading.value = true
  loadError.value = null
  try {
    const result = await fetchFunnel(Number(days.value))
    if (current === requestId) report.value = result
  } catch (error) {
    if (current === requestId) loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestId) loading.value = false
  }
}

/** The funnel as an Excel file. */
async function exportExcel(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadFunnel(Number(days.value))
    saveFile(file.blob, file.filename)
  })
}

useListAddress({ dagen: choiceField(days, periods) }, { load })

onMounted(() => void load())
</script>

<template>
  <UiPageHeader
    :title="WEBSHOP_TITLE"
    :subtitle="WEBSHOP_SUBTITLE"
  />
  <SalesTabs
    label="Webshopbestellingen"
    current="funnel"
    :items="webshopTabs()"
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    Kan de funnel niet laden: {{ loadError }}
  </UiAlert>
  <UiAlert
    v-if="exporting.error.value"
    tone="error"
  >
    {{ exporting.error.value }}
  </UiAlert>

  <div class="sl-filters">
    <UiSelect
      id="fn-days"
      v-model="days"
      class="auto"
      aria-label="Periode"
      :options="periods"
    />
    <UiButton
      :disabled="total === 0"
      :busy="exporting.busy.value"
      @click="exportExcel"
    >
      Exporteer naar Excel
    </UiButton>
    <span class="wo-note">{{ report ? `${shortDay(report.from)} t/m ${shortDay(report.to)}` : '' }}</span>
  </div>
  <p class="wo-note">
    Hoe ver bezoekers van de webshop komen: van productpagina tot bestelling. Het zijn aantallen paginaweergaven en acties, geen unieke bezoekers, dus de percentages zijn indicatief. Medewerkers, voorbeelden en robots tellen niet mee en er wordt nooit bewaard wie het was.
  </p>

  <div :aria-busy="loading ? 'true' : 'false'">
    <p
      v-if="report && total === 0"
      class="wo-note"
    >
      Nog niets geteld in deze periode. De telling begint zodra bezoekers de webshop gebruiken.
    </p>
    <template v-else>
      <UiTable
        :columns="stepColumns"
        :rows="report?.steps ?? []"
        :row-key="(row) => row.key"
        caption="Funnel"
        :empty="loading ? 'Funnel laden…' : 'Geen gegevens.'"
      >
        <template #cell-count="{ row }">
          {{ number(row.count) }}
        </template>
        <template #cell-share="{ row }">
          {{ row.of_previous === null ? '–' : `${String(row.of_previous).replace('.', ',')}%` }}
        </template>
      </UiTable>
      <UiTable
        class="wo-list"
        :columns="extraColumns"
        :rows="report?.extra ?? []"
        :row-key="(row) => row.key"
        caption="Ook geteld"
        empty=""
      >
        <template #cell-count="{ row }">
          {{ number(row.count) }}
        </template>
      </UiTable>
    </template>
  </div>
</template>
