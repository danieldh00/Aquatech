<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchPortalMeldingen, fetchPortalSeason, setPortalSeason, type MeldingSummary, type PortalSeason } from '@/api/meldingen'
import {
  checkPortalInvoice,
  downloadPortalInvoice,
  fetchPortal,
  fetchPortalPayable,
  payPortalInvoice,
  type PortalOverview,
  type PortalPayableInvoices,
} from '@/api/portal'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { moduleOn } from '@/session'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

import { APPOINTMENT_STATE, longDay, mediumMoment, plannedMoment, REQUEST_KIND, REQUEST_STATUS, requestTone, stateTone, workTone } from './portal-format'
import PortalDossier from './PortalDossier.vue'
import PortalLocation from './PortalLocation.vue'
import PortalMeldingDetail from './PortalMeldingDetail.vue'
import PortalMeldingForm from './PortalMeldingForm.vue'

import './portaal.css'
import { shortDay } from '@/utils/day'

/**
 * Mijn portaal (ADR 0083): the start of a customer with an account, laid out like the old portal: what needs an answer
 * first, then meldingen, work, installations per address, invoices, quotes and plans. A work order, a melding and the
 * form for a new melding open as a window over this page; the address (`#wo=`, `#melding=`, `#melden`) says which, so a
 * link from a mail and the back button of the browser keep working.
 */
const route = useRoute()
const router = useRouter()
const overview = ref<PortalOverview | null>(null)
const loadError = ref<string | null>(null)
const downloadError = ref<string | null>(null)
const payable = ref<PortalPayableInvoices['invoices']>([])
const paying = ref<string | null>(null)
const payNotice = ref<{ tone: 'success' | 'info'; text: string } | null>(null)
const meldingen = ref<MeldingSummary[] | null>(null)
const season = ref<PortalSeason | null>(null)
const seasonBusy = ref(false)
const invoiceSort = ref<{ key: string; direction: 'asc' | 'desc' } | undefined>(undefined)
const quoteSort = ref<{ key: string; direction: 'asc' | 'desc' } | undefined>(undefined)

