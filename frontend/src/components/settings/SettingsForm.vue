<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  settingsPreload,
  testAiKey,
  updateSettings,
  type Setting,
  type SettingsMap,
  type SettingsPatch,
} from '@/api/settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/**
 * The general settings form shared by Beheer > Instellingen and the Koppelingen screens (Microsoft 365, AI): each screen
 * passes its own sections. Only changed values are sent. A secret is never shown: the field stays empty, a typed value
 * replaces it and "Wissen" removes it. Fields the server does not know are left out.
 */

export interface SettingsField {
  key: string
  label: string
  hint?: string
  /** Choices the screen supplies itself (e.g. the colleagues), shown as a select for a text setting; the first value is "none". */
  options?: { value: string; label: string }[]
  /** A text setting that holds a day (yyyy-mm-dd). */
  date?: boolean
}

export interface SettingsSection {
  title: string
  fields: SettingsField[]
}

const props = defineProps<{ sections: SettingsSection[] }>()
const emit = defineEmits<{ saved: [] }>()

type Field = SettingsField

const settings = ref<SettingsMap>({})
/** Form values: text for text and choice fields, a number (or '') for numbers, true/false for switches. */
const form = ref<Record<string, string | number | boolean>>({})
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const { markClean } = useDirtyBlock('Instellingen', () => changes())
function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

function formValue(setting: Setting): string | number | boolean {
  if (setting.type === 'bool') return setting.value === true
  if (setting.type === 'secret') return ''
  return setting.value === null ? '' : String(setting.value)
}

function fill(map: SettingsMap): void {
  settings.value = map
  form.value = Object.fromEntries(Object.entries(map).map(([key, setting]) => [key, formValue(setting)]))
  markClean()
}

