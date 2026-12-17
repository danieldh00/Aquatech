<script setup lang="ts">
// One level of the desktop menu: a link per category, with a flyout list for its subcategories (CSS only).
import type { MenuCategory } from '../model'
import { useShop } from '../context'

defineOptions({ name: 'NavFly' })
const props = defineProps<{ categories: MenuCategory[] }>()
const { root } = useShop()
const visible = (list: MenuCategory[]): MenuCategory[] => list.filter((category) => !category.hidden)
</script>

<template>
  <template v-for="category in visible(props.categories)" :key="category.slug">
    <li v-if="visible(category.children).length" class="has-sub"><a :href="`${root}categorie/${category.slug}/`">{{ category.name }}</a><ul class="nav-drop nav-fly"><NavFly :categories="category.children" /></ul></li>
    <li v-else><a :href="`${root}categorie/${category.slug}/`">{{ category.name }}</a></li>
  </template>
</template>
