<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef, watch } from 'vue'

import { ApiError } from '@/api/errors'
import {
  downloadPublicQuotePdf,
  downloadPublicQuoteTerms,
  fetchPublicQuote,
  previewPublicQuote,
  quoteDate,
  quoteMoment,
  renewPublicQuote,
  respondPublicQuote,
  tokenFromHash,
  type PublicLine,
  type PublicQuote,
  type PublicQuotePreview,
  type QuoteSource,
} from '@/api/quotes'
import PlanDrawing from '@/components/plan/PlanDrawing.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { saveFile } from '@/utils/save-file'
import { formatCents } from '@/utils/money'
import { formatQuantity } from '@/utils/quantity'

import { contentText } from './post-contents'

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
  renew: () => renewPublicQuote(token),
  pdf: () => downloadPublicQuotePdf(token),
  terms: () => downloadPublicQuoteTerms(token),
}
const quote = ref<PublicQuote | null>(null)
const preview = ref<PublicQuotePreview | null>(null)
/** The total on the screen does not belong to the ticked options (yet): nobody signs for it. */
const outdated = ref(false)
const previewFailed = ref(false)
const loadError = ref<string | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
/** What went wrong with the answer of the customer; shown at the button that was pressed, not at the top of the page. */
const answerError = ref<{ answer: 'akkoord' | 'afgewezen'; text: string } | null>(null)
const busy = ref(false)
const done = ref(false)

const selected = ref<string[]>([])
const name = ref('')
const termsAccepted = ref(false)
const reason = ref('')
const declining = ref(false)

const page = useTemplateRef<HTMLElement>('page')
/** The page takes the colours of the documents of this kind of quote; without own colours those of the app stay. */
watch([page, () => quote.value?.company], ([element, company]) => {
  if (element === null) return
  for (const [name, color] of [['--at-navy', company?.header_color], ['--at-teal', company?.accent_color]] as const) {
    if (color) element.style.setProperty(name, color)
    else element.style.removeProperty(name)
  }
}, { flush: 'post' })

const canvas = useTemplateRef<HTMLCanvasElement>('canvas')
const hasInk = ref(false)
let drawing = false

const totals = computed(() => preview.value ?? quote.value)
const showPrices = computed(() => quote.value?.layout !== 'totaal')
/** Korting and Netto columns appear only when a line has a discount (Melding: TAK-0079). */
const showLineDiscount = computed(() => showPrices.value && (quote.value?.lines ?? []).some((line) => (line.discount_type === 'amount' ? (line.discount_cents ?? 0) > 0 : (line.discount_bp ?? 0) > 0)))

/** "10%" or "€ 2,50" for the Korting column; empty for a line without discount. */
function lineDiscountText(line: PublicLine): string {
  if (line.discount_type === 'amount') return (line.discount_cents ?? 0) > 0 ? formatCents(line.discount_cents) : ''
  const bp = line.discount_bp ?? 0
  return bp > 0 ? `${String(bp / 100).replace('.', ',')}%` : ''
}

/** "1.200 m² gazon · 20 sproeiers · 8 zones" of the linked plan; empty without a plan. */
const designLine = computed(() => {
  const plan = quote.value?.plan
  if (!plan) return ''
  return [
    plan.lawn_m2 > 0 ? `${new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 0 }).format(plan.lawn_m2)} m² gazon` : '',
    plan.sprinklers > 0 ? `${String(plan.sprinklers)} sproeiers` : '',
    plan.zones > 0 ? `${String(plan.zones)} zones` : '',
  ].filter(Boolean).join(' · ')
})

/** Lines grouped per section, in order of first appearance, with the section total from the server. */
const groups = computed(() => {
  const loaded = quote.value
  if (loaded === null) return []
  const order: string[] = []
  for (const line of loaded.lines) if (!order.includes(line.section)) order.push(line.section)
  return order.map((section) => {
    const lines = loaded.lines.filter((line) => line.section === section)
    const total = loaded.sections.find((row) => row.section === section)
    return { section, label: lines[0]?.section_label ?? section, lines, total: total?.amount_cents ?? null }
  })
})

/** Message for a failed request. */
function messageOf(failure: unknown): string {
  if (failure instanceof ApiError) {
    if (failure.status === 404) return props.source ? 'Deze offerte is niet gevonden.' : 'Deze link is niet (meer) geldig.'
    return failure.userMessage
  }
  return 'Onbekende fout'
}

