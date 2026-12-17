<script setup lang="ts">
// The shop home page (ADR 0154, Melding: TAK-0163): hero, assortment strip, planner promotion, popular products,
// banners, product columns, benefits, brands, quote and the business request. Draws the view model of the old
// storefront 1-op-1; which blocks are on, which products show and the image variants are resolved in the model's source.
import CaptchaFields from '../components/CaptchaFields.vue'
import HomeImage from '../components/HomeImage.vue'
import HomeRow from '../components/HomeRow.vue'
import PlannerPromo from '../components/PlannerPromo.vue'
import ProductCard from '../components/ProductCard.vue'
import ShopLayout from '../components/ShopLayout.vue'
import type { HomePageModel } from '../model'
import { provideShop } from '../context'
import { productImageSrc } from '../format'

const props = defineProps<{
  model: HomePageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const model = props.model
const page = model.page
const root = `${props.rootPrefix ?? ''}${model.root}`
provideShop({ layout: model.layout, root })

/**
 * The address of a button from Beheer: a full address as it is, a path in the shop below the root.
 * @param link The link (empty = none).
 * @returns The address, or empty text.
 */
function hrefOf(link: string): string {
  if (!link) return ''
  return /^https?:/i.test(link) ? link : `${root}${link}`
}
</script>

<template>
  <ShopLayout wide>
    <section class="home-hero"><HomeImage v-if="page.hero.image" :image="page.hero.image" :width="page.hero.defaultImage ? 1440 : undefined" :height="page.hero.defaultImage ? 419 : undefined" :fetchpriority="page.hero.defaultImage ? 'high' : undefined" /><div v-if="page.hero.title || page.hero.text || page.hero.button" class="home-hero-text"><h1 v-if="page.hero.title">{{ page.hero.title }}</h1><p v-if="page.hero.text">{{ page.hero.text }}</p><a v-if="page.hero.button && hrefOf(page.hero.href)" class="button" :href="hrefOf(page.hero.href)">{{ page.hero.button }}</a></div></section>
    <div v-if="page.empty" class="wrap"><p class="muted">De webshop wordt gevuld. Kom snel terug.</p></div>
    <template v-else>
      <section class="assortment"><div class="wrap assortment-inner"><div class="assortment-title"><h2>Assortiment</h2><p>Alles voor jouw project</p></div><div class="assortment-strip"><a v-for="tile in page.tiles" :key="tile.slug" class="assortment-tile" :href="`${root}groep/${tile.slug}/`"><span class="product-image"><img v-if="tile.image" :src="productImageSrc(root, tile.image, true)" alt="" loading="lazy"><span v-else class="no-image" aria-hidden="true"></span></span><span>{{ tile.name }}</span></a></div></div></section>
      <PlannerPromo />
      <section v-if="page.popular?.mode === 'tabs'" class="wrap home-tabs"><input id="tab-best" type="radio" name="home-tab" checked><input id="tab-popular" type="radio" name="home-tab"><div class="tab-labels"><label for="tab-best">Meest verkocht</label><label for="tab-popular">Populaire producten</label></div><div class="tab-panel panel-best"><div class="product-grid"><ProductCard v-for="product in page.popular.best" :key="product.code" :product="product" /></div></div><div class="tab-panel panel-popular"><div class="product-grid"><ProductCard v-for="product in page.popular.featured" :key="product.code" :product="product" /></div></div></section>
      <section v-else-if="page.popular?.mode === 'single'" class="wrap"><h2 class="centered">Populaire producten</h2><div class="product-grid"><ProductCard v-for="product in page.popular.featured" :key="product.code" :product="product" /></div></section>
      <section v-if="page.banners?.length" class="home-banners"><template v-for="(item, index) in page.banners" :key="index"><a v-if="item.href" class="home-banner" :href="hrefOf(item.href)"><HomeImage v-if="item.image" :image="item.image" lazy sizes="(max-width: 800px) 100vw, 50vw" /><span class="home-banner-text"><strong v-if="item.title">{{ item.title }}</strong><span v-if="item.button" class="button">{{ item.button }}</span></span></a><div v-else class="home-banner"><HomeImage v-if="item.image" :image="item.image" lazy sizes="(max-width: 800px) 100vw, 50vw" /><span class="home-banner-text"><strong v-if="item.title">{{ item.title }}</strong><span v-if="item.button" class="button">{{ item.button }}</span></span></div></template></section>
      <section v-if="page.columns?.length" class="wrap"><div class="group-columns"><div v-for="(column, index) in page.columns" :key="index"><h2><a v-if="column.group" :href="`${root}groep/${column.group}/`">{{ column.title }}</a><template v-else>{{ column.title }}</template></h2><template v-if="column.rows.length"><HomeRow v-for="row in column.rows" :key="row.code" :product="row" /></template><p v-else class="muted">Binnenkort meer producten.</p></div></div></section>
      <section v-if="page.benefits?.length" class="benefits"><div class="wrap benefits-inner"><div v-for="(item, index) in page.benefits" :key="index" class="benefit"><img v-if="item.image" :src="`${root}${item.image}`" alt="" width="50" height="50" loading="lazy"><div><strong>{{ item.title }}</strong><span>{{ item.text }}</span></div></div></div></section>
      <section v-if="page.brands" class="wrap"><h2 v-if="page.brands.title" class="centered">{{ page.brands.title }}</h2><div class="brands"><img v-for="(item, index) in page.brands.items" :key="index" :src="`${root}${item.image}`" :alt="item.name" height="70" loading="lazy"></div></section>
      <section v-if="page.quote" class="home-quote"><div class="home-quote-card"><h2>{{ page.quote.head }}<template v-if="page.quote.last">{{ ' ' }}<em>{{ page.quote.last }}</em></template></h2><ul class="home-quote-points"><li><b>Topmerken</b><span>Alleen merken die hun waarde bewezen hebben.</span></li><li><b>Jaren bruikbaar</b><span>Producten die langer meegaan, dus minder vervangen.</span></li><li><b>Advies van de specialist</b><span>We helpen je kiezen wat bij je project past.</span></li></ul></div></section>
      <section v-if="page.business" :class="`business${page.business.form ? ' with-form' : ''}`"><HomeImage v-if="page.business.image" :image="page.business.image" lazy /><div class="business-text"><h2>{{ page.business.title }}</h2><p v-if="page.business.text">{{ page.business.text }}</p><a v-if="page.business.button && !page.business.form" class="button" :href="hrefOf(page.business.href)">{{ page.business.button }}</a></div>
        <template v-if="page.business.form"><div v-if="page.business.form.sent === 'ja'" id="zakelijk" class="business-form"><p class="business-sent">Bedankt voor je aanvraag. We nemen zo snel mogelijk contact met je op.</p></div>
        <form v-else id="zakelijk" class="business-form" method="post" :action="`${root}zakelijk-aanvraag/`">
<p v-if="page.business.form.sent === 'fout'" class="error" role="alert">Versturen is niet gelukt. Controleer je gegevens en probeer het opnieuw, of bel ons.</p>
<label>Bedrijfsnaam*<input name="company" required maxlength="120" autocomplete="organization"></label>
<label>E-mail*<input type="email" name="email" required maxlength="120" autocomplete="email"></label>
<label>Telefoonnummer*<input type="tel" name="phone" required maxlength="30" autocomplete="tel"></label>
<label>Bericht (optioneel)<textarea name="message" rows="4" maxlength="1000"></textarea></label>
<label class="trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
<CaptchaFields action="business_request" />
<button class="button" type="submit">Verstuur</button>
</form></template></section>
    </template>
  </ShopLayout>
</template>
