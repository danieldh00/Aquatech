<script setup lang="ts">
// The menu of the main categories: a bar with flyouts on a wide screen and a menu button with folded levels on a small screen.
import NavFly from './NavFly.vue'
import NavFold from './NavFold.vue'
import ShopIcon from './ShopIcon.vue'
import { useShop } from '../context'

const { layout, root } = useShop()
</script>

<template>
  <nav class="shop-nav" aria-label="Productgroepen"><ul class="nav-bar"><li class="nav-about"><a :href="`${root}over-ons/`">Over ons</a></li><li v-if="layout.shop.wholesale" class="nav-about"><a :href="`${root}groothandel/`">Groothandel</a></li><li v-for="page in layout.menuPages" :key="page.slug" class="nav-about"><a :href="`${root}pagina/${page.slug}/`">{{ page.title }}</a></li><li v-for="group in layout.groups" :key="group.slug" class="nav-group"><span class="nav-heading" tabindex="0">{{ group.name }}</span><ul class="nav-drop"><NavFly :categories="group.categories" /></ul></li><li v-if="layout.plannerOn" class="nav-planner"><a :href="`${root}planner/`">Planner</a></li></ul></nav>
  <details class="shop-menu"><summary><ShopIcon name="menu" /><span>Alle productgroepen</span></summary><ul><li v-if="layout.shop.staff"><a :href="`${root}app/`">Naar het beheer</a></li><li v-for="group in layout.groups" :key="group.slug"><details><summary>{{ group.name }}</summary><ul><NavFold :categories="group.categories" /></ul></details></li><li v-if="layout.shop.wholesale"><a :href="`${root}groothandel/`">Groothandel</a></li><li v-for="page in layout.menuPages" :key="page.slug"><a :href="`${root}pagina/${page.slug}/`">{{ page.title }}</a></li><li v-if="layout.plannerOn" class="nav-planner"><a :href="`${root}planner/`">Planner</a></li></ul></details>
</template>
