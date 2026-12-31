<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter, type RouteLocationRaw } from 'vue-router'

import { ApiError } from '@/api/errors'
import { createWorkOrderFromQuote, fetchInstallation, type Installation } from '@/api/installation'
import { statusTone, workOrderDate } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useLeaveSignal } from '@/composables/useLeaveSignal'
import { useSubmit } from '@/composables/useSubmit'
import { navigation, visibleNavigation, type NavItem } from '@/navigation'
import { ofBothParts } from '@/part'
import { can, moduleOn } from '@/session'

import './workorders.css'

/**
 * Installatie (TAK-0351): the start page of the menu group. A button per screen of the group, counters, the work orders of this
 * week and the accepted quotes that still need a work order. Every part follows its own right and module (the server
 * leaves a block out as well); no amounts on this page. A next block is one more card below.
 */
const router = useRouter()
const leaveSignal = useLeaveSignal()

const data = ref<Installation | null>(null)
const loadError = ref<string | null>(null)
/** The quote a work order is being made from. */
const making = ref<string | null>(null)
const creating = useSubmit()

const canCreate = can('werkorders.bewerken') && moduleOn('werkorders')
const seesPlanning = can('planning.inzien') && moduleOn('planning')
/** Every screen of the menu group this user may open, so a new menu item gets its button here by itself. */
const screens = visibleNavigation(navigation, can).find((group) => typeof group.to === 'object' && 'name' in group.to && group.to.name === 'installation')?.items ?? []

interface Tile { count: number; label: string; to: RouteLocationRaw; section?: string }

/** The counters, each a link to the list behind it: the agenda (it lists the unplanned ones too), or the work orders without the right on it. */
const tiles = computed<Tile[]>(() => {
  const result: Tile[] = []
  const planning = { name: seesPlanning ? 'planning' : 'workorders' }
  const orders = data.value?.work_orders
  if (orders) {
    result.push(
      { count: orders.counts.today, label: 'vandaag gepland', to: planning },
      { count: orders.counts.open, label: 'open werkorders', to: ofBothParts('/werkorders') },
      { count: orders.counts.unplanned, label: 'nog in te plannen', to: planning },
    )
  }
  if (data.value?.quotes) result.push({ count: data.value.quotes.count, label: 'akkoord zonder werkorder', to: { hash: '#akkoord' }, section: 'akkoord' })
  return result
})

const dayFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short' })

/** "Vandaag" or "vr 6 mrt", with the start time when it is set. */
function moment(day: string, time: string | null): string {
  const text = day === data.value?.today ? 'Vandaag' : dayFormat.format(new Date(`${day}T00:00:00Z`))
  return time === null ? text : `${text} ${time}`
}

