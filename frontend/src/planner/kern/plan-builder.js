// Bouwt een beregeningsplan zonder browser en zonder AI: uit vlakken in meters (gazon, border, haag, plantenbak, droog, nat) plaatst het
// de sproeiers, deelt de zones in en maakt de stuklijst, met dezelfde rekenkern als de planner. Omgezet uit
// hub/backend/src/beregening/plan-builder.js (ADR 0075); de AI-koppeling (plan_maken, plan_details) draait dit via
// backend/resources/planner/plan-cli.mjs. De herkenning van een tekening doet de AI-app zelf.
import { install as installGeometry } from './geometry.js';
import { install as installSprinklerLib } from './sprinklerlib.js';
import { install as installCatalog } from './catalog.js';
import { install as installSimulation } from './simulation.js';
import { install as installPlanner } from './planner.js';
import { install as installHydraulics } from './hydraulics.js';
import { install as installBom } from './bom.js';
import { install as installConcept } from './concept.js';
import { fromPlan } from './quote-from-plan.js';

/** In deze volgorde: elke bibliotheek leest de vorige van het venster. */
const INSTALLERS = [installGeometry, installSprinklerLib, installCatalog, installSimulation, installPlanner, installHydraulics, installBom, installConcept];

/** Welke soorten vlak de bouwer kent (zoals Catalog.areaTypes). */
export const AREA_TYPES = ['lawn', 'bed', 'hedge', 'planter', 'wet', 'dry'];
/** Soorten element (zoals Catalog.elementTypes). */
const ELEMENT_KINDS = ['source', 'controller', 'valvebox', 'outlet'];
/** Beregeningsmethodes per soort vlak die de bouwer toestaat. */
const DRIP_METHODS = { bed: ['dripline', 'drippers', 'none'], hedge: ['dripline', 'drippers', 'none'], planter: ['drippers', 'dripline', 'none'] };
/** Grenzen: genoeg voor elke woontuin, maar geen rekentijd die de server vastzet. */
export const LIMITS = { areas: 40, points: 60, coordinate: 500, minAreaM2: 0.5, lawnM2: 2500, totalLawnM2: 5000, lawns: 8, elements: 12, leadElements: 200 };
/** Standaardwaarden die als aanname worden gemeld als de gebruiker ze niet gaf. */
const DEFAULT_PRESSURE = 3.5;
const DEFAULT_FLOW = 2.0;

/**
 * Laadt de plannerbibliotheken op een nieuw, leeg venster-object en past het assortiment van de organisatie toe.
 * Elke bouw krijgt zo een eigen kopie: niets blijft hangen tussen organisaties.
 * @param {{ catalog?: object|null, library?: object|null }} tenantData Catalogus (articles, assortment) en de eigen sproeierbibliotheek.
 * @returns {{ Geo: object, Catalog: object, Planner: object, Hydraulics: object, BOM: object, Concept: object }} De bibliotheken.
 */
export function loadLab({ catalog = null, library = null } = {}) {
  const lab = {};
  for (const install of INSTALLERS) install(lab);
  if (library) lab.Catalog.setLibrary(library);
  const assortment = catalog && Array.isArray(catalog.assortment) && catalog.assortment.length ? catalog.assortment : null;
  lab.Catalog.setAssortment(assortment);
  lab.Catalog.libraryArticles();
  for (const [code, product] of Object.entries((catalog && catalog.articles) || {})) {
    if (!lab.Catalog.articles[code]) continue;
    lab.Catalog.articles[code] = { ...lab.Catalog.articles[code], name: product.name || lab.Catalog.articles[code].name, price: product.price, sku: product.sku, url: product.url, inStock: product.inStock, shop: true };
  }
  return lab;
}

/**
 * Uit de sandbox (ander realm) naar gewone objecten.
 * @param {*} value Een waarde uit de sandbox.
 * @returns {*} Een gewone kopie.
 */
const plain = (value) => JSON.parse(JSON.stringify(value));
/**
 * Rondt af op één decimaal.
 * @param {number} value Het getal.
 * @returns {number} Het afgeronde getal.
 */
