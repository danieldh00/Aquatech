// Leest een leveranciersdocument (PDF of foto van een offerte, orderbevestiging, pakbon of factuur) met de
// AI-dienst en geeft de regels terug (artikelnummer, omschrijving, aantal, eenheid, prijs). Het koppelen aan
// artikelen gebeurt apart (order-matching.js) en het resultaat wordt pas een inkooporder nadat een
// medewerker het heeft nagekeken.
const Anthropic = require('@anthropic-ai/sdk');
const path = require('path');
const { FRONTEND_DIR } = require('../paths');
const AiModels = require(path.join(FRONTEND_DIR, 'shared', 'ai-models.js'));
const { translateApiError, AnalyzeError } = require('../beregening/plan-analyzer');

const MAX_LINES = 300;

const SCHEMA = {
  type: 'object',
  additionalProperties: false,
  required: ['supplierName', 'documentNumber', 'documentDate', 'documentType', 'freightAmount', 'lines', 'notes'],
  properties: {
    supplierName: { type: 'string' },
    documentNumber: { type: 'string' },
    documentDate: { type: 'string' },
    documentType: { type: 'string', enum: ['offerte', 'orderbevestiging', 'proforma', 'pakbon', 'factuur', 'overig'] },
    freightAmount: { type: ['number', 'null'] },
    lines: {
      type: 'array',
      items: {
        type: 'object',
        additionalProperties: false,
        required: ['supplierSku', 'ean', 'description', 'qty', 'unit', 'unitPrice'],
        properties: {
          supplierSku: { type: 'string' },
          ean: { type: 'string' },
          description: { type: 'string' },
          qty: { type: 'number' },
          unit: { type: 'string' },
          unitPrice: { type: ['number', 'null'] },
        },
      },
    },
    notes: { type: 'string' },
  },
};

const SYSTEM = `Je leest documenten van leveranciers van een Nederlands bedrijf in tuinberegening en irrigatie: offertes, orderbevestigingen, pakbonnen en facturen, als PDF of foto, in het Nederlands, Engels of Duits.

Geef de gegevens van het document:
- supplierName: de naam van de leverancier die het document verstuurt (niet de ontvanger). Leeg als die niet te vinden is.
- documentNumber en documentDate (JJJJ-MM-DD, leeg als onbekend) en documentType.
- lines: elke artikelregel, in de volgorde van het document. supplierSku is het artikelnummer of de fabrikantcode van de leverancier (leeg als er geen staat), ean de streepjescode van 8 tot 14 cijfers (leeg als er geen staat), description de omschrijving, qty het aantal in de eenheid van de regel (decimalen met punt), unit de eenheid (st, m, rol, doos, ...; leeg als niet vermeld) en unitPrice de netto prijs per eenheid exclusief btw in euro, dus na aftrek van een korting op de regel (null als er geen prijs staat). Een prijs per 100 of per 1000 reken je om naar de prijs per stuk. Neem geen totaalregels, verzendkosten, btw, kortingen, opmerkingen of kopteksten op als artikelregel.
- freightAmount: de transport- of vrachtkosten van het document in euro exclusief btw (null als er geen staan). Staan ze als regel op het document, dan neem je ze hier op en niet bij lines.
- notes: korte Nederlandse toelichting op wat onzeker of onleesbaar was (bijvoorbeeld "regel 7: aantal slecht leesbaar").
Verzin niets: wat niet in het document staat laat je leeg of null.`;

/** Schema en opdracht voor een vrachtfactuur (alleen de gegevens van de factuur, geen artikelregels). */
const FREIGHT_SCHEMA = {
  type: 'object',
  additionalProperties: false,
  required: ['carrier', 'invoiceNumber', 'invoiceDate', 'amount', 'notes'],
  properties: {
    carrier: { type: 'string' }, invoiceNumber: { type: 'string' }, invoiceDate: { type: 'string' }, amount: { type: ['number', 'null'] }, notes: { type: 'string' },
  },
};
const FREIGHT_SYSTEM = `Je leest een vrachtfactuur van een vervoerder of expediteur, als PDF of foto, in het Nederlands, Engels of Duits.
- carrier: de naam van de vervoerder die de factuur verstuurt. invoiceNumber en invoiceDate (JJJJ-MM-DD, leeg als onbekend).
- amount: het totaalbedrag van de factuur exclusief btw in euro (null als het niet te bepalen is). Neem niet het bedrag inclusief btw.
- notes: korte Nederlandse toelichting op wat onzeker of onleesbaar was.
Verzin niets: wat niet in het document staat laat je leeg of null.`;

// Versie van opdracht en schema, voor wie ooit uitkomsten wil bewaren.
const PROMPT_VERSION = require('crypto').createHash('sha256').update(SYSTEM + JSON.stringify(SCHEMA)).digest('hex').slice(0, 12);

/**
 * Maakt een getal van een waarde die een getal, een tekst of leeg kan zijn.
 * @param {*} value De waarde.
 * @param {number} max Hoogste toegestane waarde.
 * @returns {number|null} Het getal, of null als het geen geldig getal tot max is.
 */
function numberOf(value, max) {
  if (value === null || value === undefined || value === '') return null;
  const number = Number(value);
  return Number.isFinite(number) && number >= 0 && number <= max ? number : null;
}

/**
 * Maakt tekst schoon: stuurtekens weg, spaties aan de randen af, ingekort.
 * @param {*} value De invoer.
 * @param {number} max Maximale lengte.
 * @returns {string} De schone tekst.
 */
function clean(value, max) {
  return String(value ?? '').replace(/[\u0000-\u001f\u007f]/g, ' ').trim().slice(0, max);
}

