<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

import { categoryLabels, fetchCatalogue, type Category } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { moveItem } from '@/api/warehouseLocations'
import {
  attributeLabel,
  cellText,
  createSpecAttribute,
  deleteSpecAttribute,
  fetchCategorySpecs,
  fetchSpecAttributes,
  saveCategorySpecs,
  SPEC_TYPE_LABELS,
  SPEC_TYPES,
  updateSpecAttribute,
  type CategorySpecRow,
  type CategorySpecs,
  type SpecAttributeUsage,
  type SpecType,
} from '@/api/specifications'
import SpecAttributePicker from '@/components/articles/SpecAttributePicker.vue'
import SpecRangeMergeDialog from '@/components/articles/SpecRangeMergeDialog.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiField from '@/components/ui/UiField.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { readNumber } from '@/utils/number-input'

/**
 * Beheer > Specificaties (Melding: TAK-0160, TAK-0162): the technical attributes of the organisation and the attribute
 * set per category. A subcategory inherits the set of its parents; changing an inherited row makes it an own row of
 * this category ("eigen"), "Volg bovenliggende" drops that again. Per row: required, shown as webshop filter, filter
 * order and filter classes (van–tot or fixed steps for numbers), and an optional default value for every article without an
 * own one (Melding: TAK-0629); an empty one shows the default of the parent in grey. The switch "Pompcurve" gives the articles
 * of the category and everything below it a pump curve (Melding: TAK-0637); what a parent switches on cannot go off here.
 * A minimum and a maximum can be joined into one attribute of the type Bereik (Melding: TAK-0640).
 */

interface EditRow extends CategorySpecRow {
  /** Whether this category stores the row itself (new or overriding the parent). */
  keep: boolean
  /** The step as typed, Dutch comma allowed. */
  stepText: string
  /** The filter order as typed. */
  orderText: string
  /** The default value of this category as typed. */
  defaultText: string
}

