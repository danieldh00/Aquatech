// Servertaken: dingen die op de Proxmox-host of op apps01 moeten gebeuren en die de app zelf niet kan doen (bijvoorbeeld
// een serverscript opnieuw draaien na een wijziging). De lijst staat hier in de repo (`HOST_TASKS`), zodat elke PR die
// een hosttaak vereist er één regel aan toevoegt; de uitvoering staat in deploy/apps01/pve/servertaken.sh
// (`openstaand`, elke taak heeft daar een functie met dezelfde id). Een test bewaakt dat beide lijsten gelijk blijven.
//
// Afvinken kan op twee manieren:
// - automatisch: het hostscript zet na elke uitgevoerde taak de id in `host-tasks.json` in de statusmap
//   (UPDATE_STATUS_DIR, in de container alleen-lezen; de app saneert wat ze leest);
// - met de hand: de beheerder vinkt de taak af in Beheer > Systeem > Updates (bewaard in de instelling `hostTasks`).
// Alles is bedoeld voor de beheerder van de hoofdtenant (zie canUpdate in server.js).
const fs = require('fs');
const path = require('path');

/** Eén vast commando voor de Proxmox-host (als root): haalt de nieuwste lijst van master op en pint hem op de exacte commit; het script gaat naar een eigen tijdelijk bestand (mktemp, geen voorspelbaar pad in /tmp) dat daarna wordt opgeruimd. */
const HOST_COMMAND = [
  // Eerst de vaste starter op de Proxmox-host (aanvalsanalyse 1.50.4, AV-04): die voert de servertaken alleen op apps01 uit,
  // nooit op de host zelf. Staat hij er nog niet, dan wordt hij één keer geïnstalleerd vanaf de nieuwste master-commit.
  'if [ -x /usr/local/sbin/aquatech-servertaken ]; then /usr/local/sbin/aquatech-servertaken;',
  "else REF=$(curl -fsSL -H 'Accept: application/vnd.github.sha' https://api.github.com/repos/danieldh00/Aquatech/commits/master)",
  '&& T=$(mktemp) && trap \'rm -f "$T"\' EXIT',
  '&& curl -fsSL "https://raw.githubusercontent.com/danieldh00/Aquatech/$REF/deploy/apps01/pve/aquatech-servertaken.sh" -o "$T"',
  '&& bash -n "$T" && install -m 755 -o root -g root "$T" /usr/local/sbin/aquatech-servertaken',
  '&& TASKS_REF="$REF" /usr/local/sbin/aquatech-servertaken; fi',
].join(' ');

/**
 * Alle servertaken in de volgorde waarin het hostscript ze uitvoert (meestal oudste eerst; taak 013 staat voor 012, omdat de
 * stagingomgeving veel vrije schijfruimte vraagt en 013 de schijf vergroot). Een nieuwe taak komt onderaan met een nieuwe id; een bestaande id verandert nooit
 * (de id is wat het hostscript als gedaan onthoudt).
 */
