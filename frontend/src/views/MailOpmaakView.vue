<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { mailLayoutPreload, previewMailLayout, sendMailLayoutTest, updateMailLayout, type MailLayout, type MailLayoutOverview } from '@/api/mail-layout'
import { previewPageProblem } from '@/api/mail-templates'
import MailTemplatesPanel from '@/components/mail/MailTemplatesPanel.vue'
import MailPreviewFrame from '@/components/mail/MailPreviewFrame.vue'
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
import UiEditArea from '@/components/ui/UiEditArea.vue'

/**
 * Beheer > Mail-opmaak: logo, kop, kleuren and footer of every e-mail the app sends. Colours that stay empty follow
 * Documentopmaak and then the theme. The preview is drawn by the server with the layout of the form (not saved yet)
 * and shown in a sandboxed frame; "Testmail" sends the same mail to the own address.
 */

/** Longest side of an uploaded logo after scaling; well under the server limit of 2400 px and 300 kB. */
const LOGO_MAX_SIDE = 800

const logoModes = [
  { value: 'document', label: 'Logo van Documentopmaak' },
  { value: 'custom', label: 'Eigen logo' },
  { value: 'none', label: 'Geen logo' },
]
const positions = [
  { value: 'left', label: 'Links' },
  { value: 'center', label: 'Midden' },
]
const headerStyles = [
  { value: 'band', label: 'Gekleurde balk' },
  { value: 'plain', label: 'Witte kop' },
]

const layout = ref<MailLayout | null>(null)
const defaults = ref<MailLayout | null>(null)
const effective = ref<MailLayoutOverview['effective'] | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const logoError = ref<string | null>(null)
const previewUrl = ref<string | null>(null)
const previewProblem = ref<string | null>(null)
const saving = useSubmit()
const { markClean } = useDirtyBlock('Mail-opmaak', () => layout.value)
const previewing = useSubmit()
const testing = useSubmit()

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

function fill(data: MailLayoutOverview): void {
  layout.value = { ...data.data }
  markClean()
  defaults.value = data.defaults
  effective.value = data.effective
}

onMounted(async () => {
  try {
    fill(await mailLayoutPreload.take())
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
})

function patch(change: Partial<MailLayout>): void {
  if (layout.value !== null) layout.value = { ...layout.value, ...change }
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
    fill(await updateMailLayout(current))
  })
  if (ok) notice.value = 'De mailopmaak is opgeslagen.'
}

async function showPreview(): Promise<void> {
  notice.value = null
  const current = layout.value
  if (current === null) return
  previewUrl.value = null
  previewProblem.value = null
  await previewing.run(async () => {
    const url = (await previewMailLayout(current)).url
    previewProblem.value = await previewPageProblem(url)
    if (previewProblem.value === null) previewUrl.value = url
  })
}

async function sendTest(): Promise<void> {
  notice.value = null
  const current = layout.value
  if (current === null) return
  const ok = await testing.run(async () => {
    notice.value = await sendMailLayoutTest(current)
  })
  if (!ok) notice.value = null
}

function reset(): void {
  if (defaults.value !== null) layout.value = { ...defaults.value }
  notice.value = 'De standaardopmaak staat klaar. Sla op om hem te bewaren.'
}
</script>

<template>
  <UiPageHeader
    title="Mail-opmaak"
    subtitle="Logo, kop, kleuren en voet van alle e-mails van de app."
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
      De mailopmaak kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <p
      v-if="loading"
      class="muted"
    >
      Mailopmaak laden…
    </p>

    <UiEditArea v-if="layout && !loadError" right="instellingen.bewerken" note>
    <form
      id="mail-layout-form"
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
              @update:model-value="patch({ logoMode: $event === 'custom' || $event === 'none' ? $event : 'document' })"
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
              @update:model-value="patch({ logoPosition: $event === 'center' ? 'center' : 'left' })"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Hoogte (px)"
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
            label="Kopkleur"
            :status="`Als #rrggbb; leeg = ${effective?.headerColor ?? 'de kleur van Documentopmaak of het thema'}. Witte tekst moet goed leesbaar blijven.`"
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
            label="Knopkleur"
            :status="`Als #rrggbb; leeg = ${effective?.buttonColor ?? 'de actiekleur van het thema'}.`"
            :error="saving.fieldError('buttonColor')"
          >
            <UiInput
              :id="id"
              :model-value="layout.buttonColor"
              autocomplete="off"
              placeholder="#137a41"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ buttonColor: $event.trim() })"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Accentkleur"
            :status="`Als #rrggbb; leeg = ${effective?.accentColor ?? 'de accentkleur van Documentopmaak of het thema'}.`"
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
            hint="Hoogstens 300 tekens."
            :error="saving.fieldError('footerText')"
          >
            <UiTextarea
              :id="id"
              :model-value="layout.footerText"
              :rows="2"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="patch({ footerText: $event })"
            />
          </UiField>
          <label class="toggle">
            <input
              type="checkbox"
              name="showCompanyInFooter"
              :checked="layout.showCompanyInFooter"
              @change="patch({ showCompanyInFooter: ($event.target as HTMLInputElement).checked })"
            >
            <span class="toggle-label">Bedrijfsgegevens in de voet</span>
          </label>
        </UiFormGrid>
      </UiCard>

      <UiCard title="Voorbeeld">
        <p class="muted">
          Zo ziet een mail eruit met de opmaak hierboven, ook als je die nog niet hebt opgeslagen. Zonder logo staat de
          bedrijfsnaam in de kop.
        </p>
        <UiAlert
          v-if="previewing.error.value"
          tone="error"
        >
          {{ previewing.error.value }}
        </UiAlert>
        <UiAlert
          v-if="previewProblem"
          tone="error"
        >
          {{ previewProblem }}
        </UiAlert>
        <UiAlert
          v-if="testing.error.value"
          tone="error"
        >
          {{ testing.error.value }}
        </UiAlert>
        <div class="actions start">
          <UiButton
            variant="secondary"
            :busy="previewing.busy.value"
            @click="showPreview"
          >
            Voorbeeld tonen
          </UiButton>
          <UiButton
            variant="secondary"
            :busy="testing.busy.value"
            @click="sendTest"
          >
            Testmail naar mij
          </UiButton>
        </div>
        <MailPreviewFrame
          v-if="previewUrl"
          :url="previewUrl"
          title="Voorbeeld van een mail"
          @close="previewUrl = null"
        />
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
          @click="reset"
        >
          Standaardopmaak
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
    </UiEditArea>

    <UiEditArea v-if="!loadError" right="instellingen.bewerken">
    <MailTemplatesPanel />
    </UiEditArea>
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

.actions.start {
  justify-content: flex-start;
  margin-block: 12px;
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
