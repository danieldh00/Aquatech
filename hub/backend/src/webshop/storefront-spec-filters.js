// Filters on technical specifications for the category and search pages of the new (Vue) shop (Melding: TAK-0162).
// The attributes and the filter settings per category come from the Laravel catalogue feed (specsOf), the values per
// article from the feed article (spec_values, spec_category_id). Filtering is per variant: an artikelgroep matches when
// one of its subartikelen matches all chosen filters, and its card then lists only those subartikelen.
//
// Address parameters: f-<key>=<value> (repeatable) for a list or a step class, f-<key>-van / f-<key>-tot for a range.
// @ts-check
'use strict';

const PREFIX = 'f-';

/**
 * A stored number ("0.37") or a typed one ("0,37") as a number.
 * @param {*} text The text.
 * @returns {?number} The number, or null.
 */
function numberOf(text) {
  const clean = typeof text === 'string' ? text.trim().replace(',', '.') : '';
  if (clean === '') return null;
  const value = Number(clean);
  return Number.isFinite(value) ? value : null;
}

/**
 * A number the Dutch way, at most four decimals ("0,37", "7.200").
 * @param {number} value The number.
 * @returns {string} The text.
 */
function dutch(value) {
  return value.toLocaleString('nl-NL', { maximumFractionDigits: 4 });
}

/**
 * A number for the address bar: no thousands separator, Dutch comma ("0,37", "7200").
 * @param {number} value The number.
 * @returns {string} The text.
 */
function paramNumber(value) {
  return String(value).replace('.', ',');
}

/**
 * The text of one stored value for the visitor.
 * @param {{ type: string, unit: string }} attribute The attribute.
 * @param {string} value The stored value.
 * @returns {string} "0,37 kW", "Ja", "1\"".
 */
function valueLabel(attribute, value) {
  if (attribute.type === 'getal') {
    const number = numberOf(value);
    return number === null ? value : `${dutch(number)}${attribute.unit ? ` ${attribute.unit}` : ''}`;
  }
  if (attribute.type === 'janee') return value === 'ja' ? 'Ja' : value === 'nee' ? 'Nee' : value;
  return value;
}

/**
 * The lower bound of the step class of a number ("0.5" for 0.7 with step 0.5).
 * @param {number} value The number.
 * @param {number} step The step.
 * @returns {string} The lower bound as stored text.
 */
function stepClassOf(value, step) {
  return String(Math.round(Math.floor(value / step) * step * 10000) / 10000);
}

/**
 * The label of a step class: "0,5–1 kW".
 * @param {{ unit: string }} attribute The attribute.
 * @param {string} lower The lower bound as text.
 * @param {number} step The step.
 * @returns {string} The label.
 */
function stepLabel(attribute, lower, step) {
  const from = Number(lower);
  return `${dutch(from)}\u2013${dutch(Math.round((from + step) * 10000) / 10000)}${attribute.unit ? ` ${attribute.unit}` : ''}`;
}

/**
 * The values of one article per attribute key, from the feed article.
 * @param {?Record<string, any>} article The feed article.
 * @returns {Record<string, string[]>} The values.
 */
function valuesOf(article) {
  const values = article && article.spec_values && typeof article.spec_values === 'object' ? article.spec_values : {};
  return /** @type {Record<string, string[]>} */ (values);
}

/**
 * Reads the chosen filters from the query of the request.
 * @param {Record<string, any>} query The parsed query (express req.query).
 * @param {Map<string, Record<string, any>>} filters The filters of this page by key.
 * @returns {Map<string, { values?: string[], from?: ?number, to?: ?number }>} The choice per filter key.
 */
function chosenOf(query, filters) {
  /** @type {Map<string, { values?: string[], from?: ?number, to?: ?number }>} */
  const chosen = new Map();
  for (const [key, filter] of filters) {
    if (filter.mode === 'range') {
      const from = numberOf(query[`${PREFIX}${key}-van`]);
      const to = numberOf(query[`${PREFIX}${key}-tot`]);
      if (from !== null || to !== null) chosen.set(key, { from, to });
      continue;
    }
    const raw = query[`${PREFIX}${key}`];
    const list = (Array.isArray(raw) ? raw : [raw]).filter((value) => typeof value === 'string' && value !== '').slice(0, 50);
    if (list.length) chosen.set(key, { values: [...new Set(list)] });
  }
  return chosen;
}

/**
 * Whether the values of one article fit one filter choice.
 * @param {Record<string, any>} filter The filter (mode, step).
 * @param {{ values?: string[], from?: ?number, to?: ?number }} choice The choice.
 * @param {string[]} values The article's values for this attribute.
 * @returns {boolean} True when it fits.
 */
