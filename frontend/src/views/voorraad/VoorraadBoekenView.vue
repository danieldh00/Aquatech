<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef, watch } from 'vue'

import { fetchCatalogue, type Category } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import {
  applyBooking,
  applyBookingFile,
  BOOK_KINDS,
  downloadBookSheet,
  fetchBookLines,
  previewBooking,
  previewBookingFile,
  takeBookSelection,
  WRITE_OFF_REASONS,
  type BookFilter,
  type BookKind,
  type BookingDone,
  type BookLine,
  type BookOptions,
  type BookRowInput,
  type WriteOffReason,
} from '@/api/stockBooking'
import type { CountImportPreview, CountImportStatus } from '@/api/stockCountImport'
import type { PendingFile } from '@/api/stockFiles'
import CategoryPick from '@/components/stock/CategoryPick.vue'
import StockFilePick from '@/components/stock/StockFilePick.vue'
import StockFiles from '@/components/stock/StockFiles.vue'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import { can } from '@/session'
import { createAttempt } from '@/utils/attempt'
import { formatCents } from '@/utils/money'
import { readNumber, UNREADABLE_NUMBER } from '@/utils/number-input'
import { formatQuantity } from '@/utils/quantity'
import { saveFile } from '@/utils/save-file'

/**
 * Artikelen > Voorraad > Voorraad boeken (TAK-0322): book a receipt, write-off or count for many articles at once,
 * of one or more categories, a supplier or the articles ticked in the article list. Empty Aantal skips a line.
 * "Controleren" shows what will be booked (nothing is written); "Boeken" books one movement per article. The same
 * list is an Excel file (download, fill in, read in again) that can also update manufacturer code, minimum and
 * maximum stock and the order unit. Another choice of articles keeps what is typed for articles that stay in the list, and
 * asks before typed articles leave it (Melding: TAK-0530). The freight per unit comes from the file: with a receipt, or
 * afterwards on booked receipts with the kind "Transportkosten aanvullen" (Melding: TAK-0679). Files chosen with a receipt
 * are kept with that booking once it is booked (Melding: TAK-0677).
 */

const kind = ref<BookKind>('ontvangst')
const reason = ref<WriteOffReason | ''>('')
const note = ref('')
const categoryIds = ref<string[]>([])
const supplier = ref('')
const selectedArticles = ref<string[]>([])

const categories = ref<Category[]>([])
const suppliers = ref<{ id: string; name: string }[]>([])
const lines = ref<BookLine[]>([])
const quantities = ref<Record<string, string>>({})
const prices = ref<Record<string, string>>({})
const loading = ref(false)
const busy = ref(false)
const error = ref<string | null>(null)
/** The last check and the input it belongs to: other input makes it void, so nothing unchecked is ever booked. */
const checked = ref<{ input: string; result: CountImportPreview } | null>(null)
const done = ref<(BookingDone & { freight: boolean }) | null>(null)
// Key of the booking attempt that is running or broke: sending the same input again books no article twice (TAK-0333).
const attempt = createAttempt()
const skipErrors = ref(false)
/** Files for the receipt that is filled in, and the last booked receipt with the files that go to it. */
const files = ref<PendingFile[]>([])
const bookedFiles = useTemplateRef('bookedFiles')
const filesOf = ref<{ batch: string; start: PendingFile[] } | null>(null)
const file = ref<File | null>(null)
const fileInput = useTemplateRef<HTMLInputElement>('fileInput')
/** Every chosen file is new input, also one with the same name. */
let fileNumber = 0

const supplierOptions = computed(() => [{ value: '', label: 'Alle' }, ...suppliers.value.map((item) => ({ value: item.id, label: item.name }))])
const reasonOptions = computed(() => [{ value: '', label: 'Kies een reden…' }, ...WRITE_OFF_REASONS.map((item) => ({ value: item, label: item }))])
const hasFilter = computed(() => categoryIds.value.length > 0 || supplier.value !== '' || selectedArticles.value.length > 0)
const filter = computed<BookFilter>(() => ({ categories: categoryIds.value, supplier: supplier.value, articles: selectedArticles.value }))
/** Whoever may not see purchase prices books at the current one, and only the extra action brings more than a receipt (TAK-0350). */
const seesCost = can('gegevens.inkoopprijzen')
const kinds = can('voorraad.correctie') ? BOOK_KINDS.filter((item) => seesCost || item.value !== 'transport') : BOOK_KINDS.filter((item) => item.value === 'ontvangst')
const picksFiles = computed(() => seesCost && kind.value === 'ontvangst')
const showsPrice = computed(() => seesCost && kind.value !== 'afboeken')

