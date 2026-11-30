// @ts-check
// Eenvoudige in-memory rate limiter (vast venster per sleutel). `max` mag een
// functie zijn, zodat een gewijzigde instelling meteen geldt. Genoeg voor
// één Raspberry Pi met een handvol toestellen; geen externe afhankelijkheid.
/**
 * Maakt een Express-middleware die per sleutel (bijv. IP-adres) het aantal
 * verzoeken binnen een tijdvenster begrenst; daarboven volgt 429 met Retry-After.
 * @param {{ windowMs: number, max: number|Function, keyFn: Function, refund?: Function }} options Lengte van het venster in ms, het maximum (of een functie (req) => maximum), de functie (req) => sleutel en optioneel (req, res) => boolean: true na afloop telt het verzoek niet mee (bijv. een geslaagde inlogpoging).
 * @returns {import("express").RequestHandler} De middleware (req, res, next).
 */
function createRateLimiter({ windowMs, max, keyFn, refund }) {
  const hits = new Map();

  const timer = setInterval(() => {
    const now = Date.now();
    for (const [key, entry] of hits) if (entry.reset <= now) hits.delete(key);
  }, windowMs);
  timer.unref();

  return function rateLimit(req, res, next) {
    const key = keyFn(req);
    const now = Date.now();
    let entry = hits.get(key);
    if (!entry || entry.reset <= now) {
      entry = { count: 0, reset: now + windowMs };
      hits.set(key, entry);
    }
    entry.count += 1;
    if (entry.count > (typeof max === 'function' ? max(req) : max)) {
      res.setHeader('Retry-After', Math.ceil((entry.reset - now) / 1000));
      return res.status(429).json({ error: 'rate_limited', message: 'Te veel verzoeken, probeer het zo opnieuw.' });
    }
    if (refund) {
      res.on('finish', () => {
        if (entry.count > 0 && refund(req, res)) entry.count -= 1;
      });
    }
    next();
  };
}

module.exports = { createRateLimiter };
