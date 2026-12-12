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

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

function fill(data: ThemeOverview): void {
  overview.value = data
  colors.value = { ...data.data }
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

function hintOf(key: ThemeField, hint: string): string {
  const data = overview.value
  if (data === null) return hint
  const minimum = data.minimum_contrast[key]
  const contrast = minimum > 0 ? ` Contrast met witte tekst minstens ${minimum.toLocaleString('nl-NL')}.` : ''
  return `${hint}${contrast} Standaard ${data.defaults[key]}.`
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
            :hint="hintOf(field.key, field.hint)"
            :error="saving.fieldError(field.key)"
          >
            <UiInput
              :id="id"
              :model-value="colors[field.key]"
              type="color"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="setColor(field.key, $event)"
            />
          </UiField>
        </UiFormGrid>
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