/** The lines under their article group, in the order the server gave (group, then code). */
const groups = computed(() => {
  const result: { key: string; title: string; lines: BookLine[] }[] = []
  for (const line of lines.value) {
    const key = line.group_code === '' ? '' : line.group_code
    const last = result[result.length - 1]
    if (last !== undefined && last.key === key && key !== '') {
      last.lines.push(line)
    } else {
      result.push({ key, title: key === '' ? '' : `${line.group_code} ${line.group_name}`, lines: [line] })
    }
  }
  return result
})

const filled = computed(() => lines.value.filter((line) => (quantities.value[line.article_id] ?? '').trim() !== ''))
const filledTotal = computed(() => filled.value.reduce((sum, line) => sum + toNumber(quantities.value[line.article_id] ?? ''), 0))

// Typed quantities are not saved anywhere: leaving the screen asks first.
const guard = provideUnsavedGuard()
useDirtyBlock('Ingevulde aantallen', () => filled.value.map((line) => [line.article_id, quantities.value[line.article_id]])).markClean()
useDirtyBlock('Gekozen bestanden', () => files.value.map((item) => item.key)).markClean()

function toNumber(text: string): number {
  return Number(readNumber(text) ?? 0)
}

/** Whether a typed quantity or price cannot be read; such a line is never sent. */
function unreadable(text: string | undefined): boolean {
  return readNumber(text ?? '') === undefined
}

/** The stock after booking, for the column "Na boeken" (a plain sum of quantities; amounts come from the check). */
function after(line: BookLine): string {
  const typed = (quantities.value[line.article_id] ?? '').trim()
  if (typed === '') return ''
  const stock = Number(line.on_hand)
  const amount = toNumber(typed)
  const result = kind.value === 'ontvangst' ? stock + amount : kind.value === 'afboeken' ? stock - amount : amount
  return formatQuantity(String(Math.round(result * 10000) / 10000))
}

function errorText(caught: unknown): string {
  if (caught instanceof ApiValidationError) {
    const first = Object.values(caught.fieldErrors)[0]?.[0]
    if (first !== undefined) return first
  }
  return caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
}

async function run(action: () => Promise<void>): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await action()
  } catch (caught) {
    error.value = errorText(caught)
  } finally {
    busy.value = false
  }
}

let loadNumber = 0
/** The choice the list on the screen belongs to. */
let shown: BookFilter = { categories: [], supplier: '', articles: [] }

/** Puts back the choice of the list on the screen; nothing is loaded again. */
function restoreFilter(): void {
  categoryIds.value = [...shown.categories]
  supplier.value = shown.supplier
  selectedArticles.value = [...shown.articles]
}

function sameFilter(left: BookFilter, right: BookFilter): boolean {
  return JSON.stringify([left.categories, left.supplier, left.articles]) === JSON.stringify([right.categories, right.supplier, right.articles])
}

/** Whether the list may change: asks when articles with a typed quantity would leave it. */
async function mayReplace(result: BookLine[]): Promise<boolean> {
  const staying = new Set(result.map((line) => line.article_id))
  const lost = filled.value.filter((line) => !staying.has(line.article_id)).length
  if (lost === 0) return true
  return askConfirm({
    title: 'Ingevulde aantallen weghalen?',
    text: `Bij ${String(lost)} ${lost === 1 ? 'artikel dat' : 'artikelen die'} uit de lijst ${lost === 1 ? 'gaat' : 'gaan'} heb je al een aantal ingevuld. Boek eerst, of haal ze weg.`,
    confirm: 'Weghalen',
    cancel: 'Lijst laten staan',
  })
}

function priceText(line: BookLine): string {
  return line.cost_price_cents === null ? '' : centsText(line.cost_price_cents)
}