const categories = ref<Category[]>([])
const attributes = ref<SpecAttributeUsage[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const categoryId = ref('')
const rows = ref<EditRow[]>([])
const rowsLoading = ref(false)
const pumpCurve = ref(false)
/** The parent category that switches the pump curve on for this one. */
const pumpCurveFrom = ref<string | null>(null)
const pickerOpen = ref(false)
const dragIndex = ref<number | null>(null)
const saving = useSubmit()
const attributeSaving = useSubmit()

const dialogOpen = ref(false)
const mergeOpen = ref(false)
const editingId = ref<string | null>(null)
const form = ref<{ name: string; type: SpecType; unit: string; choices: string; multiple: boolean; customerHelp: string; searchHints: string }>({ name: '', type: 'getal', unit: '', choices: '', multiple: false, customerHelp: '', searchHints: '' })

const labels = computed(() => categoryLabels(categories.value))
const categoryOptions = computed(() => [
  { value: '', label: 'Kies een categorie' },
  ...categories.value.filter((category) => !category.archived).map((category) => ({ value: category.id, label: labels.value.get(category.id) ?? category.name })),
])
const typeOptions = SPEC_TYPES.map((type) => ({ value: type, label: SPEC_TYPE_LABELS[type] }))
const modeOptions = [
  { value: 'range', label: 'Van–tot' },
  { value: 'steps', label: 'Vaste stappen' },
]
/** What can still be added: not what the category has already, inherited rows included. */
const addable = computed(() => {
  const used = new Set(rows.value.map((row) => row.id))
  return attributes.value.filter((attribute) => !used.has(attribute.id))
})

onMounted(async () => {
  try {
    const [catalogue, list] = await Promise.all([fetchCatalogue(), fetchSpecAttributes()])
    categories.value = catalogue.categories
    attributes.value = list
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

watch(categoryId, async (id) => {
  notice.value = null
  rows.value = []
  pumpCurve.value = false
  pumpCurveFrom.value = null
  rowsLoading.value = id !== ''
  if (id === '') return
  try {
    const list = await fetchCategorySpecs(id)
    // A slower answer for an earlier choice must not end up under this category (Melding: TAK-0391).
    if (id === categoryId.value) fill(list)
  } catch (error) {
    if (id === categoryId.value) loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (id === categoryId.value) rowsLoading.value = false
  }
})

function fill(specs: CategorySpecs): void {
  rows.value = toEditRows(specs.attributes)
  pumpCurve.value = specs.pump_curve
  pumpCurveFrom.value = specs.pump_curve_from
}

function toEditRows(list: CategorySpecRow[]): EditRow[] {
  return list.map((row) => ({
    ...row,
    keep: row.own,
    stepText: row.filter_step === null ? '' : String(row.filter_step).replace('.', ','),
    orderText: String(row.filter_position),
    defaultText: cellText(row, row.own_default),
  }))
}

/** Name of the category something is inherited from. */
function sourceName(id: string): string {
  return labels.value.get(id) ?? 'bovenliggende categorie'
}

/** Any change to a row makes it an own row of this category. */
function touch(row: EditRow): void {
  row.keep = true
}

/** Adds the ticked attributes at the bottom, not required and not a filter (Melding: TAK-0630). */
function addAttributes(ids: string[]): void {
  notice.value = null
  for (const attribute of addable.value.filter((candidate) => ids.includes(candidate.id))) {
    rows.value.push({
      ...attribute,
      position: rows.value.length,
      required: false,
      filter: false,
      filter_position: 0,
      filter_mode: 'range',
      filter_step: null,
      own: true,
      source_category_id: categoryId.value,
      keep: true,
      stepText: '',
      orderText: '0',
      own_default: [],
      default_values: [],
      defaultText: '',
    })
  }
}

/** Own row that only exists here: remove it. Overriding row: follow the parent again (after saving). */
function dropRow(index: number): void {
  const row = rows.value[index]
  if (row === undefined) return
  if (row.source_category_id === categoryId.value && row.own) rows.value.splice(index, 1)
  else {
    row.keep = false
    row.defaultText = ''
  }
}

function move(from: number, to: number): void {
  const moved = moveItem(rows.value, from, to)
  if (moved.every((row, index) => row === rows.value[index])) return
  for (const row of moved) row.keep = true
  rows.value = moved
}

function drop(to: number): void {
  const from = dragIndex.value
  dragIndex.value = null
  if (from !== null) move(from, to)
}

/** Whether a row only lives on in this category (removing it takes it away). */
function onlyHere(row: EditRow): boolean {
  return row.own && row.source_category_id === categoryId.value && !inherited.value.has(row.id)
}

/**
 * The default an empty field takes over from a parent category, shown in grey. Not for kW when this category sets its own
 * default for pk, or the other way around: the server drops it, because the two would not match.
 */
function parentDefault(row: EditRow): string {
  const other = { kw: 'pk', pk: 'kw' }[row.unit.toLowerCase()]
  if (other !== undefined && rows.value.some((candidate) => candidate.unit.toLowerCase() === other && candidate.defaultText.trim() !== '')) return ''
  return cellText(row, inherited.value.get(row.id))
}

/** The id of the choices for a default value; undefined for a number or text. */
function choicesId(row: EditRow): string | undefined {
  return row.type === 'keuzelijst' || row.type === 'janee' ? `spec-default-choices-${row.id}` : undefined
}

/** What the server says about the default value of a row, matched by its place in what was sent. */
function defaultError(row: EditRow): string | undefined {
  const index = sentIds.value.indexOf(row.id)
  return index === -1 ? undefined : saving.fieldError(`rows.${String(index)}.default`)
}

/**
 * Attributes a parent category already has, with the default that applies there: those rows can only follow the parent
 * again, not disappear.
 */
const inherited = ref(new Map<string, string[]>())
const sentIds = ref<string[]>([])
watch(categoryId, async (id) => {
  inherited.value = new Map()
  // A message about the category before this one says nothing here.
  sentIds.value = []
  saving.error.value = null
  saving.fieldErrors.value = {}
  const parentId = categories.value.find((category) => category.id === id)?.parent_id ?? null
  if (parentId === null) return
  try {
    const list = await fetchCategorySpecs(parentId)
    if (id === categoryId.value) inherited.value = new Map(list.attributes.map((row) => [row.id, row.default_values]))
  } catch {
    // Without the parent list every own row can be removed; the server keeps inheritance right anyway.
  }
})

async function save(): Promise<void> {
  notice.value = null
  const id = categoryId.value
  const unreadable = rows.value.find((row) => row.keep && row.type === 'getal' && row.filter_mode === 'steps' && readNumber(row.stepText) === undefined)
  if (unreadable !== undefined) {
    saving.error.value = `${unreadable.name}: de stapgrootte is geen geldig getal.`
    return
  }
  const payload = rows.value
    .map((row, index) => ({ row, index }))
    .filter(({ row }) => row.keep)
    .map(({ row, index }) => {
      const step = readNumber(row.stepText)
      return {
        spec_attribute_id: row.id,
        position: index,
        required: row.required,
        filter: row.filter,
        filter_position: Math.max(0, Math.trunc(Number(row.orderText)) || 0),
        filter_mode: row.type === 'getal' ? row.filter_mode : ('range' as const),
        filter_step: row.type === 'getal' && row.filter_mode === 'steps' && typeof step === 'string' ? Number(step) : null,
        default: row.defaultText.trim(),
      }
    })
  sentIds.value = payload.map((row) => row.spec_attribute_id)
  const ok = await saving.run(async () => {
    const list = await saveCategorySpecs(id, payload, pumpCurve.value)
    if (id === categoryId.value) fill(list)
    // The number of defaults decides whether an attribute can be deleted.
    attributes.value = await fetchSpecAttributes()
  })
  if (ok) notice.value = 'De kenmerken van deze categorie zijn opgeslagen.'
}

/** Why an attribute cannot be deleted. */
function inUse(attribute: SpecAttributeUsage): string | undefined {
  if (attribute.articles > 0) return 'Artikelen hebben een waarde: maak die eerst leeg'
  return attribute.defaults > 0 ? 'Een categorie heeft een standaardwaarde: maak die eerst leeg' : undefined
}

function openNew(): void {
  editingId.value = null
  form.value = { name: '', type: 'getal', unit: '', choices: '', multiple: false, customerHelp: '', searchHints: '' }
  attributeSaving.error.value = null
  attributeSaving.fieldErrors.value = {}
  dialogOpen.value = true
}

function openEdit(attribute: SpecAttributeUsage): void {
  editingId.value = attribute.id
  form.value = { name: attribute.name, type: attribute.type, unit: attribute.unit, choices: attribute.choices.join('\n'), multiple: attribute.multiple, customerHelp: attribute.customer_help, searchHints: attribute.search_hints }
  attributeSaving.error.value = null
  attributeSaving.fieldErrors.value = {}
  dialogOpen.value = true
}

/**
 * Takes a changed name, unit or choice list over in the rows of the chosen category and drops a deleted attribute. What
 * is set per row stays, also when it is not saved yet (Melding: TAK-0391).
 */
function refreshRowAttributes(): void {
  rows.value = rows.value.flatMap((row) => {
    const found = attributes.value.find((attribute) => attribute.id === row.id)
    return found === undefined ? [] : [{ ...row, name: found.name, type: found.type, unit: found.unit, choices: found.choices, multiple: found.multiple, customer_help: found.customer_help }]
  })
}

const hasUnit = (type: SpecType): boolean => type === 'getal' || type === 'bereik'

/** After joining two attributes: the new one takes their place in the chosen category, other unsaved rows stay. */
async function onMerged(message: string): Promise<void> {
  notice.value = message
  const id = categoryId.value
  await attributeSaving.run(async () => {
    attributes.value = await fetchSpecAttributes()
    refreshRowAttributes()
    if (id === '') return
    const list = toEditRows((await fetchCategorySpecs(id)).attributes)
    if (id !== categoryId.value) return
    for (const [index, row] of list.entries()) {
      if (!rows.value.some((current) => current.id === row.id)) rows.value.splice(index, 0, row)
    }
  })
}

async function saveAttribute(): Promise<void> {
  const input = {
    name: form.value.name.trim(),
    type: form.value.type,
    unit: hasUnit(form.value.type) ? form.value.unit.trim() : '',
    choices: form.value.type === 'keuzelijst' ? form.value.choices.split('\n').map((choice) => choice.trim()).filter((choice) => choice !== '') : [],
    multiple: form.value.type === 'keuzelijst' && form.value.multiple,
    customer_help: form.value.customerHelp.trim(),
    search_hints: form.value.searchHints.trim(),
  }
  const id = editingId.value
  const ok = await attributeSaving.run(async () => {
    await (id === null ? createSpecAttribute(input) : updateSpecAttribute(id, input))
    attributes.value = await fetchSpecAttributes()
    refreshRowAttributes()
  })
  if (ok) {
    dialogOpen.value = false
    notice.value = id === null ? `Kenmerk ${input.name} is toegevoegd.` : `Kenmerk ${input.name} is opgeslagen.`
  }
}

async function removeAttribute(attribute: SpecAttributeUsage): Promise<void> {
  notice.value = null
  const ok = await attributeSaving.run(async () => {
    await deleteSpecAttribute(attribute.id)
    attributes.value = await fetchSpecAttributes()
    refreshRowAttributes()
  })
  if (ok) notice.value = `Kenmerk ${attribute.name} is verwijderd.`
}
</script>

<template>
  <UiPageHeader
    title="Specificaties"
    subtitle="Technische kenmerken per productcategorie. Een subcategorie neemt de kenmerken van de bovenliggende categorie over en kan ze aanvullen of anders instellen. Kenmerken met 'Filter' verschijnen als filter in de webshop."
  />

  <div class="specs">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De specificaties konden niet worden geladen: {{ loadError }}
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

    <template v-if="!loading && !loadError">
      <UiCard
        title="Kenmerken per categorie"
        help="Een standaardwaarde geldt voor elk artikel in deze categorie en de subcategorieën dat zelf geen waarde heeft, ook in de webshop. Een waarde op het artikel of de variant gaat voor. Grijs is de standaardwaarde van een bovenliggende categorie. Meerdere keuzes scheiden met ;."
      >
        <div class="specs__pick">
          <UiField
            v-slot="{ id, describedBy }"
            label="Categorie"
            hint="Kies een categorie; subcategorieën erven automatisch."
          >
            <UiSelect
              :id="id"
              v-model="categoryId"
              :described-by="describedBy"
              :options="categoryOptions"
            />
          </UiField>
          <div
            v-if="categoryId !== ''"
            class="specs__category"
          >
            <span class="specs__switch">
              <UiHelp
                v-slot="{ describedBy }"
                text="Artikelen in deze categorie en de subcategorieën krijgen een blok 'Pompcurve' voor de meetpunten van de fabrikant. De webshop tekent er een grafiek van bij het product."
              >
                <label class="specs__check">
                  <input
                    type="checkbox"
                    :checked="pumpCurve || pumpCurveFrom !== null"
                    :disabled="rowsLoading || pumpCurveFrom !== null"
                    :aria-describedby="describedBy"
                    @change="pumpCurve = ($event.target as HTMLInputElement).checked"
                  >
                  Pompcurve
                </label>
              </UiHelp>
              <span
                v-if="pumpCurveFrom !== null"
                class="muted"
              >van {{ sourceName(pumpCurveFrom) }}</span>
            </span>
            <UiButton
              :disabled="rowsLoading"
              @click="pickerOpen = true"
            >
              Kenmerken toevoegen
            </UiButton>
          </div>
        </div>

        <UiAlert
          v-if="saving.error.value"
          tone="error"
        >
          {{ saving.error.value }}
        </UiAlert>
        <p v-if="rowsLoading">
          Laden…
        </p>
        <UiEmpty v-else-if="categoryId !== '' && rows.length === 0">
          Deze categorie heeft nog geen kenmerken.
        </UiEmpty>
        <ol
          v-else-if="categoryId !== ''"
          class="specs__rows"
        >
          <li
            v-for="(row, index) in rows"
            :key="row.id"
            class="specs__row"
            :class="{ 'specs__row--inherited': !row.keep, 'specs__row--dragging': dragIndex === index }"
            draggable="true"
            @dragstart="dragIndex = index"
            @dragend="dragIndex = null"
            @dragover.prevent
            @drop.prevent="drop(index)"
          >
            <span class="specs__name">
              <strong>{{ attributeLabel(row) }}</strong>
              <span class="muted">{{ SPEC_TYPE_LABELS[row.type] }}<template v-if="!row.keep"> · van {{ sourceName(row.source_category_id) }}</template></span>
            </span>
            <span class="specs__default">
              <label :for="`spec-default-${row.id}`">Standaardwaarde</label>
              <UiInput
                :id="`spec-default-${row.id}`"
                v-model="row.defaultText"
                autocomplete="off"
                :inputmode="row.type === 'getal' ? 'decimal' : undefined"
                :list="choicesId(row)"
                :placeholder="parentDefault(row)"
                :invalid="defaultError(row) !== undefined"
                :aria-label="`Standaardwaarde ${attributeLabel(row)}`"
                @input="touch(row)"
              />
              <datalist
                v-if="choicesId(row)"
                :id="choicesId(row)"
              >
                <option
                  v-for="choice in row.type === 'janee' ? ['Ja', 'Nee'] : row.choices"
                  :key="choice"
                  :value="choice"
                />
              </datalist>
              <small
                v-if="defaultError(row)"
                class="specs__error"
              >{{ defaultError(row) }}</small>
            </span>
            <label class="specs__check">
              <input
                v-model="row.required"
                type="checkbox"
                @change="touch(row)"
              >
              Verplicht
            </label>
            <label class="specs__check">
              <input
                v-model="row.filter"
                type="checkbox"
                @change="touch(row)"
              >
              Tonen als filter
            </label>
            <span
              v-if="row.filter"
              class="specs__filter"
            >
              <UiInput
                v-model="row.orderText"
                inputmode="numeric"
                :aria-label="`Filtervolgorde ${row.name}`"
                title="Filtervolgorde"
                @input="touch(row)"
              />
              <UiSelect
                v-if="row.type === 'getal'"
                v-model="row.filter_mode"
                :options="modeOptions"
                :aria-label="`Filterklassen ${row.name}`"
                @change="touch(row)"
              />
              <UiInput
                v-if="row.type === 'getal' && row.filter_mode === 'steps'"
                v-model="row.stepText"
                inputmode="decimal"
                :aria-label="`Stap ${row.name}`"
                placeholder="Stap"
                @input="touch(row)"
              />
            </span>
            <span class="specs__actions">
              <UiButton
                :disabled="index === 0"
                :aria-label="`${row.name} omhoog`"
                @click="move(index, index - 1)"
              >
                ↑
              </UiButton>
              <UiButton
                :disabled="index === rows.length - 1"
                :aria-label="`${row.name} omlaag`"
                @click="move(index, index + 1)"
              >
                ↓
              </UiButton>
              <UiButton
                v-if="row.keep && !onlyHere(row)"
                @click="dropRow(index)"
              >
                Volg bovenliggende
              </UiButton>
              <UiButton
                v-else-if="onlyHere(row)"
                variant="danger"
                @click="dropRow(index)"
              >
                Weghalen
              </UiButton>
            </span>
          </li>
        </ol>
        <div
          v-if="categoryId !== ''"
          class="specs__save"
        >
          <UiButton
            variant="primary"
            :busy="saving.busy.value"
            :disabled="rowsLoading"
            @click="save"
          >
            Opslaan
          </UiButton>
        </div>
      </UiCard>

      <UiCard title="Alle kenmerken">
        <template #actions>
          <UiButton
            v-if="attributes.filter((attribute) => attribute.type === 'getal').length > 1"
            @click="mergeOpen = true"
          >
            Samenvoegen tot bereik
          </UiButton>
          <UiButton
            variant="primary"
            @click="openNew"
          >
            + Kenmerk
          </UiButton>
        </template>
        <UiAlert
          v-if="attributeSaving.error.value && !dialogOpen"
          tone="error"
        >
          {{ attributeSaving.error.value }}
        </UiAlert>
        <UiEmpty v-if="attributes.length === 0">
          Nog geen kenmerken.
        </UiEmpty>
        <ul
          v-else
          class="specs__all"
        >
          <li
            v-for="attribute in attributes"
            :key="attribute.id"
            class="specs__attribute"
          >
            <span class="specs__name">
              <strong>{{ attributeLabel(attribute) }}</strong>
              <span class="muted">{{ SPEC_TYPE_LABELS[attribute.type] }}<template v-if="attribute.choices.length > 0">: {{ attribute.choices.join(', ') }}</template></span>
            </span>
            <UiPill>{{ attribute.categories }} categorieën · {{ attribute.articles }} artikelen</UiPill>
            <span class="specs__actions">
              <UiButton @click="openEdit(attribute)">
                Wijzigen
              </UiButton>
              <UiButton
                variant="danger"
                :disabled="attribute.articles > 0 || attribute.defaults > 0"
                :title="inUse(attribute)"
                @click="removeAttribute(attribute)"
              >
                Verwijderen
              </UiButton>
            </span>
          </li>
        </ul>
      </UiCard>
    </template>
  </div>

  <SpecAttributePicker
    v-model:open="pickerOpen"
    :attributes="addable"
    @add="addAttributes"
  />

  <UiDialog
    v-model:open="dialogOpen"
    :title="editingId === null ? 'Nieuw kenmerk' : 'Kenmerk wijzigen'"
  >
    <form
      id="spec-attribute-form"
      class="specs__form"
      novalidate
      @submit.prevent="saveAttribute"
    >
      <UiAlert
        v-if="attributeSaving.error.value"
        tone="error"
      >
        {{ attributeSaving.error.value }}
      </UiAlert>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Naam"
        hint="Bijvoorbeeld Vermogen, Spanning, Aansluiting."
        :error="attributeSaving.fieldError('name')"
      >
        <UiInput
          :id="id"
          v-model="form.name"
          maxlength="80"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Type"
        :hint="form.type === 'bereik' ? 'Van laag naar hoog in één veld: 1800-5400, 0,5-2,5 of -10 tot 40.' : undefined"
        :error="attributeSaving.fieldError('type')"
      >
        <UiSelect
          :id="id"
          v-model="form.type"
          :options="typeOptions"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-if="hasUnit(form.type)"
        v-slot="{ id, describedBy, invalid }"
        label="Eenheid"
        hint="kW, pk, V, l/u, m, bar, mm. Leeg mag."
        :error="attributeSaving.fieldError('unit')"
      >
        <UiInput
          :id="id"
          v-model="form.unit"
          maxlength="20"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <template v-if="form.type === 'keuzelijst'">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Keuzes"
          hint="Eén keuze per regel."
          :error="attributeSaving.fieldError('choices')"
        >
          <UiTextarea
            :id="id"
            v-model="form.choices"
            :rows="6"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <label class="specs__check">
          <input
            v-model="form.multiple"
            type="checkbox"
          >
          Meerdere keuzes per artikel
        </label>
      </template>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Uitleg voor de klant"
        hint="Staat in de webshop achter een ? bij dit kenmerk, op elk product en bij het filter. Leeg = geen ?."
        :error="attributeSaving.fieldError('customer_help')"
      >
        <UiTextarea
          :id="id"
          v-model="form.customerHelp"
          :rows="4"
          :maxlength="1000"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Zoektermen en aanwijzingen"
        hint="Zo noemen leveranciers dit kenmerk, en wat juist niet bedoeld is. Het ophalen uit een PDF of foto en het opzoeken gebruiken dit. Bijvoorbeeld: In, rated current, Nennstrom. Niet: aanloopstroom, Imax. Klanten zien dit niet. Leeg mag."
        :error="attributeSaving.fieldError('search_hints')"
      >
        <UiTextarea
          :id="id"
          v-model="form.searchHints"
          :rows="4"
          :maxlength="1000"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
    </form>
    <template #actions>
      <UiButton @click="dialogOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        type="submit"
        form="spec-attribute-form"
        variant="primary"
        :busy="attributeSaving.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>

  <SpecRangeMergeDialog
    v-model:open="mergeOpen"
    :attributes="attributes"
    @done="onMerged"
  />
</template>

<style scoped>
.specs {
  display: grid;
  gap: 16px;
}

.specs__pick {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  align-items: end;
  margin-bottom: 12px;
}

.specs__category,
.specs__switch {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
}

.specs__switch {
  gap: 6px;
}

.specs__rows,
.specs__all {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.specs__row {
  display: grid;
  grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr) auto auto auto;
  gap: 10px;
  align-items: center;
  padding: 6px 10px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  cursor: grab;
}

.specs__row--inherited {
  font-style: italic;
  color: var(--color-text-muted);
}

.specs__row--dragging {
  opacity: 0.5;
}

.specs__attribute {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto;
  gap: 10px;
  align-items: center;
  padding: 6px 10px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
}

.specs__name {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.specs__check {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  min-height: 24px;
  white-space: nowrap;
}

.specs__default {
  display: grid;
  gap: 2px;
}

.specs__default label {
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

.specs__error {
  color: var(--color-danger);
}

/* The settings of a filter go on a line of their own, under the row. */
.specs__filter {
  display: grid;
  grid-column: 2 / -1;
  grid-row: 2;
  grid-template-columns: 70px minmax(0, 180px) minmax(0, 100px);
  gap: 6px;
}

.specs__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  justify-content: flex-end;
}

.specs__save {
  display: flex;
  justify-content: flex-end;
  margin-top: 12px;
}

.specs__form {
  display: grid;
  gap: 12px;
}

@media (max-width: 900px) {
  .specs__pick,
  .specs__row,
  .specs__attribute {
    grid-template-columns: minmax(0, 1fr);
  }

  .specs__filter {
    grid-column: auto;
    grid-row: auto;
  }

  .specs__actions {
    justify-content: flex-start;
  }
}
</style>
