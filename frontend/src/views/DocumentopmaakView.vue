<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { documentLayoutPreload, previewDocumentLayout, updateDocumentLayout, type DocumentLayout, type DocumentLayoutOverview } from '@/api/settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Documentopmaak: logo, header, colours, font and footer of the PDF documents. The browser scales an own logo
 * down and converts it to PNG; the server checks it on content. A PDF preview follows with the PDF engine.
 */

/** Longest side of an uploaded logo after scaling; well under the server limit of 2400 px and 300 kB. */
const LOGO_MAX_SIDE = 800

const logoModes = [
  { value: 'default', label: 'Standaardlogo' },
  { value: 'custom', label: 'Eigen logo' },
  { value: 'none', label: 'Geen logo' },
]
const positions = [
  { value: 'left', label: 'Links' },
  { value: 'right', label: 'Rechts' },
]
const headerStyles = [
  { value: 'band', label: 'Gekleurde balk' },
  { value: 'plain', label: 'Witte kop' },
]
const fonts = [
  { value: 'sans', label: 'Schreefloos (Helvetica)' },
  { value: 'serif', label: 'Met schreef (Times)' },
]
const switches: { key: 'showCompanyInHeader' | 'footerCompanyInfo' | 'pageNumbers'; label: string }[] = [
  { key: 'showCompanyInHeader', label: 'Bedrijfsgegevens in de kop' },
  { key: 'footerCompanyInfo', label: 'Bedrijfsregel in de voet' },
  { key: 'pageNumbers', label: 'Paginanummers' },
]

const layout = ref<DocumentLayout | null>(null)
const defaults = ref<DocumentLayout | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const logoError = ref<string | null>(null)
const saving = useSubmit()

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

function fill(data: DocumentLayoutOverview): void {
  layout.value = { ...data.data }
  defaults.value = data.defaults
}