onMounted(async () => {
  try {
    fill(await settingsPreload.take())
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
})

/** The sections with only the fields the server knows, each with its setting. */
const visibleSections = computed(() =>
  props.sections
    .map((section) => ({
      title: section.title,
      entries: section.fields.flatMap((field) => {
        const item = settings.value[field.key]
        return item === undefined ? [] : [{ field, item }]
      }),
    }))
    .filter((section) => section.entries.length > 0),
)

function text(key: string): string {
  const value = form.value[key]
  return typeof value === 'boolean' || value === undefined ? '' : String(value)
}

function setText(key: string, value: string): void {
  form.value = { ...form.value, [key]: value }
}

function setChecked(key: string, event: Event): void {
  form.value = { ...form.value, [key]: (event.target as HTMLInputElement).checked }
}

function limits(item: Setting): string | undefined {
  return item.min !== null && item.max !== null ? `Van ${String(item.min)} tot ${String(item.max)}.` : undefined
}

function hintOf(field: Field, item: Setting): string | undefined {
  const parts = [field.hint, item.type === 'int' ? limits(item) : undefined]
  const joined = parts.filter((part) => part !== undefined).join(' ')
  return joined === '' ? undefined : joined
}

/** Whether a secret is set; stays visible under the field. */
function statusOf(item: Setting): string | undefined {
  if (item.type !== 'secret') return undefined
  return item.set ? `Ingesteld${item.hint === null ? '' : ` (${item.hint})`}. Laat leeg om te houden.` : 'Nog niet ingesteld.'
}

/** Only what differs from the loaded state; an empty secret field means "keep". */
function changes(): SettingsPatch {
  const patch: SettingsPatch = {}
  for (const [key, item] of Object.entries(settings.value)) {
    const value = form.value[key]
    if (value === undefined) continue
    if (item.type === 'secret') {
      if (typeof value === 'string' && value.trim() !== '') patch[key] = value.trim()
    } else if (item.type === 'bool') {
      if (value !== item.value) patch[key] = value
    } else if (item.type === 'int') {
      // A number input hands over a number (Vue casts type="number"); an emptied one gives ''.
      const number = typeof value === 'string' ? (value.trim() === '' ? Number.NaN : Number(value)) : Number(value)
      if (number !== item.value) patch[key] = Number.isInteger(number) ? number : String(value)
    } else if (value !== (item.value ?? '')) {
      patch[key] = value
    }
  }
  return patch
}

/** Takes over the answer for these settings and for every field nobody typed in; what is typed in the other fields stays. */
function fillOnly(map: SettingsMap, keys: string[]): void {
  const typed = Object.keys(changes()).filter((key) => !keys.includes(key))
  settings.value = map
  form.value = { ...form.value, ...Object.fromEntries(Object.entries(map).filter(([key]) => !typed.includes(key)).map(([key, setting]) => [key, formValue(setting)])) }
}

async function save(patch: SettingsPatch, done: string): Promise<void> {
  notice.value = null
  if (Object.keys(patch).length === 0) {
    notice.value = 'Er is niets gewijzigd.'
    return
  }
  const ok = await saving.run(async () => {
    fillOnly(await updateSettings(patch), Object.keys(patch))
  })
  if (ok) {
    notice.value = done
    emit('saved')
  }
}

function submit(): Promise<void> {
  return save(changes(), 'De instellingen zijn opgeslagen.')
}

/** "Sleutel testen" for the AI key: a newly typed key is saved first, then the stored key is tried on the chosen model. */
async function testAi(): Promise<void> {
  const typed = text('anthropicApiKey').trim()
  if (typed !== '') {
    await save({ anthropicApiKey: typed }, 'De sleutel is opgeslagen.')
    if (saving.error.value !== null || Object.keys(saving.fieldErrors.value).length > 0) return
  }
  const result = { model: '' }
  const ok = await saving.run(async () => {
    result.model = await testAiKey()
  })
  if (ok) notice.value = `De sleutel werkt (model ${result.model}).`
}

function clearSecret(key: string): Promise<void> {
  return save({ [key]: '' }, 'De sleutel is gewist.')
}

const generalError = computed(() => (Object.keys(saving.fieldErrors.value).length > 0 ? 'Controleer de gemarkeerde velden.' : saving.error.value))
</script>

<template>
  <div class="stack">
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
      De instellingen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p
      v-if="loading"
      class="muted"
    >
      Instellingen laden…
    </p>

    <form
      v-if="!loading && !loadError"
      id="settings-form"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard
        v-for="section in visibleSections"
        :key="section.title"
        :title="section.title"
      >
        <UiFormGrid>
          <template
            v-for="{ field, item } in section.entries"
            :key="field.key"
          >
            <UiHelp
              v-if="item.type === 'bool'"
              v-slot="{ describedBy }"
              :text="field.hint"
              class="full"
            >
              <label class="toggle">
                <input
                  type="checkbox"
                  :aria-describedby="describedBy"
                  :name="field.key"
                  :checked="form[field.key] === true"
                  @change="setChecked(field.key, $event)"
                >
                <span class="toggle-label">{{ field.label }}</span>
              </label>
            </UiHelp>
            <UiField
              v-else
              v-slot="{ id, describedBy, invalid }"
              :class="{ full: item.type === 'url' || item.type === 'secret' || item.type === 'text' }"
              :label="field.label"
              :hint="hintOf(field, item)"
              :status="statusOf(item)"
              :error="saving.fieldError(field.key)"
            >
              <UiSelect
                v-if="item.type === 'choice' || field.options !== undefined"
                :id="id"
                :model-value="text(field.key)"
                :described-by="describedBy"
                :invalid="invalid"
                :options="field.options ?? item.options"
                @update:model-value="setText(field.key, $event)"
              />
              <div
                v-else-if="item.type === 'secret'"
                class="secret"
              >
                <UiInput
                  :id="id"
                  :model-value="text(field.key)"
                  type="password"
                  autocomplete="off"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :placeholder="item.set ? 'Nieuwe sleutel' : 'Sleutel'"
                  @update:model-value="setText(field.key, $event)"
                />
                <UiButton
                  v-if="item.set"
                  variant="ghost"
                  :busy="saving.busy.value"
                  @click="clearSecret(field.key)"
                >
                  Wissen
                </UiButton>
                <UiButton
                  v-if="field.key === 'anthropicApiKey'"
                  :busy="saving.busy.value"
                  @click="testAi"
                >
                  Sleutel testen
                </UiButton>
              </div>
              <UiInput
                v-else
                :id="id"
                :model-value="text(field.key)"
                :type="field.date ? 'date' : item.type === 'int' ? 'number' : item.type === 'text' ? 'text' : 'url'"
                :inputmode="item.type === 'int' ? 'numeric' : item.type === 'text' ? 'text' : 'url'"
                autocomplete="off"
                :described-by="describedBy"
                :invalid="invalid"
                @update:model-value="setText(field.key, $event)"
              />
            </UiField>
          </template>
        </UiFormGrid>
      </UiCard>

      <UiAlert
        v-if="generalError"
        tone="error"
      >
        {{ generalError }}
      </UiAlert>
      <div class="actions">
        <UiButton
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
    </form>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  justify-content: flex-end;
}

.secret {
  display: flex;
  gap: 8px;
  align-items: center;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  padding: 6px 0;
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.toggle input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.toggle-label {
  display: block;
  font-weight: 500;
}
</style>
