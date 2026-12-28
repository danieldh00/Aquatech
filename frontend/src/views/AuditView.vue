<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { moment } from '@/api/backups'
import { fetchAudit, type AuditEntry } from '@/api/audit'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiTable from '@/components/ui/UiTable.vue'

/**
 * Beheer > Systeem > Logboeken, tab Auditlog: sign-ins (also failed ones), 2FA, users and settings. Passwords, codes and
 * keys are never logged. Read only; searched on a part of the event name.
 */

const SEARCH_DELAY_MS = 300

const entries = ref<AuditEntry[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
const page = ref(1)
const pageSize = ref(50)
let requestNumber = 0
let searchTimer: ReturnType<typeof setTimeout> | undefined

const columns = [
  { key: 'at', label: 'Tijdstip', width: 'medium' as const },
  { key: 'event', label: 'Gebeurtenis' },
  { key: 'user', label: 'Gebruiker', width: 'medium' as const },
  { key: 'ip', label: 'IP-adres', sortKey: 'ip_address', width: 'medium' as const },
  { key: 'detail', label: 'Details' },
]

function rowKey(row: AuditEntry): string {
  return row.id
}

/** The stored context as one readable line. */
function detailOf(entry: AuditEntry): string {
  if (entry.context === null) return ''
  return Object.entries(entry.context)
    .map(([key, value]) => `${key}: ${String(value)}`)
    .join(', ')
}

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchAudit(search.value, page.value, pageSize.value)
    if (current !== requestNumber) return
    entries.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, SEARCH_DELAY_MS)
})
watch([page, pageSize], () => {
  void load()
})
onMounted(() => {
  void load()
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})
</script>

<template>
  <UiPageHeader
    title="Auditlog"
    subtitle="Beveiligingsgebeurtenissen: inloggen (ook mislukte pogingen), uitloggen, gebruikers en instellingen. Wachtwoorden, codes en sleutels worden nooit vastgelegd."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      Het auditlog kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiCard>
      <UiField
        v-slot="{ id, describedBy }"
        label="Zoeken"
      >
        <UiInput
          :id="id"
          v-model="search"
          type="search"
          :described-by="describedBy"
          placeholder="Deel van de gebeurtenis, bijvoorbeeld login"
          autocomplete="off"
        />
      </UiField>
    </UiCard>
    <UiCard>
      <UiTable
        :columns="columns"
        :rows="entries"
        :row-key="rowKey"
        caption="Auditlog"
        :empty="loading ? 'Laden…' : 'Geen gebeurtenissen gevonden.'"
      >
        <template #cell-at="{ row }">
          {{ moment(row.occurred_at) }}
        </template>
        <template #cell-event="{ row }">
          <strong>{{ row.event }}</strong>
        </template>
        <template #cell-user="{ row }">
          {{ row.user ?? '–' }}
        </template>
        <template #cell-ip="{ row }">
          {{ row.ip_address ?? '–' }}
        </template>
        <template #cell-detail="{ row }">
          {{ detailOf(row) }}
        </template>
      </UiTable>
      <UiPager
        v-model:page="page"
        v-model:page-size="pageSize"
        :total="total"
      />
    </UiCard>
  </div>
</template>