/** Shows a loaded quote; an option the customer already chose about keeps that choice. */
function show(loaded: PublicQuote): void {
  const known = new Set(quote.value?.lines.filter((line) => line.optional).map((line) => line.key))
  const chosen = new Set(selected.value)
  quote.value = loaded
  selected.value = loaded.lines.filter((line) => line.optional && (known.has(line.key) ? chosen.has(line.key) : line.selected)).map((line) => line.key)
}

/**
 * The quote changed while the customer was reading: the new version comes in place, because the page has no token in its
 * address to be loaded again with. What was signed was the old version, so terms and signature are asked again.
 */
async function showNewVersion(): Promise<string> {
  try {
    show(await source.load())
  } catch (failure) {
    return messageOf(failure)
  }
  preview.value = null
  termsAccepted.value = false
  clearSignature()
  void refreshPreview()
  return 'De offerte is intussen gewijzigd. Hierboven staat nu de nieuwe versie. Bekijk hem en geef daarna opnieuw antwoord.'
}

onMounted(async () => {
  // The token stays in memory only: remove it from the address bar, history and Referer.
  if (token !== '') history.replaceState(null, '', location.pathname + location.search)
  if (!props.source && token === '') {
    loadError.value = 'Deze link is niet volledig. Open de offerte opnieuw met de link in de e-mail.'
    loading.value = false
    return
  }
  try {
    const loaded = await source.load()
    show(loaded)
    name.value = loaded.customer.name ?? ''
  } catch (failure) {
    loadError.value = messageOf(failure)
  } finally {
    loading.value = false
  }
})

let previewNumber = 0

/** Asks the total for the ticked options; only the answer to the last question counts. */
async function refreshPreview(): Promise<void> {
  if (quote.value === null || !quote.value.lines.some((line) => line.optional)) return
  const current = ++previewNumber
  outdated.value = true
  previewFailed.value = false
  error.value = null
  try {
    const result = await source.preview(selected.value)
    if (current !== previewNumber) return
    preview.value = result
    outdated.value = false
  } catch (failure) {
    if (current !== previewNumber) return
    previewFailed.value = true
    error.value = messageOf(failure)
  }
}

watch(() => selected.value.join('|'), () => { void refreshPreview() })

function toggle(key: string, on: boolean): void {
  selected.value = on ? [...selected.value, key] : selected.value.filter((existing) => existing !== key)
}

const renewing = ref(false)

