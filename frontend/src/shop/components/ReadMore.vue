<script setup lang="ts">
// The block "Handig om te lezen": knowledge base articles about this item.
import { useShop } from '../context'

defineProps<{ articles: { path: string; title: string }[] }>()
const { root } = useShop()
</script>

<template>
  <section v-if="articles.length" class="related read-more" aria-labelledby="read-more"><h2 id="read-more">Handig om te lezen</h2><ul><li v-for="article in articles" :key="article.path"><a :href="`${root}${article.path}`">{{ article.title }}</a></li></ul></section>
</template>