function fits(filter, choice, values) {
  if (!values || !values.length) return false;
  if (filter.mode === 'range') {
    return values.some((value) => {
      const number = numberOf(value);
      return number !== null && (choice.from == null || number >= choice.from) && (choice.to == null || number <= choice.to);
    });
  }
  const wanted = new Set(choice.values || []);
  if (filter.mode === 'steps') return values.some((value) => numberOf(value) !== null && wanted.has(stepClassOf(/** @type {number} */ (numberOf(value)), filter.step)));
  return values.some((value) => wanted.has(value));
}

/**
 * Whether the values of one article fit all choices, optionally leaving one filter out (for the counts of that filter).
 * @param {Map<string, Record<string, any>>} filters The filters by key.
 * @param {Map<string, Record<string, any>>} chosen The choices by key.
 * @param {Record<string, string[]>} values The article's values.
 * @param {string} [skip] The filter key to leave out.
 * @returns {boolean} True when all fit.
 */
function fitsAll(filters, chosen, values, skip = '') {
  for (const [key, choice] of chosen) {
    if (key === skip) continue;
    const filter = filters.get(key);
    if (filter && !fits(filter, choice, values[key])) return false;
  }
  return true;
}

/**
 * Applies the specification filters to a list of products and builds what the page shows: the filter blocks with counts
 * (options with 0 results left out unless chosen), the chips of the active filters and the address parameters to keep.
 * @param {{ products: Record<string, any>[], specs: ?{ attributes: Record<string, any>[], filters: Record<string, Record<string, any>[]> }, articleOf: (code: string) => ?Record<string, any>, query: Record<string, any> }} input The products of the page (before paging), the feed specs, the feed article by code and the request query.
 * @returns {{ products: Record<string, any>[], params: [string, string][], model: ?Record<string, any> }} The products that fit (an artikelgroep with only its fitting subartikelen and `subItemsTotal`), the parameters for links and the model (null without filters).
 */
