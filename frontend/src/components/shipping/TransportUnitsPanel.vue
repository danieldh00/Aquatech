<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import {
  PALLET_SIZES,
  UNIT_KINDS,
  fetchTransportUnits,
  girthOf,
  saveTransportUnits,
  stackPieces,
  suggestTransportUnits,
  type ShipmentUnit,
  type Stacking,
  type TransportUnits,
  type UnitKind,
  type UnitPiece,
  type UnitWarning,
} from '@/api/transportUnits'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { inputToScaled } from '@/utils/number-input'
import { rowKey } from '@/utils/row-key'

/**
 * Shipment units of one transport order (Melding: TAK-0035): pallets, colli and envelopes with L x B x H in cm and
 * the weight per piece in kg. A proposal comes from the order lines; two or more colli can be taped together into
 * one collo (weight added up, the smallest stacking proposed, measures adjustable) and taken apart again. Each collo
 * is checked against the limits of the carrier's service, with a proposal to split.
 */

const props = defineProps<{ transportOrderId: string }>()
/** The transport order was registered or cancelled at GO!. */
const emit = defineEmits<{ changed: [] }>()

/** GO! Express registration (TAK-0035): only shown when the carrier of the order is GO!. */
const GoPanel = defineAsyncComponent(() => import('./GoPanel.vue'))

interface Row {
  selected: boolean
  kind: UnitKind
  quantity: string
  length: string
  width: string
  height: string
  weight: string
  contents: string
  parts: UnitPiece[]
}

const loaded = ref<TransportUnits | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const localError = ref<string | null>(null)
const rows = ref<Row[]>([])
const warnings = ref<UnitWarning[]>([])
const missing = ref<string[]>([])
const stackings = ref<Stacking[]>([])
const merge = ref({ choice: 0, length: '', width: '', height: '' })
const saving = useSubmit()

/** The rows as they are stored; GO! gets the stored units, so changes must be saved first (Melding: TAK-0530). */
const stored = ref('')
const content = computed(() => JSON.stringify(rows.value.map((row) => ({ ...row, selected: false }))))
const unsaved = computed(() => content.value !== stored.value)

const selectedRows = computed(() => rows.value.filter((row) => row.selected))
/** What the stacking options are calculated from; when it changes they no longer fit and go away. */
const mergeBasis = computed(() => JSON.stringify(selectedRows.value.map((row) => [rows.value.indexOf(row), row.quantity, row.length, row.width, row.height])))
watch(mergeBasis, () => {
  stackings.value = []
})

/** Millimetres or grams as text with a comma, divided by `scale`. */
function shown(value: number | null, scale: number): string {
  return value === null ? '' : String(value / scale).replace('.', ',')
}

function toRow(unit: ShipmentUnit | UnitPiece, parts: UnitPiece[] = []): Row {
  return {
    selected: false,
    kind: unit.kind,
    quantity: String(unit.quantity),
    length: shown(unit.length_mm, 10),
    width: shown(unit.width_mm, 10),
    height: shown(unit.height_mm, 10),
    weight: shown(unit.weight_grams, 1000),
    contents: unit.contents,
    parts,
  }
}

/** A row as the API wants it; null when a number cannot be read. */
function toPiece(row: Row): UnitPiece | null {
  const quantity = /^\d{1,3}$/.test(row.quantity.trim()) ? Number(row.quantity.trim()) : 0
  const values = { length_mm: inputToScaled(row.length, 10), width_mm: inputToScaled(row.width, 10), height_mm: inputToScaled(row.height, 10), weight_grams: inputToScaled(row.weight, 1000) }
  if (quantity < 1 || Object.values(values).some((value) => value === undefined)) return null
  return { kind: row.kind, quantity, contents: row.contents.trim(), ...(values as Record<keyof typeof values, number | null>) }
}

function fill(units: ShipmentUnit[], found: UnitWarning[]): void {
  rows.value = units.map((unit) => toRow(unit, unit.parts))
  warnings.value = found
}

