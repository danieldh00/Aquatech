<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { assignSignUp, fetchSignUps, type SignUp } from '@/api/price-agreements'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'
import type { SortState } from '@/components/ui/sort'
import { rowSortField, useListAddress } from '@/composables/useListAddress'

/**
 * Klanten > Nieuwe aanmeldingen (Prijsafspraken, ADR 0150): business sign-ups from the webshop with their VIES check.
 * Basis is proposed; one choice and "Indelen" makes it business in the chosen group.
 */

/** A moment from the API as "12 dec 2026" in Amsterdam time. */
function shortDate(iso: string): string {
  return new Date(iso).toLocaleDateString('nl-NL', { dateStyle: 'medium', timeZone: 'Europe/Amsterdam' })
}

const rows = ref<SignUp[]>([])
const groups = ref<{ id: string; name: string }[]>([])
const chosen = reactive<Record<string, string>>({})
const loading = ref(true)
const busyId = ref<string | null>(null)
const error = ref<string | null>(null)
const done = ref<string | null>(null)

const columns = [
  { key: 'requested_at', label: 'Datum', width: 'small' as const },
  { key: 'company', label: 'Bedrijf' },
  { key: 'vat', label: 'Btw / VIES' },
  { key: 'now', label: 'Nu' },
  { key: 'group', label: 'Prijsgroep' },
  { key: 'action', label: '', width: 'small' as const },
]

const sort = ref<SortState | undefined>(undefined)
useListAddress({ sorteer: rowSortField(sort, () => columns) })

const groupOptions = computed(() => [{ value: '', label: 'Geen prijsgroep (normale prijs)' }, ...groups.value.map((group) => ({ value: group.id, label: group.name }))])

const vatTone: Record<string, 'success' | 'danger' | 'neutral'> = { geldig: 'success', ongeldig: 'danger', onbereikbaar: 'neutral' }
const vatLabel: Record<string, string> = { geldig: 'geldig', ongeldig: 'ongeldig', onbereikbaar: 'VIES niet bereikbaar' }

/** What the customer pays now: the group name, or the normal (private) price. */
function nowLabel(row: SignUp): string {
  if (row.customer_group !== 'zakelijk') return 'Particulier'
  return groups.value.find((group) => group.id === row.price_group_id)?.name ?? 'Zakelijk, geen groep'
}

function remember(list: SignUp[]): void {
  rows.value = list
  for (const row of list) {
    if (chosen[row.id] === undefined) chosen[row.id] = row.price_group_id ?? groups.value.find((group) => group.name === 'Basis')?.id ?? ''
  }
}

async function load(): Promise<void> {
  loading.value = true
  try {
    const result = await fetchSignUps()
    groups.value = result.groups
    remember(result.data)
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

async function place(row: SignUp): Promise<void> {
  busyId.value = row.id
  error.value = null
  done.value = null
  try {
    remember(await assignSignUp(row.id, chosen[row.id] === '' ? null : (chosen[row.id] ?? null)))
    done.value = `${row.company_name ?? row.name} is ingedeeld.`
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    busyId.value = null
  }
}

onMounted(load)
</script>

<template>
  <UiPageHeader
    title="Nieuwe aanmeldingen"
    subtitle="Zakelijke aanmeldingen uit de webshop. Het btw-nummer is gecontroleerd in VIES. Tot je indeelt betaalt de klant de normale prijs. Na Indelen krijgt de klant een mail dat het zakelijke account is goedgekeurd."
  />

  <UiAlert
    v-if="error"
    tone="error"
  >
    {{ error }}
  </UiAlert>
  <UiAlert
    v-if="done"
    tone="success"
  >
    {{ done }}
  </UiAlert>

  <UiCard :title="`In te delen (${rows.length})`">
    <UiTable
      v-model:row-sort="sort"
      :columns="columns"
      :rows="rows"
      :row-key="(row) => row.id"
      caption="Nieuwe zakelijke aanmeldingen"
      :empty="loading ? 'Laden…' : 'Er zijn geen aanmeldingen om in te delen.'"
    >
      <template #cell-requested_at="{ row }">
        {{ row.requested_at ? shortDate(row.requested_at) : '' }}
      </template>
      <template #cell-company="{ row }">
        <RouterLink :to="{ name: 'customer', params: { id: row.id } }">
          {{ row.company_name ?? row.name }}
        </RouterLink>
        <small
          v-if="row.kvk_number"
          class="muted"
        >KvK {{ row.kvk_number }}</small>
      </template>
      <template #cell-vat="{ row }">
        <span v-if="row.vat_number">{{ row.vat_number }}</span>
        <UiPill
          v-if="row.vat_status"
          :tone="vatTone[row.vat_status] ?? 'neutral'"
        >
          {{ vatLabel[row.vat_status] ?? row.vat_status }}
        </UiPill>
        <span
          v-else-if="!row.vat_number"
          class="muted"
        >geen btw-nummer</span>
      </template>
      <template #cell-now="{ row }">
        {{ nowLabel(row) }}
      </template>
      <template #cell-group="{ row }">
        <UiSelect
          :id="`signup-${row.id}`"
          :aria-label="`Prijsgroep voor ${row.company_name ?? row.name}`"
          :model-value="chosen[row.id] ?? ''"
          :options="groupOptions"
          @update:model-value="chosen[row.id] = String($event)"
        />
      </template>
      <template #cell-action="{ row }">
        <UiButton
          v-if="can('instellingen.bewerken')"
          variant="primary"
          :busy="busyId === row.id"
          @click="place(row)"
        >
          Indelen
        </UiButton>
      </template>
    </UiTable>
  </UiCard>
</template>

<style scoped>
small.muted {
  display: block;
}
</style>
