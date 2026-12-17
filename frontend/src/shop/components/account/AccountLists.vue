<script setup lang="ts">
// Mijn account > Projectlijsten (storefront-project-list-pages.js): the overview and one list with the current prices
// and the buttons to put it in the cart or delete it.
import AccountNotice from './AccountNotice.vue'
import type { AccountPageContent } from '../../model'

defineProps<{ page: Extract<AccountPageContent, { kind: 'project-lists' | 'project-list' }> }>()
</script>

<template>
  <section v-if="page.kind === 'project-lists'" class="account-card"><h1>Projectlijsten</h1><AccountNotice :notice="page.notice" /><p v-if="page.status === 'business_only'">Projectlijsten zijn er voor zakelijke klanten.</p><p v-else-if="page.status === 'error'" class="form-error" role="alert">De lijsten konden niet worden opgehaald. Probeer het later opnieuw.</p><p v-else-if="page.status === 'empty'">Je hebt nog geen projectlijsten. Zet artikelen in je winkelwagen en kies <em>Opslaan als projectlijst</em>.</p><div v-else class="tablewrap"><table><thead><tr><th>Naam</th><th class="num">Regels</th><th class="num">Waarde excl. btw</th></tr></thead><tbody><tr v-for="list in page.lists" :key="list.id"><td data-label="Naam"><a :href="`${list.id}/`">{{ list.name }}</a><template v-if="list.note"><br><small class="muted">{{ list.note }}</small></template></td>
<td class="num" data-label="Regels">{{ list.lineCount }}</td><td class="num" data-label="Waarde excl. btw">{{ list.value }}</td></tr></tbody></table></div>
    <p><a class="button secondary" href="../">Terug naar Mijn account</a></p></section>
  <section v-else class="account-card"><h1>{{ page.name }}</h1><AccountNotice :notice="page.notice" />
    <p v-if="page.note">{{ page.note }}</p>
    <div class="tablewrap"><table><thead><tr><th>Artikel</th><th class="num">Aantal</th><th class="num">Prijs excl. btw</th><th class="num">Totaal excl. btw</th></tr></thead>
      <tbody><tr v-for="(line, index) in page.lines" :key="index" v-bind="line.available ? {} : { class: 'problem' }">
<td data-label="Artikel"><strong>{{ line.name }}</strong><br><small>Artikelnr.: {{ line.code }}</small><template v-if="!line.available"><br><small class="stock out">Niet meer leverbaar</small></template></td>
<td class="num" data-label="Aantal">{{ line.qty }}</td>
<td class="num" data-label="Prijs excl. btw">{{ line.unit }}</td>
<td class="num" data-label="Totaal excl. btw">{{ line.total }}</td></tr></tbody><tfoot><tr><th colspan="3">Totaal excl. btw</th><td class="num">{{ page.total }}</td></tr></tfoot></table></div>
    <p class="note">De prijzen zijn de prijzen van nu; ze worden niet bewaard met de lijst.</p>
    <div class="cart-actions">
      <form class="inline" method="post" action="winkelwagen/"><input type="hidden" name="mode" value="add"><button class="button" type="submit">Toevoegen aan winkelwagen</button></form>
      <form class="inline" method="post" action="winkelwagen/"><input type="hidden" name="mode" value="replace"><button class="button secondary" type="submit">Winkelwagen vervangen</button></form>
      <form class="inline" method="post" action="verwijderen/"><button class="button secondary" type="submit">Lijst verwijderen</button></form>
    </div>
    <p><a href="../">Alle projectlijsten</a></p></section>
</template>