const round1 = (value) => Math.round(Number(value) * 10) / 10;
/**
 * Rondt af op twee decimalen.
 * @param {number} value Het getal.
 * @returns {number} Het afgeronde getal.
 */
const round2 = (value) => Math.round(Number(value) * 100) / 100;
/**
 * Of het een eindig getal binnen de coördinatengrens is.
 * @param {*} value De waarde.
 * @returns {boolean} true als het kan.
 */
const validCoordinate = (value) => typeof value === 'number' && Number.isFinite(value) && Math.abs(value) <= LIMITS.coordinate;
/**
 * Korte schone tekst.
 * @param {*} value De invoer.
 * @param {number} max Hoeveel tekens hoogstens.
 * @returns {string} De tekst.
 */
const cleanText = (value, max) => String(value == null ? '' : value).replace(/[\u0000-\u001f\u007f]/g, ' ').trim().slice(0, max);

/**
 * Controleert de invoer van de AI-app en maakt er vlakken en elementen van. Elke fout is een zin die de AI-app aan de gebruiker kan voorleggen.
 * @param {object} input { vlakken [{ soort, naam, punten [{ x, y }] }], elementen [{ soort, x, y }], druk, debiet, sproeiertype, methodes }.
 * @returns {{ areas: object[], elements: object[], settings: object, problems: string[] }} De opgeschoonde invoer en de fouten.
 */
export function sanitizeInput(input) {
  const problems = [];
  const areas = [];
  const given = Array.isArray(input.vlakken) ? input.vlakken : [];
  if (!given.length) problems.push('Geef minstens één vlak (bijvoorbeeld het gazon) met hoekpunten in meters.');
  if (given.length > LIMITS.areas) problems.push(`Hoogstens ${LIMITS.areas} vlakken per plan.`);
  given.slice(0, LIMITS.areas).forEach((entry, index) => {
    const label = cleanText(entry && entry.naam, 60) || `vlak ${index + 1}`;
    const points = Array.isArray(entry && entry.punten) ? entry.punten : [];
    if (!entry || !AREA_TYPES.includes(entry.soort)) return problems.push(`${label}: kies een soort uit ${AREA_TYPES.join(', ')}.`);
    if (points.length < 3 || points.length > LIMITS.points) return problems.push(`${label}: geef 3 tot ${LIMITS.points} hoekpunten.`);
    if (!points.every((point) => point && validCoordinate(point.x) && validCoordinate(point.y))) return problems.push(`${label}: hoekpunten zijn getallen in meters (hoogstens ${LIMITS.coordinate}).`);
    areas.push({ type: entry.soort, name: label, pts: points.map((point) => ({ x: round2(point.x), y: round2(point.y) })) });
  });
  const elements = [];
  for (const entry of Array.isArray(input.elementen) ? input.elementen.slice(0, LIMITS.elements) : []) {
    if (!entry || !ELEMENT_KINDS.includes(entry.soort) || !validCoordinate(entry.x) || !validCoordinate(entry.y)) { problems.push(`Element met soort ${cleanText(entry && entry.soort, 20)}: gebruik ${ELEMENT_KINDS.join(', ')} met x en y in meters.`); continue; }
    elements.push({ kind: entry.soort, x: round2(entry.x), y: round2(entry.y) });
  }
  const pressure = input.druk == null ? null : Number(input.druk);
  const flow = input.debiet == null ? null : Number(input.debiet);
  if (pressure != null && !(pressure >= 0.5 && pressure <= 10)) problems.push('De waterdruk (bar) ligt tussen 0,5 en 10.');
  if (flow != null && !(flow >= 0.2 && flow <= 30)) problems.push('Het debiet (m³/u) ligt tussen 0,2 en 30.');
  const methods = { bed: 'dripline', hedge: 'dripline', planter: 'drippers' };
  if (input.methodes != null && (typeof input.methodes !== 'object' || Array.isArray(input.methodes))) problems.push('Methodes: geef een object, bijvoorbeeld { bed: "drippers" }.');
  for (const [kind, method] of Object.entries(input.methodes && typeof input.methodes === 'object' ? input.methodes : {})) {
    if (!Object.hasOwn(DRIP_METHODS, kind)) { problems.push(`Methode voor ${cleanText(kind, 20)}: kies bed, hedge of planter.`); continue; }
    if (!DRIP_METHODS[kind].includes(method)) { problems.push(`Methode ${cleanText(method, 20)} voor ${kind}: kies uit ${DRIP_METHODS[kind].join(', ')}.`); continue; }
    methods[kind] = method;
  }
  const sprinklerType = input.sproeiertype == null ? 'auto' : String(input.sproeiertype);
  if (!['auto', 'rotator', 'spray', 'rotor'].includes(sprinklerType)) problems.push('Sproeiertype: auto, rotator, spray of rotor.');
  const settings = { pressure: pressure == null ? DEFAULT_PRESSURE : pressure, flow: flow == null ? DEFAULT_FLOW : flow, level: 'expert', targetMm: 20, sessions: 3, sprinklerType, radius: null, methods, bedSprinklerType: 'spray' };
  return { areas, elements, settings, problems, assumed: { pressure: pressure == null, flow: flow == null } };
}

