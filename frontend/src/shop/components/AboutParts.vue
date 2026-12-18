<script setup lang="ts">
// The shared parts of the Over ons page: the hero band, the company facts and the closing block with buttons
// (aboutHero, aboutFacts and aboutCta in the old storefront-pages.js). `part` chooses which one is drawn.
import type { AboutFact } from '../model'
import { useShop } from '../context'
import { assetUrl, phoneLink } from '../format'

defineProps<{ part: 'hero' | 'facts' | 'cta'; facts?: AboutFact[] }>()
const { layout, root } = useShop()
const contact = layout.site.contact
</script>

<template>
  <section v-if="part === 'hero'" class="about-hero"><img :src="assetUrl(root, layout.version, 'over-ons-hero.webp')" alt="" width="1440" height="511"><div class="about-hero-text"><p class="about-eyebrow">Ons verhaal</p><h1>Over ons</h1><p class="about-lead">Beregening, leidingen en pompen van mensen die het vak kennen.</p></div></section>
  <dl v-else-if="part === 'facts' && facts && facts.length" class="about-facts"><div v-for="fact in facts" :key="fact.label"><dt>{{ fact.label }}</dt><dd><a v-if="fact.href" :href="fact.href">{{ fact.text }}</a><template v-else>{{ fact.text }}</template></dd></div></dl>
  <section v-else-if="part === 'cta'" class="about-cta"><p class="about-claim">Kwaliteit, service en betaalbaarheid komen bij ons samen.</p><p>Vragen of advies nodig bij uw project? Neem contact met ons op of bekijk direct het assortiment.</p><div class="about-cta-actions"><a class="button" :href="root">Bekijk het assortiment</a><a v-if="contact.phone" class="button" :href="phoneLink(contact.phone)">Bel {{ contact.phone }}</a><a v-if="contact.email" class="button secondary" :href="`mailto:${contact.email}`">Stuur een e-mail</a></div></section>
</template>
