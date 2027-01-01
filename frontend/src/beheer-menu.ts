import type { RouteLocationRaw } from 'vue-router'

import { moduleOfBeheerScreen } from './beheer-modules'
import { can, moduleOn } from './session'

/** One Beheer screen: an entry of its own in the menu, or a tab of an entry. */
export interface BeheerScreen {
  readonly label: string
  readonly to: RouteLocationRaw
  /** Only shown to a user whose role has this right (the route checks it too). */
  readonly right: string
  /**
   * Right to change this screen, when the whole screen is one form: `BeheerLayout` then makes it read-only without it.
   * Screens with their own filters or tabs have no `edit` and mark their editable parts themselves.
   */
  readonly edit?: string
  /** Extra search words for "Zoek instelling…" (old app: hub/frontend/beheer/indeling.js). */
  readonly words?: string
}

/** One entry of the in-page Beheer menu. An entry with `tabs` holds screens that belong together and opens its first tab. */
export interface BeheerItem extends BeheerScreen {
  readonly tabs?: readonly BeheerScreen[]
}

/** A collapsible group of the Beheer menu. */
export interface BeheerGroup {
  readonly title: string
  readonly items: readonly BeheerItem[]
}

/** An entry with tabs (Melding: TAK-0471). Every tab keeps its own address, right and module. */
function tabbed(label: string, tabs: readonly [BeheerScreen, ...BeheerScreen[]]): BeheerItem {
  return { label, to: tabs[0].to, right: tabs[0].right, tabs }
}

/**
 * The Beheer menu in the order and with the names of the old app (hub/frontend/beheer/indeling.js). Screens that only
 * exist in the new app sit in the group that fits best: Instellingen under Organisatie & gebruikers, Google Drive
 * under Systeem.
 */
