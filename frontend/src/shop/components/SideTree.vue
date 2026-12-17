<script setup lang="ts">
// The list of categories in the side bar of a browse page; subcategories are nested along the path to the current page.
import type { SideTreeItem } from '../model'
import { useShop } from '../context'

defineProps<{ items: SideTreeItem[] }>()
const { root } = useShop()
</script>

<template>
  <ul><li v-for="item in items" :key="item.slug"><a :href="`${root}categorie/${item.slug}/`" :aria-current="item.current ? 'page' : undefined">{{ item.name }}</a><SideTree v-if="item.children.length" :items="item.children" /></li></ul>
</template>
