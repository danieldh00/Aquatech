<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { themePreload, updateTheme, type ThemeColors, type ThemeField, type ThemeOverview } from '@/api/settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/**
 * Beheer > Kleuren: the three house colours of the organisation. The server checks the contrast with white text and
 * serves the result as /api/theme.css, so the change shows after a reload.
 */

const fields: { key: ThemeField; label: string; hint: string }[] = [
  { key: 'navy', label: 'Hoofdkleur', hint: 'Kopbalk, menu en koppen.' },
  { key: 'green', label: 'Knoppen', hint: 'Primaire knoppen en bevestigingen.' },
  { key: 'teal', label: 'Accent', hint: 'Lijnen en kleine accenten.' },
]

const overview = ref<ThemeOverview | null>(null)
const colors = ref<ThemeColors>({ navy: '', green: '', teal: '' })
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const { markClean } = useDirtyBlock('Kleuren', () => colors.value)

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

function fill(data: ThemeOverview): void {
  overview.value = data
  colors.value = { ...data.data }
  markClean()
}

onMounted(async () => {
  try {
    fill(await themePreload.take())
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
})

/** What applies now: the minimum contrast and the default colour. */
function statusOf(key: ThemeField): string | undefined {
  const data = overview.value
  if (data === null) return undefined
  const minimum = data.minimum_contrast[key]
  const contrast = minimum > 0 ? `Contrast met witte tekst minstens ${minimum.toLocaleString('nl-NL')}. ` : ''
  return `${contrast}Standaard ${data.defaults[key]}.`
}

const HEX = /^#[0-9a-f]{6}$/i

/** The colour of a field for the swatch and the preview: the typed value when it is a full hex code, else the default. */
function shownColor(key: ThemeField): string {
  const typed = colors.value[key].trim()
  if (HEX.test(typed)) return typed.toLowerCase()
  return overview.value?.defaults[key] ?? '#000000'
}

function setColor(key: ThemeField, value: string): void {
  colors.value = { ...colors.value, [key]: value.toLowerCase() }
}

async function save(next: ThemeColors, done: string): Promise<void> {
  notice.value = null
  const ok = await saving.run(async () => {
    fill(await updateTheme(next))
  })
  if (ok) {
    notice.value = done
  }
}

function submit(): Promise<void> {
  return save(colors.value, 'De kleuren zijn opgeslagen. Herlaad de pagina om ze overal te zien.')
}

function reset(): Promise<void> {
  return save({ navy: '', green: '', teal: '' }, 'De standaardkleuren staan weer. Herlaad de pagina om ze overal te zien.')
}
</script>

<template>
  <UiPageHeader
    title="Kleuren"
    subtitle="De huisstijlkleuren van de organisatie in de app."
  />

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
      De kleuren konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p
      v-if="loading"
      class="muted"
    >
      Kleuren laden…
    </p>

    <form
      v-if="!loading && !loadError"
      id="theme-form"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Huisstijl">
        <UiFormGrid>
          <UiField
            v-for="field in fields"
            :key="field.key"
            v-slot="{ id, describedBy, invalid }"
            :label="field.label"
            :hint="field.hint"
            :status="statusOf(field.key)"
            :error="saving.fieldError(field.key)"
          >
            <div class="kleur-pick">
              <input
                type="color"
                class="kleur-swatch"
                :value="shownColor(field.key)"
                :aria-label="`${field.label} kiezen`"
                @input="setColor(field.key, ($event.target as HTMLInputElement).value)"
              >
              <UiInput
                :id="id"
                :model-value="colors[field.key]"
                :described-by="describedBy"
                :invalid="invalid"
                placeholder="Standaard"
                @update:model-value="setColor(field.key, $event)"
              />
            </div>
          </UiField>
        </UiFormGrid>
      </UiCard>

      <UiCard title="Voorbeeld">
        <div
          class="kleur-preview"
          :style="{ '--kp-navy': shownColor('navy'), '--kp-green': shownColor('green'), '--kp-teal': shownColor('teal') }"
        >
          <div class="kleur-preview__bar">
            AquaTech Service
          </div>
          <div class="kleur-preview__body">
            <p>Zo zien kopbalk, knop en accent eruit.</p>
            <span class="kleur-preview__button">Opslaan</span>
            <span class="kleur-preview__accent" />
          </div>
        </div>
      </UiCard>

      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <div class="actions">
        <UiButton
          variant="ghost"
          :busy="saving.busy.value"
          @click="reset"
        >
          Standaardkleuren
        </UiButton>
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
.kleur-pick {
  display: flex;
  align-items: center;
  gap: 8px;
}

.kleur-swatch {
  flex: none;
  box-sizing: border-box;
  width: 46px;
  height: 44px;
  padding: 2px;
  background: var(--color-surface);
  border: 1px solid var(--color-border-strong);
  border-radius: 6px;
  cursor: pointer;
}

.kleur-preview {
  overflow: hidden;
  border: 1px solid var(--color-border);
  border-radius: 8px;
}

.kleur-preview__bar {
  padding: 12px 16px;
  font-weight: 600;
  color: #fff;
  background: var(--kp-navy);
}

.kleur-preview__body {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 16px;
  padding: 16px;
}

.kleur-preview__body p {
  margin: 0;
}

.kleur-preview__button {
  padding: 8px 16px;
  font-weight: 600;
  color: #fff;
  background: var(--kp-green);
  border-radius: 6px;
}

.kleur-preview__accent {
  flex-basis: 100%;
  height: 4px;
  background: var(--kp-teal);
  border-radius: 2px;
}

.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
}
</style>
