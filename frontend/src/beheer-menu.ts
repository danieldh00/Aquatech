import type { RouteLocationRaw } from 'vue-router'

import { moduleOfBeheerScreen } from './beheer-modules'

/** One entry of the in-page Beheer menu. */
export interface BeheerItem {
  readonly label: string
  readonly to: RouteLocationRaw
  /** Only shown to a user whose role has this right (the route checks it too). */
  readonly right: string
  /** Extra search words for "Zoek instelling…" (old app: hub/frontend/beheer/indeling.js). */
  readonly words?: string
}

/** A collapsible group of the Beheer menu. */
export interface BeheerGroup {
  readonly title: string
  readonly items: readonly BeheerItem[]
}

/**
 * The Beheer menu in the order and with the names of the old app (hub/frontend/beheer/indeling.js). Screens that only
 * exist in the new app sit in the group that fits best: Instellingen under Organisatie & gebruikers, Google Drive and
 * Overname oude app under Systeem.
 */
export const beheerMenu: readonly BeheerGroup[] = [
  {
    title: 'Overzicht',
    items: [
      { label: 'Aanvragen', to: { name: 'plan-requests' }, right: 'beheer', words: 'historie wijzigingen planherkenning export excel' },
      { label: 'Plannen', to: { name: 'beheer-plans' }, right: 'beheer', words: 'plan overzicht alle gebruikers' },
    ],
  },
  {
    title: 'Organisatie & gebruikers',
    items: [
      { label: 'Gebruikers', to: { name: 'users' }, right: 'beheer', words: 'account wachtwoord toevoegen bekijken als klant gasten inloglink organisatiecode' },
      { label: 'Rollen', to: { name: 'roles' }, right: 'beheer', words: 'rechten planner installateur klant' },
      { label: 'Instellingen', to: { name: 'settings' }, right: 'beheer', words: 'algemeen bewaartermijnen betalen offerte foutopsporing openbaar adres' },
      { label: 'Kleuren', to: { name: 'theme' }, right: 'beheer', words: 'thema huisstijl kleur contrast navy groen teal uiterlijk' },
      { label: 'Documentopmaak', to: { name: 'document-layout' }, right: 'beheer', words: 'pdf factuur pakbon logo kop voet voettekst lettertype huisstijl opmaak briefpapier paginanummer' },
      { label: 'Mail-opmaak', to: { name: 'mail-layout' }, right: 'beheer', words: 'mail e-mail opmaak teksten onderwerp logo kleuren huisstijl bevestiging verzending retour wachtwoord herinnering inkooporder voorbeeld testmail invulvelden' },
    ],
  },
  {
    title: 'Verkoop',
    items: [
      { label: 'Prijsafspraken', to: { name: 'price-agreements' }, right: 'beheer', words: 'prijsgroep prijsgroepen korting opslag zakelijk installateur groothandel klantprijs matrix categorie' },
    ],
  },
  {
    title: 'Webshop',
    items: [
      { label: 'Webshop-inhoud', to: { name: 'webshop-content' }, right: 'beheer', words: 'winkel teksten pagina hero mededeling banner afbeeldingen merken contact over ons klantenservice bewerken publiceren concept menu' },
      { label: 'Levermethodes', to: { name: 'webshop-delivery-rules' }, right: 'beheer', words: 'levermethode bezorgen pallet dpd levertijd aantal categorie regels' },
      { label: 'Zakelijke kortingen', to: { name: 'webshop-category-discounts' }, right: 'beheer', words: 'korting categorie zakelijk groothandel prijs percentage productcategorie' },
      { label: 'Verzenden', to: { name: 'webshop-shipping' }, right: 'beheer', words: 'verzendkosten tarieven afhalen carrier' },
      { label: 'Betalen', to: { name: 'webshop-payment' }, right: 'beheer', words: 'mollie betaling op rekening gastbestelling' },
      { label: 'Zoekmachines', to: { name: 'webshop-seo' }, right: 'beheer', words: 'seo indexeren noindex robots sitemap vrijgeven live google analytics cookies' },
    ],
  },
  {
    title: 'Modules',
    items: [
      { label: 'Modules aan/uit', to: { name: 'modules' }, right: 'beheer', words: 'zijbalk dashboard uitzetten onderdelen schakelaar functies categorie altijd aan' },
      { label: 'Planner: sproeierbibliotheek', to: { name: 'sprinklers' }, right: 'beheer', words: 'behuizingen nozzles rotor sproeiers excel' },
      { label: 'Seizoensherinneringen', to: { name: 'season-reminders' }, right: 'beheer', words: 'mail herinnering winterklaar onderhoud klantportaal' },
      { label: 'Offerte-opvolging', to: { name: 'quote-follow-up' }, right: 'beheer', words: 'offerte herinnering geen reactie opvolgen follow-up akkoord mail dagen' },
      { label: 'Artikelen: locaties', to: { name: 'warehouse-locations' }, right: 'beheer', words: 'locatie magazijn container looproute volgorde pickinglijst picken rek sorteren 40C 20C' },
      { label: 'Artikelen: specificaties', to: { name: 'spec-attributes' }, right: 'beheer', words: 'specificaties kenmerken eigenschappen vermogen spanning kw pk filter webshopfilter attributen categorie' },
      { label: 'Artikelen: etiketten', to: { name: 'label-templates' }, right: 'beheer', words: 'etiket sticker streepjescode barcode ean code 128 zebra labelprinter afdrukken' },
      { label: 'Dashboard: KPI\'s', to: { name: 'kpis' }, right: 'beheer', words: 'kpi kengetallen kengetal dashboard tegels omzet openstaand offertes bezetting voorraad werkorders webshop periode volgorde' },
    ],
  },
  {
    title: 'Koppelingen',
    items: [
      { label: 'Visma eAccounting', to: { name: 'visma-settings' }, right: 'facturen', words: 'boekhouding facturen debiteuren verbinden oauth client id secret sandbox productie omzetcategorie artikel betalingstermijn automatisch doorsturen pauzeren toestemmingen' },
      { label: 'Microsoft 365 (mail)', to: { name: 'microsoft-mail' }, right: 'beheer', words: 'mail e-mail graph office 365 outlook exchange entra app registratie afzender clientgeheim testmail automatisch inrichten' },
      { label: 'AI-sleutel', to: { name: 'ai-key' }, right: 'beheer', words: 'ai anthropic claude api sleutel key model limiet plan herkennen omschrijvingen past bij testen' },
      { label: 'Mollie', to: { name: 'mollie' }, right: 'beheer', words: 'mollie online betalen ideal betaling api sleutel key webadres webshop terugkeren live test' },
      { label: 'DPD verzendlabels', to: { name: 'dpd' }, right: 'beheer', words: 'dpd label verzenden pakket volgcode track trace delis depot orderpick afzender testmodus' },
      { label: 'GO! Express', to: { name: 'go-express' }, right: 'beheer', words: 'go express general overnight koerier label vrachtbrief aanmelden ophalen gordelmaat transporteur' },
      { label: 'Scheepsvolging', to: { name: 'ais-stream' }, right: 'beheer', words: 'ais aisstream schip volgen zending container eta aankomst imo tracking sleutel' },
      { label: 'AI-koppeling (MCP)', to: { name: 'ai-connector' }, right: 'beheer', words: 'mcp claude chatgpt connector offerte concept koppelen oauth handleiding spraak' },
    ],
  },
  {
    title: 'Toegang & beveiliging',
    items: [
      { label: 'Onzichtbare captcha', to: { name: 'captcha' }, right: 'beheer', words: 'recaptcha google robots spam bots formulier beveiliging captcha score sleutel' },
      { label: 'Auditlog', to: { name: 'audit' }, right: 'beheer', words: 'inloggen beveiliging gebeurtenissen' },
    ],
  },
  {
    title: 'Systeem',
    items: [
      { label: 'Back-ups', to: { name: 'backups' }, right: 'beheer', words: 'kopie database herstellen versleuteld google drive kopie buiten server offsite cloud upload oauth hersteltest' },
      { label: 'Updates', to: { name: 'system-update' }, right: 'beheer', words: 'versie bijwerken installeren nieuwe versie automatisch uitrolvenster release controleren' },
      { label: 'Archief', to: { name: 'archive' }, right: 'beheer', words: 'archiveren archief testdata testplannen terughalen verwijderen opruimen go-live bewaarplicht' },
      { label: 'AI-kosten', to: { name: 'ai-usage' }, right: 'beheer', words: 'verbruik tokens kosten export per gebruiker' },
      { label: 'Logboek', to: { name: 'logboek' }, right: 'beheer', words: 'log fouten foutcode verzoek request id traag stilstand zoeken storing debug' },
      { label: 'Bewaking en meldingen', to: { name: 'monitoring' }, right: 'beheer', words: 'monitoring storing alarm melding mail webhook heartbeat healthchecks uptime fout waarschuwing schijf database incident herinnering' },
      { label: 'Overname oude app', to: { name: 'takeover' }, right: 'beheer', words: 'import oude app overnemen' },
    ],
  },
]