/**
 * Bouwt het plan: vlakken, elementen, sproeiers in de gazons, zones en leidingen, en rekent de stuklijst uit.
 * @param {object} input De AI-invoer (zie sanitizeInput) plus naam, klant en adres.
 * @param {{ catalog?: object|null, library?: object|null }} tenantData Assortiment, prijzen en eigen sproeiers van de organisatie.
 * @returns {{ error?: string, problems?: string[], state?: object, report?: object }} Het plan en het verslag, of de fouten.
 */
export function buildPlan(input, tenantData = {}) {
  const clean = sanitizeInput(input);
  if (clean.problems.length) return { problems: clean.problems };
  const lawns = clean.areas.filter((area) => area.type === 'lawn');
  if (lawns.length > LIMITS.lawns) return { problems: [`Hoogstens ${LIMITS.lawns} gazons per plan.`] };
  const lab = loadLab(tenantData);
  const { Geo, Catalog, Planner, Hydraulics, BOM, Concept } = lab;
  const state = {
    version: 1,
    meta: { name: cleanText(input.naam, 120) || 'Beregeningsplan', customer: cleanText(input.klantNaam, 120), address: cleanText(input.adres, 200) },
    settings: clean.settings, areas: [], elements: [], sprinklers: [], zones: [],
  };
  const problems = [];
  clean.areas.forEach((area, index) => {
    const size = Geo.area(area.pts);
    if (!(size >= LIMITS.minAreaM2)) return problems.push(`${area.name}: het vlak is te klein of de hoekpunten vormen geen vlak.`);
    if (area.type === 'lawn' && size > LIMITS.lawnM2) return problems.push(`${area.name}: een gazon van ${Math.round(size)} m² is te groot voor een automatisch ontwerp (maximaal ${LIMITS.lawnM2} m²).`);
    state.areas.push({ id: `a${index + 1}`, type: area.type, name: area.name, pts: area.pts });
  });
  if (problems.length) return { problems };
  const totalLawn = state.areas.filter((area) => area.type === 'lawn').reduce((sum, area) => sum + Geo.area(area.pts), 0);
  if (totalLawn > LIMITS.totalLawnM2) return { problems: [`De gazons samen zijn ${Math.round(totalLawn)} m²: te groot voor een automatisch ontwerp (maximaal ${LIMITS.totalLawnM2} m²). Splits het plan.`] };
  const lawnAreas = state.areas.filter((area) => area.type === 'lawn');
  state.elements = plain(Concept.defaultElements(state.areas, clean.elements));
  const placedTypes = [];
  const around = {
    dry: state.areas.filter((area) => area.type === 'dry').map((area) => area.pts),
    wet: state.areas.filter((area) => area.type === 'wet').map((area) => area.pts),
  };
  for (const area of lawnAreas) {
    let heads;
    if (clean.settings.sprinklerType === 'auto') {
      const types = ['rotator', 'spray', 'rotor'].filter((typeKey) => Catalog.typeAvailable(typeKey));
      const result = Planner.bestPlace(area.pts, { types, bodies: Object.fromEntries(types.map((typeKey) => [typeKey, null])), pressure: clean.settings.pressure, ...around });
      heads = result.heads;
      if (result.type) placedTypes.push({ area: area.name, type: result.type });
    } else {
      const type = Catalog.usableType(clean.settings.sprinklerType);
      heads = Planner.autoPlace(area.pts, type, { r: null, body: null, ...around });
      placedTypes.push({ area: area.name, type });
    }
    state.sprinklers.push(...plain(heads));
  }
  const irrigated = Hydraulics.hasIrrigation(state);
  const warnings = [];
  let rows = [];
  let rowsMissing = [];
  if (irrigated) {
    Hydraulics.autoZones(state);
    Hydraulics.calculate(state);
    rows = plain(BOM.build(state));
    rowsMissing = plain(BOM.build(state).missing || []);
    for (const warning of state.calc.warnings || []) warnings.push(warning);
  } else {
    warnings.push('Er zijn geen gazons of druppelvlakken om te beregenen: er zijn geen sproeiers of materialen berekend.');
  }
  if (lawnAreas.length && !state.sprinklers.length) warnings.push('Er zijn geen sproeiers in het gazon geplaatst: er staat geen passende sproeier in het eigen assortiment (Artikelen). Voeg sproeiers toe aan het assortiment of kies een ander sproeiertype.');
  if (!lawnAreas.length) warnings.push('Er is geen gazon in het plan; alleen beplanting met druppelslang of druppelaars is meegenomen.');
  if (rowsMissing.length) warnings.push(`Niet in het eigen assortiment en dus niet in de stuklijst: ${rowsMissing.map((item) => `${item.name} (${item.qty} ${item.unit})`).join(', ')}.`);
  const cleanState = plain({ ...state, calc: undefined });
  const typeCounts = {};
  for (const sprinkler of cleanState.sprinklers) typeCounts[sprinkler.type] = (typeCounts[sprinkler.type] || 0) + 1;
  const bomRows = rows.map((row) => ({ code: row.code, naam: row.name, aantal: row.qty, eenheid: row.unit, prijsExclBtw: round2(row.price), totaalExclBtw: round2(row.qty * row.price) }));
  const report = {
    vlakken: cleanState.areas.map((area) => ({ naam: area.name, soort: area.type, oppervlakM2: round1(Geo.area(area.pts)), methode: ['bed', 'hedge', 'planter'].includes(area.type) ? Hydraulics.methodOf(state, area) : null })),
    sproeiers: { totaal: cleanState.sprinklers.length, perType: typeCounts, perGazon: placedTypes },
    zones: (state.calc ? state.calc.zones : []).map((zone) => ({ naam: zone.zone.name, debietLiterPerUur: Math.round(zone.q), ok: Boolean(zone.ok) })),
    stuklijst: bomRows,
    totaalMateriaalExclBtw: round2(bomRows.reduce((sum, row) => sum + row.totaalExclBtw, 0)),
    aandachtspunten: warnings,
    aannames: [
      ...(clean.assumed.pressure ? [`Waterdruk ${DEFAULT_PRESSURE} bar aangenomen.`] : []),
      ...(clean.assumed.flow ? [`Debiet ${DEFAULT_FLOW} m³/u aangenomen.`] : []),
      ...(clean.elements.some((element) => element.kind === 'source') ? [] : ['Wateraansluiting, beregeningscomputer en ventielkast zijn automatisch bij de gevel of het gazon gezet.']),
    ],
  };
  return { state: cleanState, report: plain(report) };
}

