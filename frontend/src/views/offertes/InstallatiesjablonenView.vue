<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  deleteInstallationTemplate, installationTemplatesPreload, POST_KIND_LABELS, POST_KINDS, saveInstallationTemplate, TEMPLATE_UNITS, type Choice, type InstallationTemplate, type PostKind,
} from '@/api/quote-installation'
import type { ArticleHit } from '@/api/quotes'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { centsToInput, inputToCents, numberToInput } from '@/utils/money'

import ArticlePicker from './ArticlePicker.vue'
import { blankPart, hasUnreadablePart, numberError, type PartForm, partForm, partsToSend } from './installation-form'
import TemplateChoices from './TemplateChoices.vue'
import './quotes.css'

/**
 * Beheer > Installatiesjablonen (Melding: TAK-0361): what one unit of a job needs in articles, hours and costs. On a quote
 * the number of units makes a post of it. Article prices are looked up for the customer then, so they are not kept here.
 */

interface TemplateForm { id: string | null; name: string; kind: PostKind; unit: string; minutes: string; amount: string; parts: PartForm[]; choices: Choice[]; time_choice: string | null; show_contents: boolean }

const templates = ref<InstallationTemplate[] | null>(null)
const categories = ref<{ id: string; name: string }[]>([])
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const form = ref<TemplateForm | null>(null)
const open = ref(false)
const confirming = ref(false)
const submit = useSubmit()

const columns = [
  { key: 'name', label: 'Naam' },
  { key: 'kind', label: 'Soort' },
  { key: 'unit', label: 'Per' },
  { key: 'content', label: 'Inhoud' },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]
const kindOptions = POST_KINDS.map((kind) => ({ value: kind, label: POST_KIND_LABELS[kind] }))
const unitOptions = TEMPLATE_UNITS.map((unit) => ({ value: unit, label: unit }))
const partLabels: Record<PartForm['kind'], string> = { artikel: 'Artikel', kosten: 'Kosten', arbeid: 'Arbeid' }

