<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import {
  categoryLabels,
  categoryTreeOrder,
  cataloguePreload,
  createUnit,
  deleteUnit,
  fetchCatalogue,
  type Brand,
  type Catalogue,
  type Category,
  type Kind,
} from '@/api/articles'
import { ApiError } from '@/api/errors'
import CategoryMergeDialog from '@/components/articles/CategoryMergeDialog.vue'
import IndelingBrandDialog from '@/components/articles/IndelingBrandDialog.vue'
import IndelingCategoryDialog from '@/components/articles/IndelingCategoryDialog.vue'
import IndelingKindDialog from '@/components/articles/IndelingKindDialog.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

/**
 * Artikelen > Indeling: the categories (five levels), the brands and kinds that build the article code, and the units.
 * After every save the catalogue is read again, so counts and "in use" flags are the server's.
 */

const catalogue = ref<Catalogue | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

onMounted(async () => {
  try {
    catalogue.value = await cataloguePreload.take()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** Reads the catalogue again and shows a success message. */
async function reload(message: string): Promise<void> {
  notice.value = message
  try {
    catalogue.value = await fetchCatalogue()
    loadError.value = null
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

const categories = computed(() => categoryTreeOrder(catalogue.value?.categories ?? []))
const brands = computed(() => catalogue.value?.brands ?? [])
const kinds = computed(() => catalogue.value?.kinds ?? [])
const units = computed(() => catalogue.value?.units ?? [])
const labels = computed(() => categoryLabels(categories.value))
const brandNames = computed(() => new Map(brands.value.map((brand) => [brand.id, brand.name])))

const statusPill = (archived: boolean): { label: string; tone: 'success' | 'neutral' } =>
  archived ? { label: 'Gearchiveerd', tone: 'neutral' } : { label: 'Actief', tone: 'success' }

// Merging categories (TAK-0195): only for beheer, because the merged categories are deleted.
const canMerge = computed(() => can('artikelen.volledig'))
const mergeIds = ref<string[]>([])
const mergeOpen = ref(false)
const mergeRows = computed(() => categories.value.filter((category) => mergeIds.value.includes(category.id)))

function toggleMerge(id: string, checked: boolean): void {
  mergeIds.value = checked ? [...mergeIds.value, id] : mergeIds.value.filter((other) => other !== id)
}

/** Opens the merge dialog for the ticked categories, or for one category from its own button. */
function openMerge(only?: Category): void {
  if (only !== undefined) mergeIds.value = [only.id]
  mergeOpen.value = true
}

async function mergeDone(message: string): Promise<void> {
  mergeIds.value = []
  await reload(message)
}

// Categories.
const categoryColumns = computed(() => [
  ...(canMerge.value ? [{ key: 'select', label: '', sortable: false }] : []),
  { key: 'name', label: 'Categorie' },
  { key: 'article_count', label: 'Artikelen', align: 'right' as const },
  { key: 'status', label: 'Status' },
  { key: 'actions', label: 'Acties', align: 'right' as const },
])
const categoryOpen = ref(false)
const categoryEditing = ref<Category | null>(null)

function openCategory(category: Category | null): void {
  categoryEditing.value = category
  categoryOpen.value = true
}

// Brands.
const brandColumns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Merk' },
  { key: 'status', label: 'Status' },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]
const brandOpen = ref(false)
const brandEditing = ref<Brand | null>(null)

function openBrand(brand: Brand | null): void {
  brandEditing.value = brand
  brandOpen.value = true
}

// Kinds.
const kindColumns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Soort' },
  { key: 'brand', label: 'Merk' },
  { key: 'status', label: 'Status' },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]
const kindOpen = ref(false)
const kindEditing = ref<Kind | null>(null)

function openKind(kind: Kind | null): void {
  kindEditing.value = kind
  kindOpen.value = true
}

// Units.
const unitName = ref('')
const unitSave = useSubmit()
const unitConfirm = ref<string | null>(null)

async function addUnit(): Promise<void> {
  const name = unitName.value.trim()
  const ok = await unitSave.run(() => createUnit(name))
  if (!ok) return
  unitName.value = ''
  await reload(`Eenheid ${name} is toegevoegd.`)
}

async function removeUnit(id: string, name: string): Promise<void> {
  if (unitConfirm.value !== id) {
    unitConfirm.value = id
    return
  }
  const ok = await unitSave.run(() => deleteUnit(id))
  unitConfirm.value = null
  if (ok) await reload(`Eenheid ${name} is verwijderd.`)
}
</script>

<template>
  <UiPageHeader
    title="Indeling"
    subtitle="Categorieën, merken en soorten, eenheden."
  />

  <div class="stack">
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De indeling kon niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <div class="card-head">
        <h2>Categorieën</h2>
        <div class="card-actions">
          <UiButton
            v-if="canMerge"
            :disabled="mergeIds.length === 0"
            @click="openMerge()"
          >
            Samenvoegen…<template v-if="mergeIds.length > 0">
              ({{ mergeIds.length }})
            </template>
          </UiButton>
          <UiButton
            v-if="can('artikelen.bewerken')"
            variant="primary"
            @click="openCategory(null)"
          >
            + Categorie
          </UiButton>
        </div>
      </div>
      <p class="hint">
        Maximaal vijf niveaus, zoals het menu van de webshop. Artikelen horen bij een categorie van niveau 2 of dieper; het aantal telt de lagere niveaus mee.
      </p>
      <UiTable
        :columns="categoryColumns"
        :rows="categories"
        :row-key="(category) => category.id"
        caption="Categorieën"
        :empty="catalogue === null ? 'Categorieën laden…' : 'Nog geen categorieën.'"
      >
        <template #cell-select="{ row }">
          <input
            type="checkbox"
            :aria-label="`${row.name} kiezen om samen te voegen`"
            :checked="mergeIds.includes(row.id)"
            @change="toggleMerge(row.id, ($event.target as HTMLInputElement).checked)"
          >
        </template>
        <template #cell-name="{ row }">
          <span :class="`level level-${row.level}`">{{ row.name }}</span>
        </template>
        <template #cell-status="{ row }">
          <UiPill :tone="statusPill(row.archived).tone">
            {{ statusPill(row.archived).label }}
          </UiPill>
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            v-if="can('artikelen.bewerken')"
            variant="ghost"
            :aria-label="`${row.name} bewerken`"
            @click="openCategory(row)"
          >
            Bewerken
          </UiButton>
          <UiButton
            v-if="canMerge"
            variant="ghost"
            :aria-label="`${row.name} samenvoegen`"
            @click="openMerge(row)"
          >
            Samenvoegen
          </UiButton>
        </template>
      </UiTable>
    </UiCard>

    <UiCard>
      <div class="card-head">
        <h2>Merken &amp; soorten</h2>
      </div>
      <p class="hint">
        Een artikelcode is MERK.SOORT.DIAMETER.DRAADMAAT, bijvoorbeeld UD.KBI.20.12. De code van een merk of soort verandert na het aanmaken nooit meer.
      </p>

      <div class="card-head sub">
        <h3>Merken</h3>
        <UiButton v-if="can('artikelen.bewerken')" @click="openBrand(null)">
          + Merk
        </UiButton>
      </div>
      <UiTable
        :columns="brandColumns"
        :rows="brands"
        :row-key="(brand) => brand.id"
        caption="Merken"
        empty="Nog geen merken."
      >
        <template #cell-status="{ row }">
          <UiPill :tone="statusPill(row.archived).tone">
            {{ statusPill(row.archived).label }}
          </UiPill>
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            v-if="can('artikelen.bewerken')"
            variant="ghost"
            :aria-label="`Merk ${row.name} bewerken`"
            @click="openBrand(row)"
          >
            Bewerken
          </UiButton>
        </template>
      </UiTable>

      <div class="card-head sub">
        <h3>Soorten</h3>
        <UiButton v-if="can('artikelen.bewerken')" @click="openKind(null)">
          + Soort
        </UiButton>
      </div>
      <UiTable
        :columns="kindColumns"
        :rows="kinds"
        :row-key="(kind) => kind.id"
        caption="Soorten"
        empty="Nog geen soorten."
      >
        <template #cell-brand="{ row }">
          {{ row.brand_id === null ? 'Zonder merk' : (brandNames.get(row.brand_id) ?? 'Onbekend merk') }}
        </template>
        <template #cell-status="{ row }">
          <UiPill :tone="statusPill(row.archived).tone">
            {{ statusPill(row.archived).label }}
          </UiPill>
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            v-if="can('artikelen.bewerken')"
            variant="ghost"
            :aria-label="`Soort ${row.name} bewerken`"
            @click="openKind(row)"
          >
            Bewerken
          </UiButton>
        </template>
      </UiTable>
    </UiCard>

    <UiCard>
      <div class="card-head">
        <h2>Eenheden</h2>
      </div>
      <ul
        class="units"
        aria-label="Eenheden"
      >
        <li
          v-for="unit in units"
          :key="unit.id"
          class="unit"
        >
          <span class="unit-name">{{ unit.name }}</span>
          <button
            v-if="can('artikelen.volledig')"
            type="button"
            class="unit-remove"
            :class="{ confirm: unitConfirm === unit.id }"
            :aria-label="unitConfirm === unit.id ? `Eenheid ${unit.name} definitief verwijderen` : `Eenheid ${unit.name} verwijderen`"
            @click="removeUnit(unit.id, unit.name)"
          >
            {{ unitConfirm === unit.id ? 'Zeker weten?' : '×' }}
          </button>
        </li>
        <li v-if="units.length === 0">
          Nog geen eenheden.
        </li>
      </ul>
      <form
        class="unit-form"
        novalidate
        @submit.prevent="addUnit"
      >
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Nieuwe eenheid"
          :error="unitSave.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="unitName"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiButton
          type="submit"
          :busy="unitSave.busy.value"
        >
          Toevoegen
        </UiButton>
      </form>
      <UiAlert
        v-if="unitSave.error.value && unitSave.fieldError('name') === undefined"
        tone="error"
      >
        {{ unitSave.error.value }}
      </UiAlert>
    </UiCard>
  </div>

  <IndelingCategoryDialog
    v-model:open="categoryOpen"
    :editing="categoryEditing"
    :categories="categories"
    :labels="labels"
    @saved="reload"
  />

  <CategoryMergeDialog
    v-model:open="mergeOpen"
    :selected="mergeRows"
    :categories="categories"
    @done="mergeDone"
  />

  <IndelingBrandDialog
    v-model:open="brandOpen"
    :editing="brandEditing"
    @saved="reload"
  />

  <IndelingKindDialog
    v-model:open="kindOpen"
    :editing="kindEditing"
    :brands="brands"
    @saved="reload"
  />
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.card-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: 8px;
}

.card-head h2,
.card-head h3 {
  margin: 0;
}

.card-head.sub {
  margin-top: 24px;
}

.hint,
.muted {
  color: var(--color-text-muted);
}

.card-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.level-2 {
  padding-left: 20px;
}

.level-3 {
  padding-left: 40px;
}

.level-4 {
  padding-left: 60px;
}

.level-5 {
  padding-left: 80px;
}

.units {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 0 0 16px;
  padding: 0;
  list-style: none;
}

.unit {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-height: 36px;
  padding: 0 4px 0 12px;
  border: 1px solid var(--color-border);
  border-radius: 999px;
  background: var(--color-surface);
}

.unit-remove {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 36px;
  height: 36px;
  padding: 0 8px;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: var(--color-text-muted);
  font: inherit;
  line-height: 1;
  cursor: pointer;
}

.unit-remove:hover,
.unit-remove:focus-visible,
.unit-remove.confirm {
  background: var(--color-danger);
  color: var(--color-inverse-text);
}

.unit-form {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 8px 12px;
}
</style>
