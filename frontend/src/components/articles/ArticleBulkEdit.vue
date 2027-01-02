<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { applyBulkPrices, previewBulkPrices, type BulkPricePreview } from '@/api/articleBulkPrices'
import { applyBulkSupplier, bulkArticles, bulkSetImage, categoryLabels, previewBulkArticles, previewBulkSupplier, type BulkArticleAction, type BulkArticleChanges, type BulkArticlesPreview, type BulkSupplierMode, type BulkSupplierPreview, type Catalogue } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { BULK_PRICE_LABELS, BULK_PRICE_MODES, BULK_PRICE_UNITS, useBulkPriceFields } from '@/composables/useBulkPriceFields'
import { formatCents, formatFactor } from '@/utils/money'
import { readNumber } from '@/utils/number-input'
import { can } from '@/session'
import { resizedImage, shopImages } from '@/utils/resize-image'
import { shortDay } from '@/utils/day'
import { inputToWorkingDays, WORKING_DAYS_ERROR } from './submit-errors'

/**
 * Dialog "Bulk bewerken" for the chosen articles (TAK-0014, TAK-0051): prices, offer, brand, category, unit, stock
 * status, supplier, shipping class, picture, archive and "laten leveren door leverancier" in one flow. Everything starts on "Geen verandering".
 * Two steps: first a check with the number of articles and old → new per article (and a warning for deviating
 * factors), then the change. A field left alone changes nothing.
 */
const props = defineProps<{ ids: readonly string[]; catalogue: Catalogue | null }>()
const emit = defineEmits<{
  done: [message: string]
  /** Part of the change is done and the rest failed: the list has to be read again, the dialog stays open. */
  partial: []
}>()
const open = defineModel<boolean>('open', { default: false })

/** The articles as chosen when the dialog opened: reloading the list after a partial failure clears the selection. */
const chosenIds = ref<readonly string[]>([])
watch(open, (isOpen) => {
  if (isOpen) chosenIds.value = [...props.ids]
}, { immediate: true, flush: 'sync' })

const KEEP = '__keep__'
/** Largest selection the image route takes in one call; a larger selection goes in parts. */
const IMAGE_BATCH = 100

const STOCK_DISPLAYS = [
  { value: KEEP, label: 'Geen verandering' },
  { value: 'auto', label: 'Automatisch (volgens voorraad)' },
  { value: 'op_voorraad', label: 'Op voorraad' },
  { value: 'nalevering', label: 'In nalevering' },
  { value: 'niet_leverbaar', label: 'Niet leverbaar' },
]
const STOCK_DISPLAY_LABELS = new Map(STOCK_DISPLAYS.map((item) => [item.value, item.label]))
const FIELD_LABELS: Record<string, string> = {
  category_id: 'Categorie',
  unit: 'Eenheid',
  stock_managed: 'Voorraadbeheer',
  stock_display: 'Voorraadstatus',
  stock_display_days: 'Levertijd bij nalevering (werkdagen)',
  stock_display_days_min: 'Levertijd bij nalevering, vanaf (werkdagen)',
  supplier_delivers: 'Laten leveren door leverancier',
  phase_out: 'Uitlopend',
  brand: 'Merk',
  promo: 'Aanbieding',
  shipping_class_id: 'Verzendklasse',
}

const { fields, costDate, chosen: pricesChosen, build: buildPrices, reset: resetPrices } = useBulkPriceFields()
const category = ref(KEEP)
const unit = ref(KEEP)
const stockManaged = ref(KEEP)
const stockDisplay = ref(KEEP)
const stockDisplayDays = ref('')
const supplierDelivers = ref(KEEP)
const phaseOut = ref(KEEP)
const FOLLOWS = '__follows__'
const shippingClass = ref(KEEP)
const supplier = ref(KEEP)
const supplierMode = ref<BulkSupplierMode>('add')
const brand = ref('')
const brandClear = ref(false)
const promoMode = ref('')
const promoPercent = ref('')
const promoFrom = ref('')
const promoUntil = ref('')
const archive = ref(KEEP)
const image = ref<File | null>(null)

const pricePreview = ref<BulkPricePreview | null>(null)
const setPreview = ref<BulkArticlesPreview | null>(null)
const supplierPreview = ref<BulkSupplierPreview | null>(null)
const archivePreview = ref<BulkArticlesPreview | null>(null)
const checked = ref(false)
const busy = ref(false)
const error = ref<string | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)

