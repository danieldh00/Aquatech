<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { downloadTimesheet, fetchStaff, fetchTimesheet, today, type StaffMember, type Timesheet } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { dayField, idField, useListAddress } from '@/composables/useListAddress'

import './workorders.css'

/**
 * Urenstaat (ADR 0080): booked hours and used material over a period (at most 400 days), per employee, with the
 * Excel download. Without the right `planning` the server only gives the own lines.
 */

const canPlan = can('planning.inzien')
const from = ref(`${today().slice(0, 8)}01`)
const to = ref(today())
const userId = ref('')
const staff = ref<StaffMember[]>([])
const sheet = ref<Timesheet | null>(null)
const loading = useSubmit()
const exporting = useSubmit()

const staffOptions = computed(() => [{ value: '', label: 'Iedereen' }, ...staff.value.map((member) => ({ value: member.id, label: member.name }))])
const perPerson = computed(() => (sheet.value?.sheets.find((part) => part.name === 'Per medewerker')?.rows ?? []).map((row, index) => ({ key: String(index), name: String(row[0] ?? ''), hours: row[1] ?? '' })))
const columns = [
  { key: 'name', label: 'Medewerker' },
  { key: 'hours', label: 'Uren', align: 'right' as const },
]

const hoursText = computed(() => new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 2 }).format(sheet.value?.hours ?? 0))

// The button loads the sheet, so a date alone changes nothing on screen yet.
useListAddress({
  van: { ...dayField(from), local: true },
  tot: { ...dayField(to), local: true },
  medewerker: { ...idField(userId), local: true },
}, { load })

async function load(): Promise<void> {
  await loading.run(async () => {
    sheet.value = await fetchTimesheet({ from: from.value, to: to.value, userId: userId.value || undefined })
  })
}

async function download(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadTimesheet({ from: from.value, to: to.value, userId: userId.value || undefined })
    const url = URL.createObjectURL(file.blob)
    const link = document.createElement('a')
    link.href = url
    link.download = file.filename
    link.click()
    setTimeout(() => {
      URL.revokeObjectURL(url)
    }, 1000)
  })
}

onMounted(async () => {
  if (canPlan) {
    staff.value = await fetchStaff().catch((error: unknown) => {
      if (!(error instanceof ApiError)) throw error
      return []
    })
  }
  await load()
})
</script>

<template>
  <UiPageHeader
    title="Urenstaat"
    :subtitle="canPlan ? 'Geboekte uren en materiaal van iedereen.' : 'Jouw geboekte uren en materiaal.'"
  />

  <div class="wo-stack">
    <UiCard>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Vanaf"
          :error="loading.fieldError('from')"
        >
          <UiInput
            :id="id"
            v-model="from"
            type="date"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Tot en met"
          :error="loading.fieldError('to')"
        >
          <UiInput
            :id="id"
            v-model="to"
            type="date"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-if="canPlan"
          v-slot="{ id, describedBy }"
          label="Medewerker"
        >
          <UiSelect
            :id="id"
            v-model="userId"
            :described-by="describedBy"
            :options="staffOptions"
          />
        </UiField>
      </UiFormGrid>
      <UiAlert
        v-if="loading.error.value || exporting.error.value"
        tone="error"
      >
        {{ loading.error.value ?? exporting.error.value }}
      </UiAlert>
      <div class="wo-actions">
        <UiButton
          :busy="loading.busy.value"
          @click="load"
        >
          Tonen
        </UiButton>
        <UiButton
          :busy="exporting.busy.value"
          @click="download"
        >
          Exporteer naar Excel
        </UiButton>
      </div>
    </UiCard>

    <UiCard
      v-if="sheet"
      title="Samenvatting"
    >
      <p class="wo-total">
        {{ hoursText }} uur in {{ sheet.hour_lines }} regels · {{ sheet.material_lines }} materiaalregels
      </p>
      <UiAlert
        v-if="sheet.truncated"
        tone="warning"
      >
        Te veel regels voor één staat: kies een kortere periode.
      </UiAlert>
      <UiTable
        :columns="columns"
        :rows="perPerson"
        :row-key="(row) => row.key"
        caption="Uren per medewerker"
        empty="Geen uren in deze periode."
      >
        <template #cell-hours="{ row }">
          {{ row.hours }}
        </template>
      </UiTable>
    </UiCard>
  </div>
</template>
