<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue'

import { fetchInquiry, inquiryFileUrl, inquiryPhotoUrl, replyInquiry, retryReply, type Inquiry, type InquiryMessage } from '@/api/inquiries'
import { momentLabel } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { useSubmit } from '@/composables/useSubmit'
import DraftNotice from '@/offline/DraftNotice.vue'
import { useDraft } from '@/offline/useDraft'
import { inPwa } from '@/pwa/in-pwa'
import { can, session } from '@/session'

/**
 * The conversation of an aanvraag (Melding: TAK-0626, ADR 0193): what the visitor wrote, the mails after it and a reply.
 * What a customer wrote is shown as text, never as HTML, and a file is always a download.
 */
const props = defineProps<{
  inquiry: Inquiry
  /** Why nobody can reply from here; null when it is possible. */
  blocked: string | null
}>()
const emit = defineEmits<{ changed: [inquiry: Inquiry] }>()

const sending = useSubmit()
const retrying = useSubmit()
const reply = ref('')
const replyBlock = useDirtyBlock('Antwoord', () => reply.value)
/**
 * The last reply that was tried, with its key. The server may have sent it while its answer got lost, so the key stays with the
 * draft: the same reply, also after the app was closed, never mails twice.
 */
interface Attempt { content: string; key: string }
const attempt = ref<Attempt | null>(null)
/** A phone closes an app in the background, so in the mobile app a half-written reply is kept (Melding: TAK-0665). */
const inApp = inPwa()
const kept = useDraft<{ text: string; attempt: Attempt | null }>({
  read: () => (replyBlock.dirty.value ? { text: reply.value, attempt: attempt.value } : null),
  restore: (value) => {
    reply.value = value.text
    attempt.value = value.attempt
  },
})
const form = useTemplateRef<HTMLFormElement>('form')
/** An aanvraag that came in by mail is the first mail itself. */
const showsForm = computed(() => props.inquiry.kind !== 'mail' || props.inquiry.messages.length === 0)
const waiting = computed(() => props.inquiry.messages.some((message) => message.status === 'wacht' && !message.can_retry))

/** Rounds in which the screen looks whether a reply went out; the server tries longer, and says so when it fails. */
const ROUNDS = 10
const ROUND_MS = 3000
let timer: ReturnType<typeof setTimeout> | undefined
let closed = false

function prefill(): void {
  // The server gives this name to a mail without one.
  const name = props.inquiry.name === 'Onbekende afzender' ? 'klant' : props.inquiry.name
  attempt.value = null
  reply.value = `Beste ${name},\n\n\n\nMet vriendelijke groet,\n${session.user?.name ?? ''}`
  replyBlock.markClean()
}

async function look(rounds: number): Promise<void> {
  try {
    const detail = await fetchInquiry(props.inquiry.id)
    if (!closed) emit('changed', detail.inquiry)
  } catch {
    // The next round tries again.
  }
  follow(rounds)
}

function follow(rounds = ROUNDS): void {
  clearTimeout(timer)
  if (closed || !waiting.value || rounds === 0) return
  timer = setTimeout(() => {
    void look(rounds - 1)
  }, ROUND_MS)
}

/** Where the greeting at the end of the reply starts, or the end of the text without one. */
function textEnd(): number {
  const end = reply.value.lastIndexOf('\n\nMet vriendelijke groet,')
  return end === -1 ? reply.value.length : end
}

/** Puts a lesson in the reply, above the greeting at the end or below what is typed already. */
function insert(text: string): void {
  const end = textEnd()
  reply.value = `${reply.value.slice(0, end).trimEnd()}\n\n${text}${reply.value.slice(end)}`
}

/** Brings the field for the reply into view, ready to type. */
function startReply(): void {
  const field = form.value?.querySelector('textarea')
  field?.focus({ preventScroll: true })
  // Below "Beste …,", or behind what is typed already.
  const blank = reply.value.indexOf('\n\n')
  const at = replyBlock.dirty.value || blank === -1 ? textEnd() : blank + 2
  field?.setSelectionRange(at, at)
  form.value?.scrollIntoView({ block: 'start' })
}

defineExpose({ insert, startReply })

async function send(status: 'wacht_op_klant' | 'afgehandeld'): Promise<void> {
  const content = { message: reply.value, status }
  const text = JSON.stringify(content)
  const key = attempt.value?.content === text ? attempt.value.key : crypto.randomUUID()
  attempt.value = { content: text, key }
  const done = await sending.run(async () => {
    emit('changed', await replyInquiry(props.inquiry.id, content.message, status, key))
  })
  if (!done) return
  // Also when this screen was left while sending: nothing watches the field any more then.
  kept.clear()
  prefill()
  follow()
}

async function retry(message: InquiryMessage): Promise<void> {
  const done = await retrying.run(async () => {
    emit('changed', await retryReply(props.inquiry.id, message.id))
  })
  if (done) follow()
}

function sizeLabel(bytes: number): string {
  return bytes < 1_000_000 ? `${Math.max(1, Math.round(bytes / 1000)).toString()} kB` : `${(bytes / 1_000_000).toLocaleString('nl-NL', { maximumFractionDigits: 1 })} MB`
}

onMounted(() => {
  prefill()
  if (inApp) kept.open(`aanvraag:${props.inquiry.id}`)
  follow()
})
onBeforeUnmount(() => {
  closed = true
  clearTimeout(timer)
})
</script>