/**
 * Vat een bewaard plan samen (zelfde verslag als bij het bouwen), met de assortimentsgegevens van de organisatie.
 * @param {object} planData Het bewaarde plan (de data van het plan).
 * @param {{ catalog?: object|null, library?: object|null }} tenantData Assortiment, prijzen en eigen sproeiers van de organisatie.
 * @returns {object} Het verslag zoals buildPlan het geeft.
 */
export function summarizePlan(planData, tenantData = {}) {
  const lab = loadLab(tenantData);
  const { Geo, Hydraulics, BOM } = lab;
  const state = plain(planData);
  for (const key of ['areas', 'elements', 'sprinklers', 'zones']) if (!Array.isArray(state[key])) state[key] = [];
  const storedAreas = state.areas.length;
  state.areas = state.areas.filter((area) => area && Array.isArray(area.pts) && area.pts.length >= 3 && area.pts.every((point) => point && Number.isFinite(point.x) && Number.isFinite(point.y)));
  state.settings = { pressure: DEFAULT_PRESSURE, flow: DEFAULT_FLOW, level: 'expert', methods: { bed: 'dripline', hedge: 'dripline', planter: 'drippers' }, ...(state.settings || {}) };
  state.calc = null;
  const warnings = [];
  if (state.areas.length < storedAreas) warnings.push(`${storedAreas - state.areas.length} vlak(ken) in dit plan hebben ongeldige hoekpunten en zijn overgeslagen; controleer het plan in de Beregeningsplanner.`);
  let rows = [];
  if (Hydraulics.hasIrrigation(state)) {
    if (!state.zones.length) Hydraulics.autoZones(state);
    Hydraulics.calculate(state);
    rows = plain(BOM.build(state));
    warnings.push(...(state.calc.warnings || []));
  }
  const typeCounts = {};
  for (const sprinkler of state.sprinklers) typeCounts[sprinkler.type] = (typeCounts[sprinkler.type] || 0) + 1;
  const bomRows = rows.map((row) => ({ code: row.code, naam: row.name, aantal: row.qty, eenheid: row.unit, prijsExclBtw: round2(row.price), totaalExclBtw: round2(row.qty * row.price) }));
  return plain({
    naam: cleanText(state.meta && state.meta.name, 120),
    vlakken: state.areas.map((area) => ({ naam: cleanText(area.name, 60), soort: area.type, oppervlakM2: round1(Geo.area(area.pts)) })),
    sproeiers: { totaal: state.sprinklers.length, perType: typeCounts },
    zones: (state.calc ? state.calc.zones : []).map((zone) => ({ naam: zone.zone.name, debietLiterPerUur: Math.round(zone.q), ok: Boolean(zone.ok) })),
    stuklijst: bomRows, totaalMateriaalExclBtw: round2(bomRows.reduce((sum, row) => sum + row.totaalExclBtw, 0)), aandachtspunten: warnings,
  });
}

