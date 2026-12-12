<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchMeldingen, meldingMoment, meldingTone, type MeldingSummary } from '@/api/meldingen'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'

import { can } from '@/session'

import './meldingen.css'

/**
 * Meldingen (ADR 0100): what customers reported in Mijn portaal. Open ones first by default; the newest on top.
 * The server gives at most the 500 newest; a melding opens on its own screen.
 */
const router = useRouter()
const SHOW_OPTIONS = [
  { value: 'open', label: 'Openstaand' },
  { value: 'all', label: 'Alles' },
] as const
const columns = [
  { key: 'number', label: 'Melding' },
  { key: 'customer', label: 'Klant' },
  { key: 'status', label: 'Status', width: 'small' },
  { key: 'created', label: 'Gemeld', width: 'small' },
] as const

const show = ref<string>('open')
const items = ref<MeldingSummary[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)

/** Loads the list for the chosen filter. */
async function load(): Promise<void> {
  loading.value = true
  loadError.value = null
  try {
    items.value = (await fetchMeldingen(show.value === 'open')).items
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch(show, load)
</script>

<template>
  <UiPageHeader
    title="Meldingen"
    subtitle="Storingen, onderhoudsaanvragen en vragen van klanten uit Mijn portaal."
  >
    <template
      v-if="can('beheer')"
      #actions
    >
      <UiButton @click="router.push({ name: 'season-reminders' })">
        Seizoensherinneringen
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="ml-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De meldingen konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy }"
          label="Tonen"
        >
          <UiSelect
            :id="id"
            v-model="show"
            :described-by="describedBy"
            :options="SHOW_OPTIONS"
          />
        </UiField>
      </UiFormGrid>

      <div :aria-busy="loading ? 'true' : 'false'">
        <UiTable
          :columns="columns"
          :rows="items"
          :row-key="(item) => item.id"
          caption="Meldingen"
          :empty="loading ? 'Meldingen laden…' : 'Geen meldingen.'"
        >
          <template #cell-number="{ row }">
            <RouterLink
              class="ml-name"
              :to="{ name: 'melding', params: { id: row.id } }"
            >
              {{ row.number }} · {{ row.subject }}
            </RouterLink>
            <span class="ml-sub">{{ row.kind_label }}<template v-if="row.urgent"> · spoed</template></span>
          </template>
          <template #cell-customer="{ row }">
            <span class="ml-name">{{ row.customer_name || '–' }}</span>
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="row.urgent && row.status === 'nieuw' ? 'danger' : meldingTone(row.status)">
              {{ row.status_label }}
            </UiPill>
          </template>
          <template #cell-created="{ row }">
            {{ meldingMoment(row.created_at) || '–' }}
          </template>
        </UiTable>
      </div>
    </UiCard>
  </div>
</template>