async function load(): Promise<void> {
  try {
    data.value = await fetchInstallation(undefined, leaveSignal)
    loadError.value = null
  } catch (error) {
    if (leaveSignal.aborted) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

/** The router does not scroll to a hash, so a counter of a list on this page does it itself. */
function jump(section: string): void {
  document.getElementById(section)?.scrollIntoView({ block: 'start' })
}

/** Makes the work order and opens it, so planning it is the next step. */
async function makeWorkOrder(quoteId: string): Promise<void> {
  making.value = quoteId
  let id = ''
  const done = await creating.run(async () => {
    id = await createWorkOrderFromQuote(quoteId)
  })
  making.value = null
  if (done) await router.push({ name: 'workorder', params: { id } })
}

/** The planner is a page of its own, so it opens with a full page load. */
function openScreen(item: NavItem): void {
  if (item.to !== undefined) void router.push(item.to)
  else if (item.href !== undefined) window.location.assign(item.href)
}

onMounted(load)
</script>

<template>
  <div class="wo-stack">
    <UiPageHeader
      title="Installatie"
      subtitle="Alles voor de uitvoering bij elkaar: wat er vandaag en deze week gepland staat, en wat nog een werkorder nodig heeft."
    />

    <div class="wo-buttons">
      <UiButton
        v-if="canCreate"
        variant="primary"
        @click="router.push({ name: 'workorder', params: { id: 'nieuw' } })"
      >
        + Nieuwe werkorder
      </UiButton>
      <UiButton
        v-for="item in screens"
        :key="item.label"
        @click="openScreen(item)"
      >
        {{ item.label }}
      </UiButton>
    </div>

    <UiAlert
      v-if="loadError"
      tone="error"
    >
      Het overzicht kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="creating.error.value"
      tone="error"
    >
      De werkorder is niet gemaakt: {{ creating.error.value }}
    </UiAlert>

    <div
      v-if="tiles.length > 0"
      class="wo-tiles"
    >
      <RouterLink
        v-for="tile in tiles"
        :key="tile.label"
        class="wo-tile"
        :to="tile.to"
        @click="tile.section && jump(tile.section)"
      >
        <b>{{ tile.count }}</b><span>{{ tile.label }}</span>
      </RouterLink>
    </div>

    <UiCard
      v-if="data?.work_orders"
      title="Vandaag en deze week"
    >
      <p
        v-if="data.work_orders.week.length === 0"
        class="in-empty"
      >
        Er staat deze week niets meer gepland.
      </p>
      <ul
        v-else
        class="in-list"
      >
        <li
          v-for="row in data.work_orders.week"
          :key="row.id"
          class="in-row"
        >
          <span class="in-when">{{ moment(row.day, row.start_time) }}</span>
          <span class="in-what">
            <RouterLink :to="{ name: 'workorder', params: { id: row.id } }">{{ row.number }} · {{ row.customer_name || row.title }}</RouterLink>
            <small>{{ [row.customer_name ? row.title : '', row.address, row.assignee_name].filter(Boolean).join(' · ') }}</small>
          </span>
          <UiPill :tone="statusTone(row.status)">
            {{ row.status_label }}
          </UiPill>
        </li>
      </ul>
    </UiCard>

    <UiCard
      v-if="data?.quotes"
      id="akkoord"
      title="Akkoord, nog geen werkorder"
    >
      <p
        v-if="data.quotes.items.length === 0"
        class="in-empty"
      >
        Elke offerte met akkoord heeft een werkorder.
      </p>
      <ul
        v-else
        class="in-list"
      >
        <li
          v-for="quote in data.quotes.items"
          :key="quote.id"
          class="in-row"
        >
          <span class="in-when">{{ workOrderDate(quote.accepted_on) }}</span>
          <span class="in-what">
            <RouterLink :to="{ name: 'quote', params: { id: quote.id } }">{{ quote.number }} · {{ quote.customer_name || quote.title }}</RouterLink>
            <small v-if="quote.customer_name && quote.title">{{ quote.title }}</small>
          </span>
          <UiButton
            v-if="canCreate"
            :busy="making === quote.id"
            :disabled="making !== null"
            :aria-label="`Werkorder maken van ${quote.number}`"
            @click="makeWorkOrder(quote.id)"
          >
            Werkorder maken
          </UiButton>
        </li>
      </ul>
      <p
        v-if="data.quotes.count > data.quotes.items.length"
        class="in-empty"
      >
        De {{ data.quotes.items.length }} langst wachtende van {{ data.quotes.count }}.
      </p>
    </UiCard>
  </div>
</template>

<style scoped>
a.wo-tile {
  color: inherit;
  text-decoration: none;
}

a.wo-tile:hover {
  border-color: var(--at-teal);
}

.in-empty {
  color: var(--color-text-muted);
}

.in-list {
  padding: 0;
  list-style: none;
}

.in-row {
  display: grid;
  grid-template-columns: 120px minmax(0, 1fr) auto;
  align-items: center;
  gap: 4px 16px;
  padding: 10px 0;
  border-top: 1px solid var(--color-border);
}

.in-row:first-child {
  border-top: 0;
}

.in-when {
  color: var(--color-text-muted);
}

.in-what {
  overflow-wrap: anywhere;
}

.in-what small {
  display: block;
  color: var(--color-text-muted);
}

/* On a phone the moment goes above the name; the status or button keeps its place on the right. */
@media (max-width: 600px) {
  .in-row {
    grid-template-columns: minmax(0, 1fr) auto;
  }

  .in-when {
    grid-column: 1 / -1;
  }
}
</style>
