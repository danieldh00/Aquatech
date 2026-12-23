<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  fetchSprinklerLibrary,
  replaceSprinklerLibrary,
  resetSprinklerLibrary,
  type SprinklerImportResult,
  type SprinklerLibraryState,
} from '@/api/sprinkler-library'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { loadExcel, XLSX_TYPE } from '@/planner/excel'
import { install, type LibraryBody, type LibraryNozzle, type LibraryRows, type SprinklerLibApi } from '@/planner/kern/sprinklerlib.js'
import { saveFile } from '@/utils/save-file'
import { can } from '@/session'

/**
 * Beheer > Sproeiers: the sprinkler library of the organisation (bodies and nozzles with throw, arcs, pressure and
 * flow). Download as Excel (the current library is the template), read an edited file back in, or return to the
 * standard. The library code is the planner core itself (sprinklerlib.js), so the tables show exactly what the planner
 * uses; the server checks the rows again with the same code.
 */

const MAX_FILE_BYTES = 5 * 1024 * 1024

const lab: { SprinklerLib?: SprinklerLibApi } = {}
install(lab)
const library = lab.SprinklerLib as SprinklerLibApi

const state = ref<SprinklerLibraryState>({ own: null, updatedAt: null })
const loading = ref(true)
const loadError = ref<string | null>(null)
const busy = ref(false)
const actionError = ref<string | null>(null)
const notice = ref<string | null>(null)
const result = ref<SprinklerImportResult | null>(null)
const pending = ref<{ raw: unknown; bodies: number; nozzles: number; skipped: number } | null>(null)
const confirmReset = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)

const merged = computed<LibraryRows>(() => library.merge(state.value.own === null ? null : library.sanitize(state.value.own)))
const ownCount = computed(() => (state.value.own === null ? 0 : state.value.own.bodies.length + state.value.own.nozzles.length))

const bodyColumns = [
  { key: 'name', label: 'Behuizing' },
  { key: 'brand', label: 'Merk' },
  { key: 'popup', label: 'Pop-up', align: 'right' as const },
  { key: 'mount', label: 'Aansluiting' },
  { key: 'regBar', label: 'Drukregeling', align: 'right' as const },
  { key: 'code', label: 'Artikelcode' },
  { key: 'source', label: 'Bron' },
]
const nozzleColumns = [
  { key: 'name', label: 'Nozzle' },
  { key: 'brand', label: 'Merk' },
  { key: 'group', label: 'Soort' },
  { key: 'mount', label: 'Aansluiting' },
  { key: 'arcs', label: 'Sproeihoeken' },
  { key: 'range', label: 'Worp', align: 'right' as const },
  { key: 'flow', label: 'Debiet', align: 'right' as const },
  { key: 'source', label: 'Bron' },
]

/** A number in Dutch notation, empty for nothing. */
function formatNumber(value: number | null | undefined, decimals = 1): string {
  return value === null || value === undefined ? '' : value.toLocaleString('nl-NL', { maximumFractionDigits: decimals })
}

/** A moment in Dutch notation. */
function formatMoment(iso: string): string {
  return new Date(iso).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' })
}

/** Readable text of a failure. */
function errorText(error: unknown): string {
  return error instanceof ApiError || error instanceof Error ? error.message : 'onbekende fout'
}

/** The arcs of a nozzle as text: 90° / 180° or 25–360°. */
function arcsText(nozzle: LibraryNozzle): string {
  return nozzle.arcs.map(([from, to]) => (from === to ? `${String(from)}°` : `${String(from)}–${String(to)}°`)).join(' / ')
}

/** Shortest and longest throw at the nominal pressure. */
function rangeText(nozzle: LibraryNozzle): string {
  const range = library.radiusRange(nozzle, nozzle.bar)
  return range === null ? '–' : `${formatNumber(range.rMin)}–${formatNumber(range.rMax)} m`
}

/** Flow at the nominal pressure in l/min. */
function flowText(nozzle: LibraryNozzle): string {
  const performance = library.perfAt(nozzle, nozzle.bar)
  if (performance === null) return '–'
  return `${formatNumber(performance.q / 60, 2)} l/min${nozzle.matched === true ? ' bij 360°' : ''} · ${formatNumber(nozzle.bar)} bar`
}

/** Name of a body mount. */
function mountText(row: LibraryBody | LibraryNozzle): string {
  return library.MOUNTS[row.mount] ?? row.mount
}

/** Loads the own rows. */
async function load(): Promise<void> {
  loading.value = true
  loadError.value = null
  try {
    state.value = await fetchSprinklerLibrary()
  } catch (error) {
    loadError.value = `Kan de sproeierbibliotheek niet laden: ${errorText(error)}`
  } finally {
    loading.value = false
  }
}