const HOST_TASKS = [
  {
    id: '001-app-update-opnieuw-inrichten',
    title: 'Updaten vanuit de app opnieuw inrichten',
    description: 'Haalt update.sh, compose.yml en de systemd-units opnieuw op en maakt de container opnieuw (ca. 1 minuut niet beschikbaar). Nodig na de wijziging in PR #300.',
    addedAt: '2026-11-19',
  },
  {
    id: '002-hersteltest-back-up-inrichten',
    title: 'Wekelijkse hersteltest van de back-up inrichten',
    description: 'Installeert restore-test.sh met een timer en een path-unit op apps01. Daarna zet de server elke week de nieuwste back-up terug in een wegwerpcontainer (768 MB, zonder netwerk) en toont Beheer > Systeem > Hersteltest de uitslag.',
    addedAt: '2026-11-20',
  },
  {
    id: '003-hersteltest-script-bijwerken',
    title: 'Hersteltest-script bijwerken',
    description: 'Installeert de nieuwste restore-test.sh op apps01 (maakt zelf een back-up als backups/postgres leeg is en meldt precies wat er mis is). Een app-update vernieuwt dit hostscript niet; zonder deze taak blijft de oude melding "Er is geen back-up gevonden" komen.',
    addedAt: '2026-11-20',
  },
  {
    id: '004-pg-back-up-script-herstellen',
    title: 'Dagelijkse database-back-up herstellen',
    description: 'Installeert de herstelde pg-backup.sh en restore-test.sh op apps01 en maakt meteen een back-up. De oude controle keurde elke back-up groter dan een paar tientallen kB af ("error writing output file"), waardoor er geen enkele bewaard bleef. Daarna werkt ook de lokale hersteltest.',
    addedAt: '2026-11-20',
  },
  {
    id: '005-hersteltest-app-controle',
    title: 'Hersteltest met app-controle bijwerken',
    description: 'Installeert de nieuwste restore-test.sh op apps01. De hersteltest start daarna ook een wegwerp-app (hoogstens 512 MB, intern netwerk zonder uitgang, geen mail of koppelingen) op de teruggezette database en controleert dat die inlogt en gegevens ophaalt.',
    addedAt: '2026-11-20',
  },
  {
    id: '006-database-grootte-en-indexgebruik',
    title: 'Database: tabelgroottes en indexgebruik opvragen (alleen lezen)',
    description: 'Toont de 25 grootste tabellen en de ongebruikte indexen van de productiedatabase en bewaart dat in update/status/db-stats.txt. Er wordt niets gewijzigd en er verschijnen geen gegevens, alleen namen en groottes. Plak de uitvoer in de thread: hij bepaalt of de zware kolomomzettingen (tijdstippen) veilig zijn.',
    addedAt: '2026-11-20',
  },
  {
    id: '007-hersteltest-drive-app-controle',
    title: 'Hersteltest Google Drive met app-controle inrichten',
    description: 'Installeert restore-test-drive.sh, restore-app-check.sh en een path-unit op apps01 (en vernieuwt de lokale hersteltest). De hersteltest van de Google Drive-back-up zet de gedownloade back-up daarna ook terug in een wegwerpdatabase en start er een wegwerp-app op (hoogstens 512 MB, intern netwerk zonder uitgang, geen mail of koppelingen) die inlogt en gegevens ophaalt.',
    addedAt: '2026-11-20',
  },
  {
    id: '008-vertrouwde-proxy-instellen',
    title: 'Vertrouwde proxy van de app instellen',
    description: 'Zet in .env het subnet van het compose-netwerk als TRUSTED_PROXIES en vernieuwt compose.yml (ca. 1 minuut niet beschikbaar). Daarna gelooft de app het bezoeker-IP uit CF-Connecting-IP alleen van het compose-netwerk en niet meer van elk ander privé-adres. Beperking: een verbinding via de gepubliceerde poort 3300 (Tailscale) komt via de Docker-gateway binnen en blijft dus vertrouwd.',
    addedAt: '2026-11-23',
  },
  {
    id: '009-update-script-stopt-bij-mislukte-back-up',
    title: 'Updatescript bijwerken: stoppen als de back-up mislukt',
    description: 'Installeert de nieuwste update.sh op apps01 (zelfde stappen als taak 001, ca. 1 minuut niet beschikbaar). Daarna gaat een update niet meer door en migreert niet meer als de back-up vooraf mislukt (schijf vol, sleutel, time-out); de huidige versie blijft dan draaien.',
    addedAt: '2026-11-23',
  },
  {
    id: '010-back-up-integriteitscontrole',
    title: 'Back-ups met integriteitscontrole (HMAC)',
    description: 'Vernieuwt pg-backup.sh en restore-test.sh op apps01 en maakt direct een back-up. Elke dump krijgt daarna een .hmac-bestand ernaast; terugzetten en de hersteltest weigeren een dump waarvan de controle niet klopt. Oude back-ups zonder .hmac blijven werken (met een opmerking).',
    addedAt: '2026-11-23',
  },
  {
    id: '011-image-handtekening-controleren',
    title: 'Handtekening van het image controleren (cosign)',
    description: 'Vernieuwt update.sh (zelfde stappen als taak 001, ca. 1 minuut niet beschikbaar) en installeert cosign op apps01 (vaste versie, SHA-256 gecontroleerd). Daarna rolt update.sh alleen een image uit waarvan de handtekening van release.yml klopt. Pas uitvoeren nadat de PR met het ondertekenen is samengevoegd en een nieuwe versie is gebouwd: een eerdere, niet-ondertekende versie wordt dan geweigerd. Zet IMAGE_SIGNATURE=required in .env om cosign verplicht te stellen, of off om de controle uit te zetten.',
    addedAt: '2026-11-23',
  },
  {
    id: '013-schijf-apps01-vergroten',
    title: 'Schijf van apps01 vergroten (na vergroten in Proxmox)',
    description: 'De virtuele schijf is in Proxmox groter gemaakt, maar de VM gebruikt nog de oude grootte. Deze taak laat de VM de nieuwe grootte inlezen en vergroot de partitie, eventueel de LVM-volume en het bestandssysteem tot de hele schijf (ext4, xfs of btrfs worden herkend). Zonder herstart en zonder stilstand van de app; is alles al vergroot, dan verandert er niets. De bewakingscontrole Vrije schijfruimte gebruikt de nieuwe grootte daarna vanzelf.',
    addedAt: '2026-11-25',
  },
  {
    id: '012-staging-op-apps01-inrichten',
    title: 'Stagingomgeving op apps01 inrichten (vervallen)',
    description: 'Vervallen: de stagingomgeving is verwijderd (taak 016). Deze taak doet niets meer.',
    addedAt: '2026-11-25',
  },
  {
    id: '014-staging-alias-botsing-herstellen',
    title: 'Staging herstellen: naamsbotsing (vervallen)',
    description: 'Vervallen: de stagingomgeving is verwijderd (taak 016). Deze taak doet niets meer.',
    addedAt: '2026-11-25',
  },
  {
    id: '015-staging-opnieuw-proberen',
    title: 'Staging opnieuw inrichten (vervallen)',
    description: 'Vervallen: de stagingomgeving is verwijderd (taak 016). Deze taak doet niets meer.',
    addedAt: '2026-11-25',
  },
  {
    id: '016-staging-verwijderen',
    title: 'Stagingomgeving van apps01 verwijderen',
    description: 'Verwijdert de stagingomgeving volledig: de timer en units, de twee stagingcontainers (aquatech-staging en aquatech-staging-postgres), hun netwerk, de lokaal gebouwde stagingimages en de map /opt/apps/aquatech-staging met de stagingdatabase. De testomgeving, de tunnel en de gegevens van de testomgeving worden niet aangeraakt. Daarna kun je in Cloudflare de hostnaam aquatech-staging.den-hollander.com en de bijbehorende Access-toepassing zelf verwijderen.',
    addedAt: '2026-11-25',
  },
  {
    id: '017-dump-voor-update-en-leeftijd-bewaken',
    title: 'PostgreSQL-dump vóór elke update en de leeftijd van de dump bewaken',
    description: 'Vernieuwt update.sh (zelfde stappen als taak 001, ca. 1 minuut niet beschikbaar) en restore-test.sh. Een update maakt voortaan eerst een verse PostgreSQL-dump (dan werkt db-local.sh restore als de nieuwe versie wel migreert maar niet goed start) en stopt als die dump mislukt. De hersteltest meldt een dump ouder dan 36 uur als waarschuwing en ouder dan een week als mislukt, zodat een stilstaande dagelijkse back-up opvalt.',
    addedAt: '2026-11-29',
  },
  {
    id: '018-update-wacht-op-migratie',
    title: 'Updates laten wachten op een zware migratie',
    description: 'Vernieuwt update.sh (zelfde stappen als taak 001, ca. 1 minuut niet beschikbaar). Een update draait de vorige versie niet meer terug zolang de nieuwe versie nog een zware databasemigratie uitvoert (hoogstens 30 minuten extra).',
    addedAt: '2026-11-29',
  },
  {
    id: '019-geheimen-en-handtekening-afschermen',
    title: 'Servertaken afschermen, .env alleen voor root en handtekening verplicht',
    description: 'Het commando hierboven installeert eerst eenmalig een vaste starter op de Proxmox-host (/usr/local/sbin/aquatech-servertaken). Die voert de servertaken voortaan alleen op apps01 uit en nooit meer op de host zelf. Daarna maakt deze taak .env (met het tunneltoken) alleen leesbaar voor root en zet IMAGE_SIGNATURE=required: update.sh rolt dan geen image meer uit zonder geldige handtekening van release.yml. Met de hand docker compose draaien in /opt/apps/aquatech gaat daarna met sudo. De app herstart niet.',
    addedAt: '2026-11-30',
  },
  {
    id: '020-hersteltest-tweestaps',
    title: 'Hersteltest en noodschakelaar voor verplichte tweestapsverificatie',
    description: 'Beheerders moeten voortaan tweestapsverificatie gebruiken. De wegwerp-app van de wekelijkse hersteltest logt in als beheerder zonder code; deze taak installeert de bijgewerkte hersteltestscripts die die controle in de wegwerp-app uitzetten (alleen daar, nooit in de echte app). Zonder deze taak meldt de hersteltest een mislukte app-controle. Daarnaast vernieuwt de taak compose.yml (zoals taak 001), zodat de noodschakelaar ADMIN_TOTP_REQUIRED=0 in .env de app bereikt; de app herstart daarbij even.',
    addedAt: '2026-11-30',
  },
  {
    id: '021-aparte-databaserol',
    title: 'Aparte databaserol voor de draaiende app',
    description: 'De app verbindt nu als eigenaar van de database. Deze taak maakt de rol aquatech_runtime (alleen gegevens lezen en schrijven, met een eigen wachtwoord in secrets/database-url-runtime), zet compose.runtime-role.yml in COMPOSE_FILE en start de app opnieuw. Daarna migreert de eigenaar alleen nog bij de start en kan een SQL-injectie geen tabellen, beveiliging of rollen meer wijzigen. De eigenaar verliest het recht om rollen te maken. Start de app niet goed of verbindt hij niet als de nieuwe rol, dan zet de taak alles terug. De app herstart daarbij even.',
    addedAt: '2026-11-30',
  },
  {
    id: '022-update-back-up-zonder-draaiende-app',
    title: 'Updates ook uitrollen als de huidige versie niet start',
    description: 'Vernieuwt update.sh (zelfde stappen als taak 001, ca. 1 minuut niet beschikbaar). Draait de huidige versie niet meer (herstartlus), dan maakt de update de back-up met een eenmalige container van het huidige image en rolt de nieuwe versie met de oplossing alsnog uit, in plaats van te stoppen op een mislukte back-up.',
    addedAt: '2026-11-30',
  },
  {
    id: '023-uitrolvenster-en-migratie-proefrun',
    title: 'Uitrolvenster en proefrun van migraties',
    description: 'Vernieuwt update.sh en installeert migration-dry-run.sh (zelfde stappen als taak 001, ca. 1 minuut niet beschikbaar). Daarna kun je in Beheer > Systeem > Updates een uitrolvenster instellen (automatische updates alleen binnen die uren, Nu updaten blijft altijd meteen) en probeert elke update eerst de nieuwe migraties op een wegwerpkopie van de nieuwste dump; een migratie die daar faalt of te lang duurt, wordt niet uitgerold.',
    addedAt: '2026-11-30',
  },
  {
    id: '024-wal-archivering-inrichten',
    title: 'WAL-archivering en herstel tot op een moment inrichten',
    description: 'Zet archivering van de PostgreSQL-logboeken (WAL) aan, maakt elke nacht een versleutelde basisback-up en proeft elke week of herstel tot op een moment lukt. Het herstelpunt wordt daarmee ongeveer 5 minuten in plaats van tot 24 uur (alleen de nachtelijke dump). Het archief staat op dezelfde schijf (herstel na een kapotte database of een fout, niet na verlies van de hele server) en kost ongeveer 2 tot 4 GB. PostgreSQL en de app herstarten even; lukt de controle niet, dan zet de taak alles terug. Terugzetten tot een moment gaat met db-local.sh restore-pitr vanaf de Proxmox-host.',
    addedAt: '2026-11-30',
  },
  {
    id: '025-proefomgeving-nieuwe-stack',
    title: 'Proefomgeving van de nieuwe app naast de huidige zetten',
    description: 'Start de nieuwe app (Laravel en Vue) als proefomgeving op apps01, op een verse kopie van de productiedatabase. De live app en haar database blijven ongemoeid: productie wordt alleen gelezen. Mail gaat alleen naar de afzendermailbox, Mollie-, Visma-, DPD- en Google-sleutels worden uit de kopie gewist en DPD live en Visma zijn van buitenaf dicht. Vooraf: de images van de nieuwe app staan in GHCR, en in Cloudflare de hostnaam aquatech-proef.den-hollander.com naar http://hub-proef-web:8080 met Cloudflare Access. De taak toont aan het eind eenmalige inloglinks. Verversen kan daarna met de knop Proefomgeving verversen hieronder.',
    addedAt: '2026-12-12',
  },
  {
    id: '026-proefomgeving-oude-app-bijwerken',
    title: 'Proefomgeving: oude app laten meebewegen met nieuwe versies',
    description: 'Zet de servertaken van de proefomgeving op de nieuwste versie en werkt de proef meteen bij. Daarna haalt de proefomgeving zelf (elk kwartier) ook nieuwe versies van de huidige app op, zoals de webshop; die bleef tot nu toe op de versie van de eerste start staan. De live app en haar database blijven ongemoeid.',
    addedAt: '2026-12-13',
  },
  {
    id: '027-overstap-nieuwe-app',
    title: 'Overstappen naar de nieuwe app',
    description: 'Zet de nieuwe app (Laravel en Vue) in productie naast de huidige, op de bestaande database in een eigen schema. Eerst een versleutelde back-up; dan stopt de proefomgeving (geheugen), komen rollen en leesrecht op de oude gegevens erbij, draaien migraties en de overname van alle gegevens, instellingen en accounts (zelfde wachtwoord en 2FA), en leest de webshop voortaan uit de nieuwe app. Nieuwe versies van de nieuwe app worden daarna elk kwartier vanzelf uitgerold, en Beheer > Systeem > Back-ups toont de back-ups. De huidige app blijft draaien als terugval. Vooraf in de huidige app: Visma automatisch doorsturen en seizoensherinneringen uit. Daarna: in Cloudflare de hostnaam aquatech.den-hollander.com naar http://hub-web:8080.',
    addedAt: '2026-12-14',
  },
  {
    id: '028-nieuwe-app-updaten-vanuit-de-app',
    title: 'Nieuwe app: updaten vanuit de app inrichten',
    description: 'Zet de knoppen Nu controleren en Nu updaten, het schakelaartje Automatisch bijwerken en het uitrolvenster in de nieuwe app aan (Beheer > Systeem > Updates). Maakt de mappen update/status en update/request, zet een pad-unit en een kwartiertimer die het schakelaartje en het venster respecteren, en werkt meteen bij naar de nieuwste versie (de app herstart kort). De proefomgeving en, als die er al staat, de nieuwe productiestack worden ingericht. De live app en haar database blijven ongemoeid.',
    addedAt: '2026-12-14',
  },
  {
    id: '029-nieuwe-app-updaten-herstellen',
    title: 'Nieuwe app: updaten vanuit de app herstellen',
    description: 'De knop Nu controleren in de nieuwe app doet niets: de aanvraag blijft staan. Deze taak zet de pad-unit en de kwartiertimer van updaten vanuit de app opnieuw voor de proefomgeving en de nieuwe productiestack (de overstap zette alleen een timer zonder pad-unit), werkt de nieuwe app meteen bij en toont wat er draait (units, log, rechten, mounts). De live app en haar database blijven ongemoeid.',
    addedAt: '2026-12-14',
  },
  {
    id: '030-schijfruimte-terugwinnen',
    title: 'Schijfruimte terugwinnen en vrij houden',
    description: 'De schijf van de server raakte vol (minder dan 20% vrij stopt updates). Oorzaken: elke release liet een oud image van de nieuwe app achter (op digest opgehaald, dus niet dangling) en de back-upspiegel voor de app was een tweede kopie van alle dumps. Deze taak zet de servertaken van de nieuwe productiestack op de nieuwste versie, laat de spiegel voortaan als hard links werken (zelfde bewaartermijn, geen tweede kopie: ongeveer 10 GB terug), zet een dagelijkse schijfmeting aan (Beheer > Systeem > Back-ups toont de schijfruimte) en ruimt meteen de ongebruikte images van de nieuwe app op. Daarna ruimt elke update zelf op. Back-ups, WAL, databases en de oude app blijven ongemoeid.',
    addedAt: '2026-12-16',
  },
  {
    id: '031-webshop-testpagina-vue',
    title: 'Webshop: testpagina in de nieuwe techniek',
    description: 'Zet de servertaken van de nieuwe productiestack op de nieuwste versie en start hem opnieuw, zodat de testpagina van de webshop werkt: /test/product/<naam>/ toont dezelfde productpagina, maar gebouwd met de onderdelen van de nieuwe app (Vue, op de server opgebouwd). Er komt een kleine extra container bij die de pagina opbouwt. De gewone productpagina’s, de huidige app en de database blijven ongemoeid; de testpagina staat niet in zoekmachines.',
    addedAt: '2026-12-17',
  },
  {
    id: '032-back-ups-herstel-en-hersteltest',
    title: 'Nieuwe app: back-upschema, terugzetten en volledige hersteltest',
    description: 'Zet de back-ups van de nieuwe app aan zoals ingesteld in Beheer > Systeem > Back-ups: elke dag een incrementele en elke week een volledige back-up van de database (PostgreSQL 17 zelf, versleuteld), met meteen een eerste volledige back-up. Daarna werken in de app ook Nu back-up maken, de hele database terugzetten (eerst een veiligheidsback-up, bij een fout gaat de vorige stand terug), losse records terugzetten en de wekelijkse hersteltest: die zet het hele systeem uit de back-up op in losse tijdelijke containers zonder internet, meet de tijd van leeg tot live en ruimt alles weer op. PostgreSQL leest zijn instellingen even opnieuw in; de app en de huidige app blijven draaien.',
    addedAt: '2026-12-17',
  },
  {
    id: '033-schijfruimte-en-veilig-updaten',
    title: 'Nieuwe app: schijfruimte vrijmaken en veiliger updaten',
    description: 'De schijf van de server zit rond 19% vrij; onder 20% weigert de server updates. Deze taak zet de servertaken van de nieuwe productiestack op de nieuwste versie en ruimt oude back-upkopieën op met een vaste bewaartermijn: de nieuwste 7 nachtelijke dumps van de nieuwe app, de nieuwste 3 dumps en 3 app-back-ups van de oude app (terugval), de nieuwste basisback-up van de oude app met het WAL-archief vanaf zijn begin, en ongebruikte images van de nieuwe app. Nooit de hoofdsleutel, de databases of de nieuwe back-upketens. Daarna houdt een dagelijkse timer het zo. Verder: back-ups en de hersteltest slaan zichzelf over als de schijf te vol zou raken (Bewaking waarschuwt), en elke update van de nieuwe app maakt eerst een back-up en test de migraties op een wegwerpkopie; mislukt dat, dan blijft de huidige versie draaien. De app en de database blijven gewoon draaien.',
    addedAt: '2026-12-18',
  },
];

