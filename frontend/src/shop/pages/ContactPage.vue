<script setup lang="ts">
// The shop contact page (ADR 0154, Melding: TAK-0171): three tiles (call, mail, FAQ) and the contact form with the
// subject as radio chips. Draws the view model of the old storefront 1-op-1; whether the form works and the outcome of a
// send are resolved in the model's source. The form posts to the real contact page (also from the /test/ preview).
import CaptchaFields from '../components/CaptchaFields.vue'
import ShopLayout from '../components/ShopLayout.vue'
import type { ContactPageModel } from '../model'
import { provideShop } from '../context'

const props = defineProps<{
  model: ContactPageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const model = props.model
const page = model.page
const root = `${props.rootPrefix ?? ''}${model.root}`
provideShop({ layout: model.layout, root })
const formAction = props.rootPrefix ? `${root}contact/` : './'
const fields = [
  { name: 'name', label: 'Naam', type: 'text', autocomplete: 'name', required: true, max: 120 },
  { name: 'email', label: 'E-mailadres', type: 'email', autocomplete: 'email', required: true, max: 254 },
  { name: 'phone', label: 'Telefoon', type: 'tel', autocomplete: 'tel', required: false, max: 40 },
  { name: 'orderNumber', label: 'Bestelnummer', type: 'text', autocomplete: 'off', required: false, max: 40 },
]
</script>

<template>
  <ShopLayout>
    <nav class="crumbs" aria-label="Kruimelpad"><a :href="root">Shop</a> › <span>Contact</span></nav>
    <h1>Contact</h1><p class="contact-lead">Kies hoe je ons wilt bereiken. Voor de meeste vragen staat het antwoord al bij de veelgestelde vragen.</p><div class="contact-tiles"><div v-if="page.phone" class="contact-tile"><b>Bellen</b><a :href="page.phone.link">{{ page.phone.text }}</a></div><div v-if="page.email" class="contact-tile"><b>Mailen</b><p>Antwoord binnen één werkdag</p><a :href="`mailto:${page.email}`">{{ page.email }}</a></div><div class="contact-tile"><b>Veelgestelde vragen</b><p>Bezorgen, retour, betalen</p><a :href="`${root}pagina/${page.faqSlug}/`">Bekijk de antwoorden ›</a></div></div>
    <section id="bericht" class="account-card contact-card"><h2>Stuur ons een bericht</h2>
      <p v-if="page.sent" class="form-info" role="status">Bedankt voor je bericht. We reageren binnen één werkdag.</p>
      <template v-else-if="page.formOn">
        <p v-if="page.error" class="form-error" role="alert">{{ page.error }}</p>
        <form method="post" :action="formAction" class="account-form contact-form">
          <div class="contact-pair"><label v-for="field in fields.slice(0, 2)" :key="field.name" class="form-field">{{ field.label }}<small v-if="!field.required"> (optioneel)</small><input :type="field.type" :name="field.name" :value="page.values[field.name] || ''" :maxlength="field.max" :autocomplete="field.autocomplete" :required="field.required"></label></div>
          <div class="contact-pair"><label v-for="field in fields.slice(2)" :key="field.name" class="form-field">{{ field.label }} <small>(optioneel)</small><input :type="field.type" :name="field.name" :value="page.values[field.name] || ''" :maxlength="field.max" :autocomplete="field.autocomplete"></label></div>
          <fieldset class="contact-topics"><legend>Onderwerp</legend><template v-for="(subject, index) in page.subjects" :key="subject.key"><input :id="`contact-subject-${subject.key}`" type="radio" name="subject" :value="subject.key" class="contact-radio" :checked="page.values.subject === subject.key" :required="index === 0"><label class="contact-chip" :for="`contact-subject-${subject.key}`">{{ subject.label }}</label></template></fieldset>
          <label class="form-field">Je bericht<textarea name="message" rows="6" minlength="10" maxlength="4000" required :value="page.values.message || ''"></textarea></label>
          <label class="trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
          <input type="hidden" name="opened" :value="page.openedAt">
          <CaptchaFields action="contact" />
          <button class="button" type="submit">Versturen</button>
          <p class="account-aside">We reageren binnen één werkdag. Je gegevens gebruiken we alleen om je vraag te beantwoorden.</p>
        </form>
      </template>
      <p v-else class="account-aside">Het contactformulier is nu niet beschikbaar. Bel of mail ons rechtstreeks.</p>
    </section>
  </ShopLayout>
</template>
