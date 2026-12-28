<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { fetchCatalogue } from '@/api/articles'
import { ApiError } from '@/api/errors'
import {
  createPriceGroup, deletePriceGroup, fetchPriceAgreements, formatAdjustment, parseAdjustment, renamePriceGroup,
  savePriceGroupRules, type PriceAgreementsOverview, type PriceGroup, type PriceGroupRule,
} from '@/api/price-agreements'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'
import { keepTyped } from '@/utils/keep-typed'

import PriceGroupDialog from './prijsafspraken/PriceGroupDialog.vue'
import PriceMatrix, { type MatrixCategory } from './prijsafspraken/PriceMatrix.vue'

/**
 * Beheer > Prijsafspraken (ADR 0150, Melding: TAK-0043): price groups and per group and category a discount or surcharge
 * on the gross price. A sub-category without a value inherits from its parent.
 */

const groups = ref<PriceGroup[]>([])
const categories = ref<MatrixCategory[]>([])
const cells = ref<Record<string, string>>({})
/** The cells and the version as the server sent them last. */
let loadedCells: Record<string, string> = {}
let version: string | undefined
const loading = ref(true)
const loadError = ref<string | null>(null)
const formError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const changing = useSubmit()
const dialogOpen = ref(false)
const dialogMode = ref<'new' | 'rename' | 'remove'>('new')
const dialogGroup = ref<PriceGroup | null>(null)

/** Takes over the server state; with `keep` the typed but unsaved cells of groups that still exist stay. */
function fill(overview: PriceAgreementsOverview, keep = false): void {
  groups.value = overview.groups
  const next: Record<string, string> = {}
  for (const rule of overview.rules) next[`${rule.price_group_id}|${rule.category_id}`] = formatAdjustment(rule.adjustment_bp)
  if (keep) {
    const known = new Set(overview.groups.map((group) => group.id))
    const merged = keepTyped(cells.value, loadedCells, next)
    cells.value = Object.fromEntries(Object.entries(merged).filter(([key]) => known.has(key.split('|')[0] ?? '')))
  } else {
    cells.value = { ...next }
  }
  loadedCells = next
  version = overview.version
}

onMounted(async () => {
  try {
    const [overview, catalogue] = await Promise.all([fetchPriceAgreements(), fetchCatalogue()])
    categories.value = catalogue.categories
      .filter((category) => !category.archived)
      .map((category) => ({ id: category.id, parent_id: category.parent_id, level: category.level, name: category.name }))
    fill(overview)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

async function submit(): Promise<void> {
  notice.value = null
  formError.value = null
  const rules: PriceGroupRule[] = []
  for (const [key, text] of Object.entries(cells.value)) {
    const value = parseAdjustment(text)
    if (value === undefined) continue
    if (value === null) {
      formError.value = 'Een waarde is een korting tot 90 (bijvoorbeeld 15 of −15) of een opslag tot 100 met een plus (+10).'
      return
    }
    const [groupId = '', categoryId = ''] = key.split('|')
    rules.push({ price_group_id: groupId, category_id: categoryId, adjustment_bp: value })
  }
  const ok = await saving.run(async () => {
    try {
      fill(await savePriceGroupRules(rules, version))
    } catch (error) {
      // Somebody else saved meanwhile: show their values too, so the next save holds both.
      if (error instanceof ApiError && error.code === 'changed') fill(await fetchPriceAgreements(), true)
      throw error
    }
  })
  if (ok) notice.value = 'De prijsafspraken zijn opgeslagen.'
}

function openDialog(mode: 'new' | 'rename' | 'remove', group: PriceGroup | null = null): void {
  dialogMode.value = mode
  dialogGroup.value = group
  changing.error.value = null
  dialogOpen.value = true
}

async function saveGroup(name: string): Promise<void> {
  const group = dialogGroup.value
  const ok = await changing.run(async () => {
    fill(group === null ? await createPriceGroup(name) : await renamePriceGroup(group.id, name), true)
  })
  if (ok) dialogOpen.value = false
}

async function removeGroup(moveTo: string | null): Promise<void> {
  const group = dialogGroup.value
  if (group === null) return
  const ok = await changing.run(async () => {
    fill(await deletePriceGroup(group.id, moveTo), true)
  })
  if (ok) dialogOpen.value = false
}
</script>

<template>
  <UiPageHeader
    title="Prijsafspraken"
    subtitle="Aanpassing in % op de brutoprijs (excl. btw) per prijsgroep en productcategorie. Typ 15 of −15 voor 15% korting en +10 voor 10% opslag; 0 betekent geen aanpassing. Een leeg vak erft de waarde van de hoofdcategorie (grijs). Een opslag ziet de klant nooit: alleen de eindprijs. Een artikel met Geen klantkorting krijgt geen korting, wel een opslag."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De prijsafspraken konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="loading">
      Laden…
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="formError ?? saving.error.value"
      tone="error"
    >
      {{ formError ?? saving.error.value }}
    </UiAlert>

    <form
      v-if="!loading && !loadError"
      class="matrix-form"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Prijsgroepen per categorie">
        <PriceMatrix
          v-model="cells"
          :categories="categories"
          :groups="groups"
          @rename="openDialog('rename', $event)"
          @remove="openDialog('remove', $event)"
        />
        <div class="form-actions">
          <UiButton @click="openDialog('new')">
            + Prijsgroep
          </UiButton>
          <UiButton
            type="submit"
            variant="primary"
            :busy="saving.busy.value"
          >
            Opslaan
          </UiButton>
        </div>
      </UiCard>
    </form>
  </div>

  <PriceGroupDialog
    v-model:open="dialogOpen"
    :mode="dialogMode"
    :group="dialogGroup"
    :groups="groups"
    :busy="changing.busy.value"
    :error="changing.fieldError('name') ?? changing.fieldError('move_to') ?? changing.error.value"
    @save="saveGroup"
    @remove="removeGroup"
  />
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.matrix-form {
  min-width: 0;
}

.form-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 16px;
}
</style>
