<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  ISLAND_RULES,
  fetchShippingClasses,
  saveShippingClasses,
  type ClassCategory,
  type IslandRange,
  type IslandRule,
  type ShippingClassInput,
  type ShippingClassSettings,
} from '@/api/shippingClasses'
import { centsToEuros, eurosToCents } from '@/api/webshop-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Shipping classes on Beheer > Webshop > Verzenden (Melding: TAK-0080, ADR 0152): per class a rate and a free-shipping
 * threshold per customer type (excl. VAT; empty = never free), pickup only and the Wadden Islands rule; the order
 * (drag, or the arrow buttons) is the weight. Per class optional limits (max weight, girth, length) for the automatic
 * class of an article (TAK-0153); every amount shows "(Ex. BTW)". Below: the island postcodes and the default class per
 * category. One save button for all three.
 */

interface ClassRow {
  key: number
  id: string | null
  name: string
  rate: string
  freePrivate: string
  freeBusiness: string
  freeWholesale: string
  pickupOnly: boolean
  islandRule: IslandRule
  surcharge: string
  maxKg: string
  maxGirthCm: string
  maxLengthCm: string
}
interface IslandRow {
  key: number
  name: string
  from: string
  to: string
}

const FOLLOWS = ''
const rows = ref<ClassRow[]>([])
const islands = ref<IslandRow[]>([])
const categories = ref<ClassCategory[]>([])
const categoryClass = ref<Record<string, string>>({})
const loaded = ref(false)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const localError = ref<string | null>(null)
const dragging = ref<number | null>(null)
const saving = useSubmit()
let nextKey = 0

/** Only saved classes can be chosen for a category (a new class gets its id when it is saved). */
const categoryOptions = computed(() => [
  { value: FOLLOWS, label: 'Volgt bovenliggende categorie' },
  ...rows.value.filter((row) => row.id !== null).map((row) => ({ value: row.id as string, label: row.name })),
])

/** A stored limit (grams or mm) as typed kg or cm; empty for null (= no limit). */
function limitText(value: number | null, divisor: number): string {
  return value === null ? '' : String(value / divisor).replace('.', ',')
}

/** A typed limit (kg or cm, comma allowed) in grams or mm: null for empty, undefined for unreadable. */
function limitValue(text: string, factor: number): number | null | undefined {
  const trimmed = text.trim().replace(',', '.')
  if (trimmed === '') return null
  const value = Number(trimmed)
  return Number.isFinite(value) && value > 0 ? Math.round(value * factor) : undefined
}

/** Cents as typed euros; empty for null (= never free). */
function euros(cents: number | null): string {
  return cents === null ? '' : centsToEuros(cents)
}

function fill(settings: ShippingClassSettings): void {
  rows.value = settings.classes.map((shippingClass) => ({
    key: nextKey++,
    id: shippingClass.id,
    name: shippingClass.name,
    rate: centsToEuros(shippingClass.rate_cents),
    freePrivate: euros(shippingClass.free_private_cents),
    freeBusiness: euros(shippingClass.free_business_cents),
    freeWholesale: euros(shippingClass.free_wholesale_cents),
    pickupOnly: shippingClass.pickup_only,
    islandRule: shippingClass.island_rule,
    surcharge: shippingClass.island_surcharge_cents === 0 ? '' : centsToEuros(shippingClass.island_surcharge_cents),
    maxKg: limitText(shippingClass.max_weight_grams, 1000),
    maxGirthCm: limitText(shippingClass.max_girth_mm, 10),
    maxLengthCm: limitText(shippingClass.max_length_mm, 10),
  }))
  islands.value = settings.islands.map((island) => ({ key: nextKey++, name: island.name, from: String(island.from), to: String(island.to) }))
  categories.value = settings.categories
  categoryClass.value = Object.fromEntries(settings.categories.map((category) => [category.id, category.shipping_class_id ?? FOLLOWS]))
  loaded.value = true
}

