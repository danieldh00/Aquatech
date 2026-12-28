<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { QUOTE_KIND_LABELS, QUOTE_KIND_OPTIONS, QUOTE_KINDS, type QuoteKind } from '@/api/quote-installation'
import { saveFile } from '@/utils/save-file'
import { documentLayoutPreload, fetchDocumentLayout, previewDocumentLayout, updateDocumentLayout, type DocumentLayout, type DocumentLayoutOverview } from '@/api/settings'
import ChoiceSwitch from '@/components/ChoiceSwitch.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/**
 * Beheer > Documentopmaak: logo, header, colours, font, footer and company block of the PDF documents, one set for
 * Handel and one for Installatie (ADR 0175). The browser scales an own logo down and converts it to PNG; the server
 * checks it on content. Switching keeps what was typed in the other set; saving saves the set on the screen.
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

const companyFields: { key: 'companyName' | 'companyWebsite' | 'companyEmail' | 'companyPhone' | 'companyIban'; label: string; type?: 'email' | 'tel' }[] = [
  { key: 'companyName', label: 'Naam' },
  { key: 'companyWebsite', label: 'Website' },
  { key: 'companyEmail', label: 'E-mail', type: 'email' },
  { key: 'companyPhone', label: 'Telefoon', type: 'tel' },
  { key: 'companyIban', label: 'IBAN' },
]

const kind = ref<QuoteKind>('handel')
const layouts = ref<Partial<Record<QuoteKind, DocumentLayout>>>({})
/** What the server has, per kind: to see what is not saved yet. */
const stored = ref<Partial<Record<QuoteKind, DocumentLayoutOverview>>>({})
const layout = computed(() => layouts.value[kind.value] ?? null)
const unsaved = computed(() => QUOTE_KINDS.filter((one) => layouts.value[one] !== undefined && JSON.stringify(layouts.value[one]) !== JSON.stringify(stored.value[one]?.data)))
useDirtyBlock('Documentopmaak', () => unsaved.value).markClean()
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const logoError = ref<string | null>(null)
const saving = useSubmit()

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

function fill(data: DocumentLayoutOverview, of: QuoteKind): void {
  layouts.value = { ...layouts.value, [of]: { ...data.data } }
  stored.value = { ...stored.value, [of]: data }
}

async function load(of: QuoteKind): Promise<void> {
  loading.value = true
  loadError.value = null
  try {
    fill(await (of === 'handel' ? documentLayoutPreload.take() : fetchDocumentLayout(of)), of)
  } catch (error) {
    // Meanwhile on the other kind: its form stays.
    if (kind.value === of) loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
}

onMounted(() => load(kind.value))
watch(kind, (now) => {
  notice.value = null
  loadError.value = null
  logoError.value = null
  previewReady.value = false
  saving.error.value = null
  saving.fieldErrors.value = {}
  if (layouts.value[now] === undefined) void load(now)
})

function patch(change: Partial<DocumentLayout>): void {
  if (layout.value !== null) layouts.value = { ...layouts.value, [kind.value]: { ...layout.value, ...change } }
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
  const of = kind.value
  if (current === null) return
  const ok = await saving.run(async () => {
    fill(await updateDocumentLayout(current, of), of)
  })
  if (ok) {
    notice.value = `De documentopmaak van ${QUOTE_KIND_LABELS[of]} is opgeslagen.`
  }
}

// The sample PDF of the layout in the form, handed to the browser as a download (a frame would need a wider CSP).
const previewing = useSubmit()
const previewReady = ref(false)

async function preview(): Promise<void> {
  const current = layout.value
  if (current === null) return
  previewReady.value = false
  const result: { blob: Blob | null } = { blob: null }
  const ok = await previewing.run(async () => {
    result.blob = await previewDocumentLayout(current)
  })
  if (!ok || result.blob === null) return
  saveFile(result.blob, `voorbeeld-documentopmaak-${kind.value}.pdf`)
  previewReady.value = true
}

function reset(): void {
  const defaults = stored.value[kind.value]?.defaults
  if (defaults !== undefined) patch(defaults)
  notice.value = 'De standaardopmaak staat klaar. Sla op om hem te bewaren.'
}
</script>

<template>
  <UiPageHeader
    title="Documentopmaak"
    subtitle="Kop, logo, kleuren en voet van offertes, facturen en andere PDF's."
  />

  <div class="stack">
    <ChoiceSwitch
      v-model="kind"
      label="Soort"
      :options="QUOTE_KIND_OPTIONS"
      :marked="unsaved"
    />
    <p class="muted">
      De soort van de offerte bepaalt welke opmaak op de offerte, orderbevestiging, factuur en mails komt. Zonder offerte: werk op locatie is Installatie, de rest Handel.
    </p>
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
      <UiCard title="Bedrijf">
        <p class="muted intro">
          Een leeg veld neemt de algemene bedrijfsgegevens over.
        </p>
        <UiFormGrid>
          <UiField
            v-for="item in companyFields"
            :key="item.key"
            v-slot="{ id, describedBy, invalid }"
            :label="item.label"
            :error="saving.fieldError(item.key)"
          >
            <UiInput
              :id="id"
              :model-value="layout[item.key]"
              :type="item.type"
              autocomplete="off"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ [item.key]: $event })"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Adres"
            :error="saving.fieldError('companyAddress')"
          >
            <UiTextarea
              :id="id"
              :model-value="layout.companyAddress"
              :rows="3"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ companyAddress: $event })"
            />
          </UiField>
        </UiFormGrid>
      </UiCard>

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

      <UiAlert
        v-if="previewReady"
        tone="success"
      >
        Het voorbeeld is gedownload: een offerte met verzonnen gegevens in de opmaak hierboven, ook als die nog niet is opgeslagen.
      </UiAlert>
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
  margin: 0;
  color: var(--color-text-muted);
}

.intro {
  margin-bottom: 12px;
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
</style>
