<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'

import { fetchDocumentChain, type ChainItem, type ChainKind } from '@/api/documentChain'

/**
 * The chain quote -> sales orders -> work orders / invoices / shipments as links (TAK-0144), on each of those screens.
 * The current document shows without a link. Hidden when there is nothing around it, or when loading fails: the chain
 * is extra information and never blocks the screen.
 */

const props = defineProps<{ kind: ChainKind; id: string }>()

const items = ref<ChainItem[]>([])

const others = computed(() => items.value.filter((item) => !(item.kind === props.kind && item.id === props.id)))

/** Loads the chain; a failure leaves it empty. */
async function load(): Promise<void> {
  if (props.id === '') {
    items.value = []
    return
  }
  try {
    items.value = await fetchDocumentChain(props.kind, props.id)
  } catch {
    items.value = []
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
</template>

<style scoped>
.doc-chain {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem 0.75rem;
  align-items: baseline;
  font-size: 0.9rem;
}

.doc-chain-title {
  color: var(--color-text-muted);
}

.doc-chain-item {
  white-space: nowrap;
}
</style>
