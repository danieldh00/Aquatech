<script setup lang="ts">
// The wholesale window of the shop (ADR 0154, Melding: TAK-0171): paste box, last orders to order again and the quick
// order list with every orderable article. Draws the view model of the old storefront 1-op-1; the prices at the minimum
// quantity and at every tier are resolved in the model's source. A large catalogue comes in pages (`page.list`). The forms post to the real wholesale window.
import ShopLayout from '../components/ShopLayout.vue'
import type { WholesalePageModel } from '../model'
import { provideShop } from '../context'
import { formatPrice } from '../format'

const props = defineProps<{
  model: WholesalePageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const model = props.model
const page = model.page
const root = `${props.rootPrefix ?? ''}${model.root}`
provideShop({ layout: model.layout, root })
const formAction = props.rootPrefix ? `${root}groothandel/` : './'
const placeholder = 'SP-100\t50\nDR-16-25\t200'
const notice = page.notice ?? null
const noticeWarns = notice !== null && (notice.problems.length > 0 || notice.skipped.length > 0 || !notice.added)
</script>

<template>
  <ShopLayout>
    <section class="wholesale"><h1>Groothandel</h1>
      <p class="note">Je ziet je groothandelsprijzen, alle bedragen zijn exclusief btw.{{ page.discount > 0 ? ` Je hebt een vaste korting van ${page.discount}%; bij een staffelkorting geldt steeds de hoogste van de twee.` : '' }} Artikelen kunnen een verpakkingseenheid of minimale afname hebben: een aantal dat daar niet bij past, ronden we naar boven af.</p>
      <div v-if="notice" :class="`wholesale-notice${noticeWarns ? ' warn' : ''}`" role="status"><p v-if="notice.added > 0"><strong>{{ notice.added }} {{ notice.added === 1 ? 'artikel' : 'artikelen' }} in je winkelwagen.</strong> <a :href="`${root}winkelwagen/`">Naar je winkelwagen</a></p><p v-else><strong>Er is niets aan je winkelwagen toegevoegd.</strong></p><template v-if="notice.adjusted.length"><p>Aantal aangepast aan de verpakkingseenheid of minimale afname:</p><ul><li v-for="entry in notice.adjusted" :key="entry.code">{{ entry.code }}: {{ entry.from }} → {{ entry.to }} ({{ entry.reason }})</li></ul></template><template v-if="notice.problems.length"><p>Niet toegevoegd:</p><ul><li v-for="(problem, index) in notice.problems" :key="index">{{ problem.text }}: {{ problem.message }}</li></ul></template><p v-if="notice.skipped.length">Je winkelwagen is vol; deze artikelen pasten er niet meer bij: {{ notice.skipped.join(', ') }}. Plaats eerst deze bestelling en bestel de rest daarna.</p></div>
      <section class="wholesale-block"><h2>Bestellen op artikelcode</h2>
        <form method="post" :action="formAction" class="wholesale-paste">
          <input type="hidden" name="action" value="plakken">
          <label for="wholesale-list">Plak een lijst met per regel een artikelcode en een aantal, bijvoorbeeld uit Excel (kolom A de code, kolom B het aantal).</label>
          <textarea id="wholesale-list" name="lijst" rows="6" maxlength="20000" :placeholder="placeholder" required :value="page.pasted ?? ''"></textarea>
          <p><button class="button" type="submit">Toevoegen aan winkelwagen</button></p>
        </form></section>
      <section v-if="page.recent.length" class="wholesale-block"><h2>Eerder besteld</h2>
        <p class="muted">Zet alle artikelen van een eerdere bestelling met één klik in je winkelwagen. De prijzen en de voorraad van nu gelden.</p>
        <div class="tablewrap"><table class="cart-table"><thead><tr><th>Bestelling</th><th>Datum</th><th class="num">Totaal</th><th></th></tr></thead><tbody><tr v-for="order in page.recent" :key="order.id"><td><a :href="`${root}bestelling/${order.id}/`">{{ order.number }}</a></td><td data-label="Datum">{{ order.date }}</td><td class="num" data-label="Totaal">{{ formatPrice(order.total) }}</td>
          <td><form method="post" :action="formAction"><input type="hidden" name="action" value="opnieuw"><input type="hidden" name="orderId" :value="order.id"><button class="button secondary" type="submit">Opnieuw bestellen</button></form></td></tr></tbody></table></div></section>
      <section class="wholesale-block"><h2>Snelbestellijst</h2>
        <form v-if="page.list" method="get" :action="formAction" class="wholesale-toolbar" role="search">
          <label class="form-field"><span>Zoeken</span><input type="search" name="zoek" maxlength="80" :value="page.list.search" placeholder="Naam of artikelnummer" autocomplete="off"></label>
          <label class="form-field"><span>Categorie</span><select name="categorie"><option value="">Alle categorieën</option><option v-for="category in page.categories" :key="category.slug" :value="category.slug" :selected="category.slug === page.list.category">{{ category.name }}</option></select></label>
          <button class="button secondary" type="submit">Zoeken</button>
        </form>
        <p v-if="page.list" class="muted">{{ page.list.countText }}. Aantallen die je invult, blijven staan als je verder zoekt of naar een andere pagina gaat.</p>
        <form method="post" :action="formAction" class="wholesale-list" data-wholesale-form :data-wholesale-paged="page.list ? '' : undefined">
          <input type="hidden" name="action" value="bestellen">
          <div v-if="!page.list" class="wholesale-toolbar">
            <label class="form-field"><span>Zoeken</span><input type="search" data-wholesale-search placeholder="Naam of artikelnummer" autocomplete="off"></label>
            <label class="form-field"><span>Categorie</span><select data-wholesale-category><option value="">Alle categorieën</option><option v-for="category in page.categories" :key="category.slug" :value="category.slug">{{ category.name }}</option></select></label>
          </div>
          <div class="tablewrap"><table class="cart-table wholesale-table"><thead><tr><th>Artikel</th><th class="num">Prijs excl. btw</th><th>Afname</th><th>Voorraad</th><th>Aantal</th></tr></thead>
            <tbody>
              <tr v-for="row in page.rows" :key="row.code" data-wholesale-row :data-search="row.search" :data-category="row.category">
                <td><strong>{{ row.name }}</strong><br><small class="muted">Artikelnr.: {{ row.code }}{{ row.meta ? ` · ${row.meta}` : '' }}</small></td>
                <td class="num" data-label="Prijs excl. btw"><strong>{{ formatPrice(row.price) }}</strong> <small class="muted">per {{ row.unit }}</small><small v-for="tier in row.tiers" :key="tier.minQty" class="tier">vanaf {{ tier.minQty }}: {{ formatPrice(tier.price) }}</small></td>
                <td data-label="Afname">{{ row.terms }}<span v-if="!row.terms" class="muted">–</span></td>
                <td data-label="Voorraad"><span :class="`stock ${row.inStock ? 'in' : 'out'}`">{{ row.inStock ? 'Op voorraad' : 'Niet op voorraad' }}</span></td>
                <td data-label="Aantal"><input type="number" :name="`q:${row.code}`" min="0" max="9999" inputmode="numeric" data-wholesale-qty :data-pack="row.packSize" :data-minimum="row.minimum" :aria-label="`Aantal ${row.name}`"></td>
              </tr>
            </tbody></table></div>
          <p class="muted" data-wholesale-empty :hidden="!page.list || page.rows.length > 0">Geen artikelen gevonden.</p>
          <nav v-if="page.list?.pages" class="pager" aria-label="Pagina's"><a v-for="link in page.list.pages.links" :key="link.number" :href="link.href" :aria-current="link.current ? 'page' : undefined">{{ link.number }}</a><a v-if="page.list.pages.nextHref" :href="page.list.pages.nextHref">Volgende</a></nav>
          <div class="wholesale-bar"><span data-wholesale-summary>Vul bij de artikelen een aantal in.</span><button class="button" type="submit">Alles in winkelwagen</button></div>
        </form></section>
    </section>
  </ShopLayout>
</template>
