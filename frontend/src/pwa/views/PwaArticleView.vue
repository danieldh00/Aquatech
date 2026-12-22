<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchArticle, type Article } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { formatDate } from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { can, moduleOn } from '@/session'
import { formatCents } from '@/utils/money'

import { fetchIncoming, type ArticleIncoming } from '../api/attention'
import { usePwaActions } from '../in-pwa'
import { screenAllowed } from '../pwa-screens'

/*
 * One article in the mobile app (Melding: TAK-0036, screen proposal 5): stock and what is on the way, sale and purchase
 * price, preferred supplier and location, with a button to count. Only screens of the mobile app: nothing opens the pc.
 */
const props = defineProps<{ id: string }>()

const allowed = computed(() => can('mobiel.artikelen') && moduleOn('voorraad') && moduleOn('pwa-voorraad'))
const article = ref<Article | null>(null)
const incoming = ref<ArticleIncoming | null>(null)
const failure = ref('')

const preferred = computed(() => article.value?.suppliers.find((supplier) => supplier.preferred) ?? article.value?.suppliers[0] ?? null)
const firstIncoming = computed(() => incoming.value?.orders[0] ?? null)
const canCount = computed(() => screenAllowed('/tellen', can, moduleOn))

// Main action in the bar above the tab bar, within thumb reach.
usePwaActions(() => canCount.value && article.value !== null
  ? [{ label: 'Voorraad tellen', primary: true, to: { path: '/tellen' } }]
  : [])

/** A quantity of the API ("12.5") the Dutch way ("12,5"). */
function quantity(value: string | undefined): string {
  return value === undefined ? '–' : value.replace('.', ',')
}

async function load(): Promise<void> {
  try {
    const [loadedArticle, loadedIncoming] = await Promise.all([fetchArticle(props.id), fetchIncoming(props.id)])
    article.value = loadedArticle
    incoming.value = loadedIncoming
    failure.value = ''
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

onMounted(() => {
  if (allowed.value) void load()
})
</script>

<template>
  <div class="pwa-page">
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot het artikelscherm in de mobiele app.
    </UiAlert>
    <UiAlert
      v-else-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <template v-else-if="article && incoming">
      <header class="pwa-head">
        <h1 class="pwa-title">
          {{ article.code }}
        </h1>
        <p class="pwa-muted">
          {{ article.name }}
        </p>
      </header>

      <section
        class="pwa-figures"
        aria-label="Voorraad"
      >
        <div class="pwa-figure">
          <strong>{{ quantity(article.stock?.on_hand) }}</strong>
          <span>op voorraad</span>
        </div>
        <RouterLink
          v-if="firstIncoming && can('mobiel.inkoop')"
          class="pwa-figure"
          :to="{ name: 'pwa-order', params: { id: firstIncoming.id } }"
        >
          <strong>{{ quantity(incoming.open) }}</strong>
          <span>onderweg · {{ firstIncoming.number }}</span>
        </RouterLink>
        <div
          v-else
          class="pwa-figure"
        >
          <strong>{{ quantity(incoming.open) }}</strong>
          <span>onderweg{{ firstIncoming ? ` · ${firstIncoming.number}` : '' }}</span>
        </div>
      </section>

      <UiCard title="Gegevens">
        <dl class="pwa-details">
          <template v-if="can('gegevens.artikelprijzen')">
            <dt>Verkoopprijs (excl. btw)</dt>
            <dd>{{ formatCents(article.sale_price_cents) }}</dd>
          </template>
          <template v-if="can('gegevens.inkoopprijzen')">
            <dt>Inkoopprijs</dt>
            <dd>{{ formatCents(article.cost_price_cents) }}</dd>
          </template>
          <dt>Leverancier</dt>
          <dd>{{ preferred?.supplier_name ?? '–' }}</dd>
          <dt>Locatie</dt>
          <dd>{{ article.stock?.location || '–' }}</dd>
          <template v-if="article.stock && Number(article.stock.reserved) > 0">
            <dt>Gereserveerd</dt>
            <dd>{{ quantity(article.stock.reserved) }}</dd>
          </template>
        </dl>
      </UiCard>

      <UiCard
        v-if="incoming.orders.length > 1"
        title="Onderweg"
      >
        <ul
          class="pwa-incoming"
          aria-label="Onderweg per inkooporder"
        >
          <li
            v-for="order in incoming.orders"
            :key="order.id"
          >
            {{ order.number }} · {{ quantity(order.open) }}<template v-if="order.expected_on"> · verwacht {{ formatDate(order.expected_on) }}</template>
          </li>
        </ul>
      </UiCard>
    </template>
    <p
      v-else
      class="pwa-muted"
    >
      Laden…
    </p>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-head {
  min-width: 0;
}

.pwa-head p {
  margin: 0;
  overflow-wrap: anywhere;
}

.pwa-figures {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}

.pwa-figure {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 2px;
  min-height: 72px;
  padding: 8px;
  color: var(--color-text);
  text-align: center;
  text-decoration: none;
  background: var(--color-surface);
  border: 1px solid var(--color-border-strong);
  border-radius: 10px;
}

.pwa-figure strong {
  font-size: 20px;
}

.pwa-figure span {
  font-size: 13px;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.pwa-details {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 8px 16px;
  margin: 0;
}

.pwa-details dt {
  color: var(--color-text-muted);
}

.pwa-details dd {
  margin: 0;
  font-weight: 600;
  text-align: right;
  overflow-wrap: anywhere;
}

.pwa-incoming {
  display: grid;
  gap: 6px;
  margin: 0;
  padding-left: 18px;
}
</style>