async function renew(): Promise<void> {
  error.value = null
  renewing.value = true
  try {
    show(await source.renew())
  } catch (failure) {
    error.value = messageOf(failure)
  } finally {
    renewing.value = false
  }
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

async function openTerms(): Promise<void> {
  error.value = null
  try {
    const file = await source.terms()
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
  answerError.value = null
  const refuse = (text: string): void => { answerError.value = { answer, text } }
  if (answer === 'akkoord') {
    if (outdated.value) return
    if (name.value.trim() === '') {
      refuse('Vul je naam in.')
      return
    }
    if (!termsAccepted.value) {
      refuse('Ga akkoord met de voorwaarden.')
      return
    }
    if (!hasInk.value) {
      refuse('Zet je handtekening.')
      return
    }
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
    refuse(failure instanceof ApiError && failure.code === 'changed' ? await showNewVersion() : messageOf(failure))
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div
    ref="page"
    class="qt-public"
  >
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
      <div class="qt-banner">
        <p>
          <template v-if="quote.can_respond">
            Bekijk de offerte en geef onderaan uw akkoord.
          </template>
          <template v-else>
            Bekijk de offerte.
          </template><template v-if="quote.valid_until">
            Geldig tot {{ quoteDate(quote.valid_until) }}.
          </template>
        </p>
        <UiButton @click="pdf">
          PDF / afdrukken
        </UiButton>
      </div>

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
        <div class="qt-notice">
          <span>Deze offerte is verlopen.{{ quote.renewal_requested ? ' Uw aanvraag voor een nieuwe offerte is ontvangen. Wij nemen contact met u op.' : '' }}</span>
          <UiButton
            v-if="quote.can_request_renewal"
            variant="primary"
            :busy="renewing"
            @click="renew"
          >
            Vraag een nieuwe offerte aan
          </UiButton>
        </div>
      </UiAlert>

      <article class="qt-doc">
        <header
          class="qt-doc-head"
          :class="{ 'qt-doc-head--plain': quote.company.logo_url && !quote.company.logo_band }"
        >
          <img
            v-if="quote.company.logo_url"
            class="qt-doc-logo"
            :src="quote.company.logo_url"
            :alt="quote.company.name ?? 'Logo'"
          >
          <strong v-else>{{ quote.company.name }}</strong>
          <span>{{ quote.company.website }}</span>
        </header>
        <div class="qt-doc-meta">
          <div>
            <p class="qt-doc-label">
              Offerte voor
            </p>
            <p class="qt-pre">
              {{ quote.customer.name }}<template v-if="quote.customer.contact">
                {{ '\n' }}T.a.v. {{ quote.customer.contact }}
              </template>{{ '\n' }}{{ quote.customer.address }}
            </p>
            <p
              v-if="quote.delivery_address"
              class="qt-doc-label qt-pre"
            >
              {{ quote.kind === 'installatie' ? 'Werkadres' : 'Afleveradres' }}: {{ quote.delivery_address }}
            </p>
          </div>
          <dl class="qt-doc-facts">
            <dt>Offertenummer</dt>
            <dd class="qt-strong">
              {{ quote.number }}
            </dd>
            <dt>Datum</dt>
            <dd>{{ quoteDate(quote.quote_date) }}</dd>
            <template v-if="quote.valid_until">
              <dt>Geldig tot</dt>
              <dd>{{ quoteDate(quote.valid_until) }}</dd>
            </template>
            <template v-if="quote.reference">
              <dt>Uw referentie</dt>
              <dd>{{ quote.reference }}</dd>
            </template>
          </dl>
        </div>
        <h2 class="qt-doc-title">
          Offerte
        </h2>
        <p
          v-if="quote.title"
          class="qt-doc-subtitle"
        >
          {{ quote.title }}
        </p>
        <p
          v-if="quote.intro"
          class="qt-pre"
        >
          {{ quote.intro }}
        </p>

        <p
          v-if="designLine"
          class="qt-doc-design"
        >
          <strong>Ontwerp{{ quote.plan?.title ? ` ${quote.plan.title}` : '' }}:</strong> {{ designLine }}
        </p>
        <PlanDrawing
          v-if="quote.plan?.drawing"
          :drawing="quote.plan.drawing"
        />

        <table class="qt-doc-table">
          <thead>
            <tr>
              <th>Omschrijving</th>
              <th class="qt-num">
                Aantal
              </th>
              <th>Eenh.</th>
              <th class="qt-num">
                Prijs
              </th>
              <template v-if="showLineDiscount">
                <th class="qt-num">
                  Korting
                </th>
                <th class="qt-num">
                  Netto
                </th>
              </template>
              <th class="qt-num">
                Btw
              </th>
              <th class="qt-num">
                Totaal
              </th>
            </tr>
          </thead>
          <tbody
            v-for="group in groups"
            :key="group.section"
          >
            <tr class="qt-doc-section">
              <td>{{ group.label }}</td>
              <td
                v-for="empty in showLineDiscount ? 7 : 5"
                :key="empty"
              />
            </tr>
            <tr
              v-for="line in group.lines"
              :key="line.key"
              :class="{ 'qt-doc-optional': line.optional && !selected.includes(line.key) }"
            >
              <td>
                <label
                  v-if="line.optional"
                  class="qt-doc-option"
                >
                  <span class="qt-doc-tag">Optie</span>
                  <input
                    type="checkbox"
                    :checked="selected.includes(line.key)"
                    :disabled="!quote.can_respond"
                    @change="toggle(line.key, ($event.target as HTMLInputElement).checked)"
                  >
                  {{ line.description }}
                </label>
                <template v-else>
                  {{ line.description }}
                </template>
                <span
                  v-for="content in line.contents"
                  :key="contentText(content)"
                  class="qt-doc-content"
                >{{ contentText(content) }}</span>
              </td>
              <td class="qt-num">
                {{ formatQuantity(line.quantity) }}
              </td>
              <td>{{ line.unit ?? '' }}</td>
              <td class="qt-num">
                {{ (showPrices || line.optional) && line.unit_price_cents !== null ? formatCents(line.unit_price_cents) : '' }}
              </td>
              <template v-if="showLineDiscount">
                <td class="qt-num">
                  {{ lineDiscountText(line) }}
                </td>
                <td class="qt-num">
                  {{ line.net_unit_price_cents !== null && line.net_unit_price_cents !== undefined ? formatCents(line.net_unit_price_cents) : '' }}
                </td>
              </template>
              <td class="qt-num">
                {{ showPrices || line.optional ? `${line.vat_rate}%` : '' }}
              </td>
              <td class="qt-num">
                {{ line.amount_cents !== null ? formatCents(line.amount_cents) : '' }}
              </td>
            </tr>
            <tr
              v-if="group.total !== null"
              class="qt-doc-subtotal"
            >
              <td>Totaal {{ group.label.toLowerCase() }}</td>
              <td
                v-for="empty in showLineDiscount ? 6 : 4"
                :key="empty"
              />
              <td class="qt-num">
                {{ formatCents(group.total) }}
              </td>
            </tr>
          </tbody>
        </table>
        <p
          v-if="quote.lines.some((line) => line.optional)"
          class="qt-doc-note"
        >
          Regels met <strong>Optie</strong> kiest u zelf: vink ze aan om ze mee te nemen; het totaal past zich aan.
        </p>

        <dl
          v-if="totals"
          class="qt-doc-totals"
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
            <dt>Btw {{ row.rate }}%</dt>
            <dd>{{ formatCents(row.vat_cents) }}</dd>
          </template>
          <dt class="qt-doc-grand">
            Totaal incl. btw
          </dt>
          <dd class="qt-doc-grand">
            {{ formatCents(totals.total_cents) }}
          </dd>
          <template v-if="totals.deposit_amount_cents > 0">
            <dt>Aanbetaling (incl. btw)</dt>
            <dd>{{ formatCents(totals.deposit_amount_cents) }}</dd>
          </template>
        </dl>
        <p
          v-if="quote.vat_reverse_charge"
          class="qt-doc-note"
        >
          Btw verlegd.
        </p>

        <section v-if="quote.terms">
          <h3 class="qt-doc-heading">
            Voorwaarden
          </h3>
          <p class="qt-pre">
            {{ quote.terms }}
          </p>
        </section>
        <p v-if="quote.terms_file">
          Op deze offerte zijn de
          <button
            type="button"
            class="qt-textlink qt-textlink--inline"
            @click="openTerms"
          >
            algemene voorwaarden
          </button>
          van {{ quote.company.name }} van toepassing.
        </p>
        <h3 class="qt-doc-heading">
          Voor akkoord
        </h3>
        <div class="qt-doc-sign">
          <span>Naam en datum</span>
          <span>Handtekening</span>
        </div>
        <footer class="qt-doc-foot">
          {{ quote.company.name }}
        </footer>
      </article>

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
          <p>
            <template v-if="previewFailed">
              Het totaal met deze keuze kon niet worden berekend.
              <UiButton
                variant="ghost"
                @click="refreshPreview"
              >
                Opnieuw proberen
              </UiButton>
            </template>
            <template v-else-if="outdated">
              Totaal berekenen…
            </template>
            <template v-else>
              Totaal: <strong class="qt-accent">{{ formatCents(totals?.total_cents ?? quote.total_cents) }}</strong> incl. btw
            </template>
          </p>
          <UiField
            v-slot="{ id, describedBy }"
            label="Uw naam"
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
            {{ quote.terms_file ? 'Ik ga akkoord met deze offerte en met de algemene voorwaarden.' : 'Ik ga akkoord met deze offerte en de voorwaarden.' }}
          </label>
          <button
            v-if="quote.terms_file"
            type="button"
            class="qt-textlink"
            @click="openTerms"
          >
            Algemene voorwaarden openen (PDF)
          </button>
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
          <UiAlert
            v-if="answerError?.answer === 'akkoord'"
            tone="error"
          >
            {{ answerError.text }}
          </UiAlert>
          <div class="qt-actions">
            <UiButton
              variant="primary"
              :busy="busy"
              :disabled="outdated"
              @click="respond('akkoord')"
            >
              Akkoord geven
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
            <UiAlert
              v-if="answerError?.answer === 'afgewezen'"
              tone="error"
            >
              {{ answerError.text }}
            </UiAlert>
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