const MAX_FILE_BYTES = 64 * 1024;
const MAX_CHECKED = 200;
const TASK_ID = /^[0-9]{3}-[a-z0-9-]{1,80}$/;

/**
 * Leest een JSON-bestand uit de statusmap (alleen een gewoon bestand, klein, geen symlink).
 * @param {string} dir De statusmap.
 * @param {string} name De bestandsnaam.
 * @returns {object|null} De inhoud of null.
 */
function readLedger(dir, name) {
  try {
    const file = path.join(dir, name);
    const info = fs.lstatSync(file);
    if (!info.isFile() || info.size > MAX_FILE_BYTES) return null;
    const parsed = JSON.parse(fs.readFileSync(file, 'utf8'));
    return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : null;
  } catch (error) {
    return null;
  }
}

/**
 * Een tijdstip als ISO-tekst als het geldig is, anders null.
 * @param {*} value Invoer.
 * @returns {string|null} Tijdstip.
 */
function cleanTime(value) {
  if (typeof value !== 'string' || value.length > 40) return null;
  const time = Date.parse(value);
  return Number.isFinite(time) ? new Date(time).toISOString() : null;
}

/**
 * Maakt de instelling `hostTasks` schoon: alleen bekende id's met tijdstip en naam van wie afvinkte.
 * @param {*} raw De opgeslagen of ingevoerde waarde.
 * @returns {{ checked: Object<string, { at: string, byName: string }> }} De schone instelling.
 */
