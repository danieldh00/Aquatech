<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import {
  BARCODE_CHOICES,
  PRICE_CHOICES,
  fetchLabelTemplates,
  saveLabelTemplates,
  type LabelConfig,
  type LabelTemplate,
} from '@/api/articleLabels'
import { ApiError } from '@/api/errors'
import { allMessages } from '@/components/articles/submit-errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { readNumber } from '@/utils/number-input'

/**
 * Beheer > Etiketten: the label templates (size of the label, kind of barcode and what is printed on it). Labels are
 * printed from the article page. Saving needs `beheer`; the server checks the sizes (15 to 150 mm) and the names.
 */

const MAX_TEMPLATES = 10

/** A template as typed: sizes stay text until saved. */
interface Draft {
  key: string | null
  name: string
  width: string
  height: string
  barcode: LabelTemplate['barcode']
  show_name: boolean
  show_code: boolean
  show_price: boolean
  price: LabelTemplate['price']
}

const drafts = ref<Draft[]>([])
const defaultIndex = ref(0)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const canSave = computed(() => can('instellingen.bewerken'))

/** Fills the form from what the server stored. */
function fill(config: LabelConfig): void {
  drafts.value = config.templates.map((template) => ({
    key: template.key,
    name: template.name,
    width: String(template.width_mm),
    height: String(template.height_mm),
    barcode: template.barcode,
    show_name: template.show_name,
    show_code: template.show_code,
    show_price: template.show_price,
    price: template.price,
  }))
  defaultIndex.value = Math.max(0, config.templates.findIndex((template) => template.key === config.default_key))
}

onMounted(async () => {
  try {
    fill(await fetchLabelTemplates())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

function add(): void {
  drafts.value.push({ key: null, name: '', width: '57', height: '32', barcode: 'auto', show_name: true, show_code: true, show_price: true, price: 'incl' })
}

function remove(index: number): void {
  drafts.value.splice(index, 1)
  if (defaultIndex.value >= drafts.value.length) defaultIndex.value = 0
  else if (defaultIndex.value > index) defaultIndex.value -= 1
}

/** The size as a number; text that is not a number goes to the server as it is, so the server explains. */
function size(text: string): number | string {
  const value = readNumber(text)
  return typeof value === 'string' ? Number(value) : text
}

/** Messages of the list as a whole (a double name, too few templates); a size or name error sits under its field. */
const generalMessages = computed(() => {
  const own = (key: string): boolean => /^templates\.\d+\./.test(key)
  const general = Object.fromEntries(Object.entries(saving.fieldErrors.value).filter(([key]) => !own(key)))
  return allMessages(Object.keys(general).length === 0 ? saving.error.value : null, general)
})

async function save(): Promise<void> {
  notice.value = null
  const result: { saved: LabelConfig | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await saveLabelTemplates({
      templates: drafts.value.map((draft) => ({
        key: draft.key,
        name: draft.name,
        width_mm: size(draft.width),
        height_mm: size(draft.height),
        barcode: draft.barcode,
        show_name: draft.show_name,
        show_code: draft.show_code,
        show_price: draft.show_price,
        price: draft.price,
      })),
      default_key: drafts.value[defaultIndex.value]?.key ?? null,
      default_index: defaultIndex.value,
    })
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  notice.value = 'De sjablonen zijn opgeslagen.'
}
</script>

<template>
  <UiPageHeader
    title="Etiketten"
    subtitle="Sjablonen voor etiketten met een streepjescode. Je drukt ze af vanaf een artikel; één etiket per pagina, op het formaat van het etiket."
  />

  <form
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
      v-if="loadError"
      tone="error"
    >
      De sjablonen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="!canSave"
      tone="info"
    >
      Alleen een beheerder kan de sjablonen wijzigen.
    </UiAlert>

    <UiCard
      v-for="(draft, index) in drafts"
      :key="draft.key ?? `nieuw-${String(index)}`"
      :title="draft.name === '' ? 'Nieuw sjabloon' : draft.name"
    >
      <template #actions>
        <UiButton
          v-if="drafts.length > 1"
          variant="danger"
          :disabled="!canSave"
          @click="remove(index)"
        >
          Verwijderen
        </UiButton>
      </template>
      <UiFormGrid :columns="4">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Naam"
          required
          :error="saving.fieldError(`templates.${String(index)}.name`)"
        >
          <UiInput
            :id="id"
            v-model="draft.name"
            :described-by="describedBy"
            :invalid="invalid"
            :disabled="!canSave"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Breedte (mm)"
          hint="15 tot 150."
          :error="saving.fieldError(`templates.${String(index)}.width_mm`)"
        >
          <UiInput
            :id="id"
            v-model="draft.width"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
            :disabled="!canSave"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Hoogte (mm)"
          hint="15 tot 150."
          :error="saving.fieldError(`templates.${String(index)}.height_mm`)"
        >
          <UiInput
            :id="id"
            v-model="draft.height"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
            :disabled="!canSave"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Streepjescode"
          hint="Een EAN of de artikelcode (Code 128)."
        >
          <UiSelect
            :id="id"
            :model-value="draft.barcode"
            :described-by="describedBy"
            :disabled="!canSave"
            :options="BARCODE_CHOICES"
            @update:model-value="draft.barcode = $event as Draft['barcode']"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Prijs op het etiket"
        >
          <UiSelect
            :id="id"
            :model-value="draft.price"
            :described-by="describedBy"
            :disabled="!canSave"
            :options="PRICE_CHOICES"
            @update:model-value="draft.price = $event as Draft['price']"
          />
        </UiField>
        <div class="full options">
          <label class="option">
            <input
              v-model="draft.show_name"
              type="checkbox"
              :disabled="!canSave"
            >
            Omschrijving
          </label>
          <label class="option">
            <input
              v-model="draft.show_code"
              type="checkbox"
              :disabled="!canSave"
            >
            Artikelcode
          </label>
          <label class="option">
            <input
              v-model="draft.show_price"
              type="checkbox"
              :disabled="!canSave"
            >
            Prijs
          </label>
          <label class="option">
            <input
              v-model="defaultIndex"
              type="radio"
              name="default-template"
              :value="index"
              :disabled="!canSave"
            >
            Standaardsjabloon
          </label>
        </div>
      </UiFormGrid>
    </UiCard>

    <UiAlert
      v-for="message in generalMessages"
      :key="message"
      tone="error"
    >
      {{ message }}
    </UiAlert>

    <div class="actions">
      <UiButton
        v-if="drafts.length < MAX_TEMPLATES"
        :disabled="!canSave"
        @click="add"
      >
        Sjabloon toevoegen
      </UiButton>
      <UiButton
        type="submit"
        variant="primary"
        :busy="saving.busy.value"
        :disabled="!canSave"
      >
        Opslaan
      </UiButton>
    </div>
  </form>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.options {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 24px;
}

.option {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.option input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