onMounted(async () => {
  try {
    fill(await fetchShippingClasses())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

function addClass(): void {
  rows.value.push({ key: nextKey++, id: null, name: '', rate: '0,00', freePrivate: '', freeBusiness: '', freeWholesale: '', pickupOnly: false, islandRule: 'normaal', surcharge: '', maxKg: '', maxGirthCm: '', maxLengthCm: '' })
}

function removeClass(index: number): void {
  rows.value.splice(index, 1)
}

/** Moves a class one place up or down (the order is the weight). */
function move(index: number, step: number): void {
  const target = index + step
  if (target < 0 || target >= rows.value.length) return
  const [row] = rows.value.splice(index, 1)
  if (row !== undefined) rows.value.splice(target, 0, row)
}

function drop(index: number): void {
  if (dragging.value !== null && dragging.value !== index) move(dragging.value, index - dragging.value)
  dragging.value = null
}

function addIsland(): void {
  islands.value.push({ key: nextKey++, name: '', from: '', to: '' })
}

/** The indented name of a category in the list. */
function categoryLabel(category: ClassCategory): string {
  return `${'— '.repeat(category.level - 1)}${category.name}`
}

/** An optional amount: null for empty, undefined for unreadable. */
function optionalCents(text: string): number | null | undefined {
  return text.trim() === '' ? null : (eurosToCents(text) ?? undefined)
}

async function save(): Promise<void> {
  notice.value = null
  localError.value = null
  const classes: ShippingClassInput[] = []
  for (const row of rows.value) {
    const rate = eurosToCents(row.rate)
    const freePrivate = optionalCents(row.freePrivate)
    const freeBusiness = optionalCents(row.freeBusiness)
    const freeWholesale = optionalCents(row.freeWholesale)
    const surcharge = row.islandRule === 'toeslag' ? eurosToCents(row.surcharge) : 0
    if (row.name.trim() === '' || rate === null || freePrivate === undefined || freeBusiness === undefined || freeWholesale === undefined || surcharge === null) {
      localError.value = `Vul bij ${row.name.trim() || 'de nieuwe klasse'} een naam, een tarief en geldige bedragen in (bijvoorbeeld 7,40; leeg = nooit gratis).`
      return
    }
    const maxWeight = limitValue(row.maxKg, 1000)
    const maxGirth = limitValue(row.maxGirthCm, 10)
    const maxLength = limitValue(row.maxLengthCm, 10)
    if (maxWeight === undefined || maxGirth === undefined || maxLength === undefined) {
      localError.value = `Vul bij ${row.name.trim()} bij Max gewicht, Max gordelmaat en Max lengte een getal groter dan 0 in, of laat het leeg (geen grens).`
      return
    }
    classes.push({
      id: row.id,
      name: row.name.trim(),
      rate_cents: rate,
      free_private_cents: freePrivate,
      free_business_cents: freeBusiness,
      free_wholesale_cents: freeWholesale,
      pickup_only: row.pickupOnly,
      island_rule: row.islandRule,
      island_surcharge_cents: surcharge,
      max_weight_grams: maxWeight,
      max_girth_mm: maxGirth,
      max_length_mm: maxLength,
    })
  }
  const ranges: IslandRange[] = []
  for (const island of islands.value) {
    const from = Number(island.from)
    const to = island.to.trim() === '' ? from : Number(island.to)
    if (island.name.trim() === '' || !/^\d{4}$/.test(island.from.trim()) || !Number.isInteger(to) || to < from || to > 9999) {
      localError.value = 'Vul bij elk eiland een naam en postcodes van vier cijfers in (tot en met niet lager dan vanaf).'
      return
    }
    ranges.push({ name: island.name.trim(), from, to })
  }
  const kept = new Set(classes.map((shippingClass) => shippingClass.id))
  const result: { saved: ShippingClassSettings | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await saveShippingClasses({
      classes,
      islands: ranges,
      categories: categories.value.map((category) => {
        const chosen = categoryClass.value[category.id] ?? FOLLOWS
        return { id: category.id, shipping_class_id: chosen === FOLLOWS || !kept.has(chosen) ? null : chosen }
      }),
    })
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  notice.value = 'De verzendklassen zijn opgeslagen.'
}
</script>

<template>
  <UiCard title="Verzendklassen">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De verzendklassen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="!loaded">
      Laden…
    </p>
    <form
      v-else
      class="stack"
      novalidate
      @submit.prevent="save"
    >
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
        Bedragen excl. btw. Leeg bij Gratis vanaf = nooit gratis voor dat klanttype. Groothandel = prijsgroep
        Groothandel; die drempel geldt in plaats van Zakelijk. Zet de lichtste klasse bovenaan en de zwaarste onderaan: in
        een winkelwagen bepaalt de klasse die het laagst in de lijst staat het tarief en de drempel, één keer gerekend. Afhalen is altijd gratis. Volgorde: slepen of met de
        pijlen. Geldt alleen voor bezorgen in Nederland; artikelen zonder klasse volgen de tarieven hieronder.
      </p>
      <p class="muted">
        Max gewicht, Max gordelmaat (lengte + 2 × breedte + 2 × hoogte) en Max lengte: een artikel of verpakking op
        Automatisch krijgt de eerste klasse van boven waar het binnen alle ingevulde grenzen past. Leeg = geen grens; een
        klasse zonder grenzen (zoals Alleen afhalen) wordt nooit automatisch gekozen.
      </p>
      <div
        class="table-wrap"
        data-layout-scroll-x
      >
        <table class="classes">
          <thead>
            <tr>
              <th scope="col">
                Volgorde
              </th>
              <th scope="col">
                Naam
              </th>
              <th scope="col">
                Tarief
              </th>
              <th scope="col">
                Gratis vanaf particulier
              </th>
              <th scope="col">
                Gratis vanaf zakelijk
              </th>
              <th scope="col">
                Gratis vanaf groothandel
              </th>
              <th scope="col">
                Max gewicht (kg)
              </th>
              <th scope="col">
                Max gordelmaat (cm)
              </th>
              <th scope="col">
                Max lengte (cm)
              </th>
              <th scope="col">
                Alleen afhalen
              </th>
              <th scope="col">
                Waddeneilanden
              </th>
              <th scope="col">
                Toeslag
              </th>
              <th scope="col">
                <span class="sr-only">Acties</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(row, index) in rows"
              :key="row.key"
              draggable="true"
              :class="{ dragging: dragging === index }"
              @dragstart="dragging = index"
              @dragover.prevent
              @drop.prevent="drop(index)"
              @dragend="dragging = null"
            >
              <td class="order">
                <span
                  class="handle"
                  aria-hidden="true"
                >⠿</span>
                {{ index + 1 }}
              </td>
              <td>
                <UiInput
                  v-model="row.name"
                  class="name"
                  :aria-label="`Naam klasse ${index + 1}`"
                  autocomplete="off"
                />
              </td>
              <td>
                <span class="money">
                  <UiInput
                    v-model="row.rate"
                    :aria-label="`Tarief ${row.name}`"
                    inputmode="decimal"
                    autocomplete="off"
                    :disabled="row.pickupOnly"
                  />
                  <span class="vat">(Ex. BTW)</span>
                </span>
              </td>
              <td>
                <span class="money">
                  <UiInput
                    v-model="row.freePrivate"
                    :aria-label="`Gratis vanaf particulier ${row.name}`"
                    inputmode="decimal"
                    autocomplete="off"
                    placeholder="—"
                  />
                  <span class="vat">(Ex. BTW)</span>
                </span>
              </td>
              <td>
                <span class="money">
                  <UiInput
                    v-model="row.freeBusiness"
                    :aria-label="`Gratis vanaf zakelijk ${row.name}`"
                    inputmode="decimal"
                    autocomplete="off"
                    placeholder="—"
                  />
                  <span class="vat">(Ex. BTW)</span>
                </span>
              </td>
              <td>
                <span class="money">
                  <UiInput
                    v-model="row.freeWholesale"
                    :aria-label="`Gratis vanaf groothandel ${row.name}`"
                    inputmode="decimal"
                    autocomplete="off"
                    placeholder="—"
                  />
                  <span class="vat">(Ex. BTW)</span>
                </span>
              </td>
              <td>
                <UiInput
                  v-model="row.maxKg"
                  :aria-label="`Max gewicht in kg ${row.name}`"
                  inputmode="decimal"
                  autocomplete="off"
                  placeholder="—"
                />
              </td>
              <td>
                <UiInput
                  v-model="row.maxGirthCm"
                  :aria-label="`Max gordelmaat in cm ${row.name}`"
                  inputmode="decimal"
                  autocomplete="off"
                  placeholder="—"
                />
              </td>
              <td>
                <UiInput
                  v-model="row.maxLengthCm"
                  :aria-label="`Max lengte in cm ${row.name}`"
                  inputmode="decimal"
                  autocomplete="off"
                  placeholder="—"
                />
              </td>
              <td class="center">
                <input
                  v-model="row.pickupOnly"
                  type="checkbox"
                  class="check"
                  :aria-label="`Alleen afhalen ${row.name}`"
                >
              </td>
              <td>
                <UiSelect
                  v-model="row.islandRule"
                  :options="ISLAND_RULES"
                  :aria-label="`Waddeneilanden ${row.name}`"
                />
              </td>
              <td>
                <span
                  v-if="row.islandRule === 'toeslag'"
                  class="money"
                >
                  <UiInput
                    v-model="row.surcharge"
                    :aria-label="`Toeslag Waddeneilanden ${row.name}`"
                    inputmode="decimal"
                    autocomplete="off"
                  />
                  <span class="vat">(Ex. BTW)</span>
                </span>
              </td>
              <td class="row-actions">
                <UiButton
                  :aria-label="`${row.name} omhoog`"
                  :disabled="index === 0"
                  @click="move(index, -1)"
                >
                  ↑
                </UiButton>
                <UiButton
                  :aria-label="`${row.name} omlaag`"
                  :disabled="index === rows.length - 1"
                  @click="move(index, 1)"
                >
                  ↓
                </UiButton>
                <UiButton
                  :aria-label="`${row.name} verwijderen`"
                  @click="removeClass(index)"
                >
                  Verwijderen
                </UiButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div>
        <UiButton @click="addClass">
          + Klasse
        </UiButton>
      </div>

      <h3 class="subtitle">
        Postcodes Waddeneilanden
      </h3>
      <p class="muted">
        Een bezorgadres met een postcode in deze reeksen krijgt de regel Waddeneilanden van de klassen in de winkelwagen.
      </p>
      <div
        v-for="(island, index) in islands"
        :key="island.key"
        class="island"
      >
        <UiInput
          v-model="island.name"
          :aria-label="`Eiland ${index + 1}`"
          autocomplete="off"
        />
        <UiInput
          v-model="island.from"
          :aria-label="`Postcode vanaf ${island.name}`"
          inputmode="numeric"
          autocomplete="off"
        />
        <UiInput
          v-model="island.to"
          :aria-label="`Postcode tot en met ${island.name}`"
          inputmode="numeric"
          autocomplete="off"
        />
        <UiButton
          :aria-label="`${island.name} verwijderen`"
          @click="islands.splice(index, 1)"
        >
          Verwijderen
        </UiButton>
      </div>
      <div>
        <UiButton @click="addIsland">
          Eiland toevoegen
        </UiButton>
      </div>

      <template v-if="categories.length > 0">
        <h3 class="subtitle">
          Standaard verzendklasse per categorie
        </h3>
        <p class="muted">
          Een subcategorie en een artikel zonder eigen klasse volgen de categorie erboven.
        </p>
        <div
          v-for="category in categories"
          :key="category.id"
          class="category"
        >
          <span>{{ categoryLabel(category) }}</span>
          <UiSelect
            v-model="categoryClass[category.id]"
            :options="categoryOptions"
            :aria-label="`Standaard verzendklasse ${category.name}`"
          />
        </div>
      </template>

      <div class="actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Verzendklassen opslaan
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 12px;
}

.muted {
  color: var(--color-text-muted);
}

.table-wrap {
  position: relative;
  overflow-x: auto;
}

.classes {
  width: 100%;
  border-collapse: collapse;
}

.classes th {
  padding: 6px;
  font-weight: 600;
  text-align: left;
  vertical-align: bottom;
}

.classes td {
  padding: 4px 6px;
  border-top: 1px solid var(--color-border);
  vertical-align: middle;
}

.classes td :deep(.ui-input) {
  min-width: 7ch;
}

.classes td :deep(.ui-input.name) {
  min-width: 16ch;
}

.order {
  white-space: nowrap;
}

/* The amount with its fixed "(Ex. BTW)" right behind it (TAK-0153). */
.money {
  display: inline-flex;
  gap: 4px;
  align-items: center;
}

.vat {
  color: var(--color-text-muted);
  font-size: 0.85em;
  white-space: nowrap;
}

.handle {
  cursor: grab;
}

.dragging {
  opacity: 0.5;
}

.center {
  text-align: center;
}

/* 24px: minimum target size (WCAG 2.5.8). */
.check {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.row-actions {
  display: flex;
  gap: 6px;
  white-space: nowrap;
}

.island {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1fr) auto;
  gap: 8px;
  align-items: center;
}

.category {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 8px;
  align-items: center;
}

@media (max-width: 639px) {
  .island,
  .category {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  }
}

.subtitle {
  margin: 8px 0 0;
  font-size: 1rem;
}

.actions {
  display: flex;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
</style>
