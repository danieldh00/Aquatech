<script setup lang="ts">
// Mijn account > Offertes (storefront-shop-quote-pages.js): the overview and one quote with its lines and, while it is
// open, the form "Akkoord, bestellen".
import AccountNotice from './AccountNotice.vue'
import type { AccountPageContent } from '../../model'

defineProps<{ page: Extract<AccountPageContent, { kind: 'quotes' | 'quote' }> }>()
</script>

<template>
  <section v-if="page.kind === 'quotes'" class="account-card"><h1>Offertes</h1><AccountNotice :notice="page.notice" /><p v-if="page.status === 'business_only'">Offertes zijn er voor zakelijke klanten.</p><p v-else-if="page.status === 'error'" class="form-error" role="alert">De offertes konden niet worden opgehaald. Probeer het later opnieuw.</p><p v-else-if="page.status === 'empty'">Je hebt nog geen offertes. Zet artikelen in je winkelwagen en kies <em>Offerte aanvragen</em>.</p><div v-else class="tablewrap"><table><thead><tr><th>Offerte</th><th>Status</th><th>Geldig t/m</th><th class="num">Bedrag excl. btw</th></tr></thead><tbody><tr v-for="quote in page.quotes" :key="quote.id"><td data-label="Offerte"><a v-if="quote.link" :href="`${quote.id}/`">{{ quote.number }}</a><template v-else>{{ quote.number }}</template><template v-if="quote.title"><br><small class="muted">{{ quote.title }}</small></template></td>
<td data-label="Status">{{ quote.status }}</td>
<td data-label="Geldig t/m">{{ quote.validUntil }}</td>
<td class="num" data-label="Bedrag excl. btw">{{ quote.amount }}</td></tr></tbody></table></div>
    <p><a class="button secondary" href="../">Terug naar Mijn account</a></p></section>
  <section v-else class="account-card"><h1>Offerte {{ page.number }}</h1><AccountNotice :notice="page.notice" />
    <p><strong>Status:</strong> {{ page.status }}{{ page.validUntil ? ` · geldig t/m ${page.validUntil}` : '' }}{{ page.reference ? ` · referentie ${page.reference}` : '' }}</p>
    <p v-if="page.title">{{ page.title }}</p><p v-if="page.deliveryAddress"><strong>{{ page.workAddress ? 'Werkadres' : 'Afleveradres' }}:</strong> {{ page.deliveryAddress }}</p>
    <p><a class="button secondary" href="offerte.pdf">Download als PDF</a></p>
    <div class="tablewrap"><table><thead><tr><th>Artikel</th><th class="num">Aantal</th><th class="num">Prijs excl. btw</th><th class="num">Totaal excl. btw</th></tr></thead>
      <tbody><tr v-for="(line, index) in page.lines" :key="index"><td data-label="Artikel"><strong>{{ line.description }}</strong><template v-if="line.code"><br><small>Artikelnr.: {{ line.code }}</small></template><template v-for="row in line.contents" :key="row"><br><small>{{ row }}</small></template></td>
<td class="num" data-label="Aantal">{{ line.quantity }}</td>
<td class="num" data-label="Prijs excl. btw">{{ line.unit }}</td>
<td class="num" data-label="Totaal excl. btw">{{ line.amount }}</td></tr></tbody><tfoot><tr><th colspan="3">Totaal excl. btw</th><td class="num">{{ page.excl }}</td></tr>
<tr><th colspan="3">Btw</th><td class="num">{{ page.vat }}</td></tr>
<tr><th colspan="3">Totaal incl. btw</th><td class="num">{{ page.total }}</td></tr></tfoot></table></div>
    <p v-if="page.intro" class="note">{{ page.intro }}</p>
    <form v-if="page.canRespond" method="post" action="akkoord/" class="form-grid">
      <input type="hidden" name="version" :value="page.version">
      <h2 class="full">Akkoord, bestellen</h2>
      <label class="full">Ander {{ page.workAddress ? 'werkadres' : 'afleveradres' }} (leeg laten voor het adres van de offerte) <textarea name="delivery_address" rows="3" maxlength="400" placeholder="Straat en huisnummer&#10;Postcode en plaats"></textarea></label>
      <label class="full">Projectnaam of notitie voor deze bestelling <input type="text" name="project_note" maxlength="300"></label>
      <label class="full"><input type="checkbox" name="terms" value="ja" required> <template v-if="page.termsFile">Ik ga akkoord met deze offerte en met de <a href="voorwaarden.pdf">algemene voorwaarden</a>.</template><template v-else>Ik ga akkoord met deze offerte en de voorwaarden.</template></label>
      <p class="form-actions full"><button class="button" type="submit">Akkoord, bestellen</button></p>
    </form>
    <p><a href="../">Alle offertes</a></p></section>
</template>