const labels = computed(() => categoryLabels(props.catalogue?.categories ?? []))
const categoryOptions = computed(() => [
  { value: KEEP, label: 'Geen verandering' },
  ...(props.catalogue?.categories ?? [])
    .filter((item) => item.level >= 2 && !item.archived)
    .map((item) => ({ value: item.id, label: labels.value.get(item.id) ?? item.name })),
])
const shippingClassOptions = computed(() => [
  { value: KEEP, label: 'Geen verandering' },
  { value: FOLLOWS, label: 'Volgt artikelgroep of categorie' },
  ...(props.catalogue?.shipping_classes ?? []).map((item) => ({ value: item.id, label: item.name })),
])
const supplierOptions = computed(() => [{ value: KEEP, label: 'Geen verandering' }, ...(props.catalogue?.suppliers ?? []).filter((item) => !item.archived).map((item) => ({ value: item.id, label: item.name }))])
const unitOptions = computed(() => [{ value: KEEP, label: 'Geen verandering' }, ...(props.catalogue?.units ?? []).map((item) => ({ value: item.name, label: item.name }))])
const keepOptions = (yes: string, no: string): { value: string; label: string }[] => [
  { value: KEEP, label: 'Geen verandering' },
  { value: 'yes', label: yes },
  { value: 'no', label: no },
]
const PROMO_MODES = [
  { value: '', label: 'Geen verandering' },
  { value: 'lower', label: 'Korting instellen (%)' },
  { value: 'raise', label: 'Verhoging instellen (%)' },
  { value: 'clear', label: 'Aanbieding verwijderen' },
]
const ARCHIVE_OPTIONS = [
  { value: KEEP, label: 'Geen verandering' },
  { value: 'archive', label: 'Archiveren (uit de webshop, historie blijft)' },
  { value: 'restore', label: 'Uit archief halen' },
]

const nothingChosen = computed(() => !pricesChosen() && Object.keys(articleChanges().changes).length === 0 && supplier.value === KEEP && archive.value === KEEP && image.value === null)

function failure(caught: unknown): string {
  if (caught instanceof ApiValidationError) return Object.values(caught.fieldErrors).flat().join(' ')
  return caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
}

/** The article and shop fields to set, or a text for an invalid value. */
function articleChanges(): { changes: BulkArticleChanges; problem: string | null } {
  const changes: BulkArticleChanges = {}
  if (category.value !== KEEP) changes.category_id = category.value
  if (unit.value !== KEEP) changes.unit = unit.value
  if (stockManaged.value !== KEEP) changes.stock_managed = stockManaged.value === 'yes'
  if (supplierDelivers.value !== KEEP) changes.supplier_delivers = supplierDelivers.value === 'yes'
  if (phaseOut.value !== KEEP) changes.phase_out = phaseOut.value === 'yes'
  if (shippingClass.value === FOLLOWS) changes.shipping_class_clear = true
  else if (shippingClass.value !== KEEP) changes.shipping_class_id = shippingClass.value
  if (stockDisplay.value !== KEEP) {
    changes.stock_display = stockDisplay.value
    if (stockDisplay.value === 'nalevering') {
      const days = inputToWorkingDays(stockDisplayDays.value)
      if (days === null || days === undefined) return { changes, problem: `Voorraadstatus: ${WORKING_DAYS_ERROR}.` }
      changes.stock_display_days = days.max
      changes.stock_display_days_min = days.min
    }
  }
  if (brandClear.value) changes.brand_clear = true
  else if (brand.value.trim() !== '') changes.brand = brand.value.trim()
  if (promoMode.value === 'clear') changes.promo_clear = true
  else if (promoMode.value !== '') {
    const percent = Number(readNumber(promoPercent.value) ?? Number.NaN)
    if (!Number.isFinite(percent) || percent <= 0 || percent > (promoMode.value === 'lower' ? 99.99 : 500)) return { changes, problem: 'Aanbieding: vul een percentage groter dan 0 in (korting maximaal 99,99).' }
    changes.promo = { percent: promoMode.value === 'lower' ? -percent : percent, ...(promoFrom.value === '' ? {} : { from: promoFrom.value }), ...(promoUntil.value === '' ? {} : { until: promoUntil.value }) }
  }
  return { changes, problem: null }
}

