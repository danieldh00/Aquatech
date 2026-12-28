<script setup lang="ts">
// A CMS page of the shop (ADR 0154, Melding: TAK-0161): a fixed page from Beheer, Over ons (default or own), the
// knowledge base overview and its articles, the advice overview, landing pages and place pages. Draws the view model of the old
// storefront 1-op-1; what is visible (published, date, rubriek) is resolved in the model's source.
import { computed } from 'vue'

import AboutDefault from '../components/AboutDefault.vue'
import AboutParts from '../components/AboutParts.vue'
import BlockFlow from '../components/BlockFlow.vue'
import CmsBlocks from '../components/CmsBlocks.vue'
import KnowledgeCardLink from '../components/KnowledgeCardLink.vue'
import LandingTail from '../components/LandingTail.vue'
import ProductCard from '../components/ProductCard.vue'
import ShopLayout from '../components/ShopLayout.vue'
import type { CmsPageModel } from '../model'
import { flowOf } from '../block-flow'
import { provideShop } from '../context'
import { useEdit } from '../edit-context'

const props = defineProps<{
  model: CmsPageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const page = computed(() => props.model.page)
const root = `${props.rootPrefix ?? ''}${props.model.root}`
provideShop({ layout: props.model.layout, root })
const edit = useEdit()
/** The blocks in the first card and the parts below it. */
const flow = computed(() => {
  if (page.value.kind === 'place') return flowOf([...page.value.before, ...page.value.blocks, ...page.value.after])
  return flowOf('blocks' in page.value ? page.value.blocks : [])
})
/** On a place page the title and introduction come from the template, so they are only typed there. */
const ownTitle = computed(() => edit.on && (page.value.kind !== 'place' || page.value.template === true))
/** The blocks of an article: all in its column, next to the products and the table of contents. */
const column = computed(() => (page.value.kind === 'article' ? page.value.blocks.map((block, position) => ({ block, position })) : []))
</script>

<template>
  <ShopLayout wide>
    <AboutDefault v-if="page.kind === 'about'" :facts="page.facts" />
    <template v-else-if="page.kind === 'about-own'">
      <AboutParts v-if="!page.titleInHero" part="hero" />
      <div class="wrap">
        <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <span>{{ page.title }}</span></nav>
        <div class="about-story"><article class="cms-page"><CmsBlocks :blocks="flow.lead" /></article><AboutParts part="facts" :facts="page.facts" /></div>
        <AboutParts v-if="!flow.rest.length" part="cta" />
      </div>
      <template v-if="flow.rest.length"><BlockFlow :parts="flow.rest" /><div class="wrap"><AboutParts part="cta" /></div></template>
    </template>
    <template v-else-if="page.kind === 'content'">
      <div class="wrap">
        <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <span>{{ page.title }}</span></nav>
        <article v-if="!page.titleInHero" class="cms-page"><h1 v-bind="edit.page('title', 'Titel van de pagina')">{{ page.title }}</h1><CmsBlocks :blocks="flow.lead" /></article>
      </div>
      <BlockFlow :parts="flow.rest" />
    </template>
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
        <article class="cms-page kb-main"><h1 v-bind="edit.page('title', 'Titel van de pagina')">{{ page.title }}</h1>
          <p class="kb-meta">{{ page.meta }}</p>
          <img v-if="page.cover" class="kb-cover" :src="`${root}${page.cover}`" alt="">
          <p v-if="page.intro || edit.on" class="kb-lead" v-bind="edit.page('intro', 'Inleiding')">{{ page.intro }}</p>
          <CmsBlocks :blocks="column" />
        </article>
        <aside v-if="page.products.length || page.headings.length > 1" class="kb-side">
          <nav v-if="page.headings.length > 1" class="kb-toc" aria-label="In dit artikel"><h2>In dit artikel</h2><ol><li v-for="heading in page.headings" :key="heading.id"><a :href="`#${heading.id}`">{{ heading.text }}</a></li></ol></nav>
          <section v-if="page.products.length" class="cms-products"><h2>Benodigde producten</h2><div class="product-grid"><ProductCard v-for="card in page.products" :key="card.code" :product="card" /></div></section>
        </aside>
      </div>
    </div>
    <div v-else-if="page.kind === 'place-index'" class="wrap">
      <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <span>{{ page.title }}</span></nav>
      <h1>{{ page.title }}</h1>
      <nav class="kb-chips" aria-label="Plaatsen"><a v-for="place in page.places" :key="place.path" class="kb-chip" :href="`${root}${place.path}`">{{ place.title }}</a></nav>
    </div>
    <template v-else-if="page.kind === 'landing' || page.kind === 'place'">
      <div class="wrap">
        <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <template v-if="page.kind === 'place'"><a :href="`${root}beregening/`">Beregening per plaats</a> › <span>{{ page.place }}</span></template><template v-else><a :href="`${root}advies/`">Advies</a> › <span>{{ page.title }}</span></template></nav>
        <section v-if="!page.titleInHero" class="kb-hero"><h1 v-bind="ownTitle ? edit.page('title', 'Titel van de pagina') : {}">{{ page.title }}</h1><p v-if="page.intro || ownTitle" class="kb-lead" v-bind="ownTitle ? edit.page('intro', 'Inleiding') : {}">{{ page.intro }}</p></section>
        <article v-if="flow.lead.length || !flow.rest.length" class="cms-page"><CmsBlocks :blocks="flow.lead" /></article>
        <LandingTail v-if="!flow.rest.length" :page="page" />
      </div>
      <template v-if="flow.rest.length"><BlockFlow :parts="flow.rest" /><div v-if="page.products.length || page.reads.length" class="wrap"><LandingTail :page="page" /></div></template>
    </template>
  </ShopLayout>
</template>
