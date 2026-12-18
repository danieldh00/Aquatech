<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { can, moduleOn } from '@/session'
import { resizedImage, THUMB_SIDE } from '@/utils/resize-image'

import { addNote, deleteNote, fetchNotes, notePhotoUrl, updateNote, type Note } from '../api/notes'
import { shortDayLabel, todayIso } from '../dates'
import { usePwaActions } from '../in-pwa'
import { screenAllowed } from '../pwa-screens'

/*
 * Taken en notities in the mobile app (Melding: TAK-0036): own tasks (optionally with a date) and notes, typed or
 * spoken (the browser's speech recognition where it has one) and optionally with a photo. Tick a task off; only the
 * user sees them.
 */
const allowed = computed(() => screenAllowed('/notities', can, moduleOn))
const open = ref<Note[]>([])
const done = ref<Note[]>([])
const loaded = ref(false)
const failure = ref('')

const kind = ref<Note['kind']>('taak')
const body = ref('')
const dueOn = ref('')
const photo = ref<File | null>(null)
const saving = ref(false)

async function load(): Promise<void> {
  try {
    const list = await fetchNotes()
    open.value = list.open
    done.value = list.done
    failure.value = ''
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'De notities konden niet worden geladen.'
  }
  loaded.value = true
}

function pickPhoto(event: Event): void {
  const input = event.target as HTMLInputElement
  photo.value = input.files?.[0] ?? null
  input.value = ''
}

// One key per note: a retry after a lost answer gets the first answer back instead of a second note.
let attemptKey = crypto.randomUUID()

async function save(): Promise<void> {
  // A second tap while the first request runs would store the note twice.
  if (saving.value || body.value.trim() === '') return
  saving.value = true
  try {
    const file = photo.value
    const images = file === null ? null : await Promise.all([resizedImage(file), resizedImage(file, THUMB_SIDE)])
    await addNote({ kind: kind.value, body: body.value, dueOn: kind.value === 'taak' ? dueOn.value || null : null, photo: images === null ? null : { image: images[0], thumb: images[1] } }, undefined, attemptKey)
    attemptKey = crypto.randomUUID()
    body.value = ''
    dueOn.value = ''
    photo.value = null
    await load()
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Opslaan is niet gelukt.'
  }
  saving.value = false
}

async function toggle(note: Note): Promise<void> {
  try {
    await updateNote(note.id, { done: note.done_at === null })
    await load()
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Opslaan is niet gelukt.'
  }
}

async function remove(note: Note): Promise<void> {
  try {
    await deleteNote(note.id)
    await load()
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Verwijderen is niet gelukt.'
  }
}

/** "Vandaag", "Te laat: di 16 dec" or "do 18 dec". */
function dueLabel(note: Note): string {
  if (note.due_on === null) return ''
  if (note.due_on === todayIso()) return 'Vandaag'
  return note.due_on < todayIso() && note.done_at === null ? `Te laat: ${shortDayLabel(note.due_on)}` : shortDayLabel(note.due_on)
}

// Speaking instead of typing, where the browser can (Chrome on Android, Safari on iOS).
interface Recognition {
  lang: string
  interimResults: boolean
  onresult: ((event: { results: ArrayLike<ArrayLike<{ transcript: string }>> }) => void) | null
  onend: (() => void) | null
  start(): void
  stop(): void
}
type RecognitionConstructor = new () => Recognition
const speechWindow = window as unknown as { SpeechRecognition?: RecognitionConstructor; webkitSpeechRecognition?: RecognitionConstructor }
const Speech = speechWindow.SpeechRecognition ?? speechWindow.webkitSpeechRecognition
const listening = ref(false)
let recognition: Recognition | null = null

function dictate(): void {
  if (Speech === undefined) return
  if (listening.value) {
    recognition?.stop()
    return
  }
  recognition = new Speech()
  recognition.lang = 'nl-NL'
  recognition.interimResults = false
  const before = body.value.trim()
  recognition.onresult = (event) => {
    const spoken = Array.from(event.results).map((result) => result[0]?.transcript ?? '').join(' ').trim()
    body.value = before === '' ? spoken : `${before} ${spoken}`
  }
  recognition.onend = () => { listening.value = false }
  listening.value = true
  recognition.start()
}

usePwaActions(() => [
  { label: kind.value === 'taak' ? 'Taak opslaan' : 'Notitie opslaan', primary: true, disabled: saving.value || body.value.trim() === '', run: () => void save() },
])

