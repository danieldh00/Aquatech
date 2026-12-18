<script setup lang="ts">
// The form "Mail mij als hij weer binnen is" for an item that is out of stock.
import CaptchaFields from './CaptchaFields.vue'
import { useShop } from '../context'

defineProps<{ code: string; status: string }>()
const { root } = useShop()
</script>

<template>
  <form id="voorraadmelding" class="stock-alert" method="post" :action="`${root}voorraadmelding/`">
    <h2>Mail mij als hij weer binnen is</h2>
    <p v-if="status === 'ja'" class="form-info" role="status">Gelukt: je krijgt één mail zodra dit artikel weer te bestellen is.</p>
    <p v-else-if="status === 'fout'" class="form-error" role="alert">Aanmelden is niet gelukt. Controleer je e-mailadres en probeer het opnieuw.</p>
    <input type="hidden" name="code" :value="code">
    <label class="trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
    <label class="form-field"><span>E-mailadres</span><input name="email" type="email" required maxlength="200" autocomplete="email"><small>We mailen je één keer en wissen je adres daarna.</small></label>
    <CaptchaFields action="stock_alert" />
    <button class="button" type="submit">Mail mij</button>
  </form>
</template>
