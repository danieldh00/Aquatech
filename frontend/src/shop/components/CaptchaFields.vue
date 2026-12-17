<script setup lang="ts">
// The fields a form needs for the invisible captcha: the hidden token field and Google's notice. Nothing when the captcha is off.
import { useShop } from '../context'

defineProps<{ action: string }>()
const { layout } = useShop()
</script>

<template>
  <template v-if="layout.shop.captcha"><input type="hidden" name="captchaToken" value="" :data-site-key="layout.shop.captcha" :data-captcha-action="action">
<p class="captcha-note">Deze site wordt beschermd door reCAPTCHA. Het <a href="https://policies.google.com/privacy" rel="noopener noreferrer" target="_blank">privacybeleid</a> en de <a href="https://policies.google.com/terms" rel="noopener noreferrer" target="_blank">servicevoorwaarden</a> van Google zijn van toepassing.</p></template>
</template>
