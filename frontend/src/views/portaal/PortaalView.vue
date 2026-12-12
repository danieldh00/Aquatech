<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchPortalMeldingen, fetchPortalSeason, meldingMoment, meldingTone, setPortalSeason, type MeldingSummary, type PortalSeason } from '@/api/meldingen'
import {
  checkPortalInvoice,
  downloadPortalInvoice,
  fetchPortalPayable,
  fetchPortal,
  INVOICE_STATUS_LABELS,
  PLAN_STATUS_LABELS,
  PORTAL_APPOINTMENT_LABELS,
  payPortalInvoice,
  QUOTE_STATUS_LABELS,
  type PortalOverview,
} from '@/api/portal'
import { appointmentTone, workOrderDate } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

import './portaal.css'

/**
 * Mijn portaal (ADR 0083): the start of a customer with an account. Appointments and work orders first (that is what
 * the customer acts on), then quotes that wait for an answer, invoices as PDF, plans and how to reach the company.
 */
const route = useRoute()
const router = useRouter()
const overview = ref<PortalOverview | null>(null)
const loadError = ref<string | null>(null)
const downloadError = ref<string | null>(null)
const payable = ref<Set<string>>(new Set())
const paying = ref<string | null>(null)
const payNotice = ref<{ tone: 'success' | 'info'; text: string } | null>(null)
const meldingen = ref<MeldingSummary[] | null>(null)
const season = ref<PortalSeason | null>(null)
const seasonBusy = ref(false)

