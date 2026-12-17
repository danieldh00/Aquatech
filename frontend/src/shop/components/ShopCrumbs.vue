<script setup lang="ts">
// The breadcrumb trail: Shop › main category › category › the current page.
import { useShop } from '../context'

defineProps<{
  group: { slug: string; name: string } | null
  category: { slug: string; name: string }
  current: string
}>()
const { root } = useShop()
</script>

<template>
  <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a><template v-if="group"> › <a :href="`${root}groep/${group.slug}/`">{{ group.name }}</a></template> › <a :href="`${root}categorie/${category.slug}/`">{{ category.name }}</a> › <span>{{ current }}</span></nav>
</template>