onMounted(async () => {
  try {
    fill(await documentLayoutPreload.take())
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
})

function patch(change: Partial<DocumentLayout>): void {
  if (layout.value !== null) layout.value = { ...layout.value, ...change }
}

function setChecked(key: 'showCompanyInHeader' | 'footerCompanyInfo' | 'pageNumbers', event: Event): void {
  patch({ [key]: (event.target as HTMLInputElement).checked })
}

function setHeight(value: string): void {
  const height = Number(value)
  if (Number.isInteger(height)) patch({ logoHeight: height })
}

/** Scales an image file down and returns it as PNG data address. */
async function toPng(file: File): Promise<string> {
  const bitmap = await createImageBitmap(file)
  const scale = Math.min(1, LOGO_MAX_SIDE / Math.max(bitmap.width, bitmap.height))
  const canvas = document.createElement('canvas')
  canvas.width = Math.max(1, Math.round(bitmap.width * scale))
  canvas.height = Math.max(1, Math.round(bitmap.height * scale))
  const context = canvas.getContext('2d')
  if (context === null) throw new Error('canvas')
  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  bitmap.close()
  return canvas.toDataURL('image/png')
}

async function chooseLogo(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  logoError.value = null
  if (file === undefined) return
  try {
    patch({ logo: await toPng(file), logoMode: 'custom' })
  } catch {
    logoError.value = 'Dit bestand kon niet als afbeelding worden gelezen. Kies een PNG, JPEG of WebP.'
  }
}

async function submit(): Promise<void> {
  notice.value = null
  const current = layout.value
  if (current === null) return
  const ok = await saving.run(async () => {
    fill(await updateDocumentLayout(current))
  })
  if (ok) {
    notice.value = 'De documentopmaak is opgeslagen.'
  }
}

// The sample PDF of the layout in the form, shown in the page (an address of the browser, revoked when replaced).
const previewUrl = ref<string | null>(null)
const previewing = useSubmit()

async function preview(): Promise<void> {
  const current = layout.value
  if (current === null) return
  const result: { blob: Blob | null } = { blob: null }
  const ok = await previewing.run(async () => {
    result.blob = await previewDocumentLayout(current)
  })
  if (!ok || result.blob === null) return
  if (previewUrl.value !== null) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = URL.createObjectURL(result.blob)
}

onBeforeUnmount(() => {
  if (previewUrl.value !== null) URL.revokeObjectURL(previewUrl.value)
})

function reset(): void {
  if (defaults.value !== null) layout.value = { ...defaults.value }
  notice.value = 'De standaardopmaak staat klaar. Sla op om hem te bewaren.'
}
</script>

<template>
  <UiPageHeader
    title="Documentopmaak"
    subtitle="Kop, logo, kleuren en voet van offertes, facturen en andere PDF's."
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
      De documentopmaak kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <p
      v-if="loading"
      class="muted"
    >
      Documentopmaak laden…
    </p>

    <form
      v-if="layout && !loadError"
      id="document-layout-form"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Logo">
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Logo"
            :error="saving.fieldError('logoMode')"
          >
            <UiSelect
              :id="id"
              :model-value="layout.logoMode"
              :options="logoModes"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ logoMode: $event === 'custom' || $event === 'none' ? $event : 'default' })"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Positie"
            :error="saving.fieldError('logoPosition')"
          >
            <UiSelect
              :id="id"
              :model-value="layout.logoPosition"
              :options="positions"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ logoPosition: $event === 'right' ? 'right' : 'left' })"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Hoogte (pt)"
            hint="Van 20 tot 80."
            :error="saving.fieldError('logoHeight')"
          >
            <UiInput
              :id="id"
              :model-value="String(layout.logoHeight)"
              type="number"
              inputmode="numeric"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="setHeight($event)"
            />
          </UiField>
          <UiField
            v-if="layout.logoMode === 'custom'"
            v-slot="{ id, describedBy, invalid }"
            class="full"
            label="Eigen logo"
            hint="PNG, JPEG of WebP; de browser verkleint het en zet het om naar PNG."
            :error="logoError ?? saving.fieldError('logo')"
          >
            <div class="logo">
              <img
                v-if="layout.logo"
                class="logo-preview"
                :src="layout.logo"
                alt="Gekozen logo"
              >
              <input
                :id="id"
                class="file"
                type="file"
                accept="image/png,image/jpeg,image/webp"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                @change="chooseLogo"
              >
            </div>
          </UiField>
        </UiFormGrid>
      </UiCard>

      <UiCard title="Kop en kleuren">
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Kop"
            :error="saving.fieldError('headerStyle')"
          >
            <UiSelect
              :id="id"
              :model-value="layout.headerStyle"
              :options="headerStyles"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ headerStyle: $event === 'plain' ? 'plain' : 'band' })"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Lettertype"
            :error="saving.fieldError('font')"
          >
            <UiSelect
              :id="id"
              :model-value="layout.font"
              :options="fonts"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ font: $event === 'serif' ? 'serif' : 'sans' })"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Kopkleur"
            hint="Als #rrggbb; leeg = de hoofdkleur. Witte tekst moet goed leesbaar blijven."
            :error="saving.fieldError('headerColor')"
          >
            <UiInput
              :id="id"
              :model-value="layout.headerColor"
              autocomplete="off"
              placeholder="#172f5e"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ headerColor: $event.trim() })"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Accentkleur"
            hint="Als #rrggbb; leeg = de accentkleur van het thema."
            :error="saving.fieldError('accentColor')"
          >
            <UiInput
              :id="id"
              :model-value="layout.accentColor"
              autocomplete="off"
              placeholder="#2cb0c0"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ accentColor: $event.trim() })"
            />
          </UiField>
        </UiFormGrid>
      </UiCard>

      <UiCard title="Voet">
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            class="full"
            label="Eigen tekst in de voet"
            hint="Hoogstens 200 tekens."
            :error="saving.fieldError('footerText')"
          >
            <UiInput
              :id="id"
              :model-value="layout.footerText"
              autocomplete="off"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ footerText: $event })"
            />
          </UiField>
          <label
            v-for="item in switches"
            :key="item.key"
            class="toggle"
          >
            <input
              type="checkbox"
              :name="item.key"
              :checked="layout[item.key]"
              @change="setChecked(item.key, $event)"
            >
            <span class="toggle-label">{{ item.label }}</span>
          </label>
        </UiFormGrid>
      </UiCard>

      <UiCard
        v-if="previewUrl !== null"
        title="Voorbeeld"
      >
        <iframe
          class="preview"
          title="Voorbeeld van de documentopmaak"
          :src="previewUrl"
        />
        <p class="muted">
          Een voorbeeld met verzonnen gegevens in de opmaak hierboven, ook als die nog niet is opgeslagen.
        </p>
      </UiCard>
      <UiAlert
        v-if="previewing.error.value"
        tone="error"
      >
        {{ previewing.error.value }}
      </UiAlert>

      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <div class="actions">
        <UiButton
          variant="ghost"
          @click="reset"
        >
          Standaardopmaak
        </UiButton>
        <UiButton
          :busy="previewing.busy.value"
          @click="preview"
        >
          Voorbeeld-PDF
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

.logo {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: center;
}

.logo-preview {
  max-width: 240px;
  max-height: 80px;
  padding: 8px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  background: var(--color-column);
}

.file {
  min-height: var(--target-min);
  font: inherit;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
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
  font-weight: 500;
}
.preview {
  width: 100%;
  height: 70vh;
  min-height: 420px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
}
</style>