onMounted(async () => {
  const returned = typeof route.query.betaald === 'string' ? route.query.betaald : null
  // The overview, the payable invoices and the meldingen load at the same time; the extra two are optional parts.
  const extras = Promise.allSettled([
    fetchPortalPayable().then((result) => {
      if (result.online) payable.value = new Set(result.invoices.filter((item) => item.payable).map((item) => item.id))
    }),
    fetchPortalMeldingen().then((result) => { meldingen.value = result.items }),
    fetchPortalSeason().then((result) => { season.value = result }),
  ])
  try {
    if (returned !== null) await afterPayment(returned)
    overview.value = await fetchPortal()
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404
      ? 'Uw account is nog niet aan een klantkaart gekoppeld. Neem contact met ons op.'
      : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
  await extras
})

/** Back from the payment page: ask the server for the outcome and drop `?betaald=` from the address. */
async function afterPayment(id: string): Promise<void> {
  try {
    const result = await checkPortalInvoice(id)
    payNotice.value = result.status === 'betaald'
      ? { tone: 'success', text: 'Dank u wel, de betaling is ontvangen.' }
      : { tone: 'info', text: 'De betaling is nog niet afgerond. Lukte het niet, probeer het dan opnieuw.' }
  } catch {
    payNotice.value = { tone: 'info', text: 'De betaling wordt nog verwerkt.' }
  }
  await router.replace({ name: 'portal' })
}

/** Starts the online payment of an invoice and goes to the payment page. */
async function pay(id: string): Promise<void> {
  downloadError.value = null
  paying.value = id
  try {
    const started = await payPortalInvoice(id)
    if (started.checkout_url !== null) {
      window.location.assign(started.checkout_url)
      return
    }
    if (started.paid) payNotice.value = { tone: 'success', text: 'Deze factuur is al betaald.' }
  } catch (error) {
    downloadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
  paying.value = null
}

/** Turns the seizoensherinneringen by mail on or off for this account. */
async function toggleSeason(on: boolean): Promise<void> {
  seasonBusy.value = true
  try {
    season.value = await setPortalSeason(on)
  } catch (error) {
    downloadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
  seasonBusy.value = false
}

/** Downloads the PDF of an invoice. */
async function invoicePdf(id: string): Promise<void> {
  downloadError.value = null
  try {
    const file = await downloadPortalInvoice(id)
    saveFile(file.blob, file.filename)
  } catch (error) {
    downloadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

/** The moment of a work order in words: date and time, or "nog niet ingepland". */
function momentOf(item: { planned_date: string | null; start_time: string | null; end_time: string | null }): string {
  if (item.planned_date === null) return 'Nog niet ingepland'
  const time = item.start_time ? ` · ${item.start_time}${item.end_time ? `-${item.end_time}` : ''}` : ''
  return `${workOrderDate(item.planned_date)}${time}`
}
</script>

<template>
  <UiPageHeader
    title="Mijn portaal"
    :subtitle="overview ? `Welkom, ${overview.customer.name}.` : undefined"
  />

  <div class="pt-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p v-else-if="overview === null">
      Laden…
    </p>
    <template v-else>
      <UiAlert
        v-if="payNotice"
        :tone="payNotice.tone"
      >
        {{ payNotice.text }}
      </UiAlert>
      <UiAlert
        v-if="downloadError"
        tone="error"
      >
        {{ downloadError }}
      </UiAlert>
      <div class="pt-grid">
        <UiCard title="Afspraken en werk">
          <ul
            v-if="overview.work_orders.length > 0"
            class="pt-list"
          >
            <li
              v-for="item in overview.work_orders"
              :key="item.id"
              class="pt-row"
            >
              <RouterLink
                :to="{ name: 'portal-workorder', params: { id: item.id } }"
                class="pt-name"
              >
                {{ item.number }} · {{ item.title || 'Werkzaamheden' }}
              </RouterLink>
              <UiPill :tone="item.status === 'gereed' ? 'success' : (item.appointment_state === 'wacht' ? 'warning' : appointmentTone(item.appointment_state))">
                {{ item.status === 'gereed' || item.status === 'geannuleerd' ? item.status_label : (PORTAL_APPOINTMENT_LABELS[item.appointment_state] ?? item.status_label) }}
              </UiPill>
              <span class="pt-sub">{{ momentOf(item) }}</span>
            </li>
          </ul>
          <p
            v-else
            class="pt-empty"
          >
            Er staan geen werkzaamheden voor u gepland.
          </p>
        </UiCard>

        <UiCard title="Offertes">
          <ul
            v-if="overview.quotes.length > 0"
            class="pt-list"
          >
            <li
              v-for="quote in overview.quotes"
              :key="quote.id"
              class="pt-row"
            >
              <RouterLink
                :to="{ name: 'portal-quote', params: { id: quote.id } }"
                class="pt-name"
              >
                {{ quote.number }} · {{ quote.title || 'Offerte' }}
              </RouterLink>
              <UiPill :tone="quote.open ? 'warning' : quote.status === 'akkoord' ? 'success' : 'neutral'">
                {{ quote.open ? 'Wacht op uw reactie' : (QUOTE_STATUS_LABELS[quote.status] ?? quote.status) }}
              </UiPill>
              <span class="pt-sub">{{ workOrderDate(quote.quote_date) }} · {{ formatCents(quote.total_cents) }}</span>
            </li>
          </ul>
          <p
            v-else
            class="pt-empty"
          >
            Nog geen offertes.
          </p>
        </UiCard>

        <UiCard title="Facturen">
          <ul
            v-if="overview.invoices.length > 0"
            class="pt-list"
          >
            <li
              v-for="invoice in overview.invoices"
              :key="invoice.id"
              class="pt-row"
            >
              <span class="pt-name">{{ invoice.kind === 'credit' ? 'Creditfactuur' : 'Factuur' }} {{ invoice.number }}</span>
              <UiPill :tone="invoice.status === 'betaald' ? 'success' : 'warning'">
                {{ INVOICE_STATUS_LABELS[invoice.status] ?? invoice.status }}
              </UiPill>
              <span class="pt-sub">{{ workOrderDate(invoice.invoice_date) }} · {{ formatCents(invoice.total_cents) }}<template v-if="invoice.status !== 'betaald'"> · te betalen vóór {{ workOrderDate(invoice.due_date) }}</template></span>
              <div class="pt-actions">
                <UiButton
                  v-if="payable.has(invoice.id)"
                  variant="primary"
                  :busy="paying === invoice.id"
                  @click="pay(invoice.id)"
                >
                  Betaal {{ invoice.number }}
                </UiButton>
                <UiButton
                  variant="secondary"
                  @click="invoicePdf(invoice.id)"
                >
                  PDF {{ invoice.number }}
                </UiButton>
              </div>
            </li>
          </ul>
          <p
            v-else
            class="pt-empty"
          >
            Nog geen facturen.
          </p>
        </UiCard>

        <UiCard
          v-if="season !== null && season.reminders.length > 0"
          title="Seizoensonderhoud"
        >
          <ul class="pt-list">
            <li
              v-for="reminder in season.reminders"
              :key="reminder.key"
              class="pt-row"
            >
              <span class="pt-name">{{ reminder.title }}</span>
              <RouterLink
                :to="{ name: 'portal-melding-new', query: { herinnering: reminder.key } }"
                class="pt-link"
              >
                Afspraak aanvragen
              </RouterLink>
              <span
                v-if="reminder.text"
                class="pt-sub"
              >{{ reminder.text }}</span>
            </li>
          </ul>
          <label class="pt-check">
            <input
              type="checkbox"
              :checked="season.subscribed"
              :disabled="seasonBusy"
              @change="toggleSeason(($event.target as HTMLInputElement).checked)"
            >
            <span>Stuur mij deze herinneringen ook per e-mail</span>
          </label>
        </UiCard>

        <UiCard
          v-if="meldingen !== null"
          title="Meldingen"
        >
          <template #actions>
            <UiButton
              variant="primary"
              @click="router.push({ name: 'portal-melding-new' })"
            >
              Nieuwe melding
            </UiButton>
          </template>
          <ul
            v-if="meldingen.length > 0"
            class="pt-list"
          >
            <li
              v-for="item in meldingen.slice(0, 10)"
              :key="item.id"
              class="pt-row"
            >
              <RouterLink
                :to="{ name: 'portal-melding', params: { id: item.id } }"
                class="pt-name"
              >
                {{ item.number }} · {{ item.subject }}
              </RouterLink>
              <UiPill :tone="meldingTone(item.status)">
                {{ item.status_label }}
              </UiPill>
              <span class="pt-sub">{{ item.kind_label }}<template v-if="item.created_at"> · {{ meldingMoment(item.created_at) }}</template></span>
            </li>
          </ul>
          <p
            v-else
            class="pt-empty"
          >
            Storing, onderhoud of een vraag? Maak een melding, met foto's als dat helpt.
          </p>
        </UiCard>

        <UiCard
          v-if="overview.plans.length > 0"
          title="Plannen"
        >
          <ul class="pt-list">
            <li
              v-for="plan in overview.plans"
              :key="plan.id"
              class="pt-row"
            >
              <span class="pt-name">{{ plan.title || 'Plan' }}</span>
              <UiPill>{{ PLAN_STATUS_LABELS[plan.review_status] ?? plan.review_status }}</UiPill>
            </li>
          </ul>
        </UiCard>

        <UiCard title="Contact">
          <p class="pt-name">
            {{ overview.contact.company_name }}
          </p>
          <span
            v-if="overview.contact.address"
            class="pt-sub"
          >{{ overview.contact.address }}</span>
          <span
            v-if="overview.contact.phone"
            class="pt-sub"
          ><a :href="`tel:${overview.contact.phone}`">{{ overview.contact.phone }}</a></span>
          <span
            v-if="overview.contact.email"
            class="pt-sub"
          ><a :href="`mailto:${overview.contact.email}`">{{ overview.contact.email }}</a></span>
        </UiCard>
      </div>
    </template>
  </div>
</template>
