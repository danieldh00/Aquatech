<script setup lang="ts">
// The breadcrumb band of a main category or category page: Shop › main category › categories down to the current one.
import { useShop } from '../context'

defineProps<{
  group: { slug: string; name: string }
  chain: { slug: string; name: string }[]
  hasCategory: boolean
}>()
const { root } = useShop()
</script>

<template>
  <div class="crumbs-band"><nav class="crumbs wrap" aria-label="Kruimelpad"><a :href="root">Shop</a> › <a v-if="hasCategory" :href="`${root}groep/${group.slug}/`">{{ group.name }}</a><span v-else>{{ group.name }}</span><template v-for="(item, position) in chain" :key="item.slug"> › <span v-if="position === chain.length - 1">{{ item.name }}</span><a v-else :href="`${root}categorie/${item.slug}/`">{{ item.name }}</a></template></nav></div>
</template>
