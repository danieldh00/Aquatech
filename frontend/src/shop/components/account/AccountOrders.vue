<script setup lang="ts">
// Mijn bestellingen (ordersPage() in storefront-order-pages.js): the open backorders on the first page and one page of
// the order history with paging.
import LeadTime from '../LeadTime.vue'
import type { AccountPageContent } from '../../model'
import { useShop } from '../../context'

defineProps<{ page: Extract<AccountPageContent, { kind: 'orders' }> }>()
const { root } = useShop()
</script>

<template>
  <section class="cart orders-page"><h1>Mijn bestellingen</h1>
    <template v-if="page.backorders.length">
      <h2 id="backorders">Openstaande backorders</h2>
      <p class="note">Deze artikelen zijn nog niet geleverd. De verwachte datum is indicatief.</p>
      <div class="tablewrap"><table class="cart-table"><thead><tr><th>Bestelling</th><th>Artikel</th><th class="num">In backorder</th><th>Verwacht</th></tr></thead><tbody><tr v-for="row in page.backorders" :key="`${row.orderId}-${row.code}`"><td><a :href="`${root}bestelling/${row.orderId}/`">{{ row.orderNumber }}</a></td><td data-label="Artikel">{{ row.name }}<br><small>Artikelnr.: {{ row.code }}</small></td><td class="num" data-label="In backorder">{{ row.qty }}</td><td data-label="Verwacht"><LeadTime :text="row.expected" /></td></tr></tbody></table></div>
    </template>
    <template v-if="page.rows.length">
      <div class="tablewrap"><table class="cart-table"><thead><tr><th>Bestelling</th><th>Datum</th><th>Status</th><th class="num">Totaal</th></tr></thead><tbody><tr v-for="order in page.rows" :key="order.id"><td><a :href="`${root}bestelling/${order.id}/`">{{ order.number }}</a></td><td data-label="Datum">{{ order.date }}</td><td data-label="Status">{{ order.status }}</td><td class="num" data-label="Totaal">{{ order.total }}</td></tr></tbody></table></div>
      <p v-if="page.pages > 1" class="note">Pagina {{ page.page }} van {{ page.pages }}<template v-if="page.page > 1"> · <a :href="`?pagina=${page.page - 1}`">Vorige</a></template><template v-if="page.page < page.pages"> · <a :href="`?pagina=${page.page + 1}`">Volgende</a></template></p>
    </template>
    <p v-else-if="page.hasAny">Deze pagina bevat geen bestellingen. <a href="?pagina=1">Naar de eerste pagina</a></p>
    <p v-else>Je hebt nog geen bestellingen geplaatst.</p>
    <p><a class="button" :href="root">Verder winkelen</a> <a class="button secondary" :href="`${root}account/`">Mijn account</a></p></section>
</template>