<template>
  <UiCard title="Gesprek">
    <div class="thread">
      <div
        v-if="showsForm"
        class="message"
      >
        <p class="message-head">
          <strong>{{ inquiry.name }}</strong>
          <span>{{ momentLabel(inquiry.created_at) }}</span>
        </p>
        <p class="message-text">
          {{ inquiry.message }}
        </p>
      </div>
      <p
        v-if="inquiry.reference"
        class="muted"
      >
        Bestelnummer volgens de klant: {{ inquiry.reference }}
      </p>
      <p
        v-if="inquiry.origin"
        class="muted"
      >
        Gekomen via: {{ inquiry.origin }}
      </p>
      <p v-if="inquiry.photo === 'image/heic'">
        <a
          :href="inquiryPhotoUrl(inquiry.id)"
          download
        >Foto downloaden</a> (van een iPhone, een browser kan die niet tonen)
      </p>
      <a
        v-else-if="inquiry.photo"
        class="photo"
        :href="inquiryPhotoUrl(inquiry.id)"
        :download="inApp ? '' : undefined"
        :target="inApp ? undefined : '_blank'"
        rel="noopener"
      >
        <img
          :src="inquiryPhotoUrl(inquiry.id)"
          :alt="`Foto bij ${inquiry.number}, ${inApp ? 'downloaden' : 'openen in een nieuw tabblad'}`"
        >
      </a>
      <div
        v-for="(message, index) in inquiry.messages"
        :key="message.id"
        class="message"
        :class="{ own: message.direction === 'uit' }"
      >
        <p class="message-head">
          <strong>{{ message.name || message.email || 'Onbekende afzender' }}</strong>
          <span>{{ momentLabel(message.sent_at) }}</span>
        </p>
        <p
          v-if="message.automatic"
          class="muted"
        >
          Automatisch bericht: {{ message.subject }}
        </p>
        <p
          v-else-if="index === 0 && !showsForm"
          class="message-text"
        >
          <strong>{{ message.subject }}</strong>
        </p>
        <p class="message-text">
          {{ message.body }}
        </p>
        <ul
          v-if="message.files.length > 0"
          class="files"
        >
          <li
            v-for="file in message.files"
            :key="file.id"
          >
            <a
              :href="inquiryFileUrl(inquiry.id, file.id)"
              download
            >{{ file.name }}</a>
            <span class="muted"> ({{ sizeLabel(file.size_bytes) }})</span>
          </li>
        </ul>
        <div
          v-if="message.status === 'wacht' || message.status === 'mislukt'"
          class="state"
        >
          <UiPill :tone="message.status === 'mislukt' ? 'danger' : 'info'">
            {{ message.status === 'mislukt' ? 'Niet verstuurd' : 'Wordt verstuurd' }}
          </UiPill>
          <span v-if="message.error">{{ message.error }}</span>
          <UiButton
            v-if="message.can_retry && can('klanten.bewerken')"
            :busy="retrying.busy.value"
            @click="retry(message)"
          >
            Opnieuw proberen
          </UiButton>
        </div>
      </div>
      <UiAlert
        v-if="retrying.error.value"
        tone="error"
      >
        {{ retrying.error.value }}
      </UiAlert>

      <p
        v-if="can('klanten.bewerken') && blocked"
        class="muted"
      >
        {{ blocked }}
      </p>
      <form
        v-else-if="can('klanten.bewerken')"
        ref="form"
        class="thread"
        @submit.prevent="send('wacht_op_klant')"
      >
        <UiAlert
          v-if="sending.error.value"
          tone="error"
        >
          {{ sending.error.value }}
        </UiAlert>
        <DraftNotice
          :at="kept.restoredAt.value"
          @clear="prefill"
        />
        <UiField
          v-slot="{ id: fieldId, describedBy, invalid }"
          label="Antwoord aan de klant"
          :error="sending.fieldError('message')"
        >
          <UiTextarea
            :id="fieldId"
            v-model="reply"
            :described-by="describedBy"
            :invalid="invalid"
            :rows="9"
            :maxlength="10000"
          />
        </UiField>
        <div class="actions">
          <UiButton
            type="submit"
            variant="primary"
            :busy="sending.busy.value"
            :disabled="!replyBlock.dirty.value"
          >
            Versturen
          </UiButton>
          <UiButton
            :busy="sending.busy.value"
            :disabled="!replyBlock.dirty.value"
            @click="send('afgehandeld')"
          >
            Versturen en afhandelen
          </UiButton>
        </div>
      </form>
    </div>
  </UiCard>
</template>

<style scoped>
.thread {
  display: grid;
  gap: 12px;
}

.message {
  padding: 12px 14px;
  border-radius: var(--radius-md);
  background: var(--color-neutral-soft);
}

.message-head {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  justify-content: space-between;
  margin: 0 0 6px;
}

.message-text {
  margin: 0;
  overflow-wrap: anywhere;
  white-space: pre-line;
}

.photo {
  display: inline-block;
  margin-top: 12px;
}

.photo img {
  display: block;
  max-width: 100%;
  max-height: 360px;
  border-radius: var(--radius-md);
}

.own {
  margin-left: 32px;
  background: var(--color-info-soft);
}

.files {
  margin: 8px 0 0;
  padding-left: 18px;
  overflow-wrap: anywhere;
}

.state,
.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}

.state {
  margin: 8px 0 0;
}

.muted {
  color: var(--color-text-muted);
}
</style>