/** Shows other articles; what is typed for articles that were in the list already stays. */
function replaceLines(result: BookLine[]): void {
  const typedPrices = Object.fromEntries(lines.value.flatMap((line) => {
    const typed = prices.value[line.article_id]
    return typed === undefined || typed === priceText(line) ? [] : [[line.article_id, typed]]
  }))
  const typed = quantities.value
  lines.value = result
  quantities.value = Object.fromEntries(result.flatMap((line) => (typed[line.article_id] === undefined ? [] : [[line.article_id, typed[line.article_id] ?? '']])))
  prices.value = Object.fromEntries(result.map((line) => [line.article_id, typedPrices[line.article_id] ?? priceText(line)]))
}

/** Loads the articles of the choice. */
async function load(): Promise<void> {
  const current = ++loadNumber
  const wanted = filter.value
  checked.value = null
  done.value = null
  error.value = null
  loading.value = true
  try {
    const result = hasFilter.value ? await fetchBookLines(wanted) : []
    if (current !== loadNumber) return
    const go = await mayReplace(result)
    if (current !== loadNumber) return
    if (!go) {
      restoreFilter()
      return
    }
    replaceLines(result)
    shown = wanted
  } catch (caught) {
    if (current !== loadNumber) return
    error.value = errorText(caught)
    // With typed quantities the old list stays, with its own choice; an empty list would throw them away.
    if (filled.value.length > 0) {
      restoreFilter()
    } else {
      lines.value = []
      shown = wanted
    }
  } finally {
    if (current === loadNumber) loading.value = false
  }
}

function showWholeCategory(): void {
  selectedArticles.value = []
  void load()
}

function centsText(cents: number): string {
  return (cents / 100).toFixed(2).replace('.', ',')
}

watch([categoryIds, supplier], () => {
  // The choice was put back to the one of the list on the screen.
  if (sameFilter(filter.value, shown)) {
    // An answer for the choice in between is not wanted any more.
    loadNumber += 1
    loading.value = false
    return
  }
  selectedArticles.value = []
  void load()
})

onMounted(async () => {
  selectedArticles.value = takeBookSelection()
  if (selectedArticles.value.length > 0) void load()
  try {
    const catalogue = await fetchCatalogue()
    categories.value = catalogue.categories
    suppliers.value = catalogue.suppliers.filter((item) => !item.archived)
  } catch {
    categories.value = []
  }
})

function options(): BookOptions {
  return { kind: kind.value, reason: reason.value, note: note.value.trim() }
}

function rows(): BookRowInput[] {
  return filled.value.map((line) => ({
    code: line.code,
    quantity: readNumber(quantities.value[line.article_id] ?? '') ?? '',
    cost_price: showsPrice.value ? (readNumber(prices.value[line.article_id] ?? '') ?? '') : '',
  }))
}

/** What a check is about: kind, reason and the lines or the file. */
const checkInput = computed(() => JSON.stringify([kind.value, reason.value, file.value === null ? rows() : fileNumber]))
const preview = computed(() => (checked.value?.input === checkInput.value ? checked.value.result : null))

/** Names the first line with a number that cannot be read; true when there is one, so nothing is sent. */
function refused(): boolean {
  const wrongLine = file.value === null ? filled.value.find((line) => unreadable(quantities.value[line.article_id]) || (showsPrice.value && unreadable(prices.value[line.article_id]))) : undefined
  if (wrongLine === undefined) return false
  error.value = `${wrongLine.code}: ${UNREADABLE_NUMBER}`
  return true
}

async function check(): Promise<void> {
  if (refused()) return
  await run(async () => {
    done.value = null
    const input = checkInput.value
    const result = await (file.value === null ? previewBooking(rows(), options()) : previewBookingFile(file.value, options()))
    checked.value = { input, result }
  })
}

async function book(): Promise<void> {
  if (refused()) return
  // The next receipt takes the place of the files card of the last one.
  if (picksFiles.value && bookedFiles.value?.waiting() === true && !(await askConfirm({ title: 'Boeken zonder bewaren?', text: 'Bij de vorige ontvangst staan nog bestanden die niet bewaard zijn. Die gaan uit beeld als je nu boekt.', confirm: 'Toch boeken', cancel: 'Terug' }))) return
  await run(async () => {
    const chosen = file.value
    const freight = kind.value === 'transport'
    const receipt = picksFiles.value
    const input = { ...options(), batch: attempt.keyFor([checkInput.value, note.value.trim()]) }
    let result: BookingDone
    try {
      result = chosen === null ? await applyBooking(rows(), input) : await applyBookingFile(chosen, input, skipErrors.value)
    } catch (caught) {
      if (caught instanceof ApiError && caught.status === 0) {
        error.value = 'De server is niet bereikbaar. Misschien is er al geboekt: klik nog eens op Boeken zonder iets te wijzigen, dan wordt niets dubbel geboekt.'
        return
      }
      throw caught
    }
    attempt.done()
    // Without one booked article there is no receipt yet, so the files wait for the next try.
    if (receipt && result.updated + result.already_booked.length > 0) {
      filesOf.value = { batch: input.batch, start: files.value }
      files.value = []
    }
    clearFile()
    quantities.value = {}
    prices.value = {}
    await load()
    done.value = { ...result, freight }
  })
}