/** The article fields back on "Geen verandering". */
function resetFields(): void {
  category.value = KEEP
  unit.value = KEEP
  stockManaged.value = KEEP
  stockDisplay.value = KEEP
  stockDisplayDays.value = ''
  supplierDelivers.value = KEEP
  phaseOut.value = KEEP
  shippingClass.value = KEEP
  brand.value = ''
  brandClear.value = false
  promoMode.value = ''
  promoPercent.value = ''
  promoFrom.value = ''
  promoUntil.value = ''
}

function resetSupplier(): void {
  supplier.value = KEEP
  supplierMode.value = 'add'
  supplierPreview.value = null
}

/** Starts again from step one with every field on "Geen verandering". */
function reset(): void {
  resetPrices()
  resetFields()
  resetSupplier()
  archive.value = KEEP
  image.value = null
  if (fileInput.value) fileInput.value.value = ''
  pricePreview.value = null
  setPreview.value = null
  archivePreview.value = null
  checked.value = false
  error.value = null
}

defineExpose({ reset })

function onFile(event: Event): void {
  image.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

/** Step 2: asks the server what would change, for every part that was chosen. Nothing is written. */
async function check(): Promise<void> {
  const prices = buildPrices()
  const set = articleChanges()
  error.value = prices.problem ?? set.problem
  if (error.value !== null) return
  busy.value = true
  try {
    const setKeys = Object.keys(set.changes).length > 0
    const [priceResult, setResult, supplierResult, archiveResult] = await Promise.all([
      pricesChosen() ? previewBulkPrices(chosenIds.value, prices.changes, costDate.value) : Promise.resolve(null),
      setKeys ? previewBulkArticles('set', chosenIds.value, set.changes) : Promise.resolve(null),
      supplier.value === KEEP ? Promise.resolve(null) : previewBulkSupplier(chosenIds.value, supplier.value, supplierMode.value),
      archive.value === KEEP ? Promise.resolve(null) : previewBulkArticles(archive.value as BulkArticleAction, chosenIds.value),
    ])
    pricePreview.value = priceResult
    setPreview.value = setResult
    supplierPreview.value = supplierResult
    archivePreview.value = archiveResult
    checked.value = true
  } catch (caught) {
    error.value = failure(caught)
  } finally {
    busy.value = false
  }
}

/** Number of articles the change touches, per part. An article can be in several parts, so they are never added up. */
const parts = computed(() => [
  { label: 'prijzen', count: pricePreview.value?.changing ?? 0 },
  { label: 'gegevens', count: setPreview.value?.changing ?? 0 },
  { label: 'leverancier', count: supplierPreview.value?.changing ?? 0 },
  { label: 'archief', count: archivePreview.value?.changing ?? 0 },
  { label: 'afbeelding', count: image.value === null ? 0 : chosenIds.value.length },
].filter((part) => part.count > 0))
const changingText = computed(() => {
  const [first, ...others] = parts.value
  if (first !== undefined && others.length > 0) return `Aantal artikelen per onderdeel: ${parts.value.map((part) => `${part.label} ${String(part.count)}`).join(', ')}.`
  const count = first?.count ?? 0
  return `${String(count)} ${count === 1 ? 'artikel wordt' : 'artikelen worden'} aangepast.`
})
/** What switching "Uitlopend" on means for this selection (Melding: TAK-0589). */
const phaseOutWarning = computed(() => {
  const facts = setPreview.value?.phase_out
  if (!facts) return ''
  const some = (items: string[]): string => `${items.slice(0, 5).join(', ')}${items.length > 5 ? ' en meer' : ''}`
  return [
    facts.no_stock > 0 ? `${String(facts.no_stock)} ${facts.no_stock === 1 ? 'artikel heeft' : 'artikelen hebben'} geen voorraad en ${facts.no_stock === 1 ? 'gaat' : 'gaan'} meteen naar het archief (een onderdeel van een samengesteld product blijft).` : '',
    facts.used_in.length > 0 ? `Onderdeel van: ${some(facts.used_in)}.` : '',
    facts.purchase_orders.length > 0 ? `Nog in bestelling: ${some(facts.purchase_orders)}.` : '',
  ].filter((text) => text !== '').join(' ')
})
/** Left out when the purchase price or category changes too: the server calculates with the values of now. */
const newSalePrices = computed(() => pricePreview.value === null && category.value === KEEP && supplierPreview.value?.rows.some((row) => row.sale !== null) === true)
const blocked = computed(() => [...(setPreview.value?.blocked ?? []), ...(archivePreview.value?.blocked ?? [])])

/**
 * Step 3: prices, then the fields, then archive, then the picture. Reports what was done in one line. A part that is
 * done goes back to "Geen verandering", so pressing the button again after a failure never applies it twice.
 */
async function commit(): Promise<void> {
  busy.value = true
  error.value = null
  const done: string[] = []
  try {
    if (pricePreview.value !== null) {
      const applied = await applyBulkPrices(chosenIds.value, buildPrices().changes, costDate.value, pricePreview.value.basis)
      done.push(`prijzen: ${String(applied.done)} ${applied.scheduled ? `ingepland op ${shortDay(costDate.value)}` : 'aangepast'}`)
      resetPrices()
      pricePreview.value = null
    }
    if (setPreview.value !== null) {
      const result = await bulkArticles('set', chosenIds.value, articleChanges().changes)
      done.push(`velden: ${String(result.done)} aangepast${result.blocked.length > 0 ? `, ${String(result.blocked.length)} overgeslagen` : ''}`)
      resetFields()
      setPreview.value = null
    }
    if (supplierPreview.value !== null) {
      const result = await applyBulkSupplier(chosenIds.value, supplier.value, supplierMode.value)
      done.push(`leverancier: ${String(result.done)} ${result.done === 1 ? 'artikel' : 'artikelen'}`)
      resetSupplier()
    }
    if (archivePreview.value !== null) {
      const result = await bulkArticles(archive.value as BulkArticleAction, chosenIds.value)
      done.push(`${archive.value === 'archive' ? 'gearchiveerd' : 'uit archief gehaald'}: ${String(result.done)}`)
      archive.value = KEEP
      archivePreview.value = null
    }
    if (image.value !== null) {
      const file = await resizedImage(image.value)
      const sizes = await shopImages(image.value)
      let pictures = 0
      for (let start = 0; start < chosenIds.value.length; start += IMAGE_BATCH) {
        pictures += (await bulkSetImage(chosenIds.value.slice(start, start + IMAGE_BATCH), file, sizes)).done
      }
      done.push(`afbeelding: ${String(pictures)} artikelen`)
    }
    open.value = false
    emit('done', `Bulk bewerken klaar (${done.join('; ')}).`)
  } catch (caught) {
    error.value = `${done.length > 0 ? `Al gedaan: ${done.join('; ')}. ` : ''}${failure(caught)}`
    if (done.length > 0) emit('partial')
  } finally {
    busy.value = false
  }
}

function money(cents: number | null): string {
  return cents === null ? '–' : formatCents(cents)
}

/** A value of the check step as text. */
function show(field: string, value: unknown): string {
  if (field === 'shipping_class_id') return typeof value === 'string' ? (props.catalogue?.shipping_classes?.find((item) => item.id === value)?.name ?? value) : 'Volgt groep of categorie'
  if (value === null || value === undefined || value === '') return '–'
  if (field === 'category_id') return typeof value === 'string' ? (labels.value.get(value) ?? value) : '–'
  if (field === 'stock_display') return typeof value === 'string' ? (STOCK_DISPLAY_LABELS.get(value) ?? value) : '–'
  if (typeof value === 'boolean') return value ? 'Aan' : 'Uit'
  if (field === 'promo' && typeof value === 'object') {
    const promo = value as { value?: number; from?: string | null; until?: string | null }
    const percent = (promo.value ?? 0) / 100
    return `${percent > 0 ? '+' : ''}${String(percent).replace('.', ',')}%${promo.from ? ` vanaf ${promo.from}` : ''}${promo.until ? ` t/m ${promo.until}` : ''}`
  }
  if (typeof value === 'string' || typeof value === 'number') return String(value)
  return '–'
}

/** The suppliers of an article as text, the preferred one marked. */
function suppliersText(links: BulkSupplierPreview['rows'][number]['before']): string {
  return links.length === 0 ? '–' : links.map((link) => `${link.name}${link.preferred ? ' (voorkeur)' : ''}`).join(', ')
}

function step(row: { before: number | string | null; after: number | string | null }): string {
  return row.before === row.after ? 'gelijk' : 'wijzigt'
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Bulk bewerken"
  >
    <template v-if="!checked">
      <p class="hint">
        {{ chosenIds.length }} {{ chosenIds.length === 1 ? 'rij' : 'rijen' }} gekozen. Alleen wat je kiest verandert; je ziet eerst een controle. Een subartikel volgt categorie en eenheid van zijn groep: kies de groep zelf.
      </p>
      <form
        id="article-bulk-edit-form"
        novalidate
        @submit.prevent="check"
      >
        <h3>Prijzen</h3>
        <div
          v-for="key in (['cost', 'sale', 'factor'] as const)"
          :key="key"
          class="line"
        >
          <UiField
            v-slot="{ id, describedBy }"
            :label="BULK_PRICE_LABELS[key]"
          >
            <UiSelect
              :id="id"
              v-model="fields[key].mode"
              :described-by="describedBy"
              :options="BULK_PRICE_MODES"
            />
          </UiField>
          <template v-if="fields[key].mode !== ''">
            <UiField
              v-slot="{ id, describedBy }"
              label="Waarde"
            >
              <UiInput
                :id="id"
                v-model="fields[key].value"
                inputmode="decimal"
                autocomplete="off"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-if="fields[key].mode !== 'set' && key !== 'factor'"
              v-slot="{ id, describedBy }"
              label="In"
            >
              <UiSelect
                :id="id"
                v-model="fields[key].unit"
                :described-by="describedBy"
                :options="BULK_PRICE_UNITS"
              />
            </UiField>
          </template>
        </div>
        <UiField
          v-if="fields.cost.mode !== ''"
          v-slot="{ id, describedBy }"
          label="Inkoopprijs gaat in op"
          hint="Leeg = direct. Een latere datum plant de nieuwe inkoopprijs in; de verkoopprijs op factor volgt dan."
        >
          <UiInput
            :id="id"
            v-model="costDate"
            type="date"
            :described-by="describedBy"
          />
        </UiField>

        <h3>Aanbieding</h3>
        <div class="line">
          <UiField
            v-slot="{ id, describedBy }"
            label="Aanbieding %"
          >
            <UiSelect
              :id="id"
              v-model="promoMode"
              :described-by="describedBy"
              :options="PROMO_MODES"
            />
          </UiField>
          <template v-if="promoMode === 'lower' || promoMode === 'raise'">
            <UiField
              v-slot="{ id, describedBy }"
              label="Percentage"
            >
              <UiInput
                :id="id"
                v-model="promoPercent"
                inputmode="decimal"
                autocomplete="off"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Vanaf"
            >
              <UiInput
                :id="id"
                v-model="promoFrom"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Tot en met"
            >
              <UiInput
                :id="id"
                v-model="promoUntil"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
          </template>
        </div>

        <h3>Gegevens</h3>
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy }"
            label="Merk"
            hint="Leeg = geen verandering."
          >
            <UiInput
              :id="id"
              v-model="brand"
              autocomplete="off"
              :disabled="brandClear"
              :described-by="describedBy"
            />
            <label class="chk"><input
              v-model="brandClear"
              type="checkbox"
            > Merk wissen</label>
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Categorie"
          >
            <UiSelect
              :id="id"
              v-model="category"
              :described-by="describedBy"
              :options="categoryOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Eenheid"
          >
            <UiSelect
              :id="id"
              v-model="unit"
              :described-by="describedBy"
              :options="unitOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Voorraadbeheer"
          >
            <UiSelect
              :id="id"
              v-model="stockManaged"
              :described-by="describedBy"
              :options="keepOptions('Voorraad bijhouden', 'Voorraad niet bijhouden')"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Voorraadstatus (webshop)"
          >
            <UiSelect
              :id="id"
              v-model="stockDisplay"
              :described-by="describedBy"
              :options="STOCK_DISPLAYS"
            />
          </UiField>
          <UiField
            v-if="stockDisplay === 'nalevering'"
            v-slot="{ id, describedBy }"
            label="Levertijd bij nalevering (werkdagen)"
          >
            <UiInput
              :id="id"
              v-model="stockDisplayDays"
              inputmode="numeric"
              autocomplete="off"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-if="can('gegevens.inkoopprijzen')"
            v-slot="{ id, describedBy }"
            label="Leverancier"
            hint="Geldt ook voor de subartikelen van een gekozen hoofdartikel."
          >
            <UiSelect
              :id="id"
              v-model="supplier"
              :described-by="describedBy"
              :options="supplierOptions"
            />
          </UiField>
          <UiField
            v-if="supplier !== KEEP"
            v-slot="{ id, describedBy }"
            label="Artikel heeft al een andere leverancier"
            :hint="supplierMode === 'add' ? 'De leveranciers die er al staan blijven, ook de voorkeur.' : 'De gekozen leverancier krijgt de voorkeur. De oude voorkeursleverancier verdwijnt bij het artikel, met zijn artikelnummer en inkoopprijs.'"
          >
            <UiSelect
              :id="id"
              v-model="supplierMode"
              :described-by="describedBy"
              :options="[{ value: 'add', label: 'Toevoegen' }, { value: 'replace', label: 'Vervangen' }]"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Laten leveren door leverancier"
          >
            <UiSelect
              :id="id"
              v-model="supplierDelivers"
              :described-by="describedBy"
              :options="keepOptions('Aan', 'Uit')"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Uitlopend"
          >
            <UiSelect
              :id="id"
              v-model="phaseOut"
              :described-by="describedBy"
              :options="keepOptions('Aan', 'Uit')"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Verzendklasse (webshop)"
          >
            <UiSelect
              :id="id"
              v-model="shippingClass"
              :described-by="describedBy"
              :options="shippingClassOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Archief"
          >
            <UiSelect
              :id="id"
              v-model="archive"
              :described-by="describedBy"
              :options="ARCHIVE_OPTIONS"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Afbeelding"
            hint="De afbeelding wordt de hoofdfoto. Bestaande afbeeldingen blijven staan. Leeg = geen verandering."
          >
            <input
              :id="id"
              ref="fileInput"
              type="file"
              accept="image/jpeg,image/png,image/webp"
              :aria-describedby="describedBy"
              @change="onFile"
            >
          </UiField>
        </UiFormGrid>
        <UiAlert
          v-if="error"
          tone="error"
        >
          {{ error }}
        </UiAlert>
      </form>
    </template>
    <template v-else>
      <UiAlert tone="info">
        {{ changingText }}
        <template v-if="pricePreview?.scheduled && pricePreview.cost_effective_on"> De nieuwe inkoopprijs gaat in op {{ shortDay(pricePreview.cost_effective_on) }}. De andere wijzigingen gelden meteen. Een nieuwe verkoopprijs op factor staat vanaf die dag bij Prijzen na te kijken.</template>
        <template v-if="image !== null"> De afbeelding wordt de hoofdfoto; bestaande afbeeldingen blijven staan.</template>
      </UiAlert>
      <UiAlert
        v-if="pricePreview && pricePreview.deviating.items.length > 0"
        tone="warning"
      >
        {{ pricePreview.deviating.items.length }} {{ pricePreview.deviating.items.length === 1 ? 'artikel heeft' : 'artikelen hebben' }} een andere factor dan de rest ({{ formatFactor(pricePreview.deviating.common) }}):
        {{ pricePreview.deviating.items.slice(0, 5).map((item) => `${item.code} (${formatFactor(item.factor)})`).join(', ') }}<template v-if="pricePreview.deviating.items.length > 5"> en meer</template>.
      </UiAlert>
      <UiAlert
        v-if="phaseOutWarning"
        tone="warning"
      >
        {{ phaseOutWarning }}
      </UiAlert>
      <UiAlert
        v-if="blocked.length > 0"
        tone="warning"
      >
        {{ blocked.length }} {{ blocked.length === 1 ? 'rij blijft' : 'rijen blijven' }} staan:
        {{ blocked.slice(0, 5).map((item) => `${item.code}: ${item.reason}`).join(' · ') }}<template v-if="blocked.length > 5"> en meer</template>
      </UiAlert>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <template v-if="pricePreview">
        <h3>Prijzen</h3>
        <div class="table-scroll">
          <table class="grid">
            <thead>
              <tr>
                <th>Artikel</th>
                <th>Inkoop nu</th>
                <th>Inkoop straks</th>
                <th>Verkoop nu</th>
                <th>Verkoop straks</th>
                <th>Factor</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in pricePreview.rows"
                :key="row.id"
              >
                <td>{{ row.code }} {{ row.name }}<br><span
                  v-if="row.skip"
                  class="skip"
                >{{ row.skip }}</span></td>
                <td>{{ money(row.before.cost) }}</td>
                <td :class="step({ before: row.before.cost, after: row.after.cost })">
                  {{ money(row.after.cost) }}
                </td>
                <td>{{ money(row.before.sale) }}</td>
                <td :class="step({ before: row.before.sale, after: row.after.sale })">
                  {{ money(row.after.sale) }}
                </td>
                <td>{{ row.before.factor === null ? '–' : formatFactor(row.before.factor) }}<template v-if="row.after.factor !== row.before.factor"> → {{ row.after.factor === null ? '–' : formatFactor(row.after.factor) }}</template></td>
              </tr>
            </tbody>
          </table>
        </div>
        <p
          v-if="pricePreview.changing + pricePreview.skipped > pricePreview.rows.length"
          class="hint"
        >
          De eerste {{ pricePreview.rows.length }} regels worden getoond; de aantallen gelden voor alle artikelen.
        </p>
      </template>
      <template v-if="setPreview && setPreview.rows.length > 0">
        <h3>Gegevens</h3>
        <div class="table-scroll">
          <table class="grid">
            <thead>
              <tr>
                <th>Artikel</th>
                <th>Veld</th>
                <th>Nu</th>
                <th>Straks</th>
              </tr>
            </thead>
            <tbody>
              <template
                v-for="row in setPreview.rows"
                :key="row.id"
              >
                <tr
                  v-for="(entry, index) in row.fields"
                  :key="`${row.id}-${entry.field}`"
                >
                  <td>{{ index === 0 ? `${row.code} ${row.name}` : '' }}</td>
                  <td>{{ FIELD_LABELS[entry.field] ?? entry.field }}</td>
                  <td>{{ show(entry.field, entry.before) }}</td>
                  <td class="wijzigt">
                    {{ show(entry.field, entry.after) }}
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
        <p
          v-if="setPreview.changing > setPreview.rows.length"
          class="hint"
        >
          De eerste {{ setPreview.rows.length }} artikelen worden getoond; de aantallen gelden voor alle artikelen.
        </p>
      </template>
      <template v-if="supplierPreview">
        <h3>Leverancier</h3>
        <p
          v-if="supplierPreview.unchanged > 0"
          class="hint"
        >
          Bij {{ supplierPreview.unchanged }} {{ supplierPreview.unchanged === 1 ? 'artikel' : 'artikelen' }} verandert niets: de leverancier staat er al.
        </p>
        <div
          v-if="supplierPreview.rows.length > 0"
          class="table-scroll"
        >
          <table class="grid">
            <thead>
              <tr>
                <th>Artikel</th>
                <th>Nu</th>
                <th>Straks</th>
                <th v-if="newSalePrices">
                  Verkoop volgens factor
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in supplierPreview.rows"
                :key="row.id"
              >
                <td>{{ row.code }} {{ row.name }}</td>
                <td>{{ suppliersText(row.before) }}</td>
                <td class="wijzigt">
                  {{ suppliersText(row.after) }}
                </td>
                <td v-if="newSalePrices">
                  <template v-if="row.sale">{{ money(row.sale.before) }} → {{ money(row.sale.after) }}</template><template v-else>gelijk</template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p
          v-if="newSalePrices"
          class="hint"
        >
          De nieuwe verkoopprijs door de factor van de leverancier gaat niet vanzelf in. Hij staat daarna bij Prijzen na te kijken.
        </p>
        <p
          v-if="supplierPreview.changing > supplierPreview.rows.length"
          class="hint"
        >
          De eerste {{ supplierPreview.rows.length }} artikelen worden getoond; de aantallen gelden voor alle artikelen.
        </p>
      </template>
      <p v-if="archivePreview">
        {{ archivePreview.changing }} {{ archivePreview.changing === 1 ? 'artikel wordt' : 'artikelen worden' }} {{ archive === 'archive' ? 'gearchiveerd' : 'uit het archief gehaald' }}.
      </p>
    </template>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        v-if="checked"
        @click="checked = false"
      >
        Terug
      </UiButton>
      <UiButton
        v-if="!checked"
        type="submit"
        form="article-bulk-edit-form"
        variant="primary"
        :busy="busy"
        :disabled="nothingChosen"
      >
        Controleren
      </UiButton>
      <UiButton
        v-else
        variant="primary"
        :busy="busy"
        :disabled="parts.length === 0"
        @click="commit"
      >
        Doorvoeren
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.hint {
  color: var(--color-text-muted);
}

h3 {
  margin: 16px 0 8px;
  font-size: 1rem;
}

.line {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: flex-end;
  margin-bottom: 12px;
}

.chk {
  display: block;
  margin-top: 4px;
  font-size: 0.8125rem;
}

.table-scroll {
  overflow-x: auto;
}

.wijzigt {
  font-weight: 600;
}

.skip {
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}
</style>
