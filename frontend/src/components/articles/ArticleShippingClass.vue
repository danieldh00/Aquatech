<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchArticleShippingClass, saveArticleShippingClass, type ArticleShippingClass, type ClassApplies, type ShippingUnit } from '@/api/shippingClasses'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/**
 * Card "Verzending (webshop)" of an article (Melding: TAK-0080, ADR 0152; TAK-0153): per unit (the base unit and each
 * packaging) the measures, weight and girth from the shipping data, the class choice (Automatisch = from weight and
 * measures and the limits per class, the default; Volgt categorie / Volgt artikel; or a class by hand, which always
 * wins) and the class that applies now with the reason. Below: an optional quantity switch. The classes and their
 * limits are managed in Beheer > Webshop > Verzenden; the measures in the card "Verzendgegevens".
 */

const props = defineProps<{ articleId: string }>()

const AUTO = 'auto'
const FOLLOWS = ''
const loaded = ref<ArticleShippingClass | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const localError = ref<string | null>(null)
const own = ref(AUTO)
const switchQty = ref('')
const switchClass = ref(FOLLOWS)
const packagingClasses = ref<Record<string, string>>({})
const saving = useSubmit()
const block = useDirtyBlock('Verzending (webshop)', () => [own.value, switchQty.value, switchClass.value, packagingClasses.value])

const classOptions = computed(() => (loaded.value?.classes ?? []).map((option) => ({ value: option.id, label: option.name })))
const ownOptions = computed(() => [
  { value: AUTO, label: 'Automatisch' },
  { value: FOLLOWS, label: loaded.value?.is_sub_item ? 'Volgt artikelgroep of categorie' : 'Volgt categorie' },
  ...classOptions.value,
])
const packagingOptions = computed(() => [{ value: AUTO, label: 'Automatisch' }, { value: FOLLOWS, label: 'Volgt artikel' }, ...classOptions.value])
const switchOptions = computed(() => [{ value: FOLLOWS, label: 'Geen' }, ...classOptions.value])

/** The rows of the unit table: the base unit, then each packaging, with the data the server sent. */
const rows = computed(() => {
  const data = loaded.value
  if (data === null) return []
  return data.units.map((unit) => {
    const packaging = data.packagings.find((candidate) => candidate.code === unit.code)
    return { unit, label: packaging === undefined ? 'Per stuk' : `${packaging.name} (${String(packaging.factor)} ×)`, code: unit.code }
  })
})

/** Millimetres as centimetres, the Dutch way. */
function cm(mm: number): string {
  return (mm / 10).toLocaleString('nl-NL', { maximumFractionDigits: 1 })
}

/** "Ø 50 × 20" for a roll, "52 × 52 × 82" otherwise; a dash when a measure is missing. */
function measures(unit: ShippingUnit): string {
  if (unit.shape === 'rol') return unit.outer_diameter_mm !== null && unit.height_mm !== null ? `Ø ${cm(unit.outer_diameter_mm)} × ${cm(unit.height_mm)}` : '—'
  return unit.length_mm !== null && unit.width_mm !== null && unit.height_mm !== null ? `${cm(unit.length_mm)} × ${cm(unit.width_mm)} × ${cm(unit.height_mm)}` : '—'
}

/** "8,0 kg", or a dash. */
function weight(unit: ShippingUnit): string {
  return unit.weight_grams === null ? '—' : `${(unit.weight_grams / 1000).toLocaleString('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 3 })} kg`
}

/** "Nu geldt: Pakket medium" plus the reason in plain words, from what the server sent. */
function appliesText(applies: ClassApplies): string {
  const name = loaded.value?.classes.find((option) => option.id === applies.class_id)?.name
  if (name === undefined) return applies.reason === 'volgt artikel' ? 'Volgt artikel' : `Geen verzendklasse${applies.reason === '' ? '' : ` (${applies.reason})`}`
  return `${name} (${applies.reason})`
}

/** Fills the form from what the server sent. */
function fill(data: ArticleShippingClass): void {
  loaded.value = data
  own.value = data.shipping_class_id ?? (data.auto ? AUTO : FOLLOWS)
  switchQty.value = data.switch_qty === null ? '' : String(data.switch_qty)
  switchClass.value = data.switch_class_id ?? FOLLOWS
  packagingClasses.value = Object.fromEntries(data.packagings.map((packaging) => [packaging.code, packaging.shipping_class_id ?? FOLLOWS]))
  block.markClean()
}

