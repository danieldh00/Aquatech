<script setup lang="ts">
import { onBeforeUnmount, ref, useId, watch } from 'vue'

import type { QuoteKind } from '@/api/quote-installation'
import { searchQuoteArticles, type ArticleHit } from '@/api/quotes'
import UiButton from '@/components/ui/UiButton.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { formatCents } from '@/utils/money'

/** Searches an article for one place on the quote or in an installation template, at the price of the customer if there is one. */
const props = withDefaults(defineProps<{ label: string; customerId?: string | null; kind?: QuoteKind }>(), { customerId: null, kind: 'installatie' })
const emit = defineEmits<{ pick: [hit: ArticleHit] }>()

const id = useId()
const open = ref(false)
const search = ref('')
const hits = ref<ArticleHit[]>([])
let timer: ReturnType<typeof setTimeout> | undefined
let request = 0

watch(search, (text) => {
  clearTimeout(timer)
  const mine = ++request
  if (text.trim().length < 2) {
    hits.value = []
    return
  }
  timer = setTimeout(() => {
    searchQuoteArticles(text.trim(), props.customerId, undefined, undefined, props.kind)
      .then((found) => { if (mine === request) hits.value = found })
      .catch(() => { if (mine === request) hits.value = [] })
  }, 300)
})
onBeforeUnmount(() => { clearTimeout(timer) })

function pick(hit: ArticleHit): void {
  emit('pick', hit)
  search.value = ''
  hits.value = []
  open.value = false
}
</script>

<template>
  <UiButton
    v-if="!open"
    @click="open = true"
  >
    {{ props.label }}
  </UiButton>
  <div
    v-else
    class="qt-picker"
  >
    <label
      :for="id"
      class="qt-sub"
    >Artikel zoeken</label>
    <div class="qt-picker__row">
      <UiInput
        :id="id"
        v-model="search"
        type="search"
        placeholder="Code of naam"
        autocomplete="off"
      />
      <UiButton
        variant="ghost"
        @click="open = false"
      >
        Sluiten
      </UiButton>
    </div>
    <ul
      v-if="hits.length > 0"
      class="qt-results"
    >
      <li
        v-for="hit in hits"
        :key="hit.id"
      >
        <UiButton
          variant="ghost"
          @click="pick(hit)"
        >
          {{ hit.code ? `${hit.code} · ` : '' }}{{ hit.name }} · {{ formatCents(hit.unit_price_cents) }}
        </UiButton>
      </li>
    </ul>
  </div>
</template>
