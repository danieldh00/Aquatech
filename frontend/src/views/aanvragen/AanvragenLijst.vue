<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchInquiries, INQUIRIES_PER_PAGE, inquiryTone, type InquirySite, type InquirySummary } from '@/api/inquiries'
import { momentLabel } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { choiceField, idField, textField, useListAddress } from '@/composables/useListAddress'

/**
 * The aanvragen of one site (Melding: TAK-0620), new ones first; searched, filtered and paged on the server. A row opens
 * the aanvraag. It starts with what is not closed yet.
 */
const props = defineProps<{ site: InquirySite; title: string; subtitle: string; noneYet?: string }>()

const items = ref<InquirySummary[]>([])
const total = ref(0)
const kinds = ref<Record<string, string>>({})
const loading = ref(true)
const loadError = ref<string | null>(null)

const search = ref('')
const status = ref('open')
const kind = ref('')
const page = ref(1)
const pageSize = ref(INQUIRIES_PER_PAGE)

const statusOptions = [
  { value: 'open', label: 'Alles wat open staat' },
  { value: 'nieuw', label: 'Nieuw' },
  { value: 'in_behandeling', label: 'In behandeling' },
  { value: 'wacht_op_klant', label: 'Wacht op klant' },
  { value: 'afgehandeld', label: 'Afgehandeld' },
  { value: 'alles', label: 'Alles' },
]
const kindOptions = computed(() => [{ value: '', label: 'Alle onderwerpen' }, ...Object.entries(kinds.value).map(([value, label]) => ({ value, label }))])

// The server decides the order: new ones first, then the newest.
const columns = [
  { key: 'number', label: 'Aanvraag', sortable: false },
  { key: 'name', label: 'Klant', sortable: false },
  { key: 'excerpt', label: 'Onderwerp', sortable: false },
  { key: 'assignee_name', label: 'Behandelaar', sortable: false },
  { key: 'status', label: 'Status', sortable: false },
]
const empty = computed(() => {
  if (loading.value) return 'Aanvragen laden…'
  if (search.value.trim() !== '' || kind.value !== '' || status.value !== 'open') return 'Geen aanvragen gevonden.'
  return props.noneYet ?? 'Er staat niets open.'
})

function detail(row: InquirySummary): RouteLocationRaw {
  return { name: 'inquiry', params: { site: row.site, id: row.id } }
}

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer filter.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchInquiries({ site: props.site, status: status.value, kind: kind.value, search: search.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    items.value = result.items
    total.value = result.total
    kinds.value = result.kinds
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

useListAddress({ zoek: textField(search), status: choiceField(status, statusOptions), onderwerp: idField(kind) }, { page, pageSize, load })

onMounted(load)
</script>

<template>
  <UiPageHeader
    :title="title"
    :subtitle="subtitle"
  />
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De aanvragen konden niet worden geladen: {{ loadError }}
  </UiAlert>

  <div class="filters">
    <UiInput
      id="aanvragen-zoek"
      v-model="search"
      class="grow"
      type="search"
      aria-label="Zoeken"
      placeholder="Zoek op nummer, naam of bericht"
      autocomplete="off"
    />
    <UiSelect
      id="aanvragen-status"
      v-model="status"
      class="auto"
      aria-label="Status"
      :options="statusOptions"
    />
    <UiSelect
      id="aanvragen-onderwerp"
      v-model="kind"
      class="auto"
      aria-label="Onderwerp"
      :options="kindOptions"
    />
  </div>

  <div :aria-busy="loading ? 'true' : 'false'">
    <UiTable
      :columns="columns"
      :rows="items"
      :row-key="(row) => row.id"
      :row-to="detail"
      :caption="title"
      :empty="empty"
    >
      <template #cell-number="{ row }">
        <RouterLink
          class="number"
          :to="detail(row)"
        >
          {{ row.number }}
        </RouterLink>
        <span class="sub">{{ momentLabel(row.created_at) }}</span>
      </template>
      <template #cell-name="{ row }">
        {{ row.name }}
        <span
          v-if="row.customer_name && row.customer_name !== row.name"
          class="sub"
        >{{ row.customer_name }}</span>
      </template>
      <template #cell-excerpt="{ row }">
        {{ row.excerpt }}
        <span class="sub">{{ row.kind_label }}</span>
      </template>
      <template #cell-assignee_name="{ row }">
        {{ row.assignee_name ?? 'Niemand' }}
      </template>
      <template #cell-status="{ row }">
        <UiPill :tone="inquiryTone(row.status)">
          {{ row.status_label }}
        </UiPill>
      </template>
    </UiTable>
    <UiPager
      v-model:page="page"
      v-model:page-size="pageSize"
      :total="total"
      unit="aanvragen"
      simple
    />
  </div>
</template>

<style scoped>
.filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: flex-start;
  margin-bottom: 10px;
}

.filters .grow {
  flex: 1 1 260px;
  width: auto;
}

.filters .auto {
  flex: 0 0 auto;
  width: auto;
}

.number {
  color: var(--at-navy);
  font-weight: 700;
  text-decoration: none;
  white-space: nowrap;
}

.number:hover {
  text-decoration: underline;
}

.sub {
  display: block;
  color: var(--color-text-muted);
  font-size: 13px;
}
</style>
