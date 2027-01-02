<script setup lang="ts">
import { computed, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { checkIndex, type GooglePage } from '@/api/website-figures'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiTable from '@/components/ui/UiTable.vue'

import { opensWebsite } from './figures'

/**
 * Which pages are in Google. The Hub keeps this up to date by itself; the button does it now. Google answers for a few pages at a time,
 * so this goes on until none are left.
 */
const props = defineProps<{ pages: readonly GooglePage[], checked: string | null }>()
const emit = defineEmits<{ checked: [] }>()

const busy = ref(false)
const left = ref<number | null>(null)
const error = ref<string | null>(null)

const known = computed(() => props.pages.filter((page) => page.index !== null))
const missing = computed(() => known.value.flatMap(({ index, ...page }) => (index === null || index.indexed ? [] : [{ ...page, state: index.state, crawled: index.crawled ?? 'Nog nooit' }])))
const columns = [{ key: 'label', label: 'Pagina' }, { key: 'state', label: 'Volgens Google' }, { key: 'crawled', label: 'Laatst bekeken', sortable: false }]

async function check(): Promise<void> {
  busy.value = true
  error.value = null
  left.value = null
  try {
    do left.value = await checkIndex()
    while (left.value > 0)
  } catch (problem) {
    error.value = problem instanceof ApiError ? problem.userMessage : 'Het controleren is gestopt. Probeer het over een paar minuten opnieuw.'
  }
  busy.value = false
  emit('checked')
}
</script>

<template>
  <UiCard title="Staan je pagina's in Google?">
    <template #actions>
      <UiButton
        :busy="busy"
        @click="check"
      >
        {{ !busy ? 'Nu controleren' : left === null ? 'Bezig…' : `Nog ${String(left)}…` }}
      </UiButton>
    </template>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <p class="index-note">
      De Hub controleert dit zelf, twee keer per dag. Dit scherm hoeft niet open te blijven.
      <template v-if="checked">
        Laatste controle: {{ checked }}.
      </template>
    </p>
    <p v-if="known.length === 0">
      Nog niet gecontroleerd. De uitkomst staat hier meestal binnen een half uur.
    </p>
    <template v-else>
      <p>
        <strong>{{ known.length - missing.length }} van {{ pages.length }}</strong> pagina's staan in Google.
        <template v-if="known.length < pages.length">
          {{ pages.length - known.length }} nog niet gecontroleerd.
        </template>
      </p>
      <UiTable
        v-if="missing.length > 0"
        :columns="columns"
        :rows="missing"
        :row-key="(row) => row.key"
        caption="Pagina's die niet in Google staan"
      >
        <template #cell-label="{ row }">
          <RouterLink
            v-if="row.kind && row.id && opensWebsite()"
            class="index-page"
            :to="`/website/${row.kind}/${row.id}`"
          >
            {{ row.label }}
          </RouterLink>
          <span
            v-else
            class="index-page"
          >{{ row.label }}</span>
        </template>
      </UiTable>
    </template>
  </UiCard>
</template>

<style scoped>
.index-note {
  color: var(--color-text-muted);
}

.index-page {
  display: block;
  min-width: 9em;
  padding: 4px 0;
  white-space: normal;
  overflow-wrap: anywhere;
}
</style>