function download(): Promise<void> {
  return run(async () => {
    const result = await downloadBookSheet(filter.value)
    saveFile(result.blob, result.filename)
  })
}

/** Lets go of the file; the field is emptied too, so the same file can be chosen again after a correction. */
function clearFile(): void {
  file.value = null
  if (fileInput.value !== null) fileInput.value.value = ''
}

function pick(event: Event): void {
  const chosen = (event.target as HTMLInputElement).files?.[0]
  if (chosen === undefined) return
  fileNumber += 1
  file.value = chosen
  skipErrors.value = false
  done.value = null
  error.value = null
}

const statusLabel: Record<CountImportStatus, { label: string; tone: 'info' | 'neutral' | 'danger' }> = {
  wijzigt: { label: 'Wijzigt', tone: 'info' },
  ongewijzigd: { label: 'Ongewijzigd', tone: 'neutral' },
  overgeslagen: { label: 'Overgeslagen', tone: 'neutral' },
  fout: { label: 'Fout', tone: 'danger' },
}

const writable = computed(() => preview.value?.counts.wijzigt ?? 0)
const wrong = computed(() => preview.value?.counts.fout ?? 0)
const canBook = computed(() => writable.value > 0 && (wrong.value === 0 || skipErrors.value))
/** Freight for booked receipts only comes from the file. */
const fileOnly = computed(() => kind.value === 'transport' && file.value === null)
const canCheck = computed(() => file.value !== null || (!fileOnly.value && filled.value.length > 0))
const kindMissing = computed(() => kind.value === 'afboeken' && reason.value === '')
</script>

