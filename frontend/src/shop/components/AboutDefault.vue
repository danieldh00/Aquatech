<script setup lang="ts">
// The default Over ons page (aboutPage in the old storefront-pages.js): the fixed story, two differences, the values
// and the closing block. Only the company facts come from the settings.
import AboutParts from './AboutParts.vue'
import type { AboutFact } from '../model'
import { useShop } from '../context'
import { assetUrl } from '../format'

defineProps<{ facts: AboutFact[] }>()
const { layout, root } = useShop()
const blocks: { icon: string; heading: string; text: string; link?: string }[] = [
  { icon: 'over-ons-tarieven.png', heading: 'Scherpe tarieven', text: 'Wij zijn totaalleverancier voor bedrijven, particulieren en organisaties. Door de goede en veelal rechtstreekse relaties met fabrikanten en leveranciers kunnen wij bewezen materialen en techniek leveren tegen zeer scherpe prijzen. Met ons koopt u als het ware de vruchten van een goed netwerk in combinatie met vakkennis en ervaring.' },
  { icon: 'over-ons-technische-dienst.png', heading: 'Eigen technische dienst', text: 'HVT Beregening is onze eigen technische dienst. Voor installatie en/of uitgebreid advies kunt u daarom ook bij ons terecht: ', link: 'www.hvtberegening.nl' },
]
const values = [
  { heading: 'Kwaliteit', text: 'Bewezen en beproefde producten' },
  { heading: 'Betrouwbaar', text: 'Verbeter uw werk door samen te werken met een ervaren en betrouwbare partner.' },
  { heading: 'Levering op locatie', text: 'Bezorging bij u op locatie, om u te ontzorgen' },
  { heading: 'Persoonlijke aandacht', text: 'Of je nu een professional, ondernemer of particulier bent, maatwerk vinden wij belangrijk.' },
]
</script>

<template>
  <AboutParts part="hero" />
  <div class="wrap">
    <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <span>Over ons</span></nav>
    <div class="about-story"><div><h2>Aquatechshop.nl</h2><p>Aquatechshop.nl is ontstaan vanuit HVT Beregening, een gespecialiseerd bedrijf in beregenings- en watertechniek. Dankzij de ervaring in de sector kunnen wij onze klanten optimaal van dienst zijn. Korte lijnen, klanttevredenheid en efficiëntie zijn onze uitgangspunten.</p></div><AboutParts part="facts" :facts="facts" /></div>
    <div class="about-blocks"><section v-for="block in blocks" :key="block.icon" class="about-block"><img :src="assetUrl(root, layout.version, block.icon)" alt="" width="64" height="64" loading="lazy"><div><h2>{{ block.heading }}</h2><p>{{ block.text }}<a v-if="block.link" :href="`https://${block.link}`">{{ block.link }}</a></p></div></section></div>
    <h2 class="centered">Waarom Aquatechshop?</h2>
    <div class="about-values"><div v-for="value in values" :key="value.heading" class="about-value"><strong>{{ value.heading }}</strong><span>{{ value.text }}</span></div></div>
    <AboutParts part="cta" />
  </div>
</template>
