<script setup lang="ts">
// The block Retourneren under an order (returnsBlock in storefront-return-pages.js): earlier returns with the button to
// withdraw a requested one, and the form to request a new return. The forms post to the order address (`here`).
import type { OrderContent } from '../../model'

defineProps<{
  returns: NonNullable<OrderContent['returns']>
  /** The order address the forms post to: empty on the real page, the real address on the /test/ preview. */
  here: string
}>()
</script>

<template>
  <h2>Retourneren</h2><p v-if="returns.error && !returns.form" class="form-error" role="alert">{{ returns.error }}</p><ul v-if="returns.earlier.length" class="return-list"><li v-for="record in returns.earlier" :key="record.id" class="return-card"><div class="return-head"><strong>{{ record.number }}</strong><span :class="`status-badge status-${record.status}`">{{ record.statusLabel }}</span><span class="return-date">{{ record.date }}</span></div>
<ul class="return-lines"><li v-for="(line, index) in record.lines" :key="index"><template v-if="line.kind === 'ok'"><span class="return-ok">Goedgekeurd:</span>{{ ' ' }}</template><template v-else-if="line.kind === 'no'"><span class="return-no">Afgewezen:</span>{{ ' ' }}</template>{{ line.text }}</li></ul><p v-if="record.decisionNote" class="return-note">{{ record.decisionNote }}</p><p v-if="record.rejected" class="return-note">Een afgewezen retour kan niet opnieuw worden ingediend.</p><p v-if="record.credit" class="return-note">Creditnota {{ record.credit }}</p><form v-if="record.withdraw" class="inline" method="post" :action="`${here}retour/${record.id}/intrekken`"><button class="button secondary" type="submit">Retour intrekken</button></form></li></ul><template v-if="returns.form"><p v-if="returns.error" class="form-error" role="alert">{{ returns.error }}</p>
<form class="return-form" method="post" :action="`${here}retour`">
<div class="tablewrap"><table class="cart-table"><thead><tr><th>Artikel</th><th class="num">Nog terug te sturen</th><th class="num">Terug</th></tr></thead><tbody><tr v-for="line in returns.form.lines" :key="line.code"><td>{{ line.name }}<br><small>Artikelnr.: {{ line.code }}</small></td><td class="num" data-label="Nog terug te sturen">{{ line.qty }}</td><td class="num" data-label="Terug"><input :name="`qty:${line.code}`" type="number" min="0" :max="line.qty" :value="line.value" placeholder="0" inputmode="numeric" :aria-label="`Aantal terug van ${line.name}`"></td></tr></tbody></table></div>
<label class="form-field"><span>Reden</span><select name="reason" required><option value="">Kies een reden</option><option v-for="reason in returns.form.reasons" :key="reason.key" :value="reason.key" :selected="reason.selected">{{ reason.label }}</option></select></label>
<label class="form-field"><span>Toelichting (optioneel)</span><textarea name="note" rows="3" maxlength="1000" :value="returns.form.note"></textarea></label>
<p class="note">Je kunt tot {{ returns.form.until }} (Nederlandse tijd) een retour aanvragen. Na goedkeuring sturen we je het retouradres.</p>
<button class="button" type="submit">Retour aanvragen</button>
</form></template><p v-else-if="returns.closedNote" class="note">{{ returns.closedNote }}</p>
</template>