watch(
  () => props.transportOrderId,
  async (id) => {
    loadError.value = null
    try {
      loaded.value = await fetchTransportUnits(id)
      fill(loaded.value.units, loaded.value.warnings)
      stored.value = content.value
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  },
  { immediate: true },
)

function warningOf(index: number): UnitWarning | undefined {
  return warnings.value.find((warning) => warning.index === index)
}

function girthText(row: Row): string {
  const girth = girthOf({ length_mm: inputToScaled(row.length, 10) ?? null, width_mm: inputToScaled(row.width, 10) ?? null, height_mm: inputToScaled(row.height, 10) ?? null })
  return row.kind in PALLET_SIZES || girth === null ? '–' : shown(girth, 10)
}

function add(kind: UnitKind): void {
  const size = PALLET_SIZES[kind]
  rows.value.push({ selected: false, kind, quantity: '1', length: size ? shown(size[0], 10) : '', width: size ? shown(size[1], 10) : '', height: '', weight: '', contents: '', parts: [] })
  warnings.value = []
}

/** A pallet kind fills its footprint. */
function kindChanged(row: Row): void {
  const size = PALLET_SIZES[row.kind]
  if (size) {
    row.length = shown(size[0], 10)
    row.width = shown(size[1], 10)
  }
}

function remove(index: number): void {
  rows.value.splice(index, 1)
  warnings.value = []
}

async function suggest(): Promise<void> {
  notice.value = null
  const result: { units: ShipmentUnit[], missing: string[], warnings: UnitWarning[] } = { units: [], missing: [], warnings: [] }
  const ok = await saving.run(async () => {
    Object.assign(result, await suggestTransportUnits(props.transportOrderId))
  })
  if (!ok) return
  fill(result.units, result.warnings)
  missing.value = result.missing
  notice.value = 'Voorstel uit de orderregels: pas het aan en sla het op.'
}

/** Asks the stacking options for the selected colli (each piece counted as often as its quantity). */
async function startMerge(): Promise<void> {
  localError.value = null
  const pieces: { length_mm: number, width_mm: number, height_mm: number }[] = []
  for (const row of selectedRows.value) {
    const piece = toPiece(row)
    if (piece === null || piece.length_mm === null || piece.width_mm === null || piece.height_mm === null) {
      localError.value = 'Samenvoegen kan alleen met colli waarvan lengte, breedte en hoogte bekend zijn.'
      return
    }
    for (let i = 0; i < piece.quantity; i++) pieces.push({ length_mm: piece.length_mm, width_mm: piece.width_mm, height_mm: piece.height_mm })
  }
  const asked = mergeBasis.value
  const result: { options: Stacking[] } = { options: [] }
  const ok = await saving.run(async () => {
    result.options = await stackPieces(pieces)
  })
  if (!ok || asked !== mergeBasis.value) return
  stackings.value = result.options
  choose(0)
}

function choose(index: number): void {
  const option = stackings.value[index]
  if (!option) return
  merge.value = { choice: index, length: shown(option.length_mm, 10), width: shown(option.width_mm, 10), height: shown(option.height_mm, 10) }
}

const mergedWeight = computed(() => {
  let total = 0
  for (const row of selectedRows.value) {
    const piece = toPiece(row)
    if (piece === null || piece.weight_grams === null) return null
    total += piece.weight_grams * piece.quantity
  }
  return total
})

/** Replaces the selected colli by one collo that remembers them, so it can be taken apart again. */
function confirmMerge(): void {
  const pieces = selectedRows.value.map((row) => toPiece(row))
  const parts = pieces.filter((piece): piece is UnitPiece => piece !== null)
  // A selected row edited into something invalid would otherwise vanish with its weight.
  if (parts.length !== pieces.length) {
    localError.value = 'Vul bij elk geselecteerd collo geldige maten en een gewicht in.'
    return
  }
  const first = rows.value.findIndex((row) => row.selected)
  const merged: Row = {
    selected: false,
    kind: 'colli',
    quantity: '1',
    length: merge.value.length,
    width: merge.value.width,
    height: merge.value.height,
    weight: shown(mergedWeight.value, 1000),
    contents: parts.map((part) => part.contents).filter((text) => text !== '').join(' + ').slice(0, 200),
    parts,
  }
  rows.value = rows.value.filter((row) => !row.selected)
  rows.value.splice(Math.max(0, first), 0, merged)
  stackings.value = []
  warnings.value = []
}

function unmerge(index: number): void {
  const row = rows.value[index]
  if (!row) return
  rows.value.splice(index, 1, ...row.parts.map((part) => toRow(part)))
  warnings.value = []
}

/** Splits each piece of a row into equal colli: the weight per piece is divided, the count kept per new row. */
function split(index: number, into: number): void {
  const row = rows.value[index]
  const weight = row ? inputToScaled(row.weight, 1000) : null
  if (!row) return
  const part = weight ? shown(Math.ceil(weight / into), 1000) : ''
  rows.value.splice(index, 1, ...Array.from({ length: into }, () => ({ ...row, selected: false, weight: part, parts: [] })))
  warnings.value = []
}

async function save(): Promise<void> {
  notice.value = null
  localError.value = null
  const units: ShipmentUnit[] = []
  for (const [index, row] of rows.value.entries()) {
    const piece = toPiece(row)
    if (piece === null) {
      localError.value = `Regel ${String(index + 1)}: vul een heel aantal, maten in cm en het gewicht in kg in.`
      return
    }
    units.push({ ...piece, parts: row.parts })
  }
  const result: { saved: TransportUnits | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await saveTransportUnits(props.transportOrderId, units)
  })
  if (!ok || result.saved === null) return
  fill(result.saved.units, result.saved.warnings)
  stored.value = content.value
  missing.value = []
  notice.value = 'De zendingseenheden zijn opgeslagen.'
}
</script>

