<script setup lang="ts">
// The frame around every shop page: notice bar, header with menu, the page content (slot) and the footer.
import ShopFooter from './ShopFooter.vue'
import ShopHeader from './ShopHeader.vue'
import { useShop } from '../context'

defineProps<{ query?: string; wide?: boolean }>()
const { layout } = useShop()
const notice = layout.site.notice
</script>

<template>
  <div v-if="notice.enabled && notice.text" :class="`shop-notice kleur-${notice.color || 'purple'}`">{{ notice.text }}</div>
  <ShopHeader :query="query" />
  <main :class="wide ? 'shop-main wide' : 'shop-main'">
    <slot />
  </main>
  <ShopFooter />
</template>
