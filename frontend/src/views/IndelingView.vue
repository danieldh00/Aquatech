<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import {
  categoryLabels,
  categoryTreeOrder,
  cataloguePreload,
  createBrand,
  createCategory,
  createKind,
  createUnit,
  deleteBrand,
  deleteCategory,
  deleteKind,
  deleteUnit,
  fetchCatalogue,
  updateBrand,
  updateCategory,
  updateKind,
  type Brand,
  type Catalogue,
  type Category,
  type Kind,
} from '@/api/articles'
import { ApiError } from '@/api/errors'
import CategoryMergeDialog from '@/components/articles/CategoryMergeDialog.vue'
import FreightRuleCard from '@/components/articles/FreightRuleCard.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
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

/** A number field as the API wants it: empty is "no order given". */
function toSort(text: string): number | null {
  const value = Number(text.trim())
  return text.trim() === '' || !Number.isFinite(value) ? null : Math.trunc(value)
}

// Merging categories (TAK-0195): only for beheer, because the merged categories are deleted.
const canMerge = computed(() => can('beheer'))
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
/** The deepest level a category can have (backend Category::MAX_LEVEL). */
const MAX_CATEGORY_LEVEL = 5
const categoryOpen = ref(false)
const categoryEditing = ref<Category | null>(null)
const categoryForm = ref({ name: '', parent_id: '', sort: '', archived: false })
const categorySave = useSubmit()
const categoryConfirm = ref(false)

/** Parents that can still take a child: levels 1 to 4 (never the category itself). */
const parentOptions = computed(() => [
  { value: '', label: 'Geen (hoofdcategorie)' },
  ...categories.value
    .filter((category) => category.level < MAX_CATEGORY_LEVEL && category.id !== categoryEditing.value?.id)
    .map((category) => ({ value: category.id, label: labels.value.get(category.id) ?? category.name })),
])
const categoryGeneralError = computed(() => {
  const shownAtField = ['name', 'parent_id'].some((name) => categorySave.fieldError(name) !== undefined)
  return shownAtField ? null : categorySave.error.value
})

function openCategory(category: Category | null): void {
  categoryEditing.value = category
  categoryForm.value = {
    name: category?.name ?? '',
    parent_id: category?.parent_id ?? '',
    sort: category === null ? '' : String(category.sort),
    archived: category?.archived ?? false,
  }
  categorySave.error.value = null
  categorySave.fieldErrors.value = {}
  categoryConfirm.value = false
  categoryOpen.value = true
}

async function submitCategory(): Promise<void> {
  const form = categoryForm.value
  const editing = categoryEditing.value
  const input = { name: form.name, parent_id: form.parent_id === '' ? null : form.parent_id, sort: toSort(form.sort), archived: editing === null ? false : form.archived }
  const ok = await categorySave.run(() => (editing === null ? createCategory(input) : updateCategory(editing.id, input)))
  if (!ok) return
  categoryOpen.value = false
  await reload(editing === null ? `Categorie ${form.name.trim()} is toegevoegd.` : `Categorie ${form.name.trim()} is opgeslagen.`)
}

