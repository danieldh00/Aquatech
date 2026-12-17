<script setup lang="ts">
// A card of the knowledge base or advice overview: cover, label line, title and short text (pageCard in the old storefront-knowledge.js).
import type { KnowledgeCard } from '../model'
import { useShop } from '../context'

defineProps<{ card: KnowledgeCard }>()
const { root } = useShop()
</script>

<template>
  <a class="kb-card" :href="`${root}${card.path}`"><img v-if="card.cover" loading="lazy" :src="`${root}${card.cover}`" alt=""><span v-else class="kb-cover-empty" aria-hidden="true"></span><span class="kb-card-body"><span class="kb-meta">{{ card.meta }}</span><strong>{{ card.title }}</strong><span v-if="card.intro" class="kb-intro">{{ card.intro }}</span></span></a>
</template>