onMounted(async () => {
  try {
    const found = await installationTemplatesPreload.take()
    templates.value = found.templates
    categories.value = found.categories
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

function edit(template: InstallationTemplate | null, copy = false): void {
  form.value = template === null
    ? { id: null, name: '', kind: 'materiaal_werk', unit: 'zone', minutes: '', amount: '', parts: [], choices: [], time_choice: null, show_contents: false }
    : {
        id: copy ? null : template.id, name: copy ? `${template.name} (kopie)` : template.name, kind: template.kind, unit: template.unit,
        minutes: numberToInput(template.unit_minutes_hundredths), amount: centsToInput(template.unit_amount_cents), parts: template.parts.map(partForm),
        choices: template.choices.map((choice) => ({ ...choice, article_ids: [...choice.article_ids] })), time_choice: template.time_choice,
        show_contents: template.show_contents,
      }
  submit.error.value = null
  submit.fieldErrors.value = {}
  confirming.value = false
  open.value = true
}

function setKind(kind: string): void {
  if (form.value === null) return
  form.value.kind = kind === 'werk' ? 'werk' : 'materiaal_werk'
  if (form.value.kind === 'werk') Object.assign(form.value, { parts: form.value.parts.filter((part) => part.kind !== 'artikel'), choices: [], time_choice: null })
}

function addArticle(hit: ArticleHit): void {
  form.value?.parts.push({ ...blankPart('artikel'), article_id: hit.id, code: hit.code ?? '', description: hit.name, unit: hit.unit ?? '' })
}

async function save(): Promise<void> {
  const current = form.value
  if (current === null) return
  // The message is at the field.
  if (numberError(current.minutes) !== undefined || (current.choices.length === 0 && numberError(current.amount) !== undefined)
    || hasUnreadablePart(current.parts) || current.choices.some((choice) => Number.isNaN(choice.quantity_hundredths))) {
    submit.error.value = 'Verbeter eerst het getal dat niet te lezen is.'
    return
  }
  const ok = await submit.run(async () => {
    templates.value = await saveInstallationTemplate({
      id: current.id, name: current.name, kind: current.kind, unit: current.unit, unit_minutes_hundredths: inputToCents(current.minutes) ?? null,
      unit_amount_cents: current.choices.length > 0 ? null : (inputToCents(current.amount) ?? null), parts: partsToSend(current.parts), choices: current.choices, time_choice: current.time_choice,
      show_contents: current.show_contents,
    })
  })
  if (!ok) return
  open.value = false
  notice.value = `Sjabloon ${current.name.trim()} is opgeslagen.`
}

async function remove(): Promise<void> {
  const current = form.value
  if (current === null || current.id === null) return
  if (!confirming.value) {
    confirming.value = true
    return
  }
  const id = current.id
  const ok = await submit.run(async () => { templates.value = await deleteInstallationTemplate(id) })
  confirming.value = false
  if (!ok) return
  open.value = false
  notice.value = `Sjabloon ${current.name} is verwijderd.`
}

function contentOf(template: InstallationTemplate): string {
  const names = [...template.choices.map((choice) => `keuze ${choice.name}`), ...template.parts.map((part) => part.description)]
  const time = template.unit_minutes_hundredths === null ? [] : [`${numberToInput(template.unit_minutes_hundredths)} min`]
  return [...time, ...names.slice(0, 3), ...(names.length > 3 ? [`nog ${String(names.length - 3)}`] : [])].join(', ') || 'Nog leeg'
}
</script>

<template>
  <UiPageHeader
    title="Installatiesjablonen"
    subtitle="Vaste posten voor een installatie-offerte: materiaal, uren en kosten per zone, stuk, meter, dag of klus."
  >
    <template #actions>
      <UiButton
        v-if="can('instellingen.bewerken')"
        variant="primary"
        :disabled="templates === null"
        @click="edit(null)"
      >
        + Sjabloon
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="qt-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De sjablonen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiCard>
      <UiTable
        :columns="columns"
        :rows="templates ?? []"
        :row-key="(template) => template.id"
        caption="Installatiesjablonen"
        :empty="templates === null ? 'Sjablonen laden…' : 'Nog geen sjablonen.'"
      >
        <template #cell-kind="{ row }">
          {{ POST_KIND_LABELS[row.kind] }}
        </template>
        <template #cell-content="{ row }">
          {{ contentOf(row) }}
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            :aria-label="`${row.name} ${can('instellingen.bewerken') ? 'bewerken' : 'bekijken'}`"
            @click="edit(row)"
          >
            {{ can('instellingen.bewerken') ? 'Bewerken' : 'Bekijken' }}
          </UiButton>
          <UiButton
            v-if="can('instellingen.bewerken')"
            variant="ghost"
            :aria-label="`${row.name} kopiëren`"
            @click="edit(row, true)"
          >
            Kopiëren
          </UiButton>
        </template>
      </UiTable>
    </UiCard>
  </div>

  <UiDialog
    v-model:open="open"
    wide
    :title="form?.id ? form.name : 'Nieuw sjabloon'"
  >
    <form
      v-if="form"
      id="installation-template-form"
      class="qt-stack"
      novalidate
      @submit.prevent="save"
    >
      <UiAlert
        v-if="submit.error.value"
        tone="error"
      >
        {{ submit.error.value }}
      </UiAlert>
      <UiFormGrid :columns="2">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="submit.fieldError('template.name')"
        >
          <UiInput
            :id="id"
            v-model="form.name"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Soort"
        >
          <UiSelect
            :id="id"
            :model-value="form.kind"
            :options="kindOptions"
            @update:model-value="setKind"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Eenheid"
        >
          <UiSelect
            :id="id"
            v-model="form.unit"
            :options="unitOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          :label="form.choices.length > 0 ? `Standaardtijd per ${form.unit} (min)` : `Tijd per ${form.unit} (min)`"
          :hint="form.choices.length > 0 ? 'Geldt alleen als het gekozen artikel zelf geen tijd heeft.' : 'Leeg = de tijd van de artikelen en arbeid hieronder.'"
          :error="numberError(form.minutes)"
        >
          <UiInput
            :id="id"
            v-model="form.minutes"
            :invalid="invalid"
            inputmode="decimal"
            :described-by="describedBy"
          />
        </UiField>
        <UiField
          v-if="form.choices.length === 0 && can('gegevens.projectbedragen')"
          v-slot="{ id, describedBy, invalid }"
          :label="`Vaste prijs per ${form.unit} (excl. btw)`"
          hint="Leeg = het systeem rekent de prijs uit."
          :error="numberError(form.amount)"
        >
          <UiInput
            :id="id"
            v-model="form.amount"
            :invalid="invalid"
            inputmode="decimal"
            :described-by="describedBy"
          />
        </UiField>
      </UiFormGrid>

      <div>
        <UiHelp
          v-slot="{ describedBy }"
          text="Zo begint een post van dit sjabloon op de offerte. De klant ziet dan aantal, eenheid en naam, nooit prijzen, uren of kosten."
        >
          <label class="qt-check">
            <input
              v-model="form.show_contents"
              type="checkbox"
              :aria-describedby="describedBy"
              role="switch"
              :disabled="!can('instellingen.bewerken')"
            >
            Inhoud tonen aan klant
          </label>
        </UiHelp>
      </div>

      <TemplateChoices
        v-if="form.kind === 'materiaal_werk'"
        v-model:choices="form.choices"
        v-model:time-choice="form.time_choice"
        :categories="categories"
        :unit="form.unit"
        :field-error="submit.fieldError"
      />

      <h3 class="qt-heading">
        {{ form.choices.length > 0 ? 'Altijd erbij, per' : 'Per' }} {{ form.unit }}
      </h3>
      <p
        v-if="form.parts.length === 0"
        class="qt-sub"
      >
        Nog geen materiaal, arbeid of kosten.
      </p>
      <div
        v-for="(part, index) in form.parts"
        :key="part.key"
        class="qt-crew"
      >
        <UiField
          v-slot="{ id, describedBy, invalid }"
          :label="partLabels[part.kind]"
          :error="submit.fieldError(`template.parts.${String(index)}.description`)"
        >
          <UiInput
            :id="id"
            v-model="part.description"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, invalid }"
          label="Aantal"
          :error="numberError(part.quantity, 'quantity')"
        >
          <UiInput
            :id="id"
            v-model="part.quantity"
            :invalid="invalid"
            inputmode="decimal"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Eenheid"
        >
          <UiInput
            :id="id"
            v-model="part.unit"
          />
        </UiField>
        <UiField
          v-if="part.kind === 'kosten' && can('gegevens.projectbedragen')"
          v-slot="{ id, invalid }"
          label="Prijs excl."
          :error="numberError(part.price)"
        >
          <UiInput
            :id="id"
            v-model="part.price"
            :invalid="invalid"
            inputmode="decimal"
          />
        </UiField>
        <UiField
          v-if="part.kind === 'arbeid'"
          v-slot="{ id, invalid }"
          label="Min. per eenheid"
          :error="numberError(part.minutes)"
        >
          <UiInput
            :id="id"
            v-model="part.minutes"
            :invalid="invalid"
            inputmode="decimal"
          />
        </UiField>
        <label
          v-if="form.show_contents && part.kind === 'artikel'"
          class="qt-check"
        >
          <input
            type="checkbox"
            :checked="!part.hidden"
            :aria-label="`${part.description} tonen aan de klant`"
            :disabled="!can('instellingen.bewerken')"
            @change="part.hidden = !part.hidden"
          >
          Tonen
        </label>
        <UiButton
          v-if="can('instellingen.bewerken')"
          class="qt-line-remove"
          variant="ghost"
          :aria-label="`${part.description || partLabels[part.kind]} verwijderen`"
          @click="form.parts.splice(index, 1)"
        >
          ×
        </UiButton>
      </div>
      <div
        v-if="can('instellingen.bewerken')"
        class="qt-place"
      >
        <ArticlePicker
          v-if="form.kind === 'materiaal_werk'"
          label="+ Artikel"
          @pick="addArticle"
        />
        <UiButton @click="form.parts.push(blankPart('arbeid'))">
          + Arbeid
        </UiButton>
        <UiButton @click="form.parts.push(blankPart('kosten'))">
          + Kosten
        </UiButton>
      </div>
      <UiAlert
        v-if="confirming"
        tone="warning"
      >
        Het sjabloon wordt verwijderd. Posten op offertes blijven staan. Klik nogmaals om te bevestigen.
      </UiAlert>
    </form>
    <template #actions>
      <UiButton
        v-if="form?.id && can('instellingen.bewerken')"
        variant="danger"
        :busy="submit.busy.value"
        @click="remove"
      >
        {{ confirming ? 'Ja, verwijderen' : 'Verwijderen' }}
      </UiButton>
      <UiButton @click="open = false">
        {{ can('instellingen.bewerken') ? 'Annuleren' : 'Sluiten' }}
      </UiButton>
      <UiButton
        v-if="can('instellingen.bewerken')"
        variant="primary"
        type="submit"
        form="installation-template-form"
        :busy="submit.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>
</template>