/** Whether the module of this screen (see `beheer-modules.ts`) is on; screens without a module always are. */
function moduleAllows(item: BeheerItem, isOn: (module: string) => boolean): boolean {
  const name = typeof item.to === 'object' && 'name' in item.to ? String(item.to.name) : ''
  const module = moduleOfBeheerScreen(name)
  return module === null || isOn(module)
}

/** The menu as this user may see it: items without the right or of a module that is off, and then empty groups, are left out. */
export function visibleBeheerMenu(can: (right: string) => boolean, isOn: (module: string) => boolean): BeheerGroup[] {
  return beheerMenu
    .map((group) => ({ ...group, items: group.items.filter((item) => can(item.right) && moduleAllows(item, isOn)) }))
    .filter((group) => group.items.length > 0)
}

/** Filters the menu on the search text (label, group and search words); an empty text keeps everything. */
export function searchBeheerMenu(groups: readonly BeheerGroup[], query: string): BeheerGroup[] {
  const text = query.trim().toLowerCase()
  if (text === '') return [...groups]
  return groups
    .map((group) => ({
      ...group,
      items: group.items.filter((item) => `${item.label} ${group.title} ${item.words ?? ''}`.toLowerCase().includes(text)),
    }))
    .filter((group) => group.items.length > 0)
}
