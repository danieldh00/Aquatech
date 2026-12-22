// Offerteregels uit een beregeningsplan: materiaal uit de stuklijst, arbeid volgens vaste normen en voorrijkosten.
// Omgezet uit QuoteCore.fromPlan (hub/frontend/offertes/quote-core.js, ADR 0070): dezelfde normen en dezelfde uitkomst.
// De backend rekent dit via plan-builder.js (quoteLinesFromPlan); bedragen komen in euro's en de backend zet ze om naar centen.

/** Arbeidsnormen in uren; de uitkomst is een startpunt en per offerte aan te passen. */
export const LABOR = {
  sprinkler: 0.4, // sproeier plaatsen, aansluiten en afstellen
  trenchPerM: 0.1, // sleuf graven, PE-buis leggen en aanvullen, per meter
  valveBox: 1.5, // ventielkast plaatsen
  valve: 0.5, // magneetventiel monteren en aansluiten
  controller: 1.5, // beregeningscomputer ophangen en programmeren
  cablePerM: 0.02, // stuurkabel leggen, per meter
  dripPerM: 0.04, // druppelslang leggen en vastzetten, per meter
  dripper: 0.05, // druppelaar met microbuis plaatsen
  connection: 2, // wateraansluiting, hoofdafsluiter, filter, terugstroombeveiliging
  outlet: 1, // waterpunt in grondkastje
  commissioning: 1, // inregelen, testen en oplevering met uitleg
  commissioningPerZone: 0.25,
};

const VAT_RATES = [21, 9, 0];
const PLAN_DEFAULTS = {
  pressure: 3.5, flow: 2.0, level: 'expert', targetMm: 20, sessions: 3, sprinklerType: 'rotator', radius: null,
  methods: { bed: 'dripline', hedge: 'dripline', planter: 'drippers' }, bedSprinklerType: 'spray',
};

/**
 * Rondt af op twee decimalen (centen), half van nul af.
 * @param {*} value Getal of tekst met een getal.
 * @returns {number} Het afgeronde getal (0 als het geen getal is).
 */
const round2 = (value) => {
  const amount = Number(value);
  if (!Number.isFinite(amount)) return 0;
  const cents = Math.round(Number((Math.abs(amount) * 100).toPrecision(12)));
  return cents === 0 ? 0 : (amount < 0 ? -cents : cents) / 100;
};
/**
 * Rondt uren naar boven af op een kwartier.
 * @param {number} hours Aantal uren.
 * @returns {number} Uren in stappen van 0,25.
 */
const roundUpToQuarter = (hours) => Math.ceil(hours * 4 - 1e-9) / 4;
/**
 * Getal begrensd tussen min en max.
 * @param {*} value De invoer.
 * @param {number} min Ondergrens.
 * @param {number} max Bovengrens.
 * @param {number} [fallback] Waarde als de invoer geen getal is.
 * @returns {number} Het begrensde getal.
 */
const clampNumber = (value, min, max, fallback = 0) => {
  const number = Number(value);
  return Number.isFinite(number) ? Math.min(max, Math.max(min, number)) : fallback;
};
/**
 * Oppervlakte van een veelhoek (schoenveterformule).
 * @param {Array<{x: number, y: number}>} points De hoekpunten.
 * @returns {number} De oppervlakte (0 bij minder dan 3 punten).
 */
function polygonArea(points) {
  if (!Array.isArray(points) || points.length < 3) return 0;
  let twiceArea = 0;
  for (let i = 0; i < points.length; i++) {
    const current = points[i], next = points[(i + 1) % points.length];
    twiceArea += current.x * next.y - next.x * current.y;
  }
  return Math.abs(twiceArea) / 2;
}

/**
 * Offerteregels uit een plan (de data zoals de planner die bewaart).
 * @param {object} plan Plangegevens.
 * @param {object} lib { Catalog, Hydraulics, BOM } uit de plannerkern.
 * @param {object} [profile] Bedrijfsprofiel in euro's: hourlyRate, markupPct, vatRate, callOutFee.
 * @returns {{lines: object[], summary: object, warnings: string[], missing: object[]}} De regels, een samenvatting van het plan, waarschuwingen en de onderdelen zonder eigen artikel.
 */
