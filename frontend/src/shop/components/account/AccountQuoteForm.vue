<script setup lang="ts">
// The quote request form below the cart (quoteFormPage in storefront-project-list-pages.js, Melding: TAK-0176): project
// details and, when the customer has project lists, the list the request belongs to. The form posts to the old storefront.
import type { AccountPageContent } from '../../model'

defineProps<{ page: Extract<AccountPageContent, { kind: 'quote-form' }> }>()
</script>

<template>
  <section class="account-card"><h1>Offerte aanvragen</h1><div v-if="page.error" class="form-error" role="alert"><p>{{ page.error }}</p></div>
    <p>Vertel ons kort waarvoor je de offerte nodig hebt. We controleren de prijzen en sturen je de offerte. Je winkelwagen blijft bewaard.</p>
    <form method="post" action="./" class="form-grid">
      <label>Projectnaam <input type="text" name="name" maxlength="120" :value="page.values.name"></label>
      <label>Gewenste leverdatum <input type="date" name="wish_date" :value="page.values.wishDate"></label>
      <label class="full">Leveradres project <input type="text" name="address" maxlength="300" :value="page.values.address" placeholder="Straat, huisnummer, postcode en plaats"></label>
      <label>Contactpersoon <input type="text" name="contact_name" maxlength="120" :value="page.values.contactName"></label>
      <label>Telefoon contactpersoon <input type="tel" name="contact_phone" maxlength="40" :value="page.values.contactPhone"></label>
      <label>OFA-aanvraagnummer <input type="text" name="ofa_number" maxlength="120" :value="page.values.ofaNumber"></label>
      <label v-if="page.lists.length">Projectlijst <select name="project_list_id"><option value="">Geen</option><option v-for="list in page.lists" :key="list.id" :value="list.id" :selected="list.selected">{{ list.name }}</option></select></label>
      <label class="full">Opmerking <textarea name="remark" rows="4" maxlength="600" :value="page.values.remark"></textarea></label>
      <p class="form-actions full"><button class="button" type="submit">Offerte aanvragen</button> <a class="button secondary" href="../">Terug naar de winkelwagen</a></p>
    </form></section>
</template>