function sanitizeHostTasks(raw) {
  const checked = {};
  const source = raw && typeof raw === 'object' && raw.checked && typeof raw.checked === 'object' ? raw.checked : {};
  for (const id of Object.keys(source).slice(0, MAX_CHECKED)) {
    const entry = source[id];
    const at = entry && typeof entry === 'object' ? cleanTime(entry.at) : null;
    if (!TASK_ID.test(id) || !at) continue;
    checked[id] = { at, byName: String(entry.byName || '').slice(0, 80) };
  }
  return { checked };
}

/**
 * Maakt de servertaken-opslag.
 * @param {{ statusDir?: string, settings: { get: Function, update: Function }, tasks?: object[], now?: Function }} options
 *   statusDir (leeg = niet ingericht: dan kan de host niets afvinken), settings van de hoofdtenant, de lijst (voor tests) en de klok.
 * @returns {{ view: Function, setChecked: Function, pendingCount: Function, command: string }} De opslag.
 */
function createHostTasks({ statusDir = '', settings, tasks = HOST_TASKS, now = () => Date.now() }) {
  /**
   * Wat de host als gedaan heeft gemeld (id → tijdstip).
   * @param {object|null} ledger Het gelezen host-tasks.json (of null).
   * @returns {Object<string, string>} Alleen bekende taken met een geldig tijdstip.
   */
  const doneOnHost = (ledger) => {
    const done = {};
    const source = ledger && ledger.done && typeof ledger.done === 'object' ? ledger.done : {};
    for (const task of tasks) {
      const at = cleanTime(source[task.id]);
      if (at) done[task.id] = at;
    }
    return done;
  };

  /**
   * De lijst met taken en hun stand.
   * @returns {{ command: string, checkedAt: string|null, pending: number, tasks: object[] }} De weergave.
   */
  function view() {
    const ledger = statusDir ? readLedger(statusDir, 'host-tasks.json') : null;
    const host = doneOnHost(ledger);
    const manual = sanitizeHostTasks(settings.get('hostTasks')).checked;
    const list = tasks.map((task) => {
      const doneAt = host[task.id] || (manual[task.id] && manual[task.id].at) || null;
      return {
        id: task.id, title: task.title, description: task.description, addedAt: task.addedAt,
        done: Boolean(doneAt), doneAt, doneBy: host[task.id] ? 'server' : manual[task.id] ? 'handmatig' : null,
        doneByName: !host[task.id] && manual[task.id] ? manual[task.id].byName : '',
      };
    });
    return { command: HOST_COMMAND, checkedAt: ledger ? cleanTime(ledger.checkedAt) : null, pending: list.filter((task) => !task.done).length, tasks: list };
  }

  /**
   * Vinkt een taak met de hand af of weer uit (een taak die de host als gedaan meldt blijft gedaan).
   * @param {string} id De id van de taak.
   * @param {boolean} done true = afvinken, false = weer openzetten.
   * @param {string} byName Naam van wie het doet.
   * @returns {boolean} false als de taak niet bestaat.
   */
  function setChecked(id, done, byName) {
    if (!tasks.some((task) => task.id === id)) return false;
    const current = sanitizeHostTasks(settings.get('hostTasks')).checked;
    if (done) current[id] = { at: new Date(now()).toISOString(), byName: String(byName || '').slice(0, 80) };
    else delete current[id];
    settings.update({ hostTasks: { checked: current } });
    return true;
  }

  return { view, setChecked, pendingCount: () => view().pending, command: HOST_COMMAND };
}

module.exports = { createHostTasks, sanitizeHostTasks, HOST_TASKS, HOST_COMMAND };