/** Standaardinstellingen van een plan dat ze niet zelf bewaart (zoals de planner ze toepast). */
const WORKORDER_PLAN_DEFAULTS = {
  pressure: 3.5, flow: 2.0, level: 'expert', targetMm: 20, sessions: 3, sprinklerType: 'rotator', radius: null,
  methods: { bed: 'dripline', hedge: 'dripline', planter: 'drippers' }, bedSprinklerType: 'spray',
};
/** Windrichtingen op de tekening, 45° per stap vanaf rechts (met de klok mee). */
const DIRECTIONS = ['rechts', 'rechtsonder', 'onder', 'linksonder', 'links', 'linksboven', 'boven', 'rechtsboven'];

/**
 * Richting op de tekening als tekst (0° = rechts, met de klok mee).
 * @param {number} degrees Hoek in graden.
 * @returns {string} Bijvoorbeeld "90° (onder)".
 */
const directionText = (degrees) => {
  const turned = ((Math.round(degrees) % 360) + 360) % 360;
  return `${turned}° (${DIRECTIONS[Math.round(turned / 45) % 8]})`;
};

/**
 * Getal in Nederlandse notatie.
 * @param {number} value Het getal.
 * @param {number} decimals Maximaal aantal decimalen.
 * @returns {string} Bijvoorbeeld "12,5".
 */
const dutchNumber = (value, decimals = 0) => Number(value).toLocaleString('nl-NL', { maximumFractionDigits: decimals });

/**
 * Zone-indeling en afstelling van de koppen uit een bewaard plan, voor de werkorder (zelfde uitkomst als
 * WorkOrderCore.zonesFromPlan van de oude app): per zone wat erop zit, het debiet, de leidinglengte en de druk, het
 * ontwerp in het kort en per kop de afstelling. Sleutels in de vorm van de werkorder (snake_case).
 * @param {object} planData Het bewaarde plan (de data van het plan).
 * @param {{ catalog?: object|null, library?: object|null }} tenantData Assortiment en eigen sproeiers van de organisatie.
 * @returns {{ zones: object[], design: object|null, heads: object[], warnings: string[] }} De indeling.
 */
