// @ts-check
// Prijs per stuk en voordeel van een verpakking (doos, pallet) ten opzichte van losse stuks, voor de productkaart en de productpagina (TAK-0010).

/**
 * Rondt af op twee decimalen (euro's).
 * @param {number} amount Het bedrag.
 * @returns {number} Het afgeronde bedrag.
 */
const round2 = (amount) => Math.round((amount + Number.EPSILON) * 100) / 100;

/**
 * Rekent de prijs per stuk en het voordeel van een verpakking uit. Alle bedragen in dezelfde grondslag (excl. of incl. btw).
 * Voordeel per stuk = stuksprijs - (verpakkingsprijs / aantal); voordeel totaal = (stuksprijs x aantal) - verpakkingsprijs;
 * het percentage is op hele procenten afgerond. Bij 0% of een duurdere verpakking is er geen voordeel.
 * @param {{ unitPrice: ?number, packPrice: number, factor: number }} values De stuksprijs (null = onbekend), de prijs van de verpakking en het aantal stuks erin.
 * @returns {{ perUnit: number, advantage: boolean, percent: number, perUnitSaving: number, totalSaving: number }} De prijs per stuk en, als er voordeel is, het voordeel.
 */
function savingOf({ unitPrice, packPrice, factor }) {
  const perUnit = round2(packPrice / factor);
  if (unitPrice === null || !(unitPrice > 0)) return { perUnit, advantage: false, percent: 0, perUnitSaving: 0, totalSaving: 0 };
  const percent = Math.round(((unitPrice - packPrice / factor) / unitPrice) * 100);
  const perUnitSaving = round2(unitPrice - packPrice / factor);
  const totalSaving = round2(unitPrice * factor - packPrice);
  return { perUnit, advantage: percent >= 1 && totalSaving > 0, percent, perUnitSaving, totalSaving };
}

/**
 * De regel onder de hoofdprijs: "€ 95,31 per stuk" en, als er voordeel is, "(−5% · € 5,02 p/st · € 60,22 totaal)".
 * @param {{ unitPrice: ?number, packPrice: number, factor: number }} values Zie savingOf.
 * @param {string} unit De basiseenheid van het artikel (bijvoorbeeld "st"; "st" wordt in de tekst "stuk").
 * @param {(amount: number) => string} formatPrice Maakt van een bedrag de weergave met euroteken.
 * @returns {{ per: string, benefit: string }} per = het deel voor de haakjes; benefit = het deel tussen haakjes (leeg zonder voordeel).
 */
function noteOf(values, unit, formatPrice) {
  const saving = savingOf(values);
  const word = unit === 'st' ? 'stuk' : unit;
  const per = `${formatPrice(saving.perUnit)} per ${word}`;
  if (!saving.advantage) return { per, benefit: '' };
  return { per, benefit: `(−${saving.percent}% · ${formatPrice(saving.perUnitSaving)} p/${unit} · ${formatPrice(saving.totalSaving)} totaal)` };
}

module.exports = { savingOf, noteOf };