export function fromPlan(plan, lib, profile = {}) {
  const { Catalog, Hydraulics, BOM } = lib;
  const planState = JSON.parse(JSON.stringify(plan || {}));
  planState.settings = { ...PLAN_DEFAULTS, ...(planState.settings || {}) };
  planState.settings.methods = { ...PLAN_DEFAULTS.methods, ...(planState.settings.methods || {}) };
  for (const key of ['areas', 'elements', 'sprinklers', 'zones']) if (!Array.isArray(planState[key])) planState[key] = [];
  planState.calc = null;
  const warnings = [];
  // Net als de stap "Stuklijst" in de planner: zonder zones eerst automatisch indelen.
  if (!planState.zones.length && Hydraulics.hasIrrigation(planState)) Hydraulics.autoZones(planState);
  let rows = [];
  if (planState.zones.length) {
    Hydraulics.calculate(planState);
    rows = BOM.build(planState);
    for (const warning of planState.calc.warnings || []) warnings.push(warning);
    // Eigen assortiment: onderdelen zonder artikel staan niet in de offerte.
    if (rows.missing && rows.missing.length) {
      warnings.push(`Niet in het eigen assortiment en dus niet in de offerte: ${rows.missing.map((item) => `${item.name} (${item.qty} ${item.unit})`).join(', ')}.`);
    }
  } else {
    warnings.push('Het plan heeft nog geen sproeiers of druppelvlakken: er zijn geen materialen overgenomen.');
  }

  const vat = VAT_RATES.includes(Number(profile.vatRate)) ? Number(profile.vatRate) : 21;
  const markup = clampNumber(profile.markupPct, -100, 1000) / 100;
  const rate = round2(clampNumber(profile.hourlyRate, 0, 10000, 55));
  let counter = 0;
  /**
   * Volgend id voor een regel uit het plan.
   * @returns {string} Bijv. "p3".
   */
  const nextId = () => `p${++counter}`;
  const lines = rows.map((row) => ({
    id: nextId(), section: 'materiaal', code: row.code, description: row.name, qty: row.qty, unit: row.unit,
    // Webshopprijzen zijn al verkoopprijzen: daar geen opslag op.
    price: round2(row.price * (1 + (row.shop ? 0 : markup))), vat,
  }));

  // Work follows the whole plan: a part outside the own assortment has to be fitted as well.
  const planned = [...rows, ...(rows.missing || [])];
  /**
   * Totaal aantal van de onderdelen van het plan waarvan de code past.
   * @param {RegExp} pattern Patroon voor de artikelcode.
   * @returns {number} Het aantal.
   */
  const quantityOf = (pattern) => planned.filter((row) => pattern.test(row.code)).reduce((sum, row) => sum + row.qty, 0);
  const pipeM = planState.calc ? planState.calc.pipes.reduce((sum, pipe) => sum + pipe.len, 0) : 0;
  const sprinklers = planState.sprinklers.length;
  const valves = quantityOf(/^VAL-24V/);
  const boxes = quantityOf(/^BOX-/);
  const cableM = quantityOf(/^CAB-(7|13)$/);
  const dripM = quantityOf(/^DRIP-16$/);
  const drippers = quantityOf(/^DRIPPER-/);
  const outlets = quantityOf(/^OUTLET$/);
  /**
   * Getal in Nederlandse notatie.
   * @param {number} value Het getal.
   * @param {number} [decimals] Maximaal aantal decimalen.
   * @returns {string} Bijv. "12".
   */
  const formatNumber = (value, decimals = 0) => Number(value).toLocaleString('nl-NL', { maximumFractionDigits: decimals });
  /**
   * Voegt een arbeidsregel toe (alleen bij meer dan 0 uur, afgerond op een kwartier).
   * @param {string} description Omschrijving.
   * @param {number} hours Aantal uren.
   * @param {string} norm Fixed name of the norm, to recognise the row when the plan changes.
   * @param {RegExp} [covers] Codes of the articles this work belongs to; their own installation time replaces the row.
   */
  const labor = (description, hours, norm, covers) => {
    if (!(hours > 0)) return;
    const codes = covers ? planned.filter((row) => covers.test(row.code)).map((row) => row.code) : [];
    lines.push({ id: nextId(), section: 'arbeid', code: '', description, qty: roundUpToQuarter(hours), unit: 'uur', price: rate, vat, norm, covers: codes });
  };
  labor(`Sproeiers plaatsen, aansluiten en afstellen (${sprinklers} st)`, sprinklers * LABOR.sprinkler, 'sprinkler', /^(SPR|ROT|TURB)-/);
  labor(`Sleuven graven, leidingen leggen en aanvullen (${formatNumber(pipeM)} m)`, pipeM * LABOR.trenchPerM, 'trench', /^PE-/);
  labor(`Ventielkast plaatsen en ventielen aansluiten (${valves} ${valves === 1 ? 'ventiel' : 'ventielen'})`, boxes * LABOR.valveBox + valves * LABOR.valve, 'valve', /^(VAL-24V|BOX-)/);
  if (valves) labor(`Beregeningscomputer plaatsen, stuurkabel aanleggen en programmeren (${formatNumber(cableM)} m kabel)`, LABOR.controller + cableM * LABOR.cablePerM, 'controller', /^(CTRL-|CAB-(7|13)$)/);
  labor(`Druppelslang leggen en vastzetten (${formatNumber(dripM)} m)`, dripM * LABOR.dripPerM, 'drip', /^DRIP-16$/);
  labor(`Druppelaars met microbuis plaatsen (${drippers} st)`, drippers * LABOR.dripper, 'dripper', /^DRIPPER-/);
  if (valves) labor('Wateraansluiting met hoofdafsluiter, filter en terugstroombeveiliging', LABOR.connection, 'connection');
  labor(`Waterpunten plaatsen (${outlets} st)`, outlets * LABOR.outlet, 'outlet', /^OUTLET$/);
  if (valves) labor('Inregelen, testen en oplevering met uitleg', LABOR.commissioning + valves * LABOR.commissioningPerZone, 'commissioning');

  const callOut = round2(clampNumber(profile.callOutFee, 0, 100000));
  if (callOut > 0) lines.push({ id: nextId(), section: 'overig', code: '', description: 'Voorrijkosten', qty: 1, unit: 'post', price: callOut, vat });

  /**
   * Oppervlakte van alle vlakken van een soort.
   * @param {string} type Soort vlak, bijv. "lawn".
   * @returns {number} De oppervlakte in m².
   */
  const areaOfType = (type) => planState.areas.filter((area) => area.type === type).reduce((sum, area) => sum + polygonArea(area.pts), 0);
  const level = Catalog.levels && Catalog.levels[planState.settings.level];
  const summary = {
    lawnM2: round2(areaOfType('lawn')),
    totalM2: round2(planState.areas.reduce((sum, area) => sum + polygonArea(area.pts), 0)),
    sprinklers,
    zones: planState.calc ? planState.calc.zones.filter((zone) => !zone.empty).length : 0,
    level: level ? level.label : '',
  };
  const missing = (rows.missing || []).map((row) => ({ code: row.code, description: row.name, qty: row.qty, unit: row.unit }));
  return { lines, summary, warnings, missing };
}