function applySpecFilters({ products, specs, articleOf, query }) {
  if (!specs || !specs.attributes.length || !products.length) return { products, params: [], model: null };
  const attributes = new Map(specs.attributes.map((attribute) => [attribute.key, attribute]));
  /**
   * The variants of a product with their values: the subartikelen, or the product itself.
   * @param {Record<string, any>} product The product.
   * @returns {{ item: Record<string, any>, values: Record<string, string[]>, category: ?string }[]} The variants.
   */
  const variantsOf = (product) => (product.subItems && product.subItems.length ? product.subItems : [product]).map((item) => {
    const article = articleOf(item.code);
    return { item, values: valuesOf(article), category: article ? article.spec_category_id || article.category_id || null : null };
  });
  const entries = products.map((product) => ({ product, variants: variantsOf(product) }));

  // The filters of this page: the union of the filter settings of the categories of the listed products.
  /** @type {Map<string, Record<string, any>>} */
  const filters = new Map();
  const categories = new Set(entries.flatMap((entry) => entry.variants.map((variant) => variant.category)).filter(Boolean));
  for (const category of categories) {
    for (const setting of specs.filters[/** @type {string} */ (category)] || []) {
      const attribute = attributes.get(setting.key);
      if (!attribute || filters.has(setting.key)) continue;
      const mode = attribute.type === 'getal' ? (setting.mode === 'steps' && Number(setting.step) > 0 ? 'steps' : 'range') : 'list';
      filters.set(setting.key, { key: setting.key, attribute, mode, step: Number(setting.step) || 0, position: Number(setting.position) || 0 });
    }
  }
  if (!filters.size) return { products, params: [], model: null };

  const chosen = chosenOf(query, filters);
  /** @type {[string, string][]} */
  const params = [];
  for (const [key, choice] of chosen) {
    if (choice.values) for (const value of choice.values) params.push([`${PREFIX}${key}`, value]);
    if (choice.from != null) params.push([`${PREFIX}${key}-van`, paramNumber(choice.from)]);
    if (choice.to != null) params.push([`${PREFIX}${key}-tot`, paramNumber(choice.to)]);
  }

  // Per product the variants that fit all choices.
  const fitting = entries.map((entry) => ({ ...entry, fit: entry.variants.filter((variant) => fitsAll(filters, chosen, variant.values)) })).filter((entry) => entry.fit.length);
  const result = fitting.map(({ product, variants, fit }) => {
    if (!product.subItems || !product.subItems.length || fit.length === variants.length) return product;
    const keep = new Set(fit.map((variant) => variant.item));
    return { ...product, subItems: product.subItems.filter((/** @type {any} */ subItem) => keep.has(subItem)), subItemsTotal: product.subItems.length };
  });

  const groups = [...filters.values()].sort((left, right) => left.position - right.position || String(left.attribute.name).localeCompare(String(right.attribute.name), 'nl')).map((filter) => {
    const choice = chosen.get(filter.key) || {};
    // Count products (not variants) that fit the other choices and have this value.
    const others = entries.map((entry) => entry.variants.filter((variant) => fitsAll(filters, chosen, variant.values, filter.key))).filter((list) => list.length);
    if (filter.mode === 'range') {
      const numbers = others.flatMap((list) => list.flatMap((variant) => (variant.values[filter.key] || []).map(numberOf))).filter((value) => value !== null);
      if (!numbers.length && choice.from == null && choice.to == null) return null;
      return {
        key: filter.key, name: filter.attribute.name, unit: filter.attribute.unit || '', kind: 'range',
        fromName: `${PREFIX}${filter.key}-van`, toName: `${PREFIX}${filter.key}-tot`,
        from: choice.from == null ? '' : paramNumber(choice.from), to: choice.to == null ? '' : paramNumber(choice.to),
        min: numbers.length ? dutch(Math.min(...numbers)) : '', max: numbers.length ? dutch(Math.max(...numbers)) : '',
      };
    }
    /** @type {Map<string, number>} */
    const counts = new Map();
    for (const list of others) {
      const seen = new Set(list.flatMap((variant) => (variant.values[filter.key] || []).map((value) => (filter.mode === 'steps' ? (numberOf(value) === null ? '' : stepClassOf(/** @type {number} */ (numberOf(value)), filter.step)) : value))).filter(Boolean));
      for (const value of seen) counts.set(value, (counts.get(value) || 0) + 1);
    }
    const wanted = new Set(choice.values || []);
    const order = filter.mode === 'steps' ? [...counts.keys()].sort((left, right) => Number(left) - Number(right))
      : filter.attribute.type === 'getal' ? [...counts.keys()].sort((left, right) => (numberOf(left) ?? 0) - (numberOf(right) ?? 0))
        : [...(filter.attribute.choices || []).filter((/** @type {string} */ value) => counts.has(value)), ...[...counts.keys()].filter((value) => !(filter.attribute.choices || []).includes(value)).sort((left, right) => left.localeCompare(right, 'nl'))];
    const values = [...order, ...[...wanted].filter((value) => !counts.has(value))];
    if (!values.length) return null;
    return {
      key: filter.key, name: filter.attribute.name, unit: filter.attribute.unit || '', kind: 'list', fieldName: `${PREFIX}${filter.key}`,
      options: values.map((value) => ({ value, label: filter.mode === 'steps' ? stepLabel(filter.attribute, value, filter.step) : valueLabel(filter.attribute, value), count: counts.get(value) || 0, checked: wanted.has(value) })),
    };
  }).filter(Boolean);

  /** @type {{ label: string, remove: [string, string][] }[]} */
  const chips = [];
  for (const [key, choice] of chosen) {
    const filter = /** @type {Record<string, any>} */ (filters.get(key));
    for (const value of choice.values || []) chips.push({ label: filter.mode === 'steps' ? stepLabel(filter.attribute, value, filter.step) : valueLabel(filter.attribute, value), remove: [[`${PREFIX}${key}`, value]] });
    if (choice.from != null || choice.to != null) {
      const unit = filter.attribute.unit ? ` ${filter.attribute.unit}` : '';
      const label = choice.from != null && choice.to != null ? `${dutch(choice.from)}\u2013${dutch(choice.to)}${unit}` : choice.from != null ? `vanaf ${dutch(choice.from)}${unit}` : `tot ${dutch(/** @type {number} */ (choice.to))}${unit}`;
      chips.push({ label: `${filter.attribute.name} ${label}`, remove: [[`${PREFIX}${key}-van`, choice.from == null ? '' : paramNumber(choice.from)], [`${PREFIX}${key}-tot`, choice.to == null ? '' : paramNumber(choice.to)]] });
    }
  }
  return { products: result, params, model: { groups, chips, resultCount: result.length } };
}

/**
 * The query part of the chosen spec filters, minus the given pairs.
 * @param {[string, string][]} params The pairs (applySpecFilters).
 * @param {[string, string][]} [without] Pairs to leave out.
 * @returns {string} "f-a=1&f-b=2", or empty.
 */
function specQuery(params, without = []) {
  const skip = new Set(without.map(([name, value]) => `${name}\u0000${value}`));
  return params.filter(([name, value]) => !skip.has(`${name}\u0000${value}`)).map(([name, value]) => `${encodeURIComponent(name)}=${encodeURIComponent(value)}`).join('&');
}

module.exports = { applySpecFilters, specQuery, valueLabel, PREFIX };
