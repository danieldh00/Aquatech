<script setup lang="ts">
import { computed, ref } from 'vue'

import { previewMailTemplate, previewPageProblem, resetMailTemplate, saveMailTemplate, type MailTemplateRow } from '@/api/mail-templates'
import MailPreviewFrame from '@/components/mail/MailPreviewFrame.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * One editable mail text in Beheer > Mail-opmaak, collapsed by default: subject and text with the fields the mail can
 * fill in, a preview with sample values in the layout of the organisation (also for text that is not saved yet), save
 * and back to the built-in text.
 */

const props = defineProps<{ template: MailTemplateRow }>()
const emit = defineEmits<{ changed: [rows: MailTemplateRow[]] }>()

const subject = ref(props.template.subject)
const body = ref(props.template.body)
const notice = ref<string | null>(null)
const previewUrl = ref<string | null>(null)
const previewSubject = ref<string | null>(null)
const previewProblem = ref<string | null>(null)
const details = ref<HTMLDetailsElement | null>(null)
const saving = useSubmit()
const previewing = useSubmit()
const resetting = useSubmit()

const dirty = computed(() => subject.value !== props.template.subject || body.value !== props.template.body)

/** A field as it is written in the text. */
function tag(name: string): string {
  return '{' + name + '}'
}

function addField(name: string): void {
  body.value += tag(name)
}

async function save(): Promise<void> {
  notice.value = null
  const ok = await saving.run(async () => {
    emit('changed', await saveMailTemplate(props.template.key, { subject: subject.value, body: body.value }))
  })
  if (ok) notice.value = 'De tekst is opgeslagen.'
}

/** Closes the open mail text again (the summary also toggles it). */
function collapse(): void {
  if (details.value) details.value.open = false
  previewUrl.value = null
}

async function showPreview(): Promise<void> {
  notice.value = null
  await previewing.run(async () => {
    previewUrl.value = null
    previewProblem.value = null
    const answer = await previewMailTemplate(props.template.key, { subject: subject.value, body: body.value })
    previewSubject.value = answer.subject
    // The page is fetched first: a server error would otherwise show as raw JSON inside the frame.
    previewProblem.value = await previewPageProblem(answer.url)
    if (previewProblem.value === null) previewUrl.value = answer.url
  })
}

async function reset(): Promise<void> {
  notice.value = null
  const ok = await resetting.run(async () => {
    const rows = await resetMailTemplate(props.template.key)
    const row = rows.find((candidate) => candidate.key === props.template.key)
    subject.value = row?.subject ?? props.template.defaultSubject
    body.value = row?.body ?? props.template.defaultBody
    previewUrl.value = null
    previewProblem.value = null
    emit('changed', rows)
  })
  if (ok) notice.value = 'De standaardtekst is hersteld.'
}
</script>

<template>
  <details
    ref="details"
    class="template"
  >
    <summary>
      <span
        class="chevron"
        aria-hidden="true"
      >▸</span>
      <span class="name">{{ template.name }}</span>
      <span
        v-if="template.custom"
        class="badge"
      >Aangepast</span>
    </summary>
    <form
      class="body"
      novalidate
      @submit.prevent="save"
    >
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Onderwerp"
        :error="saving.fieldError('subject')"
      >
        <UiInput
          :id="id"
          v-model="subject"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Tekst"
        hint="Een lege regel begint een nieuwe alinea. Een alinea waarvan alle velden leeg zijn, valt weg."
        :error="saving.fieldError('body')"
      >
        <UiTextarea
          :id="id"
          v-model="body"
          :rows="10"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <div class="fields">
        <span class="muted">Velden (klik om toe te voegen):</span>
        <button
          v-for="field in template.fields"
          :key="field.name"
          type="button"
          class="chip"
          :title="field.explanation"
          @click="addField(field.name)"
        >
          {{ tag(field.name) }}
        </button>
      </div>
      <dl
        v-if="template.fields.length"
        class="legend"
      >
        <template
          v-for="field in template.fields"
          :key="field.name"
        >
          <dt>{{ tag(field.name) }}</dt>
          <dd>{{ field.explanation }}</dd>
        </template>
      </dl>
      <UiAlert
        v-if="saving.error.value || previewing.error.value || resetting.error.value"
        tone="error"
      >
        {{ saving.error.value ?? previewing.error.value ?? resetting.error.value }}
      </UiAlert>
      <div class="actions">
        <UiButton
          variant="ghost"
          @click="collapse"
        >
          Inklappen
        </UiButton>
        <UiButton
          v-if="template.custom"
          variant="ghost"
          :busy="resetting.busy.value"
          @click="reset"
        >
          Standaardtekst herstellen
        </UiButton>
        <UiButton
          variant="secondary"
          :busy="previewing.busy.value"
          @click="showPreview"
        >
          Voorbeeld tonen
        </UiButton>
        <UiButton
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
          :disabled="!dirty"
        >
          Opslaan
        </UiButton>
      </div>
      <UiAlert
        v-if="previewProblem"
        tone="error"
      >
        {{ previewProblem }}
      </UiAlert>
      <template v-if="previewUrl">
        <p class="muted">
          Onderwerp: <strong>{{ previewSubject }}</strong> (met voorbeeldgegevens)
        </p>
        <MailPreviewFrame
          :url="previewUrl"
          title="Voorbeeld van de mail"
          @close="previewUrl = null"
        />
      </template>
    </form>
  </details>
</template>

<style scoped>
.template {
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  background: var(--color-surface, #fff);
}

summary {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  padding: 0 12px;
  cursor: pointer;
  font-weight: 600;
}

.chevron {
  display: inline-block;
  transition: transform 0.15s;
}

details[open] > summary .chevron {
  transform: rotate(90deg);
}

.badge {
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--color-column);
  font-size: 0.75rem;
  font-weight: 500;
}

.body {
  display: grid;
  gap: 12px;
  padding: 12px;
  border-top: 1px solid var(--color-border);
}

.fields {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}

.legend {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 12px;
  margin: 0;
  font-size: 0.875rem;
}

.legend dt {
  font-family: monospace;
  font-weight: 600;
}

.legend dd {
  margin: 0;
  color: var(--color-text-muted);
}

@media (max-width: 600px) {
  .legend {
    grid-template-columns: 1fr;
  }

  .legend dd {
    margin-bottom: 6px;
  }
}

.muted {
  color: var(--color-text-muted);
}

.chip {
  min-height: var(--target-min);
  padding: 0 10px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  background: var(--color-column);
  font: inherit;
  font-family: monospace;
  cursor: pointer;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
}

</style>
