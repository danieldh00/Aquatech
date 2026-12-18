<script setup lang="ts">
import { ref, watch } from 'vue'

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

/**
 * Card "Verzendgegevens" of an article (Melding: TAK-0035): per unit (the base unit and each packaging) a shape with
 * the measures that fit it. A box, bag or piece has length x width x height; a roll has an outer diameter, inner
 * diameter and height. Measures are typed in cm and kg and sent in whole millimetres and grams. An empty unit uses
 * its article group (sub-article) or factor x the base weight (packaging).
 */

const props = defineProps<{ articleId: string }>()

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

/** Millimetres as centimetres text (one decimal at most). */
function cm(value: number | null): string {
  return value === null ? '' : String(value / 10).replace('.', ',')
}

/** Grams as kilogram text. */
function kg(value: number | null): string {
  return value === null ? '' : String(value / 1000).replace('.', ',')
}

/** A typed number times `scale`, rounded; null for empty, undefined for unreadable or zero. */
function scaled(text: string, scale: number): number | null | undefined {
  const trimmed = text.trim().replace(',', '.')
  if (trimmed === '') return null
  if (!/^\d{1,6}(\.\d{1,3})?$/.test(trimmed)) return undefined
  const value = Math.round(Number(trimmed) * scale)
  return value >= 1 ? value : undefined
}

/** Fills the form from what the server sent. */
function fill(shipping: ArticleShipping): void {
  loaded.value = shipping
  rows.value = shipping.units.map((unit) => ({
    unit,
    shape: unit.own?.shape ?? NONE,
    length: cm(unit.own?.length_mm ?? null),
    width: cm(unit.own?.width_mm ?? null),
    height: cm(unit.own?.height_mm ?? null),
    outer: cm(unit.own?.outer_diameter_mm ?? null),
    inner: cm(unit.own?.inner_diameter_mm ?? null),
    weight: kg(unit.own?.weight_grams ?? null),
  }))
}

watch(
  () => props.articleId,
  async (id) => {
    loadError.value = null
    notice.value = null
    try {
      fill(await fetchArticleShipping(id))
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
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
  for (const row of rows.value) {
    if (row.shape === NONE) continue
    const values = {
      length_mm: row.shape === 'rol' ? null : scaled(row.length, 10),
      width_mm: row.shape === 'rol' ? null : scaled(row.width, 10),
      height_mm: scaled(row.height, 10),
      outer_diameter_mm: row.shape === 'rol' ? scaled(row.outer, 10) : null,
      inner_diameter_mm: row.shape === 'rol' ? scaled(row.inner, 10) : null,
      weight_grams: scaled(row.weight, 1000),
    }
    if (Object.values(values).some((value) => value === undefined)) {
      localError.value = `Vul bij ${row.unit.name} maten in cm en het gewicht in kg in, groter dan 0.`
      return
    }
    units.push({ packaging_code: row.unit.packaging_code, shape: row.shape as ShippingSpec['shape'], ...values } as ShippingSpec)
  }
  const result: { saved: ArticleShipping | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await updateArticleShipping(props.articleId, units)
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  notice.value = 'De verzendgegevens zijn opgeslagen.'
}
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
        v-if="localError ?? (saving.error.value && Object.keys(saving.fieldErrors.value).length === 0 ? saving.error.value : null)"
        tone="error"
      >
        {{ localError ?? saving.error.value }}
      </UiAlert>
      <p class="muted">
        Maten en gewicht per eenheid, voor het voorstel en de controle van zendingen. Een rol meet je met buiten- en
        binnendiameter, zodat kleinere rollen in grotere passen.
        <template v-if="loaded.inherits_from_group">
          Zonder eigen gegevens gebruikt dit subartikel die van zijn artikelgroep.
        </template>
      </p>

      <div
        v-for="(row, index) in rows"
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
            :error="saving.fieldError(`units.${index}.shape`)"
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
              :error="saving.fieldError(`units.${index}.weight_grams`)"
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