onMounted(() => {
  if (allowed.value) void load()
})
onBeforeUnmount(() => { recognition?.stop() })
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      Taken en notities
    </h1>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot taken en notities in de mobiele app.
    </UiAlert>
    <template v-else>
      <UiAlert
        v-if="failure"
        tone="error"
      >
        {{ failure }}
      </UiAlert>
      <UiCard>
        <form
          class="pwa-form"
          @submit.prevent="save"
        >
          <div
            class="pwa-kind"
            role="radiogroup"
            aria-label="Soort"
          >
            <button
              type="button"
              role="radio"
              :aria-checked="kind === 'taak'"
              @click="kind = 'taak'"
            >
              Taak
            </button>
            <button
              type="button"
              role="radio"
              :aria-checked="kind === 'notitie'"
              @click="kind = 'notitie'"
            >
              Notitie
            </button>
          </div>
          <UiField
            v-slot="field"
            :label="kind === 'taak' ? 'Wat moet er gebeuren?' : 'Notitie'"
          >
            <UiTextarea
              v-bind="field"
              v-model="body"
              :rows="3"
              :maxlength="2000"
              grow
            />
          </UiField>
          <UiField
            v-if="kind === 'taak'"
            v-slot="field"
            label="Datum (optioneel)"
          >
            <UiInput
              v-bind="field"
              v-model="dueOn"
              type="date"
            />
          </UiField>
          <div class="pwa-note-tools">
            <UiButton
              v-if="Speech !== undefined"
              @click="dictate"
            >
              {{ listening ? 'Stop inspreken' : 'Inspreken' }}
            </UiButton>
            <label class="pwa-file">
              {{ photo === null ? 'Foto' : 'Foto gekozen' }}
              <input
                type="file"
                accept="image/*"
                capture="environment"
                @change="pickPhoto"
              >
            </label>
          </div>
        </form>
      </UiCard>
      <p
        v-if="!loaded"
        aria-busy="true"
      >
        Laden…
      </p>
      <UiCard v-else-if="open.length === 0">
        <UiEmpty>Geen open taken of notities.</UiEmpty>
      </UiCard>
      <ul
        v-else
        class="pwa-items"
      >
        <li
          v-for="note in open"
          :key="note.id"
          class="pwa-item pwa-note"
        >
          <input
            v-if="note.kind === 'taak'"
            type="checkbox"
            :aria-label="`${note.body} afvinken`"
            @change="toggle(note)"
          >
          <span class="pwa-item-main">
            <span>{{ note.body }}</span>
            <span
              v-if="note.due_on"
              class="pwa-muted"
            >{{ dueLabel(note) }}</span>
            <a
              v-if="note.has_photo"
              :href="notePhotoUrl(note.id, false)"
              target="_blank"
              rel="noopener"
            >
              <img
                class="pwa-note-photo"
                :src="notePhotoUrl(note.id, true)"
                alt="Foto bij de notitie"
                loading="lazy"
              >
            </a>
          </span>
          <button
            type="button"
            class="pwa-note-remove"
            :aria-label="`${note.body} verwijderen`"
            @click="remove(note)"
          >
            ×
          </button>
        </li>
      </ul>
      <section
        v-if="done.length > 0"
        aria-labelledby="pwa-done"
      >
        <h2
          id="pwa-done"
          class="pwa-subtitle"
        >
          Afgerond
        </h2>
        <ul class="pwa-items">
          <li
            v-for="note in done"
            :key="note.id"
            class="pwa-item pwa-note pwa-note-done"
          >
            <input
              type="checkbox"
              checked
              :aria-label="`${note.body} weer openzetten`"
              @change="toggle(note)"
            >
            <span class="pwa-item-main"><span>{{ note.body }}</span></span>
            <button
              type="button"
              class="pwa-note-remove"
              :aria-label="`${note.body} verwijderen`"
              @click="remove(note)"
            >
              ×
            </button>
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-kind {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 4px;
  padding: 4px;
  background: var(--color-bg);
  border-radius: 22px;
}

.pwa-kind button {
  min-height: 40px;
  font: inherit;
  font-weight: 600;
  color: var(--color-text);
  background: none;
  border: 0;
  border-radius: 18px;
}

.pwa-kind button[aria-checked="true"] {
  color: var(--color-inverse-text);
  background: var(--color-inverse-bg);
}

.pwa-note-tools {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.pwa-file {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 44px;
  padding: 0 16px;
  overflow: hidden;
  font-weight: 600;
  color: var(--color-text);
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
}

.pwa-file input {
  position: absolute;
  inset: 0;
  opacity: 0;
}

.pwa-note {
  justify-content: flex-start;
}

.pwa-note .pwa-item-main {
  flex: 1;
}

.pwa-note input[type="checkbox"] {
  flex-shrink: 0;
}

.pwa-note-done .pwa-item-main {
  color: var(--color-text-muted);
  text-decoration: line-through;
}

.pwa-note-photo {
  display: block;
  width: 96px;
  height: 96px;
  margin-top: 4px;
  object-fit: cover;
  border-radius: 6px;
}

.pwa-note-remove {
  flex-shrink: 0;
  width: 44px;
  height: 44px;
  font-size: 22px;
  color: var(--color-text-muted);
  background: none;
  border: 0;
}
</style>