export const beheerMenu: readonly BeheerGroup[] = [
  {
    title: 'Overzicht',
    items: [
      { label: 'Aanvragen', to: { name: 'plan-requests' }, right: 'plannen.volledig+plannen.alle', words: 'historie wijzigingen planherkenning export excel' },
    ],
  },
  {
    title: 'Organisatie & gebruikers',
    items: [
      { label: 'Gebruikers', to: { name: 'users' }, right: 'beheer', words: 'account wachtwoord toevoegen bekijken als klant gasten inloglink organisatiecode' },
      { label: 'Rollen', to: { name: 'roles' }, right: 'beheer', words: 'rechten planner installateur klant' },
      { label: 'Instellingen', to: { name: 'settings' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'algemeen bewaartermijnen betalen offerte foutopsporing openbaar adres' },
      tabbed('Huisstijl', [
        { label: 'Kleuren', to: { name: 'theme' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'thema huisstijl kleur contrast navy groen teal uiterlijk' },
        { label: 'Documentopmaak', to: { name: 'document-layout' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'pdf factuur pakbon logo kop voet voettekst lettertype huisstijl opmaak briefpapier paginanummer' },
        { label: 'Mail-opmaak', to: { name: 'mail-layout' }, right: 'instellingen.inzien', words: 'mail e-mail opmaak teksten onderwerp logo kleuren huisstijl bevestiging verzending retour wachtwoord herinnering inkooporder voorbeeld testmail invulvelden' },
      ]),
    ],
  },
  {
    title: 'Verkoop',
    items: [
      { label: 'Prijsafspraken', to: { name: 'price-agreements' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'prijsgroep prijsgroepen korting opslag zakelijk installateur groothandel klantprijs matrix categorie' },
    ],
  },
  {
    title: 'Webshop',
    items: [
      { label: 'Webshop-inhoud', to: { name: 'webshop-content' }, right: 'webshop.inzien', words: 'winkel teksten pagina hero mededeling banner afbeeldingen merken contact over ons klantenservice bewerken publiceren concept menu' },
      { label: 'Levermethodes', to: { name: 'webshop-delivery-rules' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'levermethode bezorgen pallet dpd levertijd aantal categorie regels' },
      { label: 'Verzenden', to: { name: 'webshop-shipping' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'verzendkosten tarieven afhalen carrier' },
      { label: 'Retouren', to: { name: 'webshop-returns-settings' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'retour bedenktijd herroeping terugsturen dagen' },
      { label: 'Zoekmachines', to: { name: 'webshop-seo' }, right: 'webshop.inzien', words: 'seo indexeren noindex robots sitemap vrijgeven live google' },
    ],
  },
  {
    title: 'Modules',
    items: [
      { label: 'Modules aan/uit', to: { name: 'modules' }, right: 'instellingen.inzien', words: 'zijbalk dashboard uitzetten onderdelen schakelaar functies categorie altijd aan' },
      { label: 'Planner: sproeierbibliotheek', to: { name: 'sprinklers' }, right: 'plannen.inzien+instellingen.inzien', words: 'behuizingen nozzles rotor sproeiers excel' },
      { label: 'Seizoensherinneringen', to: { name: 'season-reminders' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'mail herinnering winterklaar onderhoud klantportaal' },
      { label: 'Offerte-opvolging', to: { name: 'quote-follow-up' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'offerte herinnering geen reactie opvolgen follow-up akkoord mail dagen' },
      { label: 'Offertes: betaalschema\'s', to: { name: 'payment-schedules' }, right: 'offertes.inzien+instellingen.inzien', edit: 'instellingen.bewerken', words: 'betaalmomenten termijnen aanbetaling percentage bij akkoord oplevering betaalverzoek herinnering' },
      { label: 'Offertes: installatiesjablonen', to: { name: 'installation-templates' }, right: 'offertes.inzien+instellingen.inzien', edit: 'instellingen.bewerken', words: 'installatie post sjabloon zone sleuven straatwerk arbeid uren materiaal' },
      { label: 'Offertes: teksten en tarieven', to: { name: 'quote-settings' }, right: 'offertes.inzien+instellingen.inzien', edit: 'instellingen.bewerken', words: 'offerteteksten handel installatie inleiding voorwaarden mail uurtarief reiskosten km hulp werkdag' },
      { label: 'Artikelen: locaties', to: { name: 'warehouse-locations' }, right: 'voorraad.volledig', words: 'locatie magazijn container looproute volgorde pickinglijst picken rek sorteren 40C 20C' },
      { label: 'Inkoop: bezorglocaties', to: { name: 'delivery-locations' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'bezorglocatie bezorglocaties afleveradres leverancier werkplaats opslag magazijn extra werkdagen standaard' },
      { label: 'Artikelen: specificaties', to: { name: 'spec-attributes' }, right: 'artikelen.volledig', words: 'specificaties kenmerken eigenschappen vermogen spanning kw pk filter webshopfilter attributen categorie' },
      { label: 'Artikelen: etiketten', to: { name: 'label-templates' }, right: 'artikelen.inzien+instellingen.inzien', edit: 'instellingen.bewerken', words: 'etiket sticker streepjescode barcode ean code 128 zebra labelprinter afdrukken' },
      { label: 'Dashboard: KPI\'s', to: { name: 'kpis' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'kpi kengetallen kengetal dashboard tegels omzet openstaand offertes bezetting voorraad werkorders webshop periode volgorde' },
    ],
  },
  {
    title: 'Koppelingen',
    items: [
      { label: 'Visma eAccounting', to: { name: 'visma-settings' }, right: 'facturen.volledig', words: 'boekhouding facturen debiteuren verbinden oauth client id secret sandbox productie omzetcategorie artikel betalingstermijn automatisch doorsturen pauzeren toestemmingen' },
      { label: 'Microsoft 365 (mail)', to: { name: 'microsoft-mail' }, right: 'instellingen.inzien', edit: 'beheer', words: 'mail e-mail graph office 365 outlook exchange entra app registratie afzender clientgeheim testmail automatisch inrichten' },
      { label: 'Microsoft (inloggen)', to: { name: 'microsoft-login' }, right: 'instellingen.inzien', edit: 'beheer', words: 'inloggen login sso single sign-on microsoft 365 entra azure ad mfa tweestapsverificatie tenant app registratie clientgeheim automatisch inrichten' },
      { label: 'AI-sleutel', to: { name: 'ai-key' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'ai anthropic claude api sleutel key model limiet plan herkennen omschrijvingen past bij testen' },
      tabbed('Betalen (Mollie)', [
        { label: 'Betalen', to: { name: 'webshop-payment' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'webshop mollie betaling gastbestelling' },
        { label: 'Mollie', to: { name: 'mollie' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'mollie online betalen ideal betaling api sleutel key webadres webshop terugkeren live test' },
      ]),
      { label: 'DPD verzendlabels', to: { name: 'dpd' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'dpd label verzenden pakket volgcode track trace delis depot orderpick afzender testmodus' },
      { label: 'GO! Express', to: { name: 'go-express' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'go express general overnight koerier label vrachtbrief aanmelden ophalen gordelmaat transporteur' },
      { label: 'Track & trace', to: { name: 'track-trace' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: '17track track trace leverancier pakket volgen bezorgd onderweg vervoerder sleutel dhl dpd brt' },
      { label: 'Scheepsvolging', to: { name: 'ais-stream' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'ais aisstream schip volgen zending container eta aankomst imo tracking sleutel' },
      { label: 'Google en meten', to: { name: 'measurement' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'google analytics ads adwords advertenties tag manager gtm clarity conversie statistieken cookies meten' },
      { label: 'Reistijd en afstand', to: { name: 'route-service' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'openrouteservice kaart route km kilometers reiskosten offerte sleutel' },
      { label: 'Websites', to: { name: 'site-tokens' }, right: 'beheer', words: 'aanvragen contactformulier aquatechservice aquatechshop website token doorsturen offerte' },
      { label: 'AI-koppeling (MCP)', to: { name: 'ai-connector' }, right: 'instellingen.inzien', words: 'mcp claude chatgpt connector offerte concept koppelen oauth handleiding spraak' },
    ],
  },
  {
    title: 'Toegang & beveiliging',
    items: [
      { label: 'Onzichtbare captcha', to: { name: 'captcha' }, right: 'instellingen.inzien', edit: 'instellingen.bewerken', words: 'recaptcha google robots spam bots formulier beveiliging captcha score sleutel' },
    ],
  },
  {
    title: 'Systeem',
    items: [
      { label: 'Back-ups', to: { name: 'backups' }, right: 'systeem.inzien', words: 'kopie database herstellen versleuteld google drive kopie buiten server offsite cloud upload oauth hersteltest' },
      { label: 'Updates', to: { name: 'system-update' }, right: 'systeem.inzien', edit: 'systeem.bewerken', words: 'versie bijwerken installeren nieuwe versie automatisch uitrolvenster release controleren' },
      { label: 'Archief', to: { name: 'archive' }, right: 'systeem.inzien', words: 'archiveren archief testdata testplannen terughalen verwijderen opruimen go-live bewaarplicht' },
      { label: 'AI-kosten', to: { name: 'ai-usage' }, right: 'instellingen.inzien', words: 'verbruik tokens kosten export per gebruiker' },
      tabbed('Logboeken', [
        { label: 'Logboek', to: { name: 'logboek' }, right: 'systeem.inzien', words: 'log fouten foutcode verzoek request id traag stilstand zoeken storing debug' },
        { label: 'Auditlog', to: { name: 'audit' }, right: 'systeem.inzien', words: 'inloggen toegang beveiliging gebeurtenissen' },
      ]),
      { label: 'Bewaking en meldingen', to: { name: 'monitoring' }, right: 'systeem.inzien', words: 'monitoring storing alarm melding mail webhook heartbeat healthchecks uptime fout waarschuwing schijf database incident herinnering' },
    ],
  },
]

/** Whether the module of this screen (see `beheer-modules.ts`) is on; screens without a module always are. */
function moduleAllows(item: BeheerScreen, isOn: (module: string) => boolean): boolean {
  const name = typeof item.to === 'object' && 'name' in item.to ? String(item.to.name) : ''
  const module = moduleOfBeheerScreen(name)
  return module === null || isOn(module)
}

/**
 * The menu as this user may see it: items without the right or of a module that is off, and then empty groups, are left
 * out. The same goes for each tab: an entry opens the first tab that is left, and goes when none is.
 */
export function visibleBeheerMenu(can: (right: string) => boolean, isOn: (module: string) => boolean): BeheerGroup[] {
  const allowed = (screen: BeheerScreen): boolean => can(screen.right) && moduleAllows(screen, isOn)
  return beheerMenu
    .map((group) => ({
      ...group,
      items: group.items.flatMap((item): BeheerItem[] => {
        if (item.tabs === undefined) return allowed(item) ? [item] : []
        const tabs = item.tabs.filter(allowed)
        return tabs[0] === undefined ? [] : [{ ...item, to: tabs[0].to, right: tabs[0].right, tabs }]
      }),
    }))
    .filter((group) => group.items.length > 0)
}

/** Where the menu entry Beheer goes: the first screen this user may open, or the start page when there is none. */
export function firstBeheerScreen(): RouteLocationRaw {
  return visibleBeheerMenu(can, moduleOn)[0]?.items[0]?.to ?? { name: 'home' }
}

/**
 * Filters the menu on the search text (label, group and search words); an empty text keeps everything. A tab is found
 * under its own name and opens itself; the entry only shows when the text is in its name and in none of its tabs.
 */
export function searchBeheerMenu(groups: readonly BeheerGroup[], query: string): BeheerGroup[] {
  const text = query.trim().toLowerCase()
  if (text === '') return [...groups]
  return groups
    .map((group) => {
      const matches = (screen: BeheerScreen): boolean => `${screen.label} ${group.title} ${screen.words ?? ''}`.toLowerCase().includes(text)
      return {
        ...group,
        items: group.items.flatMap((item): BeheerItem[] => {
          const tabs = item.tabs?.filter(matches) ?? []
          if (tabs.length > 0) return tabs
          return matches(item) ? [item] : []
        }),
      }
    })
    .filter((group) => group.items.length > 0)
}
