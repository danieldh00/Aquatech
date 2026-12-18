<script setup lang="ts">
// The blocks of the subcategories (image, name, number of products) on a browse page.
import type { BrowsePageModel } from '../model'
import { useShop } from '../context'
import { assetUrl } from '../format'

defineProps<{ blocks: BrowsePageModel['blocks'] }>()
const { layout, root } = useShop()
const imageSrc = (image: { kind: string; name: string }): string => (image.kind === 'asset' ? assetUrl(root, layout.version, image.name) : `${root}media/${image.name}`)
</script>

<template>
  <div v-if="blocks.length" class="cat-blocks"><a v-for="block in blocks" :key="block.slug" class="cat-block" :href="`${root}categorie/${block.slug}/`"><span class="cat-block-image"><img v-if="block.image" :src="imageSrc(block.image)" alt="" loading="lazy"><span v-else class="no-image" aria-hidden="true"></span></span><strong>{{ block.name }}</strong><span>{{ block.countText }}</span></a></div>
</template>
