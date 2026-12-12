<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef, watch } from 'vue'

import { ApiError } from '@/api/errors'
import {
  downloadPublicQuotePdf,
  fetchPublicQuote,
  previewPublicQuote,
  quoteDate,
  quoteMoment,
  respondPublicQuote,
  tokenFromHash,
  type PublicQuote,
  type QuotePreview,
  type QuoteSource,
} from '@/api/quotes'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { saveFile } from '@/utils/save-file'
import { formatCents } from '@/utils/money'
import { formatQuantity } from '@/utils/quantity'

import './quotes.css'

/**
 * Public page of a quote (ADR 0070), reached with the link in the mail. The token comes from `#t=` in the address and
 * travels only in the header `X-Offerte-Token`. The customer can tick options, download the PDF and agree (name,
 * terms, drawn signature) or decline with a reason. Totals come from the server. Mijn portaal (ADR 0083) shows the same
 * page for a signed-in customer and passes its own `source` instead of a token.
 */

const props = defineProps<{ source?: QuoteSource }>()

const token = props.source ? '' : tokenFromHash(location.hash)
const source: QuoteSource = props.source ?? {
  load: () => fetchPublicQuote(token),
  preview: (options) => previewPublicQuote(token, options),
  respond: (input) => respondPublicQuote(token, input),
  pdf: () => downloadPublicQuotePdf(token),
}
const quote = ref<PublicQuote | null>(null)
const preview = ref<QuotePreview | null>(null)
const loadError = ref<string | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const busy = ref(false)
const done = ref(false)

const selected = ref<string[]>([])
const name = ref('')
const termsAccepted = ref(false)
const reason = ref('')
const declining = ref(false)

const canvas = useTemplateRef<HTMLCanvasElement>('canvas')
const hasInk = ref(false)
let drawing = false

const totals = computed(() => preview.value ?? quote.value)
const showPrices = computed(() => quote.value?.layout !== 'totaal')

/** Message for a failed request; a changed quote asks to reload. */
function messageOf(failure: unknown): string {
  if (failure instanceof ApiError) {
    if (failure.code === 'changed') return 'De offerte is gewijzigd, herlaad de pagina.'
    if (failure.status === 404) return props.source ? 'Deze offerte is niet gevonden.' : 'Deze link is niet (meer) geldig.'
    return failure.userMessage
  }
  return 'Onbekende fout'
}

onMounted(async () => {
  // The token stays in memory only: remove it from the address bar, history and Referer.
  if (token !== '') history.replaceState(null, '', location.pathname + location.search)
  if (!props.source && token === '') {
    loadError.value = 'Deze link is niet volledig.'
    loading.value = false
    return
  }
  try {
    const loaded = await source.load()
    quote.value = loaded
    selected.value = loaded.lines.filter((line) => line.optional && line.selected).map((line) => line.key)
    name.value = loaded.customer.name ?? ''
  } catch (failure) {
    loadError.value = messageOf(failure)
  } finally {
    loading.value = false
  }
})

watch(() => selected.value.join('|'), () => {
  const options = selected.value
  if (quote.value === null || !quote.value.lines.some((line) => line.optional)) return
  source.preview(options)
    .then((result) => {
      preview.value = result
    })
    .catch((failure: unknown) => {
      error.value = messageOf(failure)
    })
})

function toggle(key: string, on: boolean): void {
  selected.value = on ? [...selected.value, key] : selected.value.filter((existing) => existing !== key)
}

async function pdf(): Promise<void> {
  error.value = null
  try {
    const file = await source.pdf()
    saveFile(file.blob, file.filename)
  } catch (failure) {
    error.value = messageOf(failure)
  }
}

// Signature pad (mouse and touch through pointer events).
function position(event: PointerEvent): { x: number; y: number } {
  const element = canvas.value
  if (element === null) return { x: 0, y: 0 }
  const box = element.getBoundingClientRect()
  return { x: ((event.clientX - box.left) * element.width) / box.width, y: ((event.clientY - box.top) * element.height) / box.height }
}

