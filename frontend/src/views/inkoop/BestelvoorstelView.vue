<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  approveProposals,
  dismissProposal,
  downloadProposalExport,
  fetchProposal,
  fetchProposals,
  formatDate,
  formatQuantity,
  proposalPreload,
  refreshProposals,
  restoreDismissed,
  type DismissedArticle,
  type Order,
  type OrderLine,
  type Proposal,
} from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

import { backupText } from './order-status'
import PlainSection from './PlainSection.vue'
import { can } from '@/session'

/**
 * Inkoop > Bestelvoorstel: the automatic proposals (one concept per preferred supplier, never ordered without
 * approval) and below them the live proposal of every article under its minimum, also without a supplier.
 * Opening the screen first brings the automatic proposals up to date.
 */

const proposals = ref<Order[]>([])
const dismissed = ref<DismissedArticle[]>([])
const live = ref<Proposal | null>(null)
const loading = ref(true)
const refreshError = ref<string | null>(null)
const loadError = ref<string | null>(null)
const liveError = ref<string | null>(null)
const notice = ref<string | null>(null)
const actionErrors = ref<string[]>([])
const busy = ref(false)

const lineColumns = [
  { key: 'article', label: 'Artikel' },
  { key: 'sku', label: 'Art.nr. leverancier' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'price', label: 'Prijs', right: 'gegevens.inkoopprijzen', align: 'right' as const },
  { key: 'amount', label: 'Bedrag', right: 'gegevens.inkoopprijzen', sortKey: 'amount_cents', align: 'right' as const },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]
const dismissedColumns = [
  { key: 'article', label: 'Artikel' },
  { key: 'at', label: 'Afgewezen op' },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]
const liveColumns = [
  { key: 'article', label: 'Artikel' },
  { key: 'available', label: 'Beschikbaar', align: 'right' as const },
  { key: 'min', label: 'Minimum', align: 'right' as const },
  { key: 'incoming', label: 'Onderweg', align: 'right' as const },
  { key: 'order', label: 'Bestellen', align: 'right' as const },
  { key: 'supplier', label: 'Leverancier' },
  { key: 'amount', label: 'Bedrag', right: 'gegevens.inkoopprijzen', sortKey: 'amount_cents', align: 'right' as const },
]

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

async function loadProposals(): Promise<void> {
  try {
    const result = await fetchProposals()
    proposals.value = result.orders
    dismissed.value = result.dismissed
    loadError.value = null
  } catch (error) {
    loadError.value = errorText(error)
  }
}

async function loadLive(first = false): Promise<void> {
  try {
    live.value = await (first ? proposalPreload.take() : fetchProposal())
    liveError.value = null
  } catch (error) {
    liveError.value = errorText(error)
  }
}

/** Runs an action; afterwards both lists are fresh, because every action changes what is still to order. */
async function act(action: () => Promise<void>): Promise<void> {
  if (busy.value) return
  busy.value = true
  notice.value = null
  actionErrors.value = []
  try {
    await action()
  } catch (error) {
    actionErrors.value = [errorText(error)]
  } finally {
    await Promise.all([loadProposals(), loadLive()])
    busy.value = false
  }
}

function approve(ids: string[]): Promise<void> {
  return act(async () => {
    const result = await approveProposals(ids)
    if (result.placed.length > 0) notice.value = `Besteld: ${result.placed.map((order) => order.number).join(', ')}.`
    actionErrors.value = result.failed.map((failure) => failure.message)
  })
}

function dismissLine(proposal: Order, line: OrderLine): Promise<void> {
  return act(async () => {
    await dismissProposal(proposal.id, [line.article_id])
    notice.value = `${line.code} is afgewezen en komt niet terug zolang het onder het minimum blijft.`
  })
}

function dismissAll(proposal: Order): Promise<void> {
  return act(async () => {
    await dismissProposal(proposal.id)
    notice.value = `Het voorstel ${proposal.number} is afgewezen.`
  })
}

function restore(article: DismissedArticle): Promise<void> {
  return act(async () => {
    await restoreDismissed([article.article_id])
    notice.value = `${article.code} is teruggezet; het komt bij de volgende ronde weer in een voorstel.`
  })
}