async function removeCategory(): Promise<void> {
  const editing = categoryEditing.value
  if (editing === null) return
  if (!categoryConfirm.value) {
    categoryConfirm.value = true
    return
  }
  const ok = await categorySave.run(() => deleteCategory(editing.id))
  categoryConfirm.value = false
  if (!ok) return
  categoryOpen.value = false
  await reload(`Categorie ${editing.name} is verwijderd.`)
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
const brandForm = ref({ code: '', name: '', sort: '', archived: false })
const brandSave = useSubmit()
const brandConfirm = ref(false)
const brandGeneralError = computed(() => (['code', 'name'].some((name) => brandSave.fieldError(name) !== undefined) ? null : brandSave.error.value))

function openBrand(brand: Brand | null): void {
  brandEditing.value = brand
  brandForm.value = { code: brand?.code ?? '', name: brand?.name ?? '', sort: brand === null ? '' : String(brand.sort), archived: brand?.archived ?? false }
  brandSave.error.value = null
  brandSave.fieldErrors.value = {}
  brandConfirm.value = false
  brandOpen.value = true
}

async function submitBrand(): Promise<void> {
  const form = brandForm.value
  const editing = brandEditing.value
  const ok = await brandSave.run(() =>
    editing === null
      ? createBrand({ code: form.code.trim(), name: form.name, sort: toSort(form.sort), archived: false })
      : updateBrand(editing.id, { name: form.name, sort: toSort(form.sort), archived: form.archived }),
  )
  if (!ok) return
  brandOpen.value = false
  await reload(editing === null ? `Merk ${form.name.trim()} is toegevoegd.` : `Merk ${form.name.trim()} is opgeslagen.`)
}

async function removeBrand(): Promise<void> {
  const editing = brandEditing.value
  if (editing === null) return
  if (!brandConfirm.value) {
    brandConfirm.value = true
    return
  }
  const ok = await brandSave.run(() => deleteBrand(editing.id))
  brandConfirm.value = false
  if (!ok) return
  brandOpen.value = false
  await reload(`Merk ${editing.name} is verwijderd.`)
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
const kindForm = ref({ code: '', brand_id: '', name: '', sort: '', archived: false })
const kindSave = useSubmit()
const kindConfirm = ref(false)
const kindGeneralError = computed(() => (['code', 'name', 'brand_id'].some((name) => kindSave.fieldError(name) !== undefined) ? null : kindSave.error.value))
const brandOptions = computed(() => [{ value: '', label: 'Zonder merk' }, ...brands.value.map((brand) => ({ value: brand.id, label: `${brand.name} (${brand.code})` }))])

function openKind(kind: Kind | null): void {
  kindEditing.value = kind
  kindForm.value = { code: kind?.code ?? '', brand_id: kind?.brand_id ?? '', name: kind?.name ?? '', sort: kind === null ? '' : String(kind.sort), archived: kind?.archived ?? false }
  kindSave.error.value = null
  kindSave.fieldErrors.value = {}
  kindConfirm.value = false
  kindOpen.value = true
}

async function submitKind(): Promise<void> {
  const form = kindForm.value
  const editing = kindEditing.value
  const ok = await kindSave.run(() =>
    editing === null
      ? createKind({ code: form.code.trim(), brand_id: form.brand_id === '' ? null : form.brand_id, name: form.name, sort: toSort(form.sort), archived: false })
      : updateKind(editing.id, { name: form.name, sort: toSort(form.sort), archived: form.archived }),
  )
  if (!ok) return
  kindOpen.value = false
  await reload(editing === null ? `Soort ${form.name.trim()} is toegevoegd.` : `Soort ${form.name.trim()} is opgeslagen.`)
}

async function removeKind(): Promise<void> {
  const editing = kindEditing.value
  if (editing === null) return
  if (!kindConfirm.value) {
    kindConfirm.value = true
    return
  }
  const ok = await kindSave.run(() => deleteKind(editing.id))
  kindConfirm.value = false
  if (!ok) return
  kindOpen.value = false
  await reload(`Soort ${editing.name} is verwijderd.`)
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
        <UiButton @click="openBrand(null)">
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
        <UiButton @click="openKind(null)">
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

  <UiDialog
    v-model:open="categoryOpen"
    :title="categoryEditing ? `${categoryEditing.name} bewerken` : 'Nieuwe categorie'"
  >
    <form
      id="category-form"
      novalidate
      @submit.prevent="submitCategory"
    >
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="categorySave.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="categoryForm.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Bovenliggende categorie"
          :error="categorySave.fieldError('parent_id') ?? categorySave.fieldError('category')"
        >
          <UiSelect
            :id="id"
            v-model="categoryForm.parent_id"
            :described-by="describedBy"
            :invalid="invalid"
            :options="parentOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Volgorde"
          hint="Lager komt eerder in de lijst."
          :error="categorySave.fieldError('sort')"
        >
          <UiInput
            :id="id"
            v-model="categoryForm.sort"
            type="number"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <label
          v-if="categoryEditing"
          class="check"
        >
          <input
            v-model="categoryForm.archived"
            type="checkbox"
          >
          <span>Gearchiveerd</span>
        </label>
        <UiAlert
          v-if="categoryConfirm"
          class="full"
          tone="warning"
        >
          De categorie wordt verwijderd. Klik nogmaals om te bevestigen.
        </UiAlert>
        <UiAlert
          v-if="categoryGeneralError"
          class="full"
          tone="error"
        >
          {{ categoryGeneralError }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <FreightRuleCard
      v-if="categoryEditing"
      subject="categories"
      :subject-id="categoryEditing.id"
    />
    <template #actions>
      <UiButton
        v-if="categoryEditing"
        :variant="categoryConfirm ? 'danger' : 'secondary'"
        :busy="categorySave.busy.value"
        @click="removeCategory"
      >
        {{ categoryConfirm ? 'Ja, verwijderen' : 'Verwijderen' }}
      </UiButton>
      <UiButton @click="categoryOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="category-form"
        :busy="categorySave.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>

  <CategoryMergeDialog
    v-model:open="mergeOpen"
    :selected="mergeRows"
    :categories="categories"
    @done="mergeDone"
  />

  <UiDialog
    v-model:open="brandOpen"
    :title="brandEditing ? `${brandEditing.name} bewerken` : 'Nieuw merk'"
  >
    <form
      id="brand-form"
      novalidate
      @submit.prevent="submitBrand"
    >
      <UiFormGrid>
        <p
          v-if="brandEditing"
          class="full"
        >
          <span class="muted">Code:</span> {{ brandEditing.code }}
        </p>
        <UiField
          v-else
          v-slot="{ id, describedBy, invalid }"
          label="Code"
          required
          hint="Komt voorop in de artikelcode en kan later niet meer wijzigen."
          :error="brandSave.fieldError('code')"
        >
          <UiInput
            :id="id"
            v-model="brandForm.code"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="brandSave.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="brandForm.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Volgorde"
          :error="brandSave.fieldError('sort')"
        >
          <UiInput
            :id="id"
            v-model="brandForm.sort"
            type="number"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <label
          v-if="brandEditing"
          class="check"
        >
          <input
            v-model="brandForm.archived"
            type="checkbox"
          >
          <span>Gearchiveerd</span>
        </label>
        <p
          v-if="brandEditing?.in_use"
          class="hint full"
        >
          In gebruik: archiveren kan wel.
        </p>
        <UiAlert
          v-if="brandConfirm"
          class="full"
          tone="warning"
        >
          Het merk wordt verwijderd. Klik nogmaals om te bevestigen.
        </UiAlert>
        <UiAlert
          v-if="brandGeneralError"
          class="full"
          tone="error"
        >
          {{ brandGeneralError }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton
        v-if="brandEditing && !brandEditing.in_use"
        :variant="brandConfirm ? 'danger' : 'secondary'"
        :busy="brandSave.busy.value"
        @click="removeBrand"
      >
        {{ brandConfirm ? 'Ja, verwijderen' : 'Verwijderen' }}
      </UiButton>
      <UiButton @click="brandOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="brand-form"
        :busy="brandSave.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="kindOpen"
    :title="kindEditing ? `${kindEditing.name} bewerken` : 'Nieuwe soort'"
  >
    <form
      id="kind-form"
      novalidate
      @submit.prevent="submitKind"
    >
      <UiFormGrid>
        <template v-if="kindEditing">
          <p class="full">
            <span class="muted">Code:</span> {{ kindEditing.code }}
            · <span class="muted">Merk:</span> {{ kindEditing.brand_id === null ? 'Zonder merk' : (brandNames.get(kindEditing.brand_id) ?? 'Onbekend merk') }}
          </p>
        </template>
        <template v-else>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Merk"
            :error="kindSave.fieldError('brand_id')"
          >
            <UiSelect
              :id="id"
              v-model="kindForm.brand_id"
              :described-by="describedBy"
              :invalid="invalid"
              :options="brandOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Code"
            required
            hint="Kan later niet meer wijzigen."
            :error="kindSave.fieldError('code')"
          >
            <UiInput
              :id="id"
              v-model="kindForm.code"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
        </template>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="kindSave.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="kindForm.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Volgorde"
          :error="kindSave.fieldError('sort')"
        >
          <UiInput
            :id="id"
            v-model="kindForm.sort"
            type="number"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <label
          v-if="kindEditing"
          class="check"
        >
          <input
            v-model="kindForm.archived"
            type="checkbox"
          >
          <span>Gearchiveerd</span>
        </label>
        <p
          v-if="kindEditing?.in_use"
          class="hint full"
        >
          In gebruik: archiveren kan wel.
        </p>
        <UiAlert
          v-if="kindConfirm"
          class="full"
          tone="warning"
        >
          De soort wordt verwijderd. Klik nogmaals om te bevestigen.
        </UiAlert>
        <UiAlert
          v-if="kindGeneralError"
          class="full"
          tone="error"
        >
          {{ kindGeneralError }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton
        v-if="kindEditing && !kindEditing.in_use"
        :variant="kindConfirm ? 'danger' : 'secondary'"
        :busy="kindSave.busy.value"
        @click="removeKind"
      >
        {{ kindConfirm ? 'Ja, verwijderen' : 'Verwijderen' }}
      </UiButton>
      <UiButton @click="kindOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="kind-form"
        :busy="kindSave.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>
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

.check {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 44px;
}
</style>
