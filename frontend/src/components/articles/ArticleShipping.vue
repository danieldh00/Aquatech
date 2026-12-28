<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import type { Article } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { SHIPPING_SHAPES, fetchArticleShipping, updateArticleShipping, type ArticleShipping, type ShippingSpec, type ShippingUnit } from '@/api/articleShipping'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { keepTyped } from '@/utils/keep-typed'
import { inputToScaled } from '@/utils/number-input'

import { allMessages } from './submit-errors'

/**
 * Card "Verzendgegevens" of an article (Melding: TAK-0035): per unit (the base unit and each packaging) a shape with
 * the measures that fit it. A box, bag or piece has length x width x height; a roll has an outer diameter, inner
 * diameter and height. Measures are typed in cm and kg and sent in whole millimetres and grams. An empty unit uses
 * its article group (sub-article) or factor x the base weight (packaging).
 */

const props = defineProps<{ article: Pick<Article, 'id' | 'unit' | 'weight_grams' | 'packagings'> }>()
/** The weight of the base unit is the weight of the article itself, so the page has to know the new one. */
const emit = defineEmits<{ saved: [weightGrams: number | null] }>()

interface UnitRow {
  unit: ShippingUnit
  shape: string
  length: string
  width: string
  height: string
  outer: string
  inner: string
  weight: string
}

const NONE = ''
const SHAPE_OPTIONS = [{ value: NONE, label: 'Geen eigen gegevens' }, ...SHIPPING_SHAPES]
const loaded = ref<ArticleShipping | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const localError = ref<string | null>(null)
const rows = ref<UnitRow[]>([])
const saving = useSubmit()
const block = useDirtyBlock('Verzendgegevens', () => rows.value)

/** Millimetres as centimetres text (one decimal at most). */
function cm(value: number | null): string {
  return value === null ? '' : String(value / 10).replace('.', ',')
}

/** Grams as kilogram text. */
function kg(value: number | null): string {
  return value === null ? '' : String(value / 1000).replace('.', ',')
}

/** The rows as the server sent them last: what differs from these was typed. */
let loadedRows: UnitRow[] = []

/** The units as they show in the form. */
function rowsOf(shipping: ArticleShipping): UnitRow[] {
  return shipping.units.map((unit) => ({
    unit,
    shape: unit.own?.shape ?? NONE,
    length: cm(unit.own?.length_mm ?? null),
    width: cm(unit.own?.width_mm ?? null),
    height: cm(unit.own?.height_mm ?? null),
    outer: cm(unit.own?.outer_diameter_mm ?? null),
    inner: cm(unit.own?.inner_diameter_mm ?? null),
    // Without own data yet the base unit already has the weight of the article: choosing a shape must not empty it.
    weight: kg(unit.own === null && unit.packaging_code === null ? props.article.weight_grams : (unit.own?.weight_grams ?? null)),
  }))
}

/** Fills the form from what the server sent; with `keep` every field that was typed stays (Melding: TAK-0525). */
function fill(shipping: ArticleShipping, keep = false): void {
  const typed = rows.value
  const before = loadedRows
  loaded.value = shipping
  loadedRows = rowsOf(shipping)
  rows.value = rowsOf(shipping)
  block.markClean()
  if (!keep) return
  rows.value = rowsOf(shipping).map((fresh) => {
    const sameUnit = (row: UnitRow): boolean => row.unit.packaging_code === fresh.unit.packaging_code
    const mine = typed.find(sameUnit)
    const old = before.find(sameUnit)
    return mine === undefined || old === undefined ? fresh : { ...keepTyped(mine, old, fresh), unit: fresh.unit }
  })
}

/** Everything of the article these units depend on: another card can change it. */
const basis = computed(() => JSON.stringify([props.article.id, props.article.unit, props.article.weight_grams, props.article.packagings.map((packaging) => [packaging.code, packaging.name, packaging.factor])]))
/** The article the rows belong to. */
let shownId: string | null = null

