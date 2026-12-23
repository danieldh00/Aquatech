<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'

import { applyConversion, fetchConversion, type ConversionItem, type ConversionOutcome, type ConversionProposals } from '@/api/articleConversion'
import { ApiError, ApiValidationError } from '@/api/errors'
import SizeFormatCard from '@/components/articles/SizeFormatCard.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { loadExcel, XLSX_TYPE } from '@/planner/excel'
import { saveFile } from '@/utils/save-file'

/**
 * Artikelen omzetten: existing articles get a speaking code (BRAND.KIND.DIAMETER.THREAD). Kind, diameter and thread
 * are read from the name; each line can be corrected before it is converted. The old code stays searchable as an old
 * number. A line that does not hold is reported and skipped; the rest goes through. An issued code never changes again.
 */

interface Line {
  item: ConversionItem
  chosen: boolean
  kind: string
  diameter: string
  thread: string
  result: ConversionOutcome['results'][number] | null
}

const proposals = ref<ConversionProposals | null>(null)
const lines = ref<Line[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const busy = ref(false)
const exporting = ref(false)
const applyError = ref<string | null>(null)
const notice = ref<string | null>(null)

/** Columns as in the old screen (Bestaande omzetten): new code and remark each in their own column. */
const columns = [
  { key: 'choose', label: '', width: 'small' },
  { key: 'code', label: 'Oude code' },
  { key: 'name', label: 'Naam', width: 'large' },
  { key: 'kind', label: 'Soort' },
  { key: 'diameter', label: 'Diameter' },
  { key: 'thread', label: 'Draadmaat' },
  { key: 'new', label: 'Nieuwe code' },
  { key: 'note', label: 'Opmerking', width: 'large' },
] as const

/** Kinds for the select; the template cannot narrow `proposals` inside a slot. */
const kinds = computed(() => proposals.value?.kinds ?? [])

const chosen = computed(() => lines.value.filter((line) => line.chosen && line.result?.ok !== true))
const allChosen = computed(() => lines.value.length > 0 && lines.value.every((line) => line.chosen))

/** Ready lines are ticked in advance; the rest need a look first. */
function toLine(item: ConversionItem): Line {
  return reactive({ item, chosen: item.status === 'klaar', kind: item.sub_group_id, diameter: item.diameter, thread: item.thread, result: null })
}

/** Code the shown series starts after; empty is the first series. */
const after = ref('')

async function load(from = ''): Promise<void> {
  loading.value = true
  loadError.value = null
  after.value = from
  notice.value = null
  try {
    proposals.value = await fetchConversion(from)
    lines.value = proposals.value.items.map(toLine)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

onMounted(() => load())

function toggleAll(on: boolean): void {
  for (const line of lines.value) line.chosen = on
}

/** The lines as shown (with corrections) as an Excel file, like the old Excel button: old code, name, kind, diameter, thread, new code, status. */
async function downloadExcel(): Promise<void> {
  exporting.value = true
  applyError.value = null
  try {
    const ExcelJS = await loadExcel()
    const workbook = new ExcelJS.Workbook()
    const sheet = workbook.addWorksheet('Omzetten')
    sheet.columns = [
      { header: 'Oude code', width: 24 }, { header: 'Naam', width: 70 }, { header: 'Soort', width: 36 }, { header: 'Diameter', width: 10 },
      { header: 'Draadmaat', width: 12 }, { header: 'Nieuwe code', width: 24 }, { header: 'Status', width: 40 },
    ]
    sheet.getRow(1).font = { bold: true }
    sheet.views = [{ state: 'frozen', ySplit: 1 }]
    for (const line of lines.value) {
      const kind = kinds.value.find((candidate) => candidate.id === line.kind)
      const done = line.result?.ok === true
      const status = done ? 'Omgezet' : line.result?.ok === false ? line.result.error : line.item.note || 'Voorstel'
      sheet.addRow([line.item.code, line.item.name, kind?.label ?? '', line.diameter, line.thread, done ? line.result?.code : line.item.new_code, status])
    }
    saveFile(new Blob([await workbook.xlsx.writeBuffer()], { type: XLSX_TYPE }), `artikelcodes-omzetten-${new Date().toISOString().slice(0, 10)}.xlsx`)
  } catch (error) {
    applyError.value = error instanceof ApiError ? error.userMessage : 'Excel maken mislukt'
  } finally {
    exporting.value = false
  }
}

/** Sends the ticked lines; the answer says per line whether it was converted. */
async function apply(): Promise<void> {
  busy.value = true
  applyError.value = null
  notice.value = null
  try {
    const outcome = await applyConversion(chosen.value.map((line) => ({ id: line.item.id, sub_group_id: line.kind, diameter: line.diameter, thread: line.thread })))
    const byId = new Map(outcome.results.map((result) => [result.id, result]))
    for (const line of lines.value) line.result = byId.get(line.item.id) ?? line.result
    notice.value = `${String(outcome.converted)} van ${String(outcome.results.length)} artikelen omgezet.`
  } catch (error) {
    applyError.value = error instanceof ApiValidationError ? Object.values(error.fieldErrors).flat().join(' ') : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiPageHeader title="Artikelen omzetten" />
  <p class="intro">
    Bestaande artikelen krijgen een sprekende code (merk.soort.diameter.draadmaat). Soort, diameter en draadmaat worden uit de omschrijving gelezen;
    controleer ze en zet de regels om. De oude code blijft als oud nummer vindbaar, dus offertes en werkorders blijven werken. Een uitgegeven code verandert daarna nooit meer.
  </p>
  <SizeFormatCard />
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De voorstellen konden niet worden geladen: {{ loadError }}
  </UiAlert>
  <p v-else-if="loading">
    Voorstellen laden…
  </p>
  <p
    v-else-if="lines.length === 0"
    class="intro"
  >
    Geen artikelen om om te zetten.
  </p>
  <UiCard
    v-if="proposals && lines.length > 0"
    :title="`${String(proposals.open)} artikelen zonder soort, ${String(proposals.converted)} al omgezet`"
  >
    <UiAlert
      v-if="proposals.next_after !== null || after !== ''"
      tone="info"
    >
      Een reeks van {{ lines.length }} artikelen. Zet ze om, of ga naar de volgende reeks om er ook de artikelen achter te zien die nu niet kunnen.
      <UiButton
        v-if="proposals.next_after !== null"
        :busy="loading"
        @click="load(proposals.next_after ?? '')"
      >
        Volgende reeks
      </UiButton>
      <UiButton
        v-if="after !== ''"
        :busy="loading"
        @click="load()"
      >
        Naar de eerste reeks
      </UiButton>
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="applyError"
      tone="error"
    >
      {{ applyError }}
    </UiAlert>
    <UiTable
      :columns="columns"
      :rows="lines"
      :row-key="(line) => line.item.id"
      caption="Artikelen om om te zetten"
    >
      <template #head-choose>
        <input
          type="checkbox"
          aria-label="Alles kiezen"
          :checked="allChosen"
          @change="toggleAll(($event.target as HTMLInputElement).checked)"
        >
      </template>
      <template #cell-choose="{ row: line }">
        <input
          v-model="line.chosen"
          type="checkbox"
          :aria-label="`${line.item.code} omzetten`"
          :disabled="line.result?.ok === true"
        >
      </template>
      <template #cell-code="{ row: line }">
        <strong>{{ line.item.code }}</strong>
      </template>
      <template #cell-name="{ row: line }">
        {{ line.item.name }}
      </template>
      <template #cell-kind="{ row: line }">
        <select
          v-model="line.kind"
          class="input"
          :aria-label="`Soort van ${line.item.code}`"
          :disabled="line.result?.ok === true"
        >
          <option value="">
            (kies een soort)
          </option>
          <option
            v-for="kind in kinds"
            :key="kind.id"
            :value="kind.id"
          >
            {{ kind.label }}
          </option>
        </select>
      </template>
      <template #cell-diameter="{ row: line }">
        <input
          v-model="line.diameter"
          class="input narrow"
          inputmode="numeric"
          maxlength="4"
          :aria-label="`Diameter van ${line.item.code}`"
          :disabled="line.item.is_group || line.result?.ok === true"
        >
      </template>
      <template #cell-thread="{ row: line }">
        <input
          v-model="line.thread"
          class="input narrow"
          maxlength="20"
          :aria-label="`Draadmaat van ${line.item.code}`"
          :disabled="line.item.is_group || line.result?.ok === true"
        >
      </template>
      <template #cell-new="{ row: line }">
        <strong v-if="line.result?.ok">{{ line.result.code }}</strong>
        <strong v-else-if="!line.result && line.item.new_code">{{ line.item.new_code }}</strong>
      </template>
      <template #cell-note="{ row: line }">
        <span
          v-if="line.result"
          class="note"
        >{{ [line.result.ok ? '' : line.result.error, line.result.warning ?? ''].filter(Boolean).join(' ') }}</span>
        <span
          v-else-if="line.item.note"
          class="note"
        >{{ line.item.note }}</span>
      </template>
    </UiTable>
    <div class="actions">
      <UiButton
        variant="primary"
        :busy="busy"
        :disabled="chosen.length === 0"
        @click="apply"
      >
        {{ chosen.length }} omzetten
      </UiButton>
      <UiButton
        :busy="exporting"
        @click="downloadExcel"
      >
        Exporteer naar Excel
      </UiButton>
    </div>
  </UiCard>
</template>

<style scoped>
.intro {
  color: var(--color-text-muted);
  max-width: 70ch;
}

.narrow {
  width: 6em;
}

.note {
  color: var(--color-text-muted);
}

.actions {
  margin-top: 12px;
}
</style>
