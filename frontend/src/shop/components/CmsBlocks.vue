<script setup lang="ts">
// The blocks of a CMS page (text, image, products, questions, button), drawn like renderPageBlocks() in the old
// storefront. Paths in the model are below the shop root; the relative root is added here.
import ProductCard from './ProductCard.vue'
import type { CmsBlock } from '../model'
import { useShop } from '../context'

defineProps<{ blocks: CmsBlock[] }>()
const { root } = useShop()

/**
 * The address of a button or image link: a full address as it is, a path in the shop below the root.
 * @param link The link from Beheer (empty = none).
 * @returns The address, or empty text.
 */
function hrefOf(link: string): string {
  if (!link) return ''
  return /^https?:/i.test(link) ? link : `${root}${link}`
}

/**
 * The html of a text block with uploaded pictures (media:<id>) pointing at the shop's media address.
 * @param html The sanitized html of the block.
 * @returns The html with the picture addresses filled in.
 */
function textOf(html: string): string {
  return html.replace(/<img src="media:([0-9a-f-]{36})"/g, (_match, id: string) => `<img loading="lazy" src="${root}media/${id}"`)
}
</script>

<template>
  <template v-for="(block, position) in blocks" :key="position">
    <!-- The html is sanitized when the page is saved in Beheer (ContentSanitizer), exactly the html the old page printed. -->
    <!-- eslint-disable-next-line vue/no-v-html -->
    <div v-if="block.type === 'text'" class="cms-text" v-html="textOf(block.html)"></div>
    <figure v-else-if="block.type === 'image'" class="cms-image"><a v-if="hrefOf(block.link)" :href="hrefOf(block.link)"><img loading="lazy" :src="block.src ? `${root}${block.src}` : ''" :alt="block.alt"></a><img v-else loading="lazy" :src="block.src ? `${root}${block.src}` : ''" :alt="block.alt"><figcaption v-if="block.caption">{{ block.caption }}</figcaption></figure>
    <section v-else-if="block.type === 'products'" class="cms-products"><h2 v-if="block.title">{{ block.title }}</h2><div class="product-grid"><ProductCard v-for="card in block.cards" :key="card.code" :product="card" /></div></section>
    <section v-else-if="block.type === 'faq'" class="cms-faq"><h2 v-if="block.title">{{ block.title }}</h2><details v-for="(item, index) in block.items" :key="index"><summary>{{ item.question }}</summary><p v-for="(lines, part) in item.paragraphs" :key="part"><template v-for="(line, row) in lines" :key="row"><br v-if="row">{{ line }}</template></p></details></section>
    <aside v-else class="cms-cta"><h2 v-if="block.title">{{ block.title }}</h2><p v-if="block.text">{{ block.text }}</p><a v-if="hrefOf(block.link) && block.button" class="button" :href="hrefOf(block.link)">{{ block.button }}</a></aside>
  </template>
</template>