/** Downloads the merged library as Excel: an explanation sheet, then one sheet per part (also the template). */
async function exportExcel(): Promise<void> {
  busy.value = true
  actionError.value = null
  try {
    const excel = await loadExcel()
    const workbook = new excel.Workbook()
    const explanation = workbook.addWorksheet('Uitleg')
    explanation.getColumn(1).width = 120
    library.UITLEG.forEach((line, index) => {
      const row = explanation.addRow([line])
      if (index === 0) row.font = { bold: true, size: 13 }
      row.alignment = { wrapText: true }
    })
    const data = library.toSheets(merged.value)
    for (const [name, columns] of Object.entries(library.SHEETS)) {
      const sheet = workbook.addWorksheet(name)
      sheet.views = [{ state: 'frozen', ySplit: 1 }]
      sheet.columns = columns.map(([header, key, width]) => ({ header, key, width }))
      for (const row of data[name] ?? []) sheet.addRow(row)
      sheet.getRow(1).font = { bold: true }
    }
    saveFile(new Blob([await workbook.xlsx.writeBuffer()], { type: XLSX_TYPE }), 'sproeierbibliotheek.xlsx')
  } catch (error) {
    actionError.value = `Export mislukt: ${errorText(error)}`
  } finally {
    busy.value = false
  }
}

/** The plain value of an Excel cell (formula result, rich text, hyperlink text). */
function cellValue(value: unknown): unknown {
  if (value === null || value === undefined) return ''
  if (typeof value === 'object') {
    const cell = value as { result?: unknown; richText?: { text: string }[]; text?: unknown }
    if ('result' in cell) return cell.result
    if (Array.isArray(cell.richText)) return cell.richText.map((part) => part.text).join('')
    if ('text' in cell) return cell.text
  }
  return value
}

/** Reads a chosen Excel file and shows what would be saved; saving waits for a second click. */
async function readFile(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file === undefined) return
  actionError.value = null
  notice.value = null
  result.value = null
  pending.value = null
  if (file.size > MAX_FILE_BYTES) {
    actionError.value = 'Het bestand is te groot (max. 5 MB).'
    return
  }
  busy.value = true
  try {
    const excel = await loadExcel()
    const workbook = new excel.Workbook()
    await workbook.xlsx.load(await file.arrayBuffer())
    const sheets: Record<string, unknown[][]> = {}
    for (const name of Object.keys(library.SHEETS)) {
      const sheet = workbook.worksheets.find((candidate) => candidate.name.trim().toLowerCase() === name.toLowerCase())
      if (sheet === undefined) continue
      const rows: unknown[][] = []
      sheet.eachRow((row) => { rows.push(row.values.slice(1).map(cellValue)) })
      sheets[name] = rows
    }
    if (sheets.Behuizingen === undefined && sheets.Nozzles === undefined) {
      throw new Error('geen bladen "Behuizingen" of "Nozzles" gevonden; gebruik het Excel-bestand van Exporteer naar Excel als sjabloon')
    }
    const raw = library.fromSheets(sheets)
    const check = library.sanitize(raw)
    pending.value = { raw, bodies: check.bodies.length, nozzles: check.nozzles.length, skipped: check.problems.length }
  } catch (error) {
    actionError.value = `Inlezen mislukt: ${errorText(error)}`
  } finally {
    busy.value = false
  }
}

/** Saves the file that was read: replaces all own rows. */
async function saveImport(): Promise<void> {
  if (pending.value === null) return
  busy.value = true
  actionError.value = null
  try {
    const saved = await replaceSprinklerLibrary(pending.value.raw)
    state.value = { own: saved.own, updatedAt: saved.updatedAt }
    result.value = saved
    notice.value = 'Sproeierbibliotheek ingelezen.'
    pending.value = null
  } catch (error) {
    actionError.value = `Inlezen mislukt: ${errorText(error)}`
  } finally {
    busy.value = false
  }
}

/** Back to the standard library; the first click asks for confirmation. */
async function reset(): Promise<void> {
  if (!confirmReset.value) {
    confirmReset.value = true
    return
  }
  busy.value = true
  actionError.value = null
  try {
    state.value = await resetSprinklerLibrary()
    result.value = null
    notice.value = 'Standaardbibliotheek hersteld.'
  } catch (error) {
    actionError.value = errorText(error)
  } finally {
    busy.value = false
    confirmReset.value = false
  }
}

onMounted(load)
</script>