<template>
  <section
    class="units"
    aria-label="Zendingseenheden"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De zendingseenheden konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <template v-else-if="loaded">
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
      <UiAlert
        v-if="missing.length > 0"
        tone="warning"
      >
        Zonder verzendgegevens (vul ze in bij het artikel): {{ missing.join(', ') }}
      </UiAlert>

      <div
        v-for="(row, index) in rows"
        :key="rowKey(row)"
        class="unit"
      >
        <div class="unit-head">
          <label class="pick">
            <input
              v-model="row.selected"
              type="checkbox"
              :disabled="row.kind !== 'colli'"
            >
            <strong>{{ row.kind in PALLET_SIZES ? 'Pallet' : 'Collo' }} {{ index + 1 }}</strong>
          </label>
          <span class="muted">Gordelmaat {{ girthText(row) }} cm</span>
          <UiPill
            v-if="warningOf(index)"
            tone="danger"
          >
            te groot
          </UiPill>
          <span
            v-if="row.parts.length > 0"
            class="muted"
          >Samengevoegd uit {{ row.parts.length }} regels</span>
        </div>
        <UiFormGrid :columns="4">
          <UiField
            v-slot="{ id, describedBy }"
            label="Soort"
          >
            <UiSelect
              :id="id"
              v-model="row.kind"
              :options="[...UNIT_KINDS]"
              :described-by="describedBy"
              @update:model-value="kindChanged(row)"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Aantal"
          >
            <UiInput
              :id="id"
              v-model="row.quantity"
              inputmode="numeric"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Gewicht per stuk (kg)"
          >
            <UiInput
              :id="id"
              v-model="row.weight"
              inputmode="decimal"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Inhoud"
          >
            <UiInput
              :id="id"
              v-model="row.contents"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Lengte (cm)"
          >
            <UiInput
              :id="id"
              v-model="row.length"
              inputmode="decimal"
              :disabled="row.kind in PALLET_SIZES"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Breedte (cm)"
          >
            <UiInput
              :id="id"
              v-model="row.width"
              inputmode="decimal"
              :disabled="row.kind in PALLET_SIZES"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Hoogte (cm)"
          >
            <UiInput
              :id="id"
              v-model="row.height"
              inputmode="decimal"
              :described-by="describedBy"
            />
          </UiField>
        </UiFormGrid>
        <p
          v-if="warningOf(index)"
          class="warning"
        >
          {{ warningOf(index)?.message }}
        </p>
        <div class="row-actions">
          <UiButton
            v-if="warningOf(index)?.split_into"
            @click="split(index, warningOf(index)?.split_into ?? 2)"
          >
            Splitsen in {{ warningOf(index)?.split_into }}
          </UiButton>
          <UiButton
            v-if="row.parts.length > 0"
            variant="ghost"
            @click="unmerge(index)"
          >
            Samenvoegen ongedaan maken
          </UiButton>
          <UiButton
            variant="danger"
            @click="remove(index)"
          >
            Verwijderen
          </UiButton>
        </div>
      </div>

      <div class="row-actions">
        <UiButton
          :disabled="selectedRows.length < 2"
          :busy="saving.busy.value"
          @click="startMerge"
        >
          Samenvoegen ({{ selectedRows.length }} geselecteerd)
        </UiButton>
        <UiButton @click="add('colli')">
          + Collo
        </UiButton>
        <UiButton @click="add('europallet')">
          + Pallet
        </UiButton>
        <UiButton
          :busy="saving.busy.value"
          @click="suggest"
        >
          Voorstel uit orderregels
        </UiButton>
      </div>

      <div
        v-if="stackings.length > 0"
        class="merge"
      >
        <h4>Samenvoegen: {{ selectedRows.length }} regels</h4>
        <fieldset class="options">
          <legend>Stapeling</legend>
          <label
            v-for="(option, index) in stackings"
            :key="option.label"
          >
            <input
              type="radio"
              name="stacking"
              :checked="merge.choice === index"
              @change="choose(index)"
            >
            {{ option.label }}{{ index === 0 ? ' (kleinste)' : '' }}: {{ shown(option.length_mm, 10) }} × {{ shown(option.width_mm, 10) }} × {{ shown(option.height_mm, 10) }} cm,
            gordelmaat {{ shown(option.girth_mm, 10) }} cm
          </label>
        </fieldset>
        <p>Gewicht (opgeteld): {{ mergedWeight === null ? 'onbekend' : `${shown(mergedWeight, 1000)} kg` }}</p>
        <UiFormGrid :columns="3">
          <UiField
            v-slot="{ id, describedBy }"
            label="Lengte (cm)"
          >
            <UiInput
              :id="id"
              v-model="merge.length"
              inputmode="decimal"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Breedte (cm)"
          >
            <UiInput
              :id="id"
              v-model="merge.width"
              inputmode="decimal"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Hoogte (cm)"
          >
            <UiInput
              :id="id"
              v-model="merge.height"
              inputmode="decimal"
              :described-by="describedBy"
            />
          </UiField>
        </UiFormGrid>
        <div class="row-actions">
          <UiButton
            variant="primary"
            @click="confirmMerge"
          >
            Samenvoegen
          </UiButton>
          <UiButton
            variant="ghost"
            @click="stackings = []"
          >
            Annuleren
          </UiButton>
        </div>
      </div>

      <div class="row-actions save">
        <UiButton
          variant="primary"
          :busy="saving.busy.value"
          @click="save"
        >
          Zendingseenheden opslaan
        </UiButton>
      </div>
      <GoPanel
        :transport-order-id="transportOrderId"
        :unsaved-units="unsaved"
        @changed="emit('changed')"
      />
    </template>
  </section>
</template>

<style scoped>
.units {
  display: grid;
  gap: 8px;
  margin-top: 8px;
}

.unit {
  padding-top: 8px;
  border-top: 1px solid var(--color-border);
}

.unit-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
  margin-bottom: 8px;
}

.pick {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 24px;
}

.muted {
  color: var(--color-text-muted);
}

.warning {
  margin: 8px 0 0;
  color: var(--color-danger);
}

.row-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 8px;
}

.save {
  justify-content: flex-end;
}

.merge {
  padding: 12px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
}

.merge h4 {
  margin: 0 0 8px;
}

.options {
  display: grid;
  gap: 4px;
  margin: 0 0 8px;
  padding: 0;
  border: 0;
}

.options label {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 24px;
}
</style>