/** Brings the automatic proposals up to date on request (the old "Nu vernieuwen"). */
function refreshNow(): Promise<void> {
  return act(async () => {
    await refreshProposals()
    notice.value = 'De voorstellen zijn bijgewerkt.'
  })
}

/** Makes the concept orders from what is below the minimum (refreshes the automatic proposals), then goes to them. */
async function makeConcepts(): Promise<void> {
  await act(async () => {
    await refreshProposals()
    notice.value = 'De concept-orders zijn bijgewerkt: u vindt ze onder Automatische voorstellen.'
  })
  document.getElementById('automatische-voorstellen')?.scrollIntoView({ block: 'start' })
}

/** Downloads the live proposal as an Excel file. */
function exportLive(): Promise<void> {
  return act(async () => {
    const file = await downloadProposalExport()
    saveFile(file.blob, file.filename)
  })
}

onMounted(async () => {
  const livePromise = loadLive(true)
  try {
    await refreshProposals()
  } catch (error) {
    refreshError.value = errorText(error)
  }
  await Promise.all([loadProposals(), livePromise])
  loading.value = false
})
</script>

<template>
  <UiPageHeader
    title="Bestelvoorstel"
    subtitle="Artikelen onder hun minimum, per voorkeursleverancier klaar om te bestellen."
  >
    <template #actions>
      <UiButton
        v-if="proposals.length > 0"
        variant="primary"
        :busy="busy"
        @click="approve(proposals.map((proposal) => proposal.id))"
      >
        Alles goedkeuren
      </UiButton>
    </template>
  </UiPageHeader>

  <div
    class="stack"
    :aria-busy="loading ? 'true' : 'false'"
  >
    <UiAlert
      v-if="refreshError"
      tone="warning"
    >
      De voorstellen konden niet worden bijgewerkt: {{ refreshError }}
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De voorstellen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-for="message in actionErrors"
      :key="message"
      tone="error"
    >
      {{ message }}
    </UiAlert>

    <PlainSection
      id="automatische-voorstellen"
      title="Automatische voorstellen"
    >
      <template #actions>
        <UiButton
          v-if="can('inkoop.bewerken')"
          :busy="busy"
          @click="refreshNow"
        >
          Nu vernieuwen
        </UiButton>
      </template>
      <p class="muted">
        Per voorkeursleverancier één concept met de artikelen onder hun minimum. Er wordt nooit besteld zonder uw goedkeuring.
      </p>
      <p
        v-if="loading"
        class="muted"
        role="status"
      >
        Voorstellen bijwerken…
      </p>
      <p
        v-else-if="proposals.length === 0 && !loadError"
        class="muted"
      >
        Geen voorstellen: alles wat onder het minimum zit, is al besteld of staat op Niet bestellen.
      </p>
    <UiCard
      v-for="proposal in proposals"
      :key="proposal.id"
      :title="`${proposal.supplier.name} (${proposal.number})`"
    >
      <template #actions>
        <RouterLink
          class="tap-link"
          :to="{ name: 'purchase-order', params: { id: proposal.id } }"
        >
          Openen
        </RouterLink>
      </template>
      <div class="stack">
        <UiTable
          :columns="lineColumns"
          :rows="proposal.lines"
          :row-key="(line) => line.id"
          :caption="`Regels van voorstel ${proposal.number}`"
          empty="Geen regels."
        >
          <template #cell-article="{ row }">
            <span class="code">{{ row.code }}</span> {{ row.name }}
            <p
              v-if="row.backup"
              class="backup"
            >
              {{ backupText(row.backup, false) }}
            </p>
          </template>
          <template #cell-sku="{ row }">
            {{ row.supplier_sku ?? '–' }}
          </template>
          <template #cell-quantity="{ row }">
            {{ formatQuantity(row.quantity) }} {{ row.unit }}
          </template>
          <template #cell-price="{ row }">
            {{ formatCents(row.unit_cost_cents) }}
          </template>
          <template #cell-amount="{ row }">
            {{ formatCents(row.amount_cents) }}
          </template>
          <template #cell-actions="{ row }">
            <UiButton
              v-if="can('inkoop.bewerken')"
              variant="ghost"
              :aria-label="`${row.code} afwijzen`"
              :busy="busy"
              @click="dismissLine(proposal, row)"
            >
              Afwijzen
            </UiButton>
          </template>
        </UiTable>
        <div class="footer">
          <p class="total">
            Totaal: <strong>{{ formatCents(proposal.total_cents) }}</strong>
          </p>
          <div class="buttons">
            <UiButton
              v-if="can('inkoop.bewerken')"
              :busy="busy"
              @click="dismissAll(proposal)"
            >
              Hele voorstel afwijzen
            </UiButton>
            <UiButton
              v-if="can('inkoop.bewerken')"
              variant="primary"
              :busy="busy"
              @click="approve([proposal.id])"
            >
              Goedkeuren
            </UiButton>
          </div>
        </div>
      </div>
    </UiCard>

    </PlainSection>

    <PlainSection
      v-if="dismissed.length > 0"
      title="Afgewezen artikelen"
    >
      <UiTable
        :columns="dismissedColumns"
        :rows="dismissed"
        :row-key="(article) => article.article_id"
        caption="Afgewezen artikelen"
      >
        <template #cell-article="{ row }">
          <span class="code">{{ row.code }}</span> {{ row.name }}
        </template>
        <template #cell-at="{ row }">
          {{ formatDate(row.dismissed_at) }}
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            v-if="can('inkoop.bewerken')"
            variant="ghost"
            :aria-label="`${row.code} terugzetten`"
            :busy="busy"
            @click="restore(row)"
          >
            Terugzetten
          </UiButton>
        </template>
      </UiTable>
    </PlainSection>

    <PlainSection title="Onder de minimumvoorraad">
      <template #actions>
        <UiButton
          v-if="can('inkoop.bewerken')"
          variant="primary"
          :busy="busy"
          @click="makeConcepts"
        >
          Concept-orders maken
        </UiButton>
        <UiButton
          v-if="can('gegevens.inkoopprijzen')"
          :busy="busy"
          @click="exportLive"
        >
          Exporteer naar Excel
        </UiButton>
      </template>
      <UiAlert
        v-if="liveError"
        tone="error"
      >
        Het bestelvoorstel kon niet worden geladen: {{ liveError }}
      </UiAlert>
      <UiTable
        :columns="liveColumns"
        :rows="live?.items ?? []"
        :row-key="(item) => item.article_id"
        caption="Artikelen onder het minimum"
        :empty="live === null ? 'Bestelvoorstel laden…' : 'Niets te bestellen: alle artikelen zitten op of boven de minimumvoorraad.'"
      >
        <template #cell-article="{ row }">
          <span class="code">{{ row.code }}</span> {{ row.name }}
        </template>
        <template #cell-available="{ row }">
          {{ formatQuantity(row.available) }}
        </template>
        <template #cell-min="{ row }">
          {{ formatQuantity(row.min_qty) }}
        </template>
        <template #cell-incoming="{ row }">
          {{ formatQuantity(row.incoming) }}
        </template>
        <template #cell-order="{ row }">
          {{ formatQuantity(row.order_quantity) }} {{ row.unit }}
          <span
            v-if="row.backorder_orders.length > 0"
            class="bv-backorder"
          >
            waarvan backorder {{ formatQuantity(row.backorder) }} ({{ row.backorder_orders.join(', ') }})
          </span>
          <span
            v-if="row.pack_plan.length > 0"
            class="bv-backorder"
          >
            {{ row.pack_plan.map((part) => `${part.count} × ${part.name === '' ? 'los' : part.name} van ${part.qty}`).join(' + ') }}
          </span>
        </template>
        <template #cell-supplier="{ row }">
          <template v-if="row.supplier">
            {{ row.supplier.name }}
          </template>
          <UiPill
            v-else
            tone="warning"
          >
            Geen leverancier
          </UiPill>
        </template>
        <template #cell-amount="{ row }">
          {{ formatCents(row.amount_cents) }}
        </template>
      </UiTable>
      <p
        v-if="live && live.items.length > 0"
        class="total"
      >
        Totaal: <strong>{{ formatCents(live.total_cents) }}</strong>
      </p>
    </PlainSection>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.code {
  font-weight: 600;
}

.bv-backorder {
  display: block;
  color: var(--color-text-muted);
  font-size: 0.85em;
}

.muted {
  margin: 0;
  color: var(--color-text-muted);
}

.backup {
  margin: 4px 0 0;
  font-size: 0.875rem;
}

.footer {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
  justify-content: space-between;
}

.total {
  margin: 0;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
