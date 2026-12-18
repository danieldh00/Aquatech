<script setup lang="ts">
// One level of the small-screen menu: subcategories fold open (details) with "Alles in …" on top.
import type { MenuCategory } from '../model'
import { useShop } from '../context'

defineOptions({ name: 'NavFold' })
const props = defineProps<{ categories: MenuCategory[] }>()
const { root } = useShop()
const visible = (list: MenuCategory[]): MenuCategory[] => list.filter((category) => !category.hidden)
</script>

<template>
  <template v-for="category in visible(props.categories)" :key="category.slug">
    <li v-if="visible(category.children).length"><details><summary>{{ category.name }}</summary><ul><li><a :href="`${root}categorie/${category.slug}/`">Alles in {{ category.name }}</a></li><NavFold :categories="category.children" /></ul></details></li>
    <li v-else><a :href="`${root}categorie/${category.slug}/`">{{ category.name }}</a></li>
  </template>
</template>