<template>
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
  <UiPageHeader
    title="Voorraad boeken (meerdere artikelen)"
    :subtitle="kinds.length > 1 ? 'Boek een ontvangst, afboeking of telling voor veel artikelen tegelijk.' : 'Boek een ontvangst voor veel artikelen tegelijk.'"
  />

  <div class="stack">
    <div class="excel">
      <div class="excel__buttons">
        <UiButton
          :disabled="busy"
          data-test="book-upload"
          @click="fileInput?.click()"
        >
          Excel inlezen
        </UiButton>
        <UiButton
          :busy="busy"
          :disabled="!hasFilter || lines.length === 0"
          data-test="book-download"
          @click="download"
        >
          Excel downloaden
        </UiButton>
        <input
          ref="fileInput"
          hidden
          data-test="book-file"
          type="file"
          aria-label="Ingevuld Excel-bestand"
          accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
          @change="pick"
        >
      </div>
      <p class="sub">
        <template v-if="lines.length === 0">
          Downloaden kan zodra je een categorie of leverancier kiest. Een ingevuld bestand inlezen kan meteen.
        </template>
        <template v-else>
          Vul het gedownloade bestand in en lees het weer in. Daarin kun je ook {{ seesCost ? 'Transportkosten per eenheid, Leverancierscode, Minimum, Maximum voorraad en Bestellen per' : 'Minimum en Maximum voorraad' }} aanpassen; een lege cel verandert niets.
        </template>
      </p>
    </div>

    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>

    <UiCard>
      <h2 class="title">
        1. Wat en welke artikelen
      </h2>
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy }"
          label="Soort"
        >
          <UiSelect
            :id="id"
            v-model="kind"
            :described-by="describedBy"
            :options="kinds"
            data-test="book-kind"
          />
        </UiField>
        <UiField
          v-if="kind === 'afboeken'"
          v-slot="{ id, describedBy }"
          label="Reden"
        >
          <UiSelect
            :id="id"
            v-model="reason"
            :described-by="describedBy"
            :options="reasonOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Categorie"
          hint="De categorieën eronder horen erbij."
        >
          <CategoryPick
            :id="id"
            v-model="categoryIds"
            :described-by="describedBy"
            :categories="categories"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Leverancier (optioneel)"
        >
          <UiSelect
            :id="id"
            v-model="supplier"
            :described-by="describedBy"
            :options="supplierOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Opmerking / pakbon"
        >
          <UiInput
            :id="id"
            v-model="note"
            :described-by="describedBy"
            placeholder="Bijvoorbeeld pakbonnummer"
          />
        </UiField>
      </UiFormGrid>
      <p
        v-if="selectedArticles.length > 0"
        class="sub"
        data-test="book-selection"
      >
        {{ selectedArticles.length }} gekozen artikelen uit de lijst.
        <UiButton @click="showWholeCategory">
          Toon alles van de categorie
        </UiButton>
      </p>
    </UiCard>

    <UiCard
      v-if="picksFiles"
      data-test="book-files"
    >
      <h2 class="title">
        Bestanden (optioneel)
      </h2>
      <div class="files">
        <div>
          <h3>Inkoop</h3>
          <StockFilePick
            v-model="files"
            block="inkoop"
            label="Inkoop"
            :disabled="busy"
          />
        </div>
        <div>
          <h3>Vracht</h3>
          <StockFilePick
            v-model="files"
            block="vracht"
            label="Vracht"
            :disabled="busy"
          />
        </div>
      </div>
      <p class="sub">
        Na het boeken staan ze bij de ontvangst. Later toevoegen kan bij Voorraad > Mutaties.
      </p>
    </UiCard>

    <UiCard>
      <h2 class="title">
        {{ file === null ? '2. Aantallen invullen' : '2. Excel-bestand' }}
      </h2>

      <p
        v-if="file !== null"
        class="sub"
      >
        De aantallen komen uit het bestand. Kies hierboven de soort boeking en klik op Controleren.
      </p>
      <p
        v-else-if="fileOnly"
        class="sub"
        data-test="book-transport-note"
      >
        Lees bij Excel inlezen hetzelfde bestand in waarmee je de ontvangst hebt geboekt, met Transportkosten per eenheid ingevuld.
        De aantallen blijven gelijk en er wordt niets dubbel geboekt.
      </p>
      <p
        v-else-if="!hasFilter"
        class="sub"
      >
        Kies een categorie of leverancier om de artikelen te tonen.
      </p>
      <p
        v-else-if="loading && filled.length === 0"
        class="sub"
      >
        Artikelen laden…
      </p>
      <p
        v-else-if="lines.length === 0"
        class="sub"
      >
        Geen artikelen gevonden.
      </p>
      <div
        v-else
        class="table-wrap"
        data-layout-scroll-x
        tabindex="0"
        role="region"
        aria-label="Artikelen om voorraad op te boeken"
      >
        <table class="book">
          <caption
            class="sr-only"
            data-layout-ignore
          >
            Artikelen om voorraad op te boeken
          </caption>
          <thead>
            <tr>
              <th scope="col">
                Code
              </th>
              <th scope="col">
                Omschrijving
              </th>
              <th
                scope="col"
                class="num"
              >
                Op voorraad
              </th>
              <th
                scope="col"
                class="num"
              >
                Aantal
              </th>
              <th
                v-if="showsPrice"
                scope="col"
                class="num"
              >
                Inkoopprijs
              </th>
              <th
                v-if="seesCost"
                scope="col"
                class="num"
              >
                Transport/st
              </th>
              <th
                v-if="seesCost"
                scope="col"
                class="num"
              >
                Kostprijs
              </th>
              <th
                scope="col"
                class="num"
              >
                Na boeken
              </th>
            </tr>
          </thead>
          <tbody
            v-for="group in groups"
            :key="group.key + group.lines[0]?.article_id"
          >
            <tr
              v-if="group.title !== ''"
              class="group"
            >
              <th
                scope="rowgroup"
                :colspan="seesCost ? (showsPrice ? 8 : 7) : 5"
              >
                {{ group.title }}
              </th>
            </tr>
            <tr
              v-for="line in group.lines"
              :key="line.article_id"
            >
              <td>{{ line.code }}</td>
              <td>{{ line.name }}</td>
              <td class="num">
                {{ formatQuantity(line.on_hand) }} {{ line.unit }}
              </td>
              <td class="num">
                <input
                  v-model="quantities[line.article_id]"
                  class="cell"
                  inputmode="decimal"
                  :aria-label="`Aantal voor ${line.code}`"
                  :aria-invalid="unreadable(quantities[line.article_id]) ? 'true' : undefined"
                  :data-test="`qty-${line.code}`"
                >
              </td>
              <td
                v-if="showsPrice"
                class="num"
              >
                <input
                  v-model="prices[line.article_id]"
                  class="cell"
                  inputmode="decimal"
                  :aria-label="`Inkoopprijs voor ${line.code}`"
                  :aria-invalid="unreadable(prices[line.article_id]) ? 'true' : undefined"
                >
              </td>
              <td
                v-if="seesCost"
                class="num"
              >
                {{ line.transport_cost_cents === null ? '–' : formatCents(line.transport_cost_cents) }}
              </td>
              <td
                v-if="seesCost"
                class="num"
              >
                {{ line.landed_cents === null ? '–' : formatCents(line.landed_cents) }}
              </td>
              <td class="num">
                {{ after(line) }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p
        v-if="file === null && !fileOnly && lines.length > 0"
        class="sub"
      >
        Een leeg Aantal wordt overgeslagen.
        <template v-if="seesCost">
          Inkoopprijs staat voorgevuld met de huidige prijs; een andere prijs wordt de nieuwe inkoopprijs van het artikel.
          Transport en kostprijs zijn hier alleen ter info; transportkosten vul je in het Excel-bestand in.
        </template>
      </p>

      <p
        v-if="kind === 'telling'"
        class="sub"
        data-test="book-count-note"
      >
        De telling geldt op het moment van boeken: boek dus meteen na het tellen. Tel alleen wat er ligt. Wat al uit het schap is
        voor een werkorder of bestelling maar nog niet is afgeboekt, telt de app erbij; dat zie je bij de controle.
      </p>

      <div class="foot">
        <span
          class="sub"
          data-test="book-summary"
        >
          <template v-if="file !== null">Bestand gekozen: {{ file.name }}</template>
          <template v-else-if="!fileOnly">{{ filled.length }} regels ingevuld, {{ formatQuantity(String(Math.round(filledTotal * 10000) / 10000)) }} stuks</template>
        </span>
        <UiButton
          v-if="file !== null"
          :disabled="busy"
          data-test="book-file-clear"
          @click="clearFile"
        >
          Bestand weghalen
        </UiButton>
        <UiButton
          variant="primary"
          :busy="busy"
          :disabled="!canCheck || kindMissing"
          data-test="book-check"
          @click="check"
        >
          Controleren
        </UiButton>
      </div>
      <p
        v-if="kindMissing"
        class="sub"
      >
        Kies eerst de reden van het afboeken.
      </p>
    </UiCard>

    <UiAlert
      v-if="done"
      :tone="done.failed.length > 0 ? 'warning' : 'success'"
      data-test="book-done"
    >
      {{ done.updated }} artikelen {{ done.freight ? 'bijgewerkt' : 'geboekt' }}, {{ done.unchanged }} ongewijzigd, {{ done.skipped }} overgeslagen.
      {{ done.freight ? 'De transportkosten tellen nu mee in de kostprijs en de voorraadwaarde.' : 'De mutaties staan bij Voorraad > Mutaties.' }}
      <p v-if="done.already_booked.length > 0">
        Al eerder geboekt in deze poging en nu overgeslagen: {{ done.already_booked.map((item) => item.code).join(', ') }}.
      </p>
      <ul v-if="done.failed.length > 0">
        <li
          v-for="item in done.failed"
          :key="item.line"
        >
          Regel {{ item.line }} ({{ item.code }}): {{ item.message }}
        </li>
      </ul>
    </UiAlert>

    <UiCard
      v-if="filesOf"
      data-test="booked-files"
    >
      <h2 class="title">
        Bestanden bij deze ontvangst
      </h2>
      <StockFiles
        ref="bookedFiles"
        :key="filesOf.batch"
        :owner="{ type: 'bookings', id: filesOf.batch }"
        :start="filesOf.start"
      />
    </UiCard>

    <UiCard v-if="preview">
      <h2 class="title">
        3. Controle
      </h2>
      <div class="counts">
        <UiPill tone="info">
          {{ preview.counts.wijzigt }} wijzigt
        </UiPill>
        <UiPill tone="neutral">
          {{ preview.counts.ongewijzigd }} ongewijzigd
        </UiPill>
        <UiPill tone="neutral">
          {{ preview.counts.overgeslagen }} overgeslagen
        </UiPill>
        <UiPill tone="danger">
          {{ preview.counts.fout }} fout
        </UiPill>
        <UiPill
          v-if="seesCost && preview.counts.wijzigt > 0"
          tone="neutral"
          data-test="book-value"
        >
          Waarde {{ formatCents(preview.totals.value_difference_cents) }}
        </UiPill>
        <UiPill
          v-if="seesCost && (preview.totals.freight_cents ?? 0) > 0"
          tone="neutral"
          data-test="book-freight"
        >
          Transport in dit bestand {{ formatCents(preview.totals.freight_cents ?? 0) }}
        </UiPill>
      </div>
      <p
        v-if="seesCost && preview.totals.without_price > 0"
        class="sub"
      >
        Bij {{ preview.totals.without_price }} artikelen is geen inkoopprijs bekend: die tellen niet mee in de waarde.
      </p>
      <ul class="results">
        <li
          v-for="row in preview.rows.filter((item) => item.status !== 'overgeslagen')"
          :key="row.line"
        >
          <UiPill :tone="statusLabel[row.status].tone">
            {{ statusLabel[row.status].label }}
          </UiPill>
          <strong>{{ row.code }}</strong>
          <span class="sub">{{ row.name }}</span>
          <ul class="details">
            <li
              v-for="problem in row.problems"
              :key="problem"
            >
              {{ problem }}
            </li>
            <li
              v-for="warning in row.warnings"
              :key="warning"
            >
              {{ warning }}
            </li>
            <li
              v-for="change in row.changes"
              :key="change.label"
            >
              {{ change.label }}: {{ change.from === '' ? '(leeg)' : change.from }} wordt {{ change.to === '' ? '(leeg)' : change.to }}
            </li>
          </ul>
        </li>
      </ul>
      <div class="foot">
        <label
          v-if="wrong > 0 && file !== null"
          class="check"
        >
          <input
            v-model="skipErrors"
            type="checkbox"
            data-test="book-skip-errors"
          >
          Artikelen met fouten overslaan
        </label>
        <UiButton @click="checked = null">
          Annuleren
        </UiButton>
        <UiButton
          variant="primary"
          :busy="busy"
          :disabled="!canBook"
          data-test="book-apply"
          @click="book"
        >
          Boeken ({{ writable }})
        </UiButton>
      </div>
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.title {
  margin: 0 0 12px;
  font-size: 15px;
}

.excel {
  display: grid;
  gap: 4px;
}

.excel .sub {
  margin: 0;
}

.excel__buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.sub {
  color: var(--color-text-muted);
  font-size: 0.875rem;
  overflow-wrap: anywhere;
}

.files {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr));
  gap: 16px;
  margin-bottom: 8px;
}

.files h3 {
  margin: 0 0 8px;
  font-size: 1rem;
}

.table-wrap {
  overflow-x: auto;
  max-width: 100%;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
}

.book {
  width: 100%;
  border-collapse: collapse;
}

.book th,
.book td {
  padding: 6px 8px;
  border-bottom: 1px solid var(--color-border);
  text-align: left;
  vertical-align: middle;
}

.book .num {
  text-align: right;
  white-space: nowrap;
}

.book .group th {
  background: var(--color-column);
  font-weight: 600;
}

.cell {
  width: 90px;
  min-height: var(--target-min);
  padding: 4px 8px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  text-align: right;
}

.cell[aria-invalid='true'] {
  border-color: var(--color-danger);
}

.foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 12px;
  margin-top: 16px;
}

.foot .sub {
  margin-right: auto;
}

.counts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 8px 0 16px;
}

.results {
  margin: 0;
  padding: 0;
  list-style: none;
}

.results > li {
  padding: 8px 0;
  border-bottom: 1px solid var(--color-border);
}

.details {
  margin: 4px 0 0;
  padding-left: 16px;
}

.check {
  display: inline-flex;
  align-items: center;
  gap: 8px;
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
