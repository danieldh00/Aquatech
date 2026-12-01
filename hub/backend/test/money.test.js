// Geldrekenen: afrondingsregel, verdelen zonder centenverlies en btw, plus een eigenschapstest
// dat de offerte- en factuurkern dezelfde afronding gebruiken en dat totalen altijd sluiten.
const test = require('node:test');
const assert = require('node:assert');
const path = require('path');

const FRONTEND = path.join(__dirname, '..', '..', 'frontend');
const Money = require(path.join(FRONTEND, 'shared', 'money.js'));
const QuoteCore = require(path.join(FRONTEND, 'offertes', 'quote-core.js'));
const InvoiceCore = require(path.join(FRONTEND, 'facturen', 'invoice-core.js'));

/**
 * Deterministische pseudo-willekeur (zodat een mislukte test reproduceerbaar is).
 * @param {number} seed Beginwaarde.
 * @returns {function(): number} Functie die telkens een getal in [0, 1) geeft.
 */
function randomFrom(seed) {
  let state = seed;
  return () => {
    state = (state * 1664525 + 1013904223) % 4294967296;
    return state / 4294967296;
  };
}

test('afronden: half van nul af, ook bij drijvende-kommafouten', () => {
  assert.strictEqual(Money.round(1.005), 1.01);
  assert.strictEqual(Money.round(0.005), 0.01);
  assert.strictEqual(Money.round(-0.005), -0.01);
  assert.strictEqual(Money.round(2.675), 2.68);
  assert.strictEqual(Money.round(1.004), 1);
  assert.strictEqual(Money.round(-1.004), -1);
  assert.strictEqual(Money.round('12,5'), 0, 'tekst met komma is geen getal: 0');
  assert.strictEqual(Money.round(NaN), 0);
  assert.ok(Object.is(Money.round(-0.001), 0), 'geen -0');
});

test('afronden is een spiegel rond nul en idempotent', () => {
  const random = randomFrom(7);
  for (let count = 0; count < 5000; count += 1) {
    const value = (random() - 0.5) * 2e5;
    assert.strictEqual(Money.round(-value), -Money.round(value));
    assert.strictEqual(Money.round(Money.round(value)), Money.round(value));
  }
});

test('de kernen ronden exact zoals shared/money.js', () => {
  const random = randomFrom(11);
  const samples = [0.005, 1.005, 2.675, -0.005, -1.005, 0.015, 8.345, 1e7, -1e7];
  for (let count = 0; count < 5000; count += 1) samples.push((random() - 0.5) * 1e6, Math.round(random() * 1e6) / 1000);
  for (const value of samples) {
    assert.strictEqual(QuoteCore.round2(value), Money.round(value), `offerte ${value}`);
    assert.strictEqual(InvoiceCore.round2(value), Money.round(value), `factuur ${value}`);
  }
});

test('verdelen: delen zijn samen precies het bedrag', () => {
  assert.deepStrictEqual(Money.allocate(100, [1, 1, 1]), [33.34, 33.33, 33.33]);
  assert.deepStrictEqual(Money.allocate(0.01, [1, 1]), [0.01, 0]);
  assert.deepStrictEqual(Money.allocate(-100, [1, 1, 1]), [-33.34, -33.33, -33.33]);
  assert.deepStrictEqual(Money.allocate(10, [0, 0]), [5, 5]);
  assert.deepStrictEqual(Money.allocate(5, []), []);
  const random = randomFrom(3);
  for (let count = 0; count < 2000; count += 1) {
    const total = Money.round((random() - 0.3) * 5000);
    const weights = Array.from({ length: 1 + Math.floor(random() * 6) }, () => Math.floor(random() * 5));
    const parts = Money.allocate(total, weights);
    assert.strictEqual(Money.toCents(parts.reduce((all, part) => all + part, 0)), Money.toCents(total), `som ${total} ${weights}`);
  }
});

test('totalen sluiten: netto + btw = totaal, btw per tarief = som van de regels', () => {
  const random = randomFrom(5);
  for (let count = 0; count < 500; count += 1) {
    const lines = Array.from({ length: 1 + Math.floor(random() * 8) }, () => ({
      description: 'regel',
      qty: Math.round(random() * 20000) / 100,
      price: Math.round(random() * 100000) / 100,
      vatRate: [21, 9, 0][Math.floor(random() * 3)],
      group: 'producten',
    }));
    const invoice = InvoiceCore.sanitize({ lines, discountType: random() < 0.5 ? 'pct' : 'amount', discountPct: Math.round(random() * 3000) / 100, discountAmount: Math.round(random() * 5000) / 100 });
    const totals = InvoiceCore.totals(invoice);
    assert.strictEqual(Money.toCents(totals.total), Money.toCents(totals.net) + Money.toCents(totals.vatTotal), `totaal sluit ${JSON.stringify(lines)}`);
    const vatSum = totals.vat.reduce((all, entry) => all + Money.toCents(entry.amount), 0);
    assert.strictEqual(vatSum, Money.toCents(totals.vatTotal), 'btw per tarief telt op tot het btw-totaal');
    // Bekend (ADR 0009): de btw rekent over de ongeronde grondslag na korting, dus hoogstens een cent van btw over de getoonde grondslag.
    for (const entry of totals.vat) assert.ok(Math.abs(Money.toCents(entry.amount) - Money.toCents(Money.vatOf(entry.base, entry.rate))) <= 1);
  }
});
