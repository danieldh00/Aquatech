<script setup lang="ts">
import { computed } from 'vue'

import SettingsForm, { type SettingsSection } from '@/components/settings/SettingsForm.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { moduleOn } from '@/session'

/**
 * Beheer > Instellingen: general settings of the organisation. Microsoft 365 mail and the AI key live under
 * Beheer > Koppelingen (their own screens), like the other connections.
 */

const allSections: SettingsSection[] = [
  {
    title: 'Algemeen',
    fields: [
      { key: 'appPublicUrl', label: 'Openbaar adres van de app', hint: 'Basis voor klantlinks in mails en de AI-koppeling, bijv. https://hub.example.nl/app/.' },
      { key: 'debugMode', label: 'Foutopsporing', hint: 'Beheerders zien bij een fout de details in plaats van een algemene melding.' },
    ],
  },
  {
    title: 'Bewaartermijnen',
    fields: [
      { key: 'auditRetentionDays', label: 'Auditlog (dagen)' },
      { key: 'logRetentionDays', label: 'Applicatielogboek (dagen)' },
      { key: 'logErrorRetentionDays', label: 'Foutregels (dagen)', hint: 'Mislukte achtergrondtaken en opgeloste meldingen van de bewaking.' },
      { key: 'ipRetentionDays', label: 'IP-adressen (dagen)' },
    ],
  },
  {
    title: 'Webshop: online betalen',
    fields: [
      { key: 'shopPublicUrl', label: 'Webadres van de webshop', hint: 'Klanten keren na het betalen hierheen terug, bijv. https://shop.example.nl/.' },
      { key: 'mollieApiKey', label: 'API-sleutel van Mollie', hint: 'live_… of test_…; wordt versleuteld bewaard. Zonder sleutel en webadres geen online betalen.' },
    ],
  },
  {
    title: 'Webshop: nieuwe techniek',
    fields: [
      { key: 'shopVueProduct', label: 'Productpagina via nieuwe techniek', hint: 'Aan: de productpagina komt uit de nieuwe app (zelfde uiterlijk). Uit: de oude pagina. Proefversie altijd op /test/product/<naam>/.' },
      { key: 'shopVueBrowse', label: 'Categoriepagina’s via nieuwe techniek', hint: 'Aan: de pagina’s van hoofdcategorieën en categorieën komen uit de nieuwe app (zelfde uiterlijk). Uit: de oude pagina. Proefversie altijd op /test/groep/<naam>/ en /test/categorie/<naam>/.' },
      { key: 'shopVueSearch', label: 'Zoekpagina via nieuwe techniek', hint: 'Aan: de zoekpagina komt uit de nieuwe app (zelfde uiterlijk). Uit: de oude pagina. Proefversie altijd op /test/zoeken/?q=<zoekterm>.' },
      { key: 'shopVueCart', label: 'Winkelwagen via nieuwe techniek', hint: 'Aan: de winkelwagen komt uit de nieuwe app (zelfde uiterlijk en werking). Uit: de oude pagina. Proefversie altijd op /test/winkelwagen/ (formulieren werken daar op de echte winkelwagen).' },
      { key: 'shopVueContact', label: 'Contactpagina via nieuwe techniek', hint: 'Aan: de contactpagina komt uit de nieuwe app (zelfde uiterlijk en werking). Uit: de oude pagina. Proefversie altijd op /test/contact/ (het formulier werkt daar op de echte contactpagina).' },
      { key: 'shopVueWholesale', label: 'Groothandelsvenster via nieuwe techniek', hint: 'Aan: het groothandelsvenster komt uit de nieuwe app (zelfde uiterlijk en werking). Uit: de oude pagina. Proefversie altijd op /test/groothandel/ (inloggen als groothandelsklant).' },
      { key: 'shopVueCms', label: "Kennisbank, adviespagina's en vaste pagina's via nieuwe techniek", hint: "Aan: Over ons, vaste pagina's, kennisbank en advies komen uit de nieuwe app (zelfde uiterlijk). Uit: de oude pagina's. Proefversie altijd op /test/ voor het gewone adres, bijvoorbeeld /test/kennisbank/." },
      { key: 'shopVueHome', label: 'Startpagina via nieuwe techniek', hint: 'Aan: de startpagina van de webshop komt uit de nieuwe app (zelfde uiterlijk). Uit: de oude pagina. Proefversie altijd op /test/.' },
      { key: 'shopVueAccount', label: 'Inloggen en Mijn account via nieuwe techniek', hint: 'Aan: inloggen, registreren, wachtwoord vergeten, e-mail bevestigen, Mijn account, Mijn bestellingen, projectlijsten en offertes komen uit de nieuwe app (zelfde uiterlijk). Formulieren blijven door de oude shop verwerkt. Uit: de oude pagina\'s. Proefversie altijd op /test/ voor het gewone adres, bijvoorbeeld /test/inloggen/.' },
      { key: 'shopVueCheckout', label: 'Afrekenen en bestelpagina via nieuwe techniek', hint: 'Staat standaard aan: afrekenen (ook na een foutmelding), de bedankpagina en de pagina van een bestelling komen uit de nieuwe app (zelfde uiterlijk). Alleen uitzetten bij een storing: dan tonen de oude pagina\'s. Proefversie altijd op /test/afrekenen/.' },
      { key: 'shopPhpModels', label: 'Paginagegevens uit de nieuwe app', hint: 'Staat standaard aan: de nieuwe app stelt de gegevens van de webshoppagina\'s zelf samen (nu de contactpagina). Alleen uitzetten bij een storing: dan haalt hij ze weer bij de oude shop op.' },
    ],
  },
  {
    title: 'Webshop: offerte aanvragen',
    fields: [
      { key: 'shopQuoteRequestMinEuro', label: 'Vanaf bedrag (euro excl. btw)', hint: 'Zakelijke klanten zien de knop Offerte aanvragen vanaf dit bedrag. Aan/uit staat bij Modules.' },
    ],
  },
  {
    title: 'Mobiele app',
    fields: [
      { key: 'pwaAttentionDays', label: 'Aandacht nodig (dagen)', hint: 'Waarschuw zoveel dagen voor het einde van de free time, en als een leverancier zoveel dagen een bestelling niet bevestigt.' },
    ],
  },
]

/** Sections of a module (Beheer > Modules), by title: hidden while that module is off. */
const sectionModules: Record<string, string> = {
  'Webshop: online betalen': 'webshop',
  'Webshop: nieuwe techniek': 'webshop',
  'Webshop: offerte aanvragen': 'webshop-offerte',
  'Mobiele app': 'pwa',
}

const sections = computed(() => allSections.filter((section) => sectionModules[section.title] === undefined || moduleOn(sectionModules[section.title] ?? '')))
</script>

<template>
  <UiPageHeader
    title="Instellingen"
    subtitle="Algemene instellingen van de organisatie. Een wijziging geldt meteen."
  />
  <SettingsForm :sections="sections" />
</template>
