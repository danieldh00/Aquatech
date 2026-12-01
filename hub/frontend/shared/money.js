// Geldrekenen: afronden op centen met één vaste regel, een bedrag eerlijk
// verdelen zonder centen te verliezen en btw over een grondslag. De rekenkernen
// van offertes en facturen (quote-core.js, invoice-core.js) houden hun eigen
// kopie van `round` zodat ze zonder afhankelijkheden blijven; de test
// `test/money.test.js` bewaakt dat die kopieën gelijk blijven aan deze regel.
//
// Afrondingsregel (ADR 0009): op hele centen, een half cent gaat van nul af
// (0,005 -> 0,01 en -0,005 -> -0,01, dus een creditfactuur is het spiegelbeeld
// van de factuur). Een drijvende-kommafout als 1,005 * 100 = 100,49999999999999
// wordt eerst weggewerkt, zodat 1,005 netjes 1,01 wordt.
(function (root) {
  /**
   * Rondt af op hele centen volgens de vaste regel (half van nul af).
   * @param {*} value Getal of tekst met een getal.
   * @returns {number} Het afgeronde bedrag (0 als het geen getal is).
   */
  const round = (value) => {
    const amount = Number(value);
    if (!Number.isFinite(amount)) return 0;
    const cents = Math.round(Number((Math.abs(amount) * 100).toPrecision(12)));
    return cents === 0 ? 0 : (amount < 0 ? -cents : cents) / 100;
  };

  /**
   * Zet een bedrag om in hele centen.
   * @param {*} value Bedrag in euro's.
   * @returns {number} Het aantal centen (geheel getal).
   */
  const toCents = (value) => Math.round(round(value) * 100);

  /**
   * Zet hele centen om in een bedrag in euro's.
   * @param {number} cents Aantal centen.
   * @returns {number} Het bedrag in euro's.
   */
  const fromCents = (cents) => round((Number(cents) || 0) / 100);

  /**
   * Verdeelt een bedrag naar gewicht over delen zodat de delen samen precies het
   * bedrag zijn: de resterende centen gaan naar de delen met de grootste
   * afrondingsrest (grootste-restmethode; bij gelijke rest het eerste deel).
   * @param {number} total Het te verdelen bedrag in euro's.
   * @param {number[]} weights Gewichten (niet negatief); allemaal 0 = gelijke delen.
   * @returns {number[]} De bedragen per deel, samen gelijk aan total.
   */
  const allocate = (total, weights) => {
    if (!weights.length) return [];
    const sum = weights.reduce((all, weight) => all + Math.max(0, Number(weight) || 0), 0);
    const shares = sum > 0 ? weights.map((weight) => Math.max(0, Number(weight) || 0) / sum) : weights.map(() => 1 / weights.length);
    const totalCents = toCents(total);
    const sign = totalCents < 0 ? -1 : 1;
    const wanted = shares.map((share) => Math.abs(totalCents) * share);
    const parts = wanted.map((value) => Math.floor(value + 1e-9));
    let left = Math.abs(totalCents) - parts.reduce((all, part) => all + part, 0);
    const order = wanted.map((value, index) => ({ index, rest: value - Math.floor(value + 1e-9) }))
      .sort((first, second) => second.rest - first.rest || first.index - second.index);
    for (let position = 0; left > 0; position = (position + 1) % order.length, left -= 1) parts[order[position].index] += 1;
    return parts.map((part) => fromCents(sign * part));
  };

  /**
   * Berekent de btw over een grondslag.
   * @param {number} base Grondslag (excl. btw) in euro's.
   * @param {number} ratePct Btw-percentage (bijv. 21).
   * @returns {number} Het btw-bedrag in hele centen.
   */
  const vatOf = (base, ratePct) => round((Number(base) || 0) * (Number(ratePct) || 0) / 100);

  const api = { round, toCents, fromCents, allocate, vatOf };
  root.Money = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