/**
 * Controleert het antwoord van de AI en zet het om naar schone regels: teksten ingekort, aantallen en prijzen als getal.
 * @param {object} result Het JSON-antwoord volgens SCHEMA.
 * @returns {{ supplierName: string, documentNumber: string, documentDate: string, documentType: string, freightAmount: number|null, lines: object[], notes: string }} Het gecontroleerde document.
 */
function validate(result) {
  const source = result && typeof result === 'object' ? result : {};
  const lines = (Array.isArray(source.lines) ? source.lines : []).slice(0, MAX_LINES)
    .map((line) => ({
      supplierSku: clean(line && line.supplierSku, 80), ean: clean(line && line.ean, 20).replace(/\D/g, '').length >= 8 ? clean(line && line.ean, 20).replace(/\D/g, '') : '', description: clean(line && line.description, 200),
      qty: numberOf(line && line.qty, 1000000), unit: clean(line && line.unit, 20), unitPrice: numberOf(line && line.unitPrice, 1000000),
    }))
    .filter((line) => (line.description || line.supplierSku) && line.qty !== null && line.qty > 0);
  const date = clean(source.documentDate, 10);
  return {
    supplierName: clean(source.supplierName, 120), documentNumber: clean(source.documentNumber, 60),
    documentDate: /^\d{4}-\d{2}-\d{2}$/.test(date) ? date : '',
    documentType: ['offerte', 'orderbevestiging', 'proforma', 'pakbon', 'factuur'].includes(source.documentType) ? source.documentType : 'overig',
    freightAmount: numberOf(source.freightAmount, 1000000),
    lines, notes: clean(source.notes, 1000),
  };
}

/**
 * Controleert het antwoord van de AI voor een vrachtfactuur.
 * @param {object} result Het JSON-antwoord volgens FREIGHT_SCHEMA.
 * @returns {{ carrier: string, invoiceNumber: string, invoiceDate: string, amount: number|null, notes: string }} De gecontroleerde factuur.
 */
function validateFreight(result) {
  const source = result && typeof result === 'object' ? result : {};
  const date = clean(source.invoiceDate, 10);
  return { carrier: clean(source.carrier, 80), invoiceNumber: clean(source.invoiceNumber, 60), invoiceDate: /^\d{4}-\d{2}-\d{2}$/.test(date) ? date : '', amount: numberOf(source.amount, 1000000), notes: clean(source.notes, 1000) };
}

/**
 * Maakt de lezer voor leveranciersdocumenten met de AI-dienst.
 * @param {object} options apiKey, client (voor tests), model en log (functie voor waarschuwingen).
 * @returns {{ available: boolean, model: string, read: Function }} De lezer.
 */
function createOrderReader({ apiKey, client, model = AiModels.DEFAULT, log = (msg) => console.warn(msg) }) {
  const anthropic = client || (apiKey ? new Anthropic({ apiKey }) : null);
  const modelId = AiModels.SELECTABLE.includes(model) ? model : AiModels.DEFAULT;

  /**
   * Leest een document: één aanroep met de PDF of foto.
   * @param {{ mediaType: string, data: string, kind?: string }} file Het bestand (base64), het type (application/pdf of een afbeelding) en `kind` 'freight' voor een vrachtfactuur (anders een leveranciersdocument met regels).
   * @returns {Promise<object>} Het gecontroleerde document plus model en verbruik.
   */
  async function read({ mediaType, data, kind = 'document' }) {
    const freight = kind === 'freight';
    if (!anthropic) throw new AnalyzeError('not_configured', 'Inlezen is niet ingesteld: stel de API-sleutel in bij Instellingen.', 409);
    const block = mediaType === 'application/pdf'
      ? { type: 'document', source: { type: 'base64', media_type: mediaType, data } }
      : { type: 'image', source: { type: 'base64', media_type: mediaType, data } };
    let message;
    try {
      message = await anthropic.messages.stream({
        model: modelId, max_tokens: 32000, thinking: { type: 'adaptive' },
        output_config: { effort: 'medium', format: { type: 'json_schema', schema: freight ? FREIGHT_SCHEMA : SCHEMA } },
        system: freight ? FREIGHT_SYSTEM : SYSTEM,
        messages: [{ role: 'user', content: [block, { type: 'text', text: freight ? 'Lees deze vrachtfactuur en geef de gegevens.' : 'Lees dit leveranciersdocument en geef de gegevens en artikelregels.' }] }],
      }).finalMessage();
    } catch (error) {
      throw translateApiError(error, log);
    }
    const spent = { model: message.model, usage: message.usage };
    if (message.stop_reason === 'refusal') throw new AnalyzeError('refusal', 'De AI-dienst wilde dit document niet verwerken.', 502, spent);
    if (message.stop_reason === 'max_tokens') throw new AnalyzeError('too_long', 'Het document is te groot om in één keer te lezen. Probeer een deel van de pagina\'s.', 502, spent);
    let parsed;
    try {
      parsed = JSON.parse(message.content.filter((part) => part.type === 'text').map((part) => part.text).join(''));
    } catch {
      throw new AnalyzeError('invalid_output', 'Het antwoord van de AI-dienst was onleesbaar. Probeer het opnieuw.', 502, spent);
    }
    return { ...(freight ? validateFreight(parsed) : validate(parsed)), model: message.model, usage: message.usage };
  }

  return { available: Boolean(anthropic), model: modelId, read };
}

module.exports = { createOrderReader, validate, validateFreight, SCHEMA, PROMPT_VERSION };