watch(
  () => props.articleId,
  async (id) => {
    loadError.value = null
    notice.value = null
    try {
      fill(await fetchArticleShippingClass(id))
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  },
  { immediate: true },
)

async function save(): Promise<void> {
  notice.value = null
  localError.value = null
  const qtyText = switchQty.value.trim()
  const qty = qtyText === '' ? null : Number(qtyText)
  if (qty !== null && (!Number.isInteger(qty) || qty < 2)) {
    localError.value = 'Vul bij Vanaf aantal een heel getal van 2 of meer in.'
    return
  }
  if ((qty === null) !== (switchClass.value === FOLLOWS)) {
    localError.value = 'Vul Vanaf aantal én Verzendklasse vanaf dat aantal in, of laat beide leeg.'
    return
  }
  const data = loaded.value
  if (data === null) return
  const result: { saved: ArticleShippingClass | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await saveArticleShippingClass(props.articleId, {
      shipping_class_id: own.value === AUTO || own.value === FOLLOWS ? null : own.value,
      auto: own.value === AUTO,
      switch_qty: qty,
      switch_class_id: switchClass.value === FOLLOWS ? null : switchClass.value,
      packagings: data.packagings.map((packaging) => {
        const chosen = packagingClasses.value[packaging.code] ?? AUTO
        return { code: packaging.code, shipping_class_id: chosen === FOLLOWS ? null : chosen }
      }),
    })
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  notice.value = 'De verzendklasse is opgeslagen.'
}
</script>

<template>
  <UiCard
    v-if="loadError"
    title="Verzending (webshop)"
  >
    <UiAlert tone="error">
      De verzendklasse kon niet worden geladen: {{ loadError }}
    </UiAlert>
  </UiCard>
  <form
    v-else-if="loaded"
    class="shipping-class"
    novalidate
    @submit.prevent="save"
  >
    <UiCard title="Verzending (webshop)">
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="localError ?? saving.error.value"
        tone="error"
      >
        {{ localError ?? saving.error.value }}
      </UiAlert>
      <p class="muted">
        De verzendklasse bepaalt de verzendkosten in de webshop. Automatisch kiest de eerste klasse waar gewicht, gordelmaat
        en lengte binnen de grenzen vallen (Beheer &gt; Webshop &gt; Verzenden); een gekozen klasse gaat altijd voor. Maten
        en gewicht staan bij Verzendgegevens.
      </p>
      <div
        class="table-wrap"
        data-layout-scroll-x
      >
        <table class="units">
          <thead>
            <tr>
              <th scope="col">
                Eenheid / verpakking
              </th>
              <th scope="col">
                Maten (cm)
              </th>
              <th scope="col">
                Gewicht
              </th>
              <th scope="col">
                Gordelmaat
              </th>
              <th scope="col">
                Verzendklasse
              </th>
              <th scope="col">
                Nu geldt
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in rows"
              :key="row.code ?? ''"
            >
              <th scope="row">
                {{ row.label }}
              </th>
              <td>{{ measures(row.unit) }}</td>
              <td>{{ weight(row.unit) }}</td>
              <td>{{ row.unit.girth_mm === null ? '—' : cm(row.unit.girth_mm) }}</td>
              <td>
                <UiSelect
                  v-if="row.code === null"
                  v-model="own"
                  :options="ownOptions"
                  :aria-label="`Verzendklasse ${row.label}`"
                  :invalid="saving.fieldErrors.value.shipping_class_id !== undefined"
                />
                <UiSelect
                  v-else
                  v-model="packagingClasses[row.code]"
                  :options="packagingOptions"
                  :aria-label="`Verzendklasse ${row.label}`"
                />
              </td>
              <td>
                {{ appliesText(row.unit.applies) }}
                <UiPill
                  v-if="row.unit.applies.flagged"
                  tone="warning"
                >
                  Controleren
                </UiPill>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Vanaf aantal"
          hint="Optioneel: totaal in de winkelwagen, in basiseenheden."
          :error="saving.fieldErrors.value.switch_qty?.[0]"
        >
          <UiInput
            :id="id"
            v-model="switchQty"
            inputmode="numeric"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Verzendklasse vanaf dat aantal"
          :error="saving.fieldErrors.value.switch_class_id?.[0]"
        >
          <UiSelect
            :id="id"
            v-model="switchClass"
            :options="switchOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <div class="form-actions">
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
</template>

<style scoped>
.muted {
  color: var(--color-text-muted);
}

.form-actions {
  display: flex;
  margin-top: 12px;
}

/* A grid item: without min-width 0 the wide table would stretch the whole article column on a phone. */
.shipping-class {
  min-width: 0;
}

.table-wrap {
  position: relative;
  overflow-x: auto;
  margin-bottom: 12px;
}

.units {
  width: 100%;
  border-collapse: collapse;
}

.units th,
.units td {
  padding: 6px;
  border-top: 1px solid var(--color-border);
  text-align: left;
  vertical-align: middle;
}

.units thead th {
  border-top: 0;
  font-weight: 600;
  vertical-align: bottom;
}

.units tbody th {
  font-weight: 400;
}

</style>