<template>
  <UiPageHeader
    title="Sproeiers"
    description="Behuizingen en nozzles die de planner gebruikt. Download de bibliotheek als Excel, pas hem aan en lees hem weer in."
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    {{ loadError }}
  </UiAlert>
  <UiAlert
    v-if="actionError"
    tone="error"
  >
    {{ actionError }}
  </UiAlert>
  <UiAlert
    v-if="notice"
    tone="success"
  >
    {{ notice }}
  </UiAlert>

  <UiCard title="Bibliotheek">
    <p
      class="status"
      :aria-busy="loading ? 'true' : 'false'"
    >
      <template v-if="loading">
        Laden…
      </template>
      <template v-else-if="ownCount > 0">
        <strong>{{ ownCount }}</strong> eigen regel{{ ownCount === 1 ? '' : 's' }} bovenop de standaard<template v-if="state.updatedAt">
          , ingelezen op {{ formatMoment(state.updatedAt) }}
        </template>.
      </template>
      <template v-else>
        De standaardbibliotheek is in gebruik (geen eigen regels).
      </template>
    </p>
    <div class="form-actions">
      <UiButton
        :disabled="busy || loading"
        @click="exportExcel"
      >
        Exporteer naar Excel
      </UiButton>
      <UiButton
        v-if="can('plannen.inzien+instellingen.bewerken')"
        variant="secondary"
        :disabled="busy || loading"
        @click="fileInput?.click()"
      >
        Excel inlezen
      </UiButton>
      <UiButton
        v-if="can('plannen.inzien+instellingen.bewerken')"
        variant="danger"
        :disabled="busy || loading || ownCount === 0"
        @click="reset"
      >
        {{ confirmReset ? 'Zeker weten? Klik nogmaals' : 'Terug naar standaard' }}
      </UiButton>
      <input
        ref="fileInput"
        type="file"
        class="file"
        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
        aria-label="Excel-bestand met sproeiers"
        @change="readFile"
      >
    </div>

    <div
      v-if="pending"
      class="pending"
    >
      <p>
        {{ pending.bodies }} behuizingen en {{ pending.nozzles }} nozzles inlezen?
        <template v-if="pending.skipped">
          {{ pending.skipped }} regel(s) worden overgeslagen.
        </template>
        Dit vervangt alle eigen regels.
      </p>
      <div class="form-actions">
        <UiButton
          :disabled="busy"
          @click="saveImport"
        >
          Inlezen
        </UiButton>
        <UiButton
          variant="secondary"
          :disabled="busy"
          @click="pending = null"
        >
          Annuleren
        </UiButton>
      </div>
    </div>

    <div
      v-if="result"
      class="result"
    >
      <p>
        Ingelezen: <strong>{{ result.counts.bodies }}</strong> behuizingen en <strong>{{ result.counts.nozzles }}</strong> nozzles,
        waarvan <strong>{{ result.counts.own }}</strong> anders dan de standaard (alleen die worden opgeslagen).
      </p>
      <details
        v-if="result.problems.length"
        open
      >
        <summary>Overgeslagen ({{ result.problems.length }})</summary>
        <ul>
          <li
            v-for="problem in result.problems"
            :key="problem"
          >
            {{ problem }}
          </li>
        </ul>
      </details>
    </div>
  </UiCard>

  <UiCard title="Behuizingen">
    <UiTable
      :columns="bodyColumns"
      :rows="merged.bodies"
      :row-key="(body) => body.key"
      caption="Behuizingen"
      empty="Geen behuizingen."
    >
      <template #cell-popup="{ row }">
        {{ row.popup ? `${row.popup} cm` : '' }}
      </template>
      <template #cell-mount="{ row }">
        {{ mountText(row) }}
      </template>
      <template #cell-regBar="{ row }">
        {{ row.regBar ? `${formatNumber(row.regBar)} bar` : '–' }}
      </template>
      <template #cell-source="{ row }">
        <UiPill
          v-if="row.source === 'eigen'"
          tone="info"
        >
          eigen
        </UiPill>
      </template>
    </UiTable>
  </UiCard>

  <UiCard title="Nozzles">
    <UiTable
      :columns="nozzleColumns"
      :rows="merged.nozzles"
      :row-key="(nozzle) => nozzle.key"
      caption="Nozzles"
      empty="Geen nozzles."
    >
      <template #cell-group="{ row }">
        {{ library.GROUPS[row.group] ?? row.group }}
      </template>
      <template #cell-mount="{ row }">
        {{ mountText(row) }}
      </template>
      <template #cell-arcs="{ row }">
        {{ arcsText(row) }}
      </template>
      <template #cell-range="{ row }">
        {{ rangeText(row) }}
      </template>
      <template #cell-flow="{ row }">
        {{ flowText(row) }}
      </template>
      <template #cell-source="{ row }">
        <UiPill
          v-if="row.source === 'eigen'"
          tone="info"
        >
          eigen
        </UiPill>
      </template>
    </UiTable>
  </UiCard>
</template>

<style scoped>
.form-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.status {
  margin: 0 0 0.75rem;
}

.file {
  display: none;
}

.pending,
.result {
  margin-top: 0.75rem;
}
</style>