watch(
  basis,
  async (current) => {
    const id = props.article.id
    loadError.value = null
    if (id !== shownId) notice.value = null
    try {
      const shipping = await fetchArticleShipping(id)
      // Meanwhile another article may be open, or this one changed again.
      if (basis.value !== current) return
      fill(shipping, id === shownId && block.dirty.value)
      shownId = id
    } catch (error) {
      if (basis.value === current) loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  },
  { immediate: true },
)

/** What applies for a unit without own data, in words. */
function fallbackText(unit: ShippingUnit): string {
  const applies = unit.applies
  if (applies === null) return 'Nog niets bekend.'
  const from = applies.source === 'artikelgroep' ? 'Van de artikelgroep' : applies.source === 'berekend' ? `Berekend (${String(unit.factor)} × basiseenheid)` : 'Alleen gewicht'
  const sides = applies.shape === 'rol'
    ? [applies.outer_diameter_mm, applies.height_mm]
    : [applies.length_mm, applies.width_mm, applies.height_mm]
  const measures = sides.every((side) => side !== null) ? `${applies.shape === 'rol' ? 'Ø ' : ''}${sides.map((side) => cm(side)).join(' × ')} cm, ` : ''
  return `${from}: ${measures}${applies.weight_grams === null ? 'gewicht onbekend' : `${kg(applies.weight_grams)} kg`}.`
}

async function save(): Promise<void> {
  notice.value = null
  localError.value = null
  const units: ShippingSpec[] = []
  const codes: (string | null)[] = []
  for (const row of rows.value) {
    if (row.shape === NONE) continue
    const values = {
      length_mm: row.shape === 'rol' ? null : inputToScaled(row.length, 10),
      width_mm: row.shape === 'rol' ? null : inputToScaled(row.width, 10),
      height_mm: inputToScaled(row.height, 10),
      outer_diameter_mm: row.shape === 'rol' ? inputToScaled(row.outer, 10) : null,
      inner_diameter_mm: row.shape === 'rol' ? inputToScaled(row.inner, 10) : null,
      weight_grams: inputToScaled(row.weight, 1000),
    }
    if (Object.values(values).some((value) => value === undefined)) {
      localError.value = `Vul bij ${row.unit.name} maten in cm en het gewicht in kg in, groter dan 0.`
      return
    }
    units.push({ packaging_code: row.unit.packaging_code, shape: row.shape as ShippingSpec['shape'], ...values } as ShippingSpec)
    codes.push(row.unit.packaging_code)
  }
  sent.value = codes
  const result: { saved: ArticleShipping | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await updateArticleShipping(props.article.id, units)
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  notice.value = 'De verzendgegevens zijn opgeslagen.'
  if (codes.includes(null)) emit('saved', result.saved.units.find((unit) => unit.packaging_code === null)?.own?.weight_grams ?? null)
}

/** The packaging codes of the last save in the order they were sent; a unit without own data is left out there. */
const sent = ref<(string | null)[]>([])

/** The message at one field of a unit: the server names the unit by its place in what was sent. */
function unitError(row: UnitRow, field: string): string | undefined {
  const index = sent.value.indexOf(row.unit.packaging_code)
  return index < 0 ? undefined : saving.fieldError(`units.${String(index)}.${field}`)
}

/** The messages for the alert: those at a field stand there too, so nothing is ever refused in silence. */
const messages = computed(() => (localError.value === null ? allMessages(saving.error.value, saving.fieldErrors.value) : [localError.value]))
</script>

<template>
  <UiCard
    v-if="loadError"
    title="Verzendgegevens"
  >
    <UiAlert tone="error">
      De verzendgegevens konden niet worden geladen: {{ loadError }}
    </UiAlert>
  </UiCard>
  <form
    v-else-if="loaded"
    novalidate
    @submit.prevent="save"
  >
    <UiCard title="Verzendgegevens">
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-for="message in messages"
        :key="message"
        tone="error"
      >
        {{ message }}
      </UiAlert>
      <p class="muted">
        Maten en gewicht per eenheid, voor het voorstel en de controle van zendingen. Een rol meet je met buiten- en
        binnendiameter, zodat kleinere rollen in grotere passen.
        <template v-if="loaded.inherits_from_group">
          Zonder eigen gegevens gebruikt dit subartikel die van zijn artikelgroep.
        </template>
      </p>

      <div
        v-for="row in rows"
        :key="row.unit.packaging_code ?? 'basis'"
        class="unit"
      >
        <h3 class="subtitle">
          {{ row.unit.packaging_code === null ? `Per ${row.unit.name}` : `${row.unit.name} (${row.unit.factor} ×)` }}
        </h3>
        <UiFormGrid :columns="4">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Vorm"
            :hint="row.shape === NONE ? fallbackText(row.unit) : undefined"
            :error="unitError(row, 'shape')"
          >
            <UiSelect
              :id="id"
              v-model="row.shape"
              :options="SHAPE_OPTIONS"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <template v-if="row.shape === 'rol'">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Buitendiameter (cm)"
              :error="unitError(row, 'outer_diameter_mm')"
            >
              <UiInput
                :id="id"
                v-model="row.outer"
                inputmode="decimal"
                autocomplete="off"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Binnendiameter (cm)"
              hint="Leeg: massieve rol."
              :error="unitError(row, 'inner_diameter_mm')"
            >
              <UiInput
                :id="id"
                v-model="row.inner"
                inputmode="decimal"
                autocomplete="off"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </template>
          <template v-else-if="row.shape !== NONE">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Lengte (cm)"
              :error="unitError(row, 'length_mm')"
            >
              <UiInput
                :id="id"
                v-model="row.length"
                inputmode="decimal"
                autocomplete="off"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Breedte (cm)"
              :error="unitError(row, 'width_mm')"
            >
              <UiInput
                :id="id"
                v-model="row.width"
                inputmode="decimal"
                autocomplete="off"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </template>
          <template v-if="row.shape !== NONE">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Hoogte (cm)"
              :error="unitError(row, 'height_mm')"
            >
              <UiInput
                :id="id"
                v-model="row.height"
                inputmode="decimal"
                autocomplete="off"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Gewicht (kg)"
              :error="unitError(row, 'weight_grams')"
            >
              <UiInput
                :id="id"
                v-model="row.weight"
                inputmode="decimal"
                autocomplete="off"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </template>
        </UiFormGrid>
      </div>

      <div class="actions">
        <UiButton
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
        >
          Verzendgegevens opslaan
        </UiButton>
      </div>
    </UiCard>
  </form>
</template>

<style scoped>
.unit + .unit {
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid var(--color-border);
}

.subtitle {
  margin: 0 0 8px;
  font-size: 1rem;
}

.muted {
  margin: 0 0 8px;
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 12px;
}
</style>
