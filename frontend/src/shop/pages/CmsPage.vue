<script setup lang="ts">
// A CMS page of the shop (ADR 0154, Melding: TAK-0161): a fixed page from Beheer, Over ons (default or own), the
// knowledge base overview and its articles, the advice overview and landing pages. Draws the view model of the old
// storefront 1-op-1; what is visible (published, date, rubriek) is resolved in the model's source.
import AboutDefault from '../components/AboutDefault.vue'
import AboutParts from '../components/AboutParts.vue'
import CmsBlocks from '../components/CmsBlocks.vue'
import KnowledgeCardLink from '../components/KnowledgeCardLink.vue'
import ProductCard from '../components/ProductCard.vue'
import ShopLayout from '../components/ShopLayout.vue'
import type { CmsPageModel } from '../model'
import { provideShop } from '../context'

const props = defineProps<{
  model: CmsPageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const model = props.model
const page = model.page
const root = `${props.rootPrefix ?? ''}${model.root}`
provideShop({ layout: model.layout, root })
</script>

<template>
  <ShopLayout wide>
    <AboutDefault v-if="page.kind === 'about'" :facts="page.facts" />
    <template v-else-if="page.kind === 'about-own'">
      <AboutParts part="hero" />
      <div class="wrap">
        <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <span>{{ page.title }}</span></nav>
        <div class="about-story"><article class="cms-page"><CmsBlocks :blocks="page.blocks" /></article><AboutParts part="facts" :facts="page.facts" /></div>
        <AboutParts part="cta" />
      </div>
    </template>
    <div v-else-if="page.kind === 'content'" class="wrap">
      <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <span>{{ page.title }}</span></nav>
      <article class="cms-page"><h1>{{ page.title }}</h1><CmsBlocks :blocks="page.blocks" /></article>
    </div>
    <div v-else-if="page.kind === 'knowledge-index'" class="wrap">
      <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <template v-if="page.rubriek"><a :href="`${root}kennisbank/`">Kennisbank</a> › <span>{{ page.title }}</span></template><span v-else>Kennisbank</span></nav>
      <h1>{{ page.title }}</h1>
      <form class="kb-search" method="get" :action="`${root}kennisbank/`" role="search"><input type="search" name="q" :value="page.query" placeholder="Zoek in de kennisbank" aria-label="Zoek in de kennisbank" :maxlength="page.maxQuery"><button class="button" type="submit">Zoeken</button></form>
      <nav class="kb-chips" aria-label="Rubrieken"><a v-for="chip in page.chips" :key="chip.key" class="kb-chip" :href="`${root}${chip.path}`" :aria-current="chip.current ? 'true' : undefined">{{ chip.label }}</a></nav>
      <div v-if="page.cards.length" class="kb-grid"><KnowledgeCardLink v-for="card in page.cards" :key="card.path" :card="card" /></div>
      <p v-else class="sc-muted">Geen artikelen gevonden.</p>
    </div>
    <div v-else-if="page.kind === 'advice-index'" class="wrap">
      <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <span>Advies</span></nav>
      <h1>Advies</h1>
      <div v-if="page.cards.length" class="kb-grid"><KnowledgeCardLink v-for="card in page.cards" :key="card.path" :card="card" /></div>
      <p v-else class="sc-muted">Er zijn nog geen adviespagina's.</p>
    </div>
    <div v-else-if="page.kind === 'article'" class="wrap">
      <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <a :href="`${root}kennisbank/`">Kennisbank</a> › <a :href="`${root}kennisbank/${page.rubriek}/`">{{ page.rubriekTitle }}</a> › <span>{{ page.title }}</span></nav>
      <div :class="`kb-article${page.products.length || page.headings.length > 1 ? ' with-side' : ''}`">
        <article class="cms-page kb-main"><h1>{{ page.title }}</h1>
          <p class="kb-meta">{{ page.meta }}</p>
          <img v-if="page.cover" class="kb-cover" :src="`${root}${page.cover}`" alt="">
          <p v-if="page.intro" class="kb-lead">{{ page.intro }}</p>
          <CmsBlocks :blocks="page.blocks" />
        </article>
        <aside v-if="page.products.length || page.headings.length > 1" class="kb-side">
          <nav v-if="page.headings.length > 1" class="kb-toc" aria-label="In dit artikel"><h2>In dit artikel</h2><ol><li v-for="heading in page.headings" :key="heading.id"><a :href="`#${heading.id}`">{{ heading.text }}</a></li></ol></nav>
          <section v-if="page.products.length" class="cms-products"><h2>Benodigde producten</h2><div class="product-grid"><ProductCard v-for="card in page.products" :key="card.code" :product="card" /></div></section>
        </aside>
      </div>
    </div>
    <div v-else-if="page.kind === 'landing'" class="wrap">
      <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <a :href="`${root}advies/`">Advies</a> › <span>{{ page.title }}</span></nav>
      <section class="kb-hero"><h1>{{ page.title }}</h1><p v-if="page.intro" class="kb-lead">{{ page.intro }}</p></section>
      <article class="cms-page"><CmsBlocks :blocks="page.blocks" /></article>
      <section v-if="page.products.length" class="cms-products"><h2>Populaire producten</h2><div class="product-grid"><ProductCard v-for="card in page.products" :key="card.code" :product="card" /></div></section>
      <section v-if="page.reads.length" class="kb-read"><h2>Lees ook</h2><ul><li v-for="article in page.reads" :key="article.path"><a :href="`${root}${article.path}`">{{ article.title }}</a></li></ul></section>
    </div>
  </ShopLayout>
</template>
