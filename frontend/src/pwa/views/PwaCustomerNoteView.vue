<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { addCustomerNote, fetchNoteColleagues, NOTE_KINDS, type NoteColleagues, type NoteKind } from '@/api/customerNotes'
import { ApiError } from '@/api/errors'
import { fetchCustomer, type Customer } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { can, moduleOn } from '@/session'

import { usePwaActions } from '../in-pwa'
import { useDictation } from '../use-dictation'

/*
 * A note about a customer (Melding: TAK-0343): kind, the text and the colleague it is for. The text is typed or spoken
 * (the browser's speech recognition fills the same field, so it stays editable; the keyboard's dictation works too).
 * "Opslaan en melden" stores the note on the customer and pushes it to the colleague.
 */
const props = defineProps<{ id: string }>()

const router = useRouter()
const allowed = computed(() => can('mobiel.klanten+klanten.bewerken') && moduleOn('pwa-klantnotities'))
const customer = ref<Customer | null>(null)
const colleagues = ref<NoteColleagues>({ users: [], default_id: null })
const kind = ref<NoteKind>('gesprek')
const body = ref('')
const typedNote = useDirtyBlock('Notitie', () => body.value)
typedNote.markClean()
/** The colleague the note is for; null = Niemand. */
const forUserId = ref<string | null>(null)
const failure = ref('')
const saving = ref(false)
const { supported: speechSupported, listening, toggle: dictate } = useDictation(body)

// One key per note: a retry after a lost answer gets the first answer back instead of a second note.
const attemptKey = crypto.randomUUID()
const canSave = computed(() => !saving.value && body.value.trim() !== '')

async function save(): Promise<void> {
  // A second tap while the first request runs would store the note twice.
  if (!canSave.value) return
  saving.value = true
  failure.value = ''
  try {
    await addCustomerNote(props.id, { kind: kind.value, body: body.value.trim(), for_user_id: forUserId.value }, attemptKey)
    typedNote.markClean()
    await router.replace({ name: 'pwa-customer', params: { id: props.id } })
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Opslaan is niet gelukt.'
    saving.value = false
  }
}

usePwaActions(() => [{ label: 'Opslaan en melden', primary: true, disabled: !canSave.value, run: () => void save() }])

onMounted(async () => {
  if (!allowed.value) return
  try {
    const [card, people] = await Promise.all([fetchCustomer(props.id), fetchNoteColleagues()])
    customer.value = card.customer
    colleagues.value = people
    forUserId.value = people.default_id
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'De klant kon niet worden geladen.'
  }
})
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      Notitie voor klant
    </h1>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot klantnotities in de mobiele app.
    </UiAlert>
    <template v-else>
      <p
        v-if="customer"
        class="pwa-muted"
      >
        {{ customer.company_name || customer.name }}
      </p>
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
          <div>
            <p
              id="note-kind"
              class="pwa-label"
            >
              Soort
            </p>
            <div
              class="pwa-chips"
              role="radiogroup"
              aria-labelledby="note-kind"
            >
              <button
                v-for="item in NOTE_KINDS"
                :key="item.key"
                type="button"
                role="radio"
                class="pwa-chip"
                :aria-checked="kind === item.key"
                @click="kind = item.key"
              >
                {{ item.label }}
              </button>
            </div>
          </div>
          <UiField
            v-slot="field"
            label="Notitie"
          >
            <UiTextarea
              v-bind="field"
              v-model="body"
              :rows="4"
              :maxlength="2000"
              placeholder="Wil sproeier zone 3 verplaatsen, bellen voor offerte…"
              grow
            />
          </UiField>
          <div v-if="speechSupported">
            <UiButton @click="dictate">
              {{ listening ? 'Stop inspreken' : 'Inspreken' }}
            </UiButton>
          </div>
          <div>
            <p
              id="note-for"
              class="pwa-label"
            >
              Voor
            </p>
            <div
              class="pwa-chips"
              role="radiogroup"
              aria-labelledby="note-for"
            >
              <button
                v-for="person in colleagues.users"
                :key="person.id"
                type="button"
                role="radio"
                class="pwa-chip"
                :aria-checked="forUserId === person.id"
                @click="forUserId = person.id"
              >
                {{ person.name }}
              </button>
              <button
                type="button"
                role="radio"
                class="pwa-chip"
                :aria-checked="forUserId === null"
                @click="forUserId = null"
              >
                Niemand
              </button>
            </div>
          </div>
        </form>
      </UiCard>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-label {
  margin: 0 0 6px;
  color: var(--color-text-muted);
}

.pwa-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.pwa-chip {
  min-height: 44px;
  padding: 6px 16px;
  font: inherit;
  font-weight: 600;
  color: var(--color-text);
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 22px;
}

.pwa-chip[aria-checked="true"] {
  color: var(--color-inverse-text);
  background: var(--color-inverse-bg);
  border-color: var(--color-inverse-bg);
}
</style>