export function workOrderZones(planData, tenantData = {}) {
  const lab = loadLab(tenantData);
  const { Catalog, Hydraulics, Geo } = lab;
  const state = plain(planData);
  state.settings = { ...WORKORDER_PLAN_DEFAULTS, ...(state.settings || {}) };
  state.settings.methods = { ...WORKORDER_PLAN_DEFAULTS.methods, ...(state.settings.methods || {}) };
  for (const key of ['areas', 'elements', 'sprinklers', 'zones']) if (!Array.isArray(state[key])) state[key] = [];
  state.areas = state.areas.filter((area) => area && Array.isArray(area.pts) && area.pts.length >= 3 && area.pts.every((point) => point && Number.isFinite(point.x) && Number.isFinite(point.y)));
  state.calc = null;
  if (!state.zones.length && Hydraulics.hasIrrigation(state)) Hydraulics.autoZones(state);
  if (!state.zones.length) return { zones: [], design: null, heads: [], warnings: [] };
  const calc = Hydraulics.calculate(state);
  const zones = [];
  for (const [zoneIndex, result] of calc.zones.entries()) {
    if (result.empty) continue;
    const counts = {};
    const drip = [];
    for (const member of result.members) {
      if (member.kind === 'spr') {
        const type = Catalog.sprinklerTypes[member.ref.type];
        const label = type ? type.short || type.label : member.ref.type;
        counts[label] = (counts[label] || 0) + 1;
      } else if (member.drip) {
        const areaType = Catalog.areaTypes[member.ref.type];
        const where = areaType ? areaType.label.toLowerCase() : 'beplanting';
        drip.push(member.drip.method === 'drippers' ? `${member.drip.count} druppelaars (${where})` : `${dutchNumber(member.drip.lengthM || 0)} m druppelslang (${where})`);
      }
    }
    const parts = [...Object.entries(counts).map(([label, count]) => `${count}× ${label}`), ...drip];
    const kinds = new Set(result.members.map((member) => (member.kind === 'spr' ? (member.ref.areaId ? 'Sproeiers in beplanting' : 'Gazon') : 'Druppelirrigatie')));
    zones.push({
      name: result.zone.name || `Zone ${zoneIndex + 1}`,
      kind: [...kinds].join(' + '),
      parts: parts.join(', '),
      flow_lph: Math.round(result.q),
      pipe_m: round2((result.edges || []).reduce((sum, edge) => sum + edge.len, 0)),
      pressure_bar: round2(result.critical),
      required_bar: round2(result.required),
      ok: result.ok !== false,
    });
  }
  const level = Catalog.levels && Catalog.levels[state.settings.level];
  const design = {
    lawn_m2: round2(state.areas.filter((shape) => shape.type === 'lawn').reduce((sum, shape) => sum + Geo.area(shape.pts), 0)),
    sprinklers: state.sprinklers.length,
    zones: zones.length,
    pressure_bar: round2(state.settings.pressure),
    flow_m3h: round2(state.settings.flow),
    main_pipe: calc.mainPipe ? `PE ${calc.mainPipe.dn} mm, ${dutchNumber(calc.mainLen, 1)} m` : '',
    level: level ? level.label : '',
  };
  const zoneName = new Map(calc.zones.map((result, index) => [result.zone.id, result.zone.name || `Zone ${index + 1}`]));
  const heads = [];
  state.sprinklers.forEach((sprinkler, index) => {
    const type = Catalog.sprinklerTypes[sprinkler.type];
    if (!type) return;
    const head = { nr: index + 1, zone: zoneName.get(sprinkler.zone) || '', kind: type.short || type.label, x: sprinkler.x, y: sprinkler.y };
    if (sprinkler.type === 'strip') {
      Object.assign(head, { nozzle: 'Strook', sector: '', arc: 0, r: sprinkler.len, left: sprinkler.start, left_text: `${dutchNumber(sprinkler.width, 1)} × ${dutchNumber(sprinkler.len, 1)} m` });
    } else {
      let nozzle = '';
      let sector = '';
      const info = Catalog.nozzleOf ? (Catalog.fitHead(sprinkler), Catalog.nozzleOf(sprinkler)) : null;
      if (info) {
        const arcSet = Catalog.rotatorArcSet(info.key, sprinkler.arc);
        nozzle = info.name;
        sector = arcSet[0] === arcSet[1] ? `${arcSet[0]}°` : `${arcSet[0]}–${arcSet[1]}°`;
      }
      const body = Catalog.bodyOf ? Catalog.bodyOf(sprinkler) : null;
      if (body) head.body = body.name;
      Object.assign(head, { nozzle, sector, arc: sprinkler.arc, r: sprinkler.r, left: sprinkler.arc >= 360 ? 0 : sprinkler.start, left_text: sprinkler.arc >= 360 ? 'rondom' : directionText(sprinkler.start) });
    }
    heads.push(head);
  });
  heads.sort((left, right) => left.zone.localeCompare(right.zone, 'nl', { numeric: true }) || left.nr - right.nr);
  return plain({ zones, design, heads, warnings: (calc.warnings || []).slice() });
}

