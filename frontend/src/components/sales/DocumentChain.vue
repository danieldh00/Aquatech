<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'

import { fetchDocumentChain, type AcceptedTerms, type ChainItem, type ChainKind } from '@/api/documentChain'
import { downloadQuoteTermsFile } from '@/api/quote-terms'
import { quoteMoment } from '@/api/quotes'
import { saveFile } from '@/utils/save-file'

/**
 * The chain quote -> sales orders -> work orders / invoices / shipments as links (TAK-0144), on each of those screens.
 * The current document shows without a link. Hidden when there is nothing around it, or when loading fails: the chain
 * is extra information and never blocks the screen.
 */

const props = defineProps<{ kind: ChainKind; id: string }>()

const items = ref<ChainItem[]>([])
const terms = ref<AcceptedTerms | null>(null)

const others = computed(() => items.value.filter((item) => !(item.kind === props.kind && item.id === props.id)))

let latest = 0

/** Loads the chain; a failure leaves it empty. A late answer for the document shown before is dropped. */
async function load(): Promise<void> {
  const request = ++latest
  items.value = []
  terms.value = null
  if (props.id === '') return
  try {
    const chain = await fetchDocumentChain(props.kind, props.id)
    if (request !== latest) return
    items.value = chain.items
    terms.value = chain.terms
  } catch {
    // Stays empty.
  }
}

/** The version the customer accepted, also when it was replaced since. */
async function openTerms(id: string): Promise<void> {
  try {
    const file = await downloadQuoteTermsFile(id)
    saveFile(file.blob, file.filename)
  } catch {
    // Extra information: the screen itself does not depend on it.
  }
}

watch(() => [props.kind, props.id], () => void load(), { immediate: true })

/** The screen of a document in the chain. */
function target(item: ChainItem): RouteLocationRaw {
  switch (item.kind) {
    case 'quote':
      return { name: 'quote', params: { id: item.id } }
    case 'order':
      return { name: 'order', params: { id: item.id } }
    case 'work_order':
      return { name: 'workorder', params: { id: item.id } }
    case 'invoice':
      return { name: 'invoice', params: { id: item.id } }
    default:
      return { name: 'shipment', params: { id: item.id }, query: { soort: 'verkoop' } }
  }
}
</script>

<template>
  <nav
    v-if="others.length > 0"
    class="doc-chain"
    aria-label="Documentketen"
  >
    <span class="doc-chain-title">Keten:</span>
    <template
      v-for="item in items"
      :key="`${item.kind}-${item.id}`"
    >
      <strong
        v-if="item.kind === kind && item.id === id"
        class="doc-chain-item"
        aria-current="page"
      >{{ item.label }} {{ item.number }}</strong>
      <RouterLink
        v-else
        class="doc-chain-item"
        :to="target(item)"
      >
        {{ item.label }} {{ item.number }}
      </RouterLink>
    </template>
  </nav>
  <p
    v-if="terms"
    class="doc-terms"
  >
    Algemene voorwaarden:
    <button
      v-if="terms.id"
      type="button"
      class="doc-terms-open"
      @click="openTerms(terms.id)"
    >
      {{ terms.name }}
    </button>
    <template v-else>
      {{ terms.name }}
    </template>
    (versie {{ terms.version }}){{ terms.accepted_at ? `, akkoord op ${quoteMoment(terms.accepted_at)}` : '' }}
  </p>
</template>

<style scoped>
.doc-chain {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem 0.75rem;
  align-items: baseline;
  font-size: 0.9rem;
}

.doc-terms {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.9rem;
}

.doc-terms-open {
  min-height: 24px;
  padding: 0;
  border: 0;
  background: none;
  color: var(--at-navy);
  font: inherit;
  text-decoration: underline;
  cursor: pointer;
}

.doc-chain-title {
  color: var(--color-text-muted);
}

.doc-chain-item {
  white-space: nowrap;
}
</style>
