// De goedkoopste combinatie inkoopverpakkingen die een benodigd aantal stuks dekt (TAK-0030), bijvoorbeeld 60 stuks met een zak van
// 10 (€ 10) en een doos van 40 (€ 36): 1 doos + 2 zakken. Zuivere functies, zonder database.
// @ts-check

/** Boven dit aantal stuks rekent de planner niet meer exact (tabel te groot) maar kiest het gunstigste per stuk. */
const EXACT_LIMIT = 20000;

/**
 * Plant welke verpakkingen er besteld worden om minstens `need` stuks te dekken.
 * @param {number} need Het benodigde aantal stuks (naar boven afgerond op een heel aantal).
 * @param {Array<{ name: string, qty: number, price: number }>} packs De verpakkingen: naam, stuks per verpakking (heel getal ≥ 1) en prijs per verpakking.
 * @returns {Array<{ name: string, qty: number, count: number }>} De te bestellen verpakkingen (alleen aantallen boven 0); leeg als er niets nodig is of geen verpakking bestaat.
 */
function planPacks(need, packs) {
  const target = Math.ceil(Number(need) || 0);
  const usable = packs.filter((pack) => Number.isInteger(pack.qty) && pack.qty >= 1 && Number.isFinite(pack.price) && pack.price >= 0);
  if (target <= 0 || !usable.length) return [];
  const largest = Math.max(...usable.map((pack) => pack.qty));
  if (target > EXACT_LIMIT) return greedy(target, usable);
  // best[n] = laagste prijs om precies n stuks te bestellen (n loopt tot het doel plus de grootste verpakking: een hoger aantal mag, als dat goedkoper is).
  const size = target + largest;
  const cost = new Array(size + 1).fill(Infinity);
  const used = new Array(size + 1).fill(-1);
  cost[0] = 0;
  for (let amount = 1; amount <= size; amount++) {
    usable.forEach((pack, index) => {
      if (pack.qty > amount || cost[amount - pack.qty] === Infinity) return;
      const candidate = cost[amount - pack.qty] + pack.price;
      // Bij gelijke prijs de combinatie met de eerste (grotere vaste volgorde) keuze laten staan.
      if (candidate < cost[amount] - 1e-9) { cost[amount] = candidate; used[amount] = index; }
    });
  }
  let best = -1;
  for (let amount = target; amount <= size; amount++) {
    if (cost[amount] === Infinity) continue;
    // Goedkoopste telt; bij gelijke prijs het kleinste aantal stuks (zo weinig mogelijk te veel).
    if (best === -1 || cost[amount] < cost[best] - 1e-9) best = amount;
  }
  if (best === -1) return greedy(target, usable);
  const counts = new Map();
  for (let amount = best; amount > 0; amount -= usable[used[amount]].qty) counts.set(used[amount], (counts.get(used[amount]) || 0) + 1);
  return usable.map((pack, index) => ({ name: pack.name, qty: pack.qty, count: counts.get(index) || 0 })).filter((entry) => entry.count > 0).sort((left, right) => right.qty - left.qty);
}

/**
 * Terugval voor grote aantallen: de verpakking met de laagste prijs per stuk, daarna de rest met kleinere verpakkingen.
 * @param {number} target Het benodigde aantal stuks.
 * @param {Array<{ name: string, qty: number, price: number }>} packs De bruikbare verpakkingen.
 * @returns {Array<{ name: string, qty: number, count: number }>} De te bestellen verpakkingen.
 */
function greedy(target, packs) {
  const ordered = [...packs].sort((left, right) => left.price / left.qty - right.price / right.qty || right.qty - left.qty);
  const smallest = [...packs].sort((left, right) => left.qty - right.qty)[0];
  const result = [];
  let remaining = target;
  for (const pack of ordered) {
    const count = Math.floor(remaining / pack.qty);
    if (count > 0 && pack !== ordered[ordered.length - 1]) { result.push({ name: pack.name, qty: pack.qty, count }); remaining -= count * pack.qty; }
  }
  if (remaining > 0) {
    const last = ordered[ordered.length - 1];
    const closer = remaining >= smallest.qty || last === smallest ? last : smallest;
    result.push({ name: closer.name, qty: closer.qty, count: Math.ceil(remaining / closer.qty) });
  }
  return result.sort((left, right) => right.qty - left.qty);
}

module.exports = { planPacks };