/**
 * Controleert een ingelezen sproeierbibliotheek (Beheer > Sproeiers) met dezelfde regels als de planner, en houdt alleen
 * de regels over die afwijken van de standaard (zelfde regel als sprinklers.js van de oude app).
 * @param {object} raw De ingelezen bibliotheek { bodies, nozzles }.
 * @returns {{ own: { bodies: object[], nozzles: object[] }, counts: { bodies: number, nozzles: number, own: number }, problems: string[] }} De eigen regels, tellingen en meldingen.
 */
export function sanitizeLibrary(raw) {
  const lab = {};
  installSprinklerLib(lab);
  const Lib = lab.SprinklerLib;
  const lib = Lib.sanitize(raw);
  const defaults = Lib.sanitize(Lib.DEFAULTS);
  const known = {
    bodies: new Map(defaults.bodies.map((entry) => [entry.key, JSON.stringify(entry)])),
    nozzles: new Map(defaults.nozzles.map((entry) => [entry.key, JSON.stringify(entry)])),
  };
  /**
   * Is deze regel gelijk aan de standaard?
   * @param {'bodies'|'nozzles'} kind Soort regel.
   * @param {object} entry De gecontroleerde regel.
   * @returns {boolean} true als hij niet afwijkt.
   */
  const same = (kind, entry) => known[kind].get(entry.key) === JSON.stringify(entry);
  const own = { bodies: lib.bodies.filter((entry) => !same('bodies', entry)), nozzles: lib.nozzles.filter((entry) => !same('nozzles', entry)) };
  return plain({
    own,
    counts: { bodies: lib.bodies.length, nozzles: lib.nozzles.length, own: own.bodies.length + own.nozzles.length },
    problems: lib.problems,
  });
}

/**
 * Offerteregels uit een bewaard plan (materiaal uit de stuklijst met de prijzen van de organisatie, arbeid en voorrijkosten
 * volgens het bedrijfsprofiel), met dezelfde kern als de knop in de planner. Vlakken met kapotte hoekpunten worden overgeslagen.
 * @param {object} planData Het bewaarde plan.
 * @param {{ catalog?: object|null, library?: object|null }} tenantData Assortiment, prijzen en eigen sproeiers van de organisatie.
 * @param {object} profile Het bedrijfsprofiel in euro's (hourlyRate, markupPct, vatRate, callOutFee).
 * @returns {{ lines: object[], summary: object, warnings: string[] }} De regels, een samenvatting en waarschuwingen.
 */
export function quoteLinesFromPlan(planData, tenantData = {}, profile = {}) {
  const lab = loadLab(tenantData);
  const state = plain(planData);
  for (const key of ['areas', 'elements', 'sprinklers', 'zones']) if (!Array.isArray(state[key])) state[key] = [];
  state.areas = state.areas.filter((area) => area && Array.isArray(area.pts) && area.pts.length >= 3 && area.pts.every((point) => point && Number.isFinite(point.x) && Number.isFinite(point.y)));
  return plain(fromPlan(state, lab, profile));
}
