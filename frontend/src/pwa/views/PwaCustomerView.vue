<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { fetchCustomerNotes, handleCustomerNote, type CustomerNote } from '@/api/customerNotes'
import { ApiError } from '@/api/errors'
import { fetchCustomer, momentLabel, type CustomerCard } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { can, moduleOn } from '@/session'
import { formatCents } from '@/utils/money'

import { shortDayLabel } from '../dates'
import { usePwaActions } from '../in-pwa'
import PwaMaybeLink from '../PwaMaybeLink.vue'
import { screenAllowed } from '../pwa-screens'

/*
 * One customer in the mobile app (Melding: TAK-0036): contact details with call, mail and route, and the customer's
 * open work orders, quotes and invoices (each only with its own right, as the API gives them). Changing a customer
 * stays on the pc. With the part Snelle offerte the action bar starts a quote for this customer. With the part
 * Klantnotities (Melding: TAK-0343) a card shows the notes about the customer, a banner the open ones, and Notitie
 * writes a new one.
 */
const props = defineProps<{ id: string }>()

const allowed = computed(() => screenAllowed('/klanten', can, moduleOn))
const card = ref<CustomerCard | null>(null)
const failure = ref('')
const router = useRouter()
const notes = ref<CustomerNote[]>([])
const notesOn = computed(() => moduleOn('pwa-klantnotities') && can('klanten.inzien'))
const openNotes = computed(() => notes.value.filter((note) => note.status === 'nieuw'))
const noteFailure = ref('')
const customer = computed(() => card.value?.customer ?? null)
const mapsUrl = computed(() => (customer.value?.address ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(customer.value.address)}` : ''))
const openWork = computed(() => (card.value?.work_orders ?? []).filter((order) => order.status !== 'gereed' && order.status !== 'geannuleerd'))
const workOpens = computed(() => screenAllowed('/werkbonnen', can, moduleOn))
const openInvoices = computed(() => (card.value?.invoices ?? []).filter((invoice) => invoice.status === 'definitief'))

async function handle(note: CustomerNote): Promise<void> {
  noteFailure.value = ''
  try {
    const done = await handleCustomerNote(note.id)
    notes.value = notes.value.map((item) => (item.id === done.id ? done : item))
  } catch (error) {
    noteFailure.value = error instanceof ApiError ? error.userMessage : 'Afhandelen is niet gelukt.'
  }
}

usePwaActions(() => {
  const actions = []
  const found = customer.value
  if (found?.phone) actions.push({ label: 'Bellen', run: () => { window.location.href = `tel:${found.phone ?? ''}` } })
  if (found?.email) actions.push({ label: 'Mailen', run: () => { window.location.href = `mailto:${found.email ?? ''}` } })
  if (mapsUrl.value !== '') actions.push({ label: 'Route', run: () => { window.open(mapsUrl.value, '_blank', 'noopener') } })
  if (found !== null && screenAllowed('/offerte', can, moduleOn)) actions.push({ label: 'Offerte', primary: true, to: { path: '/offerte', query: { klant: found.id, naam: found.company_name ?? found.name } } })
  return actions
})

onMounted(async () => {
  if (!allowed.value) return
  try {
    card.value = await fetchCustomer(props.id)
    if (notesOn.value) notes.value = await fetchCustomerNotes(props.id).catch(() => [])
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'De klant kon niet worden geladen.'
  }
})
</script>

<template>
  <div class="pwa-page">
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot klanten in de mobiele app.
    </UiAlert>
    <UiAlert
      v-else-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <p
      v-else-if="customer === null"
      aria-busy="true"
    >
      Laden…
    </p>
    <template v-else>
      <div>
        <h1 class="pwa-title">
          {{ customer.company_name || customer.name }}
        </h1>
        <p class="pwa-muted">
          {{ customer.company_name ? `${customer.name} · ` : '' }}{{ customer.customer_group === 'zakelijk' ? 'Zakelijk' : 'Particulier' }}
        </p>
      </div>
      <UiAlert
        v-if="openNotes.length > 0"
        tone="warning"
      >
        <strong>{{ openNotes.length }} open klantnotitie{{ openNotes.length === 1 ? '' : 's' }}</strong>
      </UiAlert>
      <UiCard title="Contact">
        <dl class="pwa-details">
          <template v-if="customer.phone">
            <dt>Telefoon</dt>
            <dd><a :href="`tel:${customer.phone}`">{{ customer.phone }}</a></dd>
          </template>
          <template v-if="customer.email">
            <dt>E-mail</dt>
            <dd><a :href="`mailto:${customer.email}`">{{ customer.email }}</a></dd>
          </template>
          <template v-if="customer.address">
            <dt>Adres</dt>
            <dd>
              <a
                :href="mapsUrl"
                target="_blank"
                rel="noopener"
              >{{ customer.address }}</a>
            </dd>
          </template>
        </dl>
      </UiCard>
      <UiCard
        v-if="notesOn"
        title="Klantnotities"
      >
        <UiButton
v-if="can('klanten.bewerken')"
          variant="primary"
          @click="router.push({ name: 'pwa-customer-note', params: { id } })"
        >
          Notitie
        </UiButton>
        <UiAlert
          v-if="noteFailure"
          tone="error"
        >
          {{ noteFailure }}
        </UiAlert>
        <ul
          v-if="notes.length > 0"
          class="pwa-items"
        >
          <li
            v-for="note in notes"
            :key="note.id"
            class="pwa-item"
          >
            <span class="pwa-item-main">
              <strong class="note-text">{{ note.kind_label }}: {{ note.body }}</strong>
              <span class="pwa-muted">{{ momentLabel(note.created_at) }} · {{ note.author_name ?? 'onbekend' }}<template v-if="note.for_name"> → {{ note.for_name }}</template></span>
            </span>
            <span class="pwa-item-side">
              <UiPill :tone="note.status === 'nieuw' ? 'warning' : 'neutral'">{{ note.status_label }}</UiPill>
              <UiButton
                v-if="note.status === 'nieuw' && can('klanten.bewerken')"
                @click="handle(note)"
              >
                Afhandelen
              </UiButton>
            </span>
          </li>
        </ul>
      </UiCard>
      <UiCard
        v-if="openWork.length > 0"
        title="Openstaande werkorders"
      >
        <ul class="pwa-items">
          <li
            v-for="order in openWork"
            :key="order.id"
          >
            <PwaMaybeLink
              class="pwa-item"
              :to="workOpens ? `/werkbonnen/${order.id}` : null"
            >
              <span class="pwa-item-main">
                <strong>{{ order.title }}</strong>
                <span class="pwa-muted">{{ order.number }}</span>
              </span>
              <span class="pwa-item-side">
                <UiPill>{{ order.status_label }}</UiPill>
                <span
                  v-if="order.planned_date"
                  class="pwa-muted"
                >{{ shortDayLabel(order.planned_date) }}</span>
              </span>
            </PwaMaybeLink>
          </li>
        </ul>
      </UiCard>
      <UiCard
        v-if="(card?.quotes ?? []).length > 0"
        title="Offertes"
      >
        <ul class="pwa-items">
          <li
            v-for="quote in card?.quotes ?? []"
            :key="quote.id"
            class="pwa-item"
          >
            <span class="pwa-item-main">
              <strong>{{ quote.title || quote.number }}</strong>
              <span class="pwa-muted">{{ quote.number }}</span>
            </span>
            <span class="pwa-item-side">
              <UiPill>{{ quote.status_label }}</UiPill>
              <span>{{ formatCents(quote.total_cents) }}</span>
            </span>
          </li>
        </ul>
      </UiCard>
      <UiCard
        v-if="openInvoices.length > 0"
        title="Openstaande facturen"
      >
        <ul class="pwa-items">
          <li
            v-for="invoice in openInvoices"
            :key="invoice.id"
            class="pwa-item"
          >
            <span class="pwa-item-main">
              <strong>{{ invoice.number }}</strong>
              <span
                v-if="invoice.due_date"
                class="pwa-muted"
              >Vervalt {{ shortDayLabel(invoice.due_date) }}</span>
            </span>
            <span class="pwa-item-side">{{ formatCents(invoice.total_cents) }}</span>
          </li>
        </ul>
      </UiCard>
    </template>
  </div>
</template>

<style scoped>
.note-text {
  overflow-wrap: anywhere;
}

.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-details {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 8px 16px;
  margin: 0;
}

.pwa-details dt {
  color: var(--color-text-muted);
}

.pwa-details dd {
  margin: 0;
  overflow-wrap: anywhere;
}

.pwa-details a {
  display: inline-block;
  min-height: 24px;
}
</style>