const workId = computed(() => /^#wo=([\w-]+)$/.exec(route.hash)?.[1] ?? null)
const meldingId = computed(() => /^#melding=([\w-]+)$/.exec(route.hash)?.[1] ?? null)
const seasonKey = computed(() => (typeof route.query.herinnering === 'string' ? route.query.herinnering : null))
const formOpen = computed(() => route.hash === '#melden' || seasonKey.value !== null)
const locationKey = computed(() => /^#locatie=(l-[0-9a-f]+)$/.exec(route.hash)?.[1] ?? null)

/** Loads what the page shows; the extras (invoices that can be paid, meldingen, season) are optional parts. */
async function load(): Promise<void> {
  const extras = Promise.allSettled([
    fetchPortalPayable().then((result) => {
      payable.value = result.online ? result.invoices : result.invoices.map((item) => ({ ...item, payable: false }))
    }),
    fetchPortalMeldingen().then((result) => { meldingen.value = result.items }),
    fetchPortalSeason().then((result) => { season.value = result }),
  ])
  try {
    overview.value = await fetchPortal()
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404
      ? 'Uw account is nog niet aan een klantkaart gekoppeld. Neem contact met ons op.'
      : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
  await extras
}

onMounted(async () => {
  const returned = typeof route.query.betaald === 'string' ? route.query.betaald : null
  if (returned !== null) await afterPayment(returned)
  await load()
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

/** Opens a window over the page by putting its address in the fragment. */
function open(hash: string): void {
  void router.push({ name: 'portal', hash })
}

/** Closes the window: back to the plain page. */
function close(): void {
  void router.push({ name: 'portal' })
}

/** After a window changed something: load the page again. */
function reload(): void {
  void load()
}

/** Opens the work order of the melding from its window. */
function openWork(id: string): void {
  open(`#wo=${id}`)
}

/** The melding was sent: close the form and say so. */
function created(number: string): void {
  payNotice.value = { tone: 'success', text: `Melding ${number} is verstuurd. Wij nemen contact met u op.` }
  close()
  reload()
}

const welcome = computed(() => (overview.value ? `Welkom, ${overview.value.customer.name}` : 'Mijn portaal'))
const waitingWork = computed(() => (overview.value?.work_orders ?? []).filter((item) => item.appointment_state === 'wacht'))
const waitingQuotes = computed(() => (overview.value?.quotes ?? []).filter((item) => item.open))
const requestsOn = computed(() => meldingen.value !== null)
const installations = computed(() => (overview.value?.work_orders ?? [])
  .filter((item) => item.quote_id || item.status === 'gereed')
  .map((item) => ({ id: item.id, title: item.title, address: item.address ?? '' })))
const lastAddress = computed(() => (overview.value?.work_orders ?? []).find((item) => item.address)?.address ?? '')
const empty = computed(() => overview.value !== null
  && overview.value.quotes.length === 0 && overview.value.invoices.length === 0 && overview.value.work_orders.length === 0
  && overview.value.plans.length === 0 && (meldingen.value ?? []).length === 0)

/** The addresses of the customer: one block per address with its installations and meldingen (like the old portal). */
const locations = computed(() => {
  const byKey = new Map<string, { key: string; address: string; installations: number; completed: number; requests: number }>()
  const entry = (key: string, address: string) => {
    const existing = byKey.get(key)
    if (existing) return existing
    const created = { key, address, installations: 0, completed: 0, requests: 0 }
    byKey.set(key, created)
    return created
  }
  for (const item of overview.value?.work_orders ?? []) {
    if (!item.location || item.status === 'geannuleerd') continue
    const location = entry(item.location, item.address ?? '')
    location.installations += 1
    if (item.status === 'gereed') location.completed += 1
  }
  for (const item of meldingen.value ?? []) {
    if (item.location) entry(item.location, item.address ?? '').requests += 1
  }
  return [...byKey.values()]
})

const invoiceRows = computed(() => {
  const rows = (overview.value?.invoices ?? []).map((invoice) => ({ invoice, paid: payable.value.find((item) => item.id === invoice.id) }))
  const sort = invoiceSort.value
  if (sort === undefined) return rows
  const value = (row: (typeof rows)[number]): string | number => {
    if (sort.key === 'total') return row.invoice.total_cents
    if (sort.key === 'date') return row.invoice.invoice_date
    if (sort.key === 'due') return row.invoice.due_date
    if (sort.key === 'status') return row.invoice.status
    return row.invoice.number ?? ''
  }
  return [...rows].sort((left, right) => (value(left) < value(right) ? -1 : value(left) > value(right) ? 1 : 0) * (sort.direction === 'asc' ? 1 : -1))
})

const quoteRows = computed(() => {
  const rows = [...(overview.value?.quotes ?? [])]
  const sort = quoteSort.value
  if (sort === undefined) return rows
  const value = (row: (typeof rows)[number]): string | number => {
    if (sort.key === 'total') return row.total_cents
    if (sort.key === 'date') return row.updated_at ?? row.quote_date
    if (sort.key === 'status') return row.status
    if (sort.key === 'title') return row.title
    return row.number
  }
  return rows.sort((left, right) => (value(left) < value(right) ? -1 : value(left) > value(right) ? 1 : 0) * (sort.direction === 'asc' ? 1 : -1))
})

const QUOTE_LABELS: Record<string, string> = { concept: 'Concept', verzonden: 'Wacht op uw reactie', akkoord: 'Akkoord', afgewezen: 'Afgewezen', verlopen: 'Verlopen' }

/** The status label and tone of an invoice row. */
function invoiceStatus(row: (typeof invoiceRows.value)[number]): { text: string; tone: 'success' | 'warning' | 'danger' } {
  const state = row.paid
  if (state?.credited && row.invoice.status !== 'betaald') return { text: 'Gecrediteerd', tone: 'success' }
  if (state?.overdue) return { text: 'Verlopen', tone: 'danger' }
  return row.invoice.status === 'betaald' ? { text: 'Betaald', tone: 'success' } : { text: 'Open', tone: 'warning' }
}
</script>

<template>
  <div class="pt-page">
    <section class="pt-intro">
      <h1>{{ welcome }}</h1>
      <p class="pt-muted">
        Alles over uw tuinberegening op één plek: offertes, afspraken, de voortgang van de aanleg en het opleverdossier.
      </p>
    </section>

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
      <UiAlert
        v-if="empty"
        tone="info"
      >
        Er staat nog niets voor u klaar. Zodra wij een offerte voor u hebben opgesteld of werkzaamheden hebben ingepland, ziet u die hier.
      </UiAlert>

      <section v-if="moduleOn('seizoensherinneringen') && season !== null">
        <h2>Seizoensonderhoud</h2>
        <div class="pt-cards">
          <div
            v-for="reminder in season.reminders"
            :key="reminder.key"
            class="pt-card pt-card--season"
          >
            <h3>{{ reminder.title }}</h3>
            <div>{{ reminder.text }}</div>
            <div
              v-if="requestsOn"
              class="pt-actions pt-actions--auto"
            >
              <RouterLink
                class="pt-linkbtn pt-linkbtn--primary"
                :to="{ name: 'portal', query: { herinnering: reminder.key } }"
              >
                Afspraak aanvragen
              </RouterLink>
            </div>
          </div>
        </div>
        <label class="pt-chk pt-season-mail"><input
          type="checkbox"
          :checked="season.subscribed"
          :disabled="seasonBusy"
          @change="toggleSeason(($event.target as HTMLInputElement).checked)"
        > Stuur mij deze herinneringen ook per e-mail</label>
      </section>

      <section v-if="waitingQuotes.length > 0 || waitingWork.length > 0">
        <h2>Actie nodig</h2>
        <div class="pt-cards">
          <div
            v-for="quote in waitingQuotes"
            :key="quote.id"
            class="pt-card pt-card--todo"
          >
            <h3>Offerte {{ quote.number }}</h3>
            <div>{{ quote.title }}</div>
            <div class="pt-meta">
              {{ formatCents(quote.total_cents) }} incl. btw<template v-if="quote.valid_until">
                · geldig tot {{ longDay(quote.valid_until) }}
              </template>
            </div>
            <div class="pt-actions pt-actions--auto">
              <RouterLink
                class="pt-linkbtn pt-linkbtn--primary"
                :to="{ name: 'portal-quote', params: { id: quote.id } }"
              >
                Bekijken en beantwoorden
              </RouterLink>
            </div>
          </div>
          <div
            v-for="item in waitingWork"
            :key="item.id"
            class="pt-card pt-card--todo"
          >
            <h3>Afspraak bevestigen</h3>
            <div>{{ item.title }}</div>
            <div class="pt-meta pt-when">
              {{ plannedMoment(item) }}
            </div>
            <div class="pt-actions pt-actions--auto">
              <UiButton
                variant="primary"
                @click="open(`#wo=${item.id}`)"
              >
                Bekijken en bevestigen
              </UiButton>
            </div>
          </div>
        </div>
      </section>

      <section v-if="requestsOn">
        <h2>Storingen en onderhoud</h2>
        <div class="pt-req-intro">
          <p class="pt-muted">
            Werkt er iets niet, of wilt u onderhoud laten uitvoeren? Meld het hier, eventueel met foto's. Wij nemen contact met u op.
          </p>
          <UiButton
            variant="primary"
            @click="open('#melden')"
          >
            Storing of onderhoud melden
          </UiButton>
        </div>
        <div class="pt-cards">
          <div
            v-for="item in meldingen ?? []"
            :key="item.id"
            class="pt-card"
          >
            <h3>{{ item.subject }}</h3>
            <div class="pt-pills">
              <UiPill :tone="requestTone(item.status)">
                {{ REQUEST_STATUS[item.status] ?? item.status }}
              </UiPill>
              <UiPill
                v-if="item.urgent"
                tone="danger"
              >
                Spoed
              </UiPill>
            </div>
            <div class="pt-meta">
              {{ REQUEST_KIND[item.kind] ?? item.kind }} · {{ item.number }} · gemeld {{ mediumMoment(item.created_at) }}<template v-if="item.photo_count">
                · {{ item.photo_count }} foto{{ item.photo_count > 1 ? "'s" : '' }}
              </template>
            </div>
            <div
              v-if="item.work_order_id"
              class="pt-meta"
            >
              <template v-if="item.work_order_planned_date">
                Ingepland op <span class="pt-when">{{ longDay(item.work_order_planned_date) }}</span>
              </template>
              <template v-else>
                Wij plannen de werkzaamheden in
              </template>
            </div>
            <div
              v-if="item.reply"
              class="pt-meta"
            >
              Onze reactie: {{ item.reply.length > 140 ? `${item.reply.slice(0, 140)}…` : item.reply }}
            </div>
            <div class="pt-actions pt-actions--auto">
              <UiButton @click="open(`#melding=${item.id}`)">
                Details
              </UiButton>
            </div>
          </div>
        </div>
      </section>

      <section v-if="overview.work_orders.length > 0">
        <h2>Afspraken en werkzaamheden</h2>
        <div class="pt-cards">
          <div
            v-for="item in overview.work_orders"
            :key="item.id"
            class="pt-card"
          >
            <h3>{{ item.title }}</h3>
            <div class="pt-pills">
              <UiPill :tone="workTone(item.status)">
                {{ item.status_label }}
              </UiPill>
              <UiPill
                v-if="APPOINTMENT_STATE[item.appointment_state]"
                :tone="stateTone(item.appointment_state)"
              >
                {{ APPOINTMENT_STATE[item.appointment_state] }}
              </UiPill>
            </div>
            <div class="pt-meta">
              <span
                v-if="item.planned_date"
                class="pt-when"
              >{{ plannedMoment(item) }}</span><template v-else>
                Nog niet ingepland
              </template><template v-if="item.installer">
                · monteur {{ item.installer }}
              </template>
            </div>
            <div
              v-if="item.address"
              class="pt-meta"
            >
              {{ item.address }}
            </div>
            <div
              v-if="item.status === 'gereed'"
              class="pt-meta"
            >
              Opgeleverd<template v-if="item.completed_on">
                op {{ longDay(item.completed_on) }}
              </template>
            </div>
            <template v-else-if="item.progress && item.progress.steps > 0">
              <progress
                class="pt-bar"
                :value="item.progress.done"
                :max="item.progress.steps"
                :aria-label="`${item.progress.done} van ${item.progress.steps} stappen klaar`"
              />
              <div class="pt-meta">
                {{ item.progress.done }} van {{ item.progress.steps }} stappen klaar
              </div>
            </template>
            <div class="pt-actions pt-actions--auto">
              <UiButton
                :variant="item.appointment_state === 'wacht' ? 'primary' : 'secondary'"
                @click="open(`#wo=${item.id}`)"
              >
                {{ item.status === 'gereed' ? 'Opleverdossier' : 'Details' }}
              </UiButton>
            </div>
          </div>
        </div>
      </section>

      <section v-if="moduleOn('installatiedossier') && locations.length > 0">
        <h2>Mijn installaties per adres</h2>
        <div class="pt-cards">
          <div
            v-for="location in locations"
            :key="location.key"
            class="pt-card"
          >
            <h3>{{ location.address }}</h3>
            <div class="pt-meta">
              <template v-if="location.installations">
                {{ location.completed }} van {{ location.installations }} installaties opgeleverd
              </template>
              <template v-else>
                Nog geen installatie
              </template><template v-if="location.requests">
                · {{ location.requests }} melding{{ location.requests === 1 ? '' : 'en' }}
              </template>
            </div>
            <div class="pt-actions pt-actions--auto">
              <UiButton @click="open(`#locatie=${location.key}`)">
                Installatiedossier
              </UiButton>
            </div>
          </div>
        </div>
      </section>

      <section v-if="overview.invoices.length > 0">
        <h2>Facturen</h2>
        <UiTable
          v-model:sort="invoiceSort"
          :columns="[
            { key: 'number', label: 'Nummer', sortable: true },
            { key: 'date', label: 'Datum', sortable: true },
            { key: 'due', label: 'Vervaldatum', sortable: true },
            { key: 'status', label: 'Status', sortable: true },
            { key: 'total', label: 'Totaal incl. btw', align: 'right', sortable: true },
            { key: 'actions', label: '' },
          ]"
          :rows="invoiceRows"
          :row-key="(row) => row.invoice.id"
        >
          <template #cell-number="{ row }">
            <b>{{ row.invoice.number }}</b>
          </template>
          <template #cell-date="{ row }">
            {{ row.invoice.invoice_date ? shortDay(row.invoice.invoice_date) : '' }}
          </template>
          <template #cell-due="{ row }">
            {{ row.invoice.due_date ? shortDay(row.invoice.due_date) : '' }}
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="invoiceStatus(row).tone">
              {{ invoiceStatus(row).text }}
            </UiPill><template v-if="row.paid?.paid_at">
              {{ ' ' }}<span class="pt-muted">{{ mediumMoment(row.paid.paid_at) }}</span>
            </template>
          </template>
          <template #cell-total="{ row }">
            {{ formatCents(row.invoice.total_cents) }}<template v-if="row.paid && row.paid.outstanding_cents > 0 && row.paid.outstanding_cents < row.invoice.total_cents">
              <br><small>nog te betalen {{ formatCents(row.paid.outstanding_cents) }}</small>
            </template>
          </template>
          <template #cell-actions="{ row }">
            <UiButton
              class="pt-small"
              @click="invoicePdf(row.invoice.id)"
            >
              PDF
            </UiButton>
            <UiButton
              v-if="row.paid?.payable"
              class="pt-small"
              variant="primary"
              :busy="paying === row.invoice.id"
              @click="pay(row.invoice.id)"
            >
              Nu betalen
            </UiButton>
          </template>
        </UiTable>
      </section>

      <section v-if="overview.quotes.length > 0">
        <h2>Offertes</h2>
        <UiTable
          v-model:sort="quoteSort"
          :columns="[
            { key: 'number', label: 'Nummer', sortable: true },
            { key: 'title', label: 'Omschrijving', sortable: true },
            { key: 'status', label: 'Status', sortable: true },
            { key: 'total', label: 'Totaal incl. btw', align: 'right', sortable: true },
            { key: 'date', label: 'Datum', sortable: true },
            { key: 'actions', label: '' },
          ]"
          :rows="quoteRows"
          :row-key="(row) => row.id"
        >
          <template #cell-number="{ row }">
            <b>{{ row.number }}</b>
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="row.status === 'akkoord' ? 'success' : row.status === 'afgewezen' ? 'danger' : row.status === 'verzonden' ? 'warning' : 'neutral'">
              {{ QUOTE_LABELS[row.status] ?? row.status }}
            </UiPill>
          </template>
          <template #cell-total="{ row }">
            {{ formatCents(row.total_cents) }}
          </template>
          <template #cell-date="{ row }">
            {{ mediumMoment(row.updated_at ?? row.quote_date) }}
          </template>
          <template #cell-actions="{ row }">
            <RouterLink
              class="pt-linkbtn"
              :to="{ name: 'portal-quote', params: { id: row.id } }"
            >
              Openen
            </RouterLink>
          </template>
        </UiTable>
      </section>

      <section v-if="overview.plans.length > 0">
        <h2>Mijn plannen <RouterLink
          class="pt-h2link"
          :to="{ name: 'plans' }"
        >
          Alle plannen →
        </RouterLink></h2>
        <div class="pt-tiles">
          <a
            v-for="plan in overview.plans.slice(0, 6)"
            :key="plan.id"
            class="pt-tile"
            :href="`/app/beregening/?plan=${plan.id}`"
          >
            <span class="pt-tile__title">{{ plan.title }}</span>
            <span class="pt-tile__desc">{{ plan.address ? `${plan.address} · ` : '' }}{{ plan.summary ? `${plan.summary.areas} vlakken, ${plan.summary.sprinklers} sproeiers · ` : '' }}gewijzigd {{ mediumMoment(plan.updated_at) }}</span>
          </a>
        </div>
      </section>
    </template>

    <PortalDossier
      v-if="workId"
      :id="workId"
      @close="close"
      @changed="reload"
    />
    <PortalLocation
      v-if="locationKey"
      :key="locationKey"
      :location-key="locationKey"
      @close="close"
    />
    <PortalMeldingDetail
      v-if="meldingId"
      :id="meldingId"
      :planned-date="meldingen?.find((item) => item.id === meldingId)?.work_order_planned_date"
      @close="close"
      @changed="reload"
      @open-work="openWork"
    />
    <PortalMeldingForm
      v-if="formOpen && overview"
      :installations="installations"
      :address="lastAddress"
      :phone="''"
      :season-key="seasonKey"
      @close="close"
      @created="created"
    />
  </div>
</template>