function startStroke(event: PointerEvent): void {
  const context = canvas.value?.getContext('2d')
  if (!context) return
  drawing = true
  canvas.value?.setPointerCapture(event.pointerId)
  const point = position(event)
  context.lineWidth = 3
  context.lineCap = 'round'
  context.strokeStyle = '#000000'
  context.beginPath()
  context.moveTo(point.x, point.y)
}

function moveStroke(event: PointerEvent): void {
  if (!drawing) return
  const context = canvas.value?.getContext('2d')
  if (!context) return
  const point = position(event)
  context.lineTo(point.x, point.y)
  context.stroke()
  hasInk.value = true
}

function endStroke(): void {
  drawing = false
}

function clearSignature(): void {
  const element = canvas.value
  element?.getContext('2d')?.clearRect(0, 0, element.width, element.height)
  hasInk.value = false
}

async function respond(answer: 'akkoord' | 'afgewezen'): Promise<void> {
  if (quote.value === null || busy.value) return
  error.value = null
  if (answer === 'akkoord') {
    if (name.value.trim() === '') return void (error.value = 'Vul je naam in.')
    if (!termsAccepted.value) return void (error.value = 'Ga akkoord met de voorwaarden.')
    if (!hasInk.value) return void (error.value = 'Zet je handtekening.')
  }
  busy.value = true
  try {
    quote.value = await source.respond({
      answer,
      name: name.value.trim(),
      terms: termsAccepted.value,
      signature: answer === 'akkoord' ? (canvas.value?.toDataURL('image/png') ?? null) : null,
      options: selected.value,
      reason: answer === 'afgewezen' ? reason.value.trim() || null : null,
      version: quote.value.version,
    })
    done.value = true
  } catch (failure) {
    error.value = messageOf(failure)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="qt-public">
    <p
      v-if="loading"
      class="qt-sub"
    >
      Offerte laden…
    </p>
    <UiAlert
      v-else-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>

    <template v-else-if="quote">
      <UiCard :title="`Offerte ${quote.number}`">
        <p class="qt-strong">
          {{ quote.title }}
        </p>
        <p class="qt-sub">
          Datum {{ quoteDate(quote.quote_date) }}<template v-if="quote.valid_until">
            · geldig tot {{ quoteDate(quote.valid_until) }}
          </template>
        </p>
        <div class="qt-cards">
          <div>
            <p class="qt-strong">
              {{ quote.company.name }}
            </p>
            <p class="qt-pre">
              {{ quote.company.address }}
            </p>
            <p class="qt-sub">
              {{ quote.company.email }} {{ quote.company.phone }}
            </p>
          </div>
          <div>
            <p class="qt-strong">
              {{ quote.customer.name }}
            </p>
            <p class="qt-pre">
              {{ quote.customer.address }}
            </p>
            <p
              v-if="quote.delivery_address"
              class="qt-sub qt-pre"
            >
              Afleveradres: {{ quote.delivery_address }}
            </p>
          </div>
        </div>
        <div class="qt-actions">
          <UiButton @click="pdf">
            PDF downloaden
          </UiButton>
        </div>
      </UiCard>

      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <UiAlert
        v-if="quote.expired && quote.can_respond === false && !quote.acceptance"
        tone="info"
      >
        Deze offerte is verlopen.
      </UiAlert>

      <UiCard title="Specificatie">
        <p
          v-if="quote.intro"
          class="qt-pre"
        >
          {{ quote.intro }}
        </p>
        <div class="qt-lines">
          <div
            v-for="line in quote.lines"
            :key="line.key"
            class="qt-line"
          >
            <label
              v-if="line.optional"
              class="qt-check"
            >
              <input
                type="checkbox"
                :checked="selected.includes(line.key)"
                :disabled="!quote.can_respond"
                @change="toggle(line.key, ($event.target as HTMLInputElement).checked)"
              >
              Optie: {{ line.description }}
            </label>
            <span
              v-else
              class="qt-name"
            >{{ line.description }}</span>
            <span
              v-if="showPrices || line.optional"
              class="qt-sub"
            >
              {{ formatQuantity(line.quantity) }} {{ line.unit ?? '' }}
              <template v-if="line.unit_price_cents !== null">
                × {{ formatCents(line.unit_price_cents) }}
              </template>
              <template v-if="line.amount_cents !== null">
                = {{ formatCents(line.amount_cents) }}
              </template>
              (btw {{ line.vat_rate }}%)
            </span>
          </div>
        </div>
        <dl
          v-if="totals"
          class="qt-totals"
        >
          <template v-if="totals.discount_total_cents !== 0">
            <dt>Subtotaal</dt>
            <dd>{{ formatCents(totals.subtotal_cents) }}</dd>
            <dt>Korting{{ quote.discount_note ? ` (${quote.discount_note})` : '' }}</dt>
            <dd>− {{ formatCents(totals.discount_total_cents) }}</dd>
          </template>
          <dt>Totaal excl. btw</dt>
          <dd>{{ formatCents(totals.excl_cents) }}</dd>
          <template
            v-for="row in totals.vat"
            :key="row.rate"
          >
            <dt>Btw {{ row.rate }}% over {{ formatCents(row.excl_cents) }}</dt>
            <dd>{{ formatCents(row.vat_cents) }}</dd>
          </template>
          <dt class="qt-strong">
            Totaal
          </dt>
          <dd class="qt-strong">
            {{ formatCents(totals.total_cents) }}
          </dd>
          <template v-if="totals.deposit_amount_cents > 0">
            <dt>Aanbetaling (incl. btw)</dt>
            <dd>{{ formatCents(totals.deposit_amount_cents) }}</dd>
          </template>
        </dl>
        <p
          v-if="quote.vat_reverse_charge"
          class="qt-sub"
        >
          Btw verlegd.
        </p>
      </UiCard>

      <UiCard
        v-if="quote.terms"
        title="Voorwaarden"
      >
        <p class="qt-pre">
          {{ quote.terms }}
        </p>
      </UiCard>

      <UiCard
        v-if="done || quote.acceptance"
        title="Bedankt"
      >
        <p
          v-if="quote.acceptance"
          class="qt-strong"
        >
          {{ quote.acceptance.answer === 'akkoord' ? 'Je hebt akkoord gegeven' : 'Je hebt de offerte afgewezen' }} op
          {{ quoteMoment(quote.acceptance.at) }} ({{ quote.acceptance.name }}).
        </p>
        <p
          v-if="quote.acceptance?.reason"
          class="qt-pre"
        >
          Reden: {{ quote.acceptance.reason }}
        </p>
      </UiCard>

      <UiCard
        v-else-if="quote.can_respond"
        title="Akkoord geven"
      >
        <div class="qt-stack">
          <UiField
            v-slot="{ id, describedBy }"
            label="Je naam"
            required
          >
            <UiInput
              :id="id"
              v-model="name"
              :described-by="describedBy"
              autocomplete="name"
            />
          </UiField>
          <label class="qt-check">
            <input
              v-model="termsAccepted"
              type="checkbox"
            >
            Ik ga akkoord met de voorwaarden
          </label>
          <div>
            <p class="qt-strong">
              Handtekening
            </p>
            <canvas
              ref="canvas"
              class="qt-signature"
              width="960"
              height="320"
              aria-label="Handtekening, teken met muis of vinger"
              @pointerdown="startStroke"
              @pointermove="moveStroke"
              @pointerup="endStroke"
              @pointercancel="endStroke"
            />
            <div class="qt-actions">
              <UiButton
                variant="ghost"
                @click="clearSignature"
              >
                Wissen
              </UiButton>
            </div>
          </div>
          <div class="qt-actions">
            <UiButton
              variant="primary"
              :busy="busy"
              @click="respond('akkoord')"
            >
              Akkoord
            </UiButton>
            <UiButton
              variant="ghost"
              @click="declining = !declining"
            >
              Afwijzen
            </UiButton>
          </div>
          <template v-if="declining">
            <UiField
              v-slot="{ id, describedBy }"
              label="Reden (niet verplicht)"
            >
              <UiTextarea
                :id="id"
                v-model="reason"
                :described-by="describedBy"
                :rows="3"
              />
            </UiField>
            <div class="qt-actions">
              <UiButton
                variant="danger"
                :busy="busy"
                @click="respond('afgewezen')"
              >
                Offerte afwijzen
              </UiButton>
            </div>
          </template>
        </div>
      </UiCard>
    </template>
  </div>
</template>
