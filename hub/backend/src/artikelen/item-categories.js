// @ts-check
// Artikelcategorieën (tabel item_categories, migratie 114, melding TAK-0005): de eigen indeling van het voorraadbeheer in hoogstens drie niveaus:
// een hoofdcategorie, daaronder een tweede categorie en daaronder (optioneel, melding TAK-0017) een derde categorie.
// Een artikel kiest de diepste categorie die het kent (stock_items.category_id): de tweede, of een derde; de bovenliggende niveaus volgen daaruit.
//
// - Beheerbaar: toevoegen, hernoemen, verplaatsen (binnen hetzelfde niveau: een tweede categorie naar een andere hoofdcategorie, een derde naar een andere tweede), volgorde en uitzetten.
// - Een categorie met artikelen of onderliggende categorieën wordt nooit verwijderd (409); uitzetten kan wel en laat de artikelen staan.
// - De startinrichting komt eenmalig uit de bovenste twee niveaus van het webshopmenu (`seedFromTree`).
const crypto = require('crypto');
const { transaction } = require('../database/db');

/** Hoeveel artikelen in één keer ingedeeld mogen worden. */
const MAX_ASSIGN = 500;
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/**
 * Maakt tekst schoon: stuurtekens weg, spaties aan de randen af, ingekort.
 * @param {*} value De invoer.
 * @param {number} maxLength Maximale lengte.
 * @returns {string} De schone tekst.
 */
const cleanText = (value, maxLength) => String(value ?? '').replace(/[\u0000-\u001f\u007f]/g, ' ').trim().slice(0, maxLength);

/**
 * Controleert en schoont de velden van een categorie.
 * @param {*} input De invoer (name, sort, archived).
 * @param {{ partial?: boolean }} [options] Bij een wijziging mogen velden ontbreken.
 * @returns {{ value?: { name?: string, sort?: number, archived?: boolean }, error?: string, field?: string }} De schone velden, of een fout.
 */
function sanitizeCategory(input, { partial = false } = {}) {
  const source = input && typeof input === 'object' ? input : {};
  /** @type {{ name?: string, sort?: number, archived?: boolean }} */
  const value = {};
  if (!partial || source.name !== undefined) {
    value.name = cleanText(source.name, 120);
    if (!value.name) return { error: 'Vul een naam in.', field: 'name' };
  }
  if (source.sort !== undefined) {
    const sort = Number(source.sort);
    if (!Number.isInteger(sort) || sort < 0 || sort > 100000) return { error: 'De volgorde is een heel getal.', field: 'sort' };
    value.sort = sort;
  }
  if (partial && source.archived !== undefined) {
    if (typeof source.archived !== 'boolean') return { error: 'Uitzetten is ja of nee.', field: 'archived' };
    value.archived = source.archived;
  }
  return { value };
}

/**
 * Is dit een fout van de unieke index (twee gelijktijdige verzoeken met dezelfde naam)?
 * @param {*} error De fout.
 * @returns {boolean} true bij een dubbele waarde (23505).
 */
const isDuplicate = (error) => Boolean(error && (error.code === '23505' || (error.cause && error.cause.code === '23505')));

/**
 * Maakt de opslag voor artikelcategorieën.
 * @param {object} db De database.
 * @returns {object} list, create, update, remove, seedFromTree, categoryOf.
 */
function createItemCategoryStore(db) {
  /**
   * Maakt een query klaar.
   * @param {string} sql De query.
   * @returns {object} De voorbereide query.
   */
  const prepare = (sql) => db.prepare(sql);

  /**
   * Zet een rij om naar het formaat van de API.
   * @param {object} row De rij.
   * @param {number} itemCount Aantal artikelen direct in deze categorie.
   * @param {number} childCount Aantal categorieën direct eronder.
   * @param {boolean} parentArchived Een bovenliggende categorie is uitgezet.
   * @param {number} level Het niveau: 1 = hoofdcategorie, 2 = tweede, 3 = derde.
   * @returns {object} De categorie.
   */
  const categoryOf = (row, itemCount, childCount, parentArchived, level) => ({
    id: row.id, parentId: row.parent_id || null, level, name: row.name, sort: Number(row.sort), archived: Boolean(Number(row.archived)),
    itemCount, childCount, selectable: !Number(row.archived) && !parentArchived && level >= 2,
    freight: { mode: row.freight_mode || '', pct: row.freight_pct == null ? null : Number(row.freight_pct), perQty: row.freight_per_qty == null ? null : Number(row.freight_per_qty), unit: row.freight_unit || '' },
  });

  /**
   * Telt de artikelen die nog geen categorie hebben (niet gearchiveerd, subartikelen volgen hun artikelgroep).
   * @param {string} tenantId Id van de omgeving.
   * @returns {number} Het aantal.
   */
  const countWithout = (tenantId) => Number(prepare('SELECT COUNT(*) AS n FROM stock_items WHERE tenant_id = ? AND archived = 0 AND group_id IS NULL AND category_id IS NULL').get(tenantId).n);

  /**
   * Alle categorieën van de omgeving, per hoofdcategorie met haar tweede en derde categorieën eronder, en het aantal artikelen zonder categorie.
   * @param {string} tenantId Id van de omgeving.
   * @returns {{ categories: object[], withoutCategory: number }} De categorieën (itemCount van een hoofd- of tweede categorie = som van alles eronder).
   */
  function list(tenantId) {
    const rows = prepare('SELECT id, parent_id, name, sort, archived, freight_mode, freight_pct, freight_per_qty, freight_unit FROM item_categories WHERE tenant_id = ?').all(tenantId);
    const counts = new Map(prepare('SELECT category_id, COUNT(*) AS n FROM stock_items WHERE tenant_id = ? AND category_id IS NOT NULL GROUP BY category_id').all(tenantId).map((row) => [row.category_id, Number(row.n)]));
    /** @type {Map<string, object[]>} */
    const childrenOf = new Map();
    for (const row of rows) {
      if (!row.parent_id) continue;
      childrenOf.set(row.parent_id, [...(childrenOf.get(row.parent_id) || []), row]);
    }
    /**
     * Sorteert op volgorde en dan op naam.
     * @param {object} left De eerste rij.
     * @param {object} right De tweede rij.
     * @returns {number} Negatief, nul of positief.
     */
    const bySort = (left, right) => Number(left.sort) - Number(right.sort) || left.name.localeCompare(right.name, 'nl');
    /**
     * Het aantal artikelen in een categorie en alles eronder.
     * @param {object} row De categorie.
     * @returns {number} Het aantal.
     */
    const subtreeCount = (row) => (counts.get(row.id) || 0) + (childrenOf.get(row.id) || []).reduce((total, child) => total + subtreeCount(child), 0);
    const categories = [];
    /**
     * Zet een categorie en daarna haar onderdelen (op volgorde) in de lijst.
     * @param {object} row De categorie.
     * @param {number} level Het niveau (1 tot 3).
     * @param {boolean} ancestorArchived Een bovenliggende categorie is uitgezet.
     * @returns {void}
     */
    const walk = (row, level, ancestorArchived) => {
      const children = (childrenOf.get(row.id) || []).sort(bySort);
      categories.push(categoryOf(row, subtreeCount(row), children.length, ancestorArchived, level));
      children.forEach((child) => walk(child, level + 1, ancestorArchived || Boolean(Number(row.archived))));
    };
    rows.filter((row) => !row.parent_id).sort(bySort).forEach((root) => walk(root, 1, false));
    return { categories, withoutCategory: countWithout(tenantId) };
  }

  /**
   * Het niveau van een categorie: 1 = hoofdcategorie, 2 = tweede, 3 = derde.
   * @param {string} tenantId Id van de omgeving.
   * @param {object} row De categorie (met parent_id).
   * @returns {number} Het niveau.
   */
  function levelOf(tenantId, row) {
    if (!row.parent_id) return 1;
    const parent = find(tenantId, row.parent_id);
    return parent && parent.parent_id ? 3 : 2;
  }

  /**
   * Zoekt een categorie van een omgeving.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de categorie.
   * @returns {object|undefined} De rij.
   */
  const find = (tenantId, id) => prepare('SELECT id, parent_id, name, sort, archived, freight_mode, freight_pct, freight_per_qty, freight_unit FROM item_categories WHERE tenant_id = ? AND id = ?').get(tenantId, String(id || ''));

  /**
   * Is deze naam al bezet onder dezelfde hoofdcategorie (of bij de hoofdcategorieën)? Hoofdletters tellen niet.
   * @param {string} tenantId Id van de omgeving.
   * @param {string|null} parentId De hoofdcategorie, of null voor een hoofdcategorie.
   * @param {string} name De naam.
   * @param {string} [exceptId] Deze categorie telt niet mee.
   * @returns {boolean} true als de naam bezet is.
   */
  function nameTaken(tenantId, parentId, name, exceptId = '') {
    const row = parentId
      ? prepare('SELECT id FROM item_categories WHERE tenant_id = ? AND parent_id = ? AND LOWER(name) = LOWER(?) AND id::text <> ?').get(tenantId, parentId, name, exceptId)
      : prepare('SELECT id FROM item_categories WHERE tenant_id = ? AND parent_id IS NULL AND LOWER(name) = LOWER(?) AND id::text <> ?').get(tenantId, name, exceptId);
    return Boolean(row);
  }

  /**
   * Maakt een hoofdcategorie, een tweede categorie of een derde categorie aan.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ name?: string, sort?: number, parentId?: string|null }} input De gegevens; met parentId is het een tweede categorie (onder een hoofdcategorie) of een derde (onder een tweede).
   * @returns {{ category?: object, error?: string, field?: string, status?: number }} De categorie, of een fout.
   */
  function create(tenantId, input) {
    const clean = sanitizeCategory(input);
    if (clean.error) return clean;
    const parentId = input && input.parentId ? String(input.parentId) : null;
    if (parentId) {
      const parent = find(tenantId, parentId);
      if (!parent) return { error: 'Deze bovenliggende categorie bestaat niet.', field: 'parentId', status: 400 };
      if (levelOf(tenantId, parent) >= 3) return { error: 'Er zijn maar drie niveaus: een derde categorie kan geen eigen onderdelen krijgen.', field: 'parentId', status: 400 };
    }
    const name = /** @type {string} */ (clean.value && clean.value.name);
    if (nameTaken(tenantId, parentId, name)) return { error: `De naam ${name} bestaat hier al.`, field: 'name', status: 409 };
    const id = crypto.randomUUID();
    try {
      prepare('INSERT INTO item_categories (id, tenant_id, parent_id, name, sort, archived, created_at) VALUES (?, ?, ?, ?, ?, 0, ?)')
        .run(id, tenantId, parentId, name, (clean.value && clean.value.sort) || 0, new Date().toISOString());
    } catch (error) {
      if (isDuplicate(error)) return { error: `De naam ${name} bestaat hier al.`, field: 'name', status: 409 };
      throw error;
    }
    return { category: list(tenantId).categories.find((category) => category.id === id) };
  }

  /**
   * Wijzigt een categorie: naam, volgorde, uitzetten en verplaatsen binnen hetzelfde niveau (een tweede categorie naar een andere hoofdcategorie, een derde naar een andere tweede).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de categorie.
   * @param {{ name?: string, sort?: number, archived?: boolean, parentId?: string|null }} input De gewijzigde velden.
   * @returns {{ category?: object, error?: string, field?: string, status?: number }} De categorie, of een fout.
   */
  function update(tenantId, id, input) {
    const row = find(tenantId, id);
    if (!row) return { error: 'not_found', status: 404 };
    const clean = sanitizeCategory(input, { partial: true });
    if (clean.error) return clean;
    const value = clean.value || {};
    let parentId = row.parent_id || null;
    if (input && input.parentId !== undefined && String(input.parentId || '') !== String(parentId || '')) {
      if (!parentId) return { error: 'Een hoofdcategorie verplaats je niet.', field: 'parentId', status: 400 };
      const target = input.parentId ? find(tenantId, input.parentId) : null;
      const rowLevel = levelOf(tenantId, row);
      if (!target || levelOf(tenantId, target) !== rowLevel - 1) return { error: rowLevel === 2 ? 'Kies een hoofdcategorie om naartoe te verplaatsen.' : 'Kies een tweede categorie om naartoe te verplaatsen.', field: 'parentId', status: 400 };
      parentId = target.id;
    }
    const name = value.name ?? row.name;
    if (nameTaken(tenantId, parentId, name, row.id)) return { error: `De naam ${name} bestaat hier al.`, field: 'name', status: 409 };
    try {
      prepare('UPDATE item_categories SET parent_id = ?, name = ?, sort = ?, archived = ? WHERE tenant_id = ? AND id = ?')
        .run(parentId, name, value.sort ?? Number(row.sort), value.archived === undefined ? Number(row.archived) : (value.archived ? 1 : 0), tenantId, row.id);
    } catch (error) {
      if (isDuplicate(error)) return { error: `De naam ${name} bestaat hier al.`, field: 'name', status: 409 };
      throw error;
    }
    return { category: list(tenantId).categories.find((category) => category.id === row.id) };
  }

  /**
   * Verwijdert een categorie die leeg is. Met artikelen of onderliggende categorieën gebeurt er niets (409): zet hem dan uit.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de categorie.
   * @returns {{ name?: string, error?: string, status?: number }|null} De verwijderde categorie, een fout, of null als hij niet bestaat.
   */
  function remove(tenantId, id) {
    const row = find(tenantId, id);
    if (!row) return null;
    const items = Number(prepare('SELECT COUNT(*) AS n FROM stock_items WHERE tenant_id = ? AND category_id = ?').get(tenantId, row.id).n);
    const children = Number(prepare('SELECT COUNT(*) AS n FROM item_categories WHERE tenant_id = ? AND parent_id = ?').get(tenantId, row.id).n);
    if (items || children) return { error: 'Deze categorie bevat nog artikelen of onderliggende categorieën. Zet hem uit in plaats van te verwijderen.', status: 409 };
    prepare('DELETE FROM supplier_discount_rules WHERE tenant_id = ? AND category_id = ?').run(tenantId, row.id);
    prepare('DELETE FROM item_categories WHERE tenant_id = ? AND id = ?').run(tenantId, row.id);
    return { name: row.name };
  }

  /**
   * Neemt eenmalig de bovenste twee niveaus van het webshopmenu over als categorieën (verborgen onderdelen niet). Alleen als er nog geen categorie bestaat.
   * @param {string} tenantId Id van de omgeving.
   * @param {object[]} tree Het webshopmenu (hoofdcategorieën met `children`, elk met `name` en eventueel `hidden`).
   * @returns {{ created?: { main: number, sub: number }, error?: string, status?: number }} Het aantal aangemaakte categorieën, of een fout.
   */
  function seedFromTree(tenantId, tree) {
    const created = { main: 0, sub: 0 };
    const at = new Date().toISOString();
    const taken = transaction(db, () => {
      if (Number(prepare('SELECT COUNT(*) AS n FROM item_categories WHERE tenant_id = ?').get(tenantId).n)) return true;
      const seenRoots = new Set();
      (tree || []).filter((root) => root && root.name && !root.hidden).forEach((root, rootIndex) => {
        const rootName = cleanText(root.name, 120);
        if (!rootName || seenRoots.has(rootName.toLowerCase())) return;
        seenRoots.add(rootName.toLowerCase());
        const rootId = crypto.randomUUID();
        prepare('INSERT INTO item_categories (id, tenant_id, parent_id, name, sort, archived, created_at) VALUES (?, ?, NULL, ?, ?, 0, ?)').run(rootId, tenantId, rootName, rootIndex, at);
        created.main += 1;
        const seen = new Set();
        (root.children || []).filter((child) => child && child.name && !child.hidden).forEach((child, childIndex) => {
          const name = cleanText(child.name, 120);
          if (!name || seen.has(name.toLowerCase())) return;
          seen.add(name.toLowerCase());
          prepare('INSERT INTO item_categories (id, tenant_id, parent_id, name, sort, archived, created_at) VALUES (?, ?, ?, ?, ?, 0, ?)').run(crypto.randomUUID(), tenantId, rootId, name, childIndex, at);
          created.sub += 1;
        });
      });
      return false;
    });
    if (taken) return { error: 'Er zijn al categorieën. De startinrichting kan alleen bij een lege lijst.', status: 409 };
    return { created };
  }

  /**
   * Deelt artikelen in één keer in een tweede of derde categorie in (alles of niets). Een subartikel volgt zijn artikelgroep: de groep wordt ingedeeld en zijn subartikelen krijgen dezelfde categorie.
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} ids Id's van de artikelen (hoogstens MAX_ASSIGN).
   * @param {string} categoryId Id van de tweede of derde categorie.
   * @returns {{ updated?: number, error?: string, field?: string, status?: number }} Het aantal ingedeelde artikelen (zonder de subartikelen), of een fout.
   */
  function assign(tenantId, ids, categoryId) {
    if (!Array.isArray(ids) || !ids.length) return { error: 'Kies eerst artikelen.', field: 'ids', status: 400 };
    if (ids.length > MAX_ASSIGN) return { error: `Je kunt hoogstens ${MAX_ASSIGN} artikelen in één keer indelen.`, field: 'ids', status: 400 };
    if (!ids.every((id) => UUID.test(String(id)))) return { error: 'Een artikel is onbekend.', field: 'ids', status: 400 };
    const category = UUID.test(String(categoryId)) ? prepare(`SELECT c.archived AS archived, p.archived AS parent_archived, g.archived AS grand_archived FROM item_categories c
      JOIN item_categories p ON p.tenant_id = c.tenant_id AND p.id = c.parent_id
      LEFT JOIN item_categories g ON g.tenant_id = p.tenant_id AND g.id = p.parent_id WHERE c.tenant_id = ? AND c.id = ?`).get(tenantId, categoryId) : null;
    if (!category) return { error: 'Kies een hoofdcategorie en een tweede categorie uit de lijst.', field: 'categoryId', status: 400 };
    if (Number(category.archived) || Number(category.parent_archived) || Number(category.grand_archived || 0)) return { error: 'Deze categorie is uitgezet. Kies een andere.', field: 'categoryId', status: 400 };
    return transaction(db, () => {
      const found = prepare('SELECT id, group_id FROM stock_items WHERE tenant_id = ? AND id = ANY(?::uuid[])').all(tenantId, ids);
      if (found.length !== new Set(ids).size) return { error: 'Een artikel is onbekend.', field: 'ids', status: 404 };
      const targets = [...new Set(found.map((row) => row.group_id || row.id))];
      const at = new Date().toISOString();
      prepare('UPDATE stock_items SET category_id = ?, updated_at = ? WHERE tenant_id = ? AND (id = ANY(?::uuid[]) OR group_id = ANY(?::uuid[]))').run(categoryId, at, tenantId, targets, targets);
      return { updated: targets.length };
    });
  }

  return { list, create, update, remove, seedFromTree, find, assign, countWithout };
}

/**
 * Registreert de routes voor artikelcategorieën (recht voorraad).
 * @param {object} app De Express-app.
 * @param {{ itemCategories: object, treeOf: Function, requireRight: Function, requireJson: Function, audit: Function }} ctx De opslag en hulpfuncties.
 * @returns {void}
 */
function registerItemCategoryRoutes(app, ctx) {
  const { itemCategories, treeOf, requireRight, requireJson, audit } = ctx;
  const requireStock = requireRight('voorraad');
  /**
   * De actieve omgeving van het verzoek.
   * @param {object} req Het verzoek.
   * @returns {string} Id van de omgeving.
   */
  const tenantOf = (req) => req.tenantId || req.user.tenant_id;
  /**
   * Stuurt een fout uit de opslag terug (404, 409 of 400 met het veld).
   * @param {object} res Het antwoord.
   * @param {{ error?: string, status?: number, field?: string }} out De fout.
   * @returns {void}
   */
  const fail = (res, out) => (out.status === 404 ? res.status(404).json({ error: 'not_found', message: 'Categorie niet gevonden.' })
    : res.status(out.status || 400).json({ error: out.status === 409 ? 'conflict' : 'invalid', message: out.error, field: out.field }));

  app.get('/api/stock/categories', requireStock, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json(itemCategories.list(tenantOf(req)));
  });

  app.post('/api/stock/categories', requireJson, requireStock, (req, res) => {
    const out = itemCategories.create(tenantOf(req), req.body);
    if (out.error) return fail(res, out);
    audit(req, 'artikelcategorie_aangemaakt', { name: out.category.name, parentId: out.category.parentId });
    res.status(201).json(out.category);
  });

  app.post('/api/stock/categories/assign', requireJson, requireStock, (req, res) => {
    const out = itemCategories.assign(tenantOf(req), (req.body || {}).ids, (req.body || {}).categoryId);
    if (out.error) return fail(res, out);
    audit(req, 'artikelcategorie_ingedeeld', { count: out.updated, categoryId: req.body.categoryId });
    res.json({ updated: out.updated });
  });

  app.post('/api/stock/categories/seed', requireJson, requireStock, (req, res) => {
    const out = itemCategories.seedFromTree(tenantOf(req), treeOf(tenantOf(req)));
    if (out.error) return fail(res, out);
    audit(req, 'artikelcategorie_startinrichting', out.created);
    res.status(201).json({ ...out.created, ...itemCategories.list(tenantOf(req)) });
  });

  app.patch('/api/stock/categories/:id', requireJson, requireStock, (req, res) => {
    const out = itemCategories.update(tenantOf(req), req.params.id, req.body);
    if (out.error) return fail(res, out);
    audit(req, 'artikelcategorie_gewijzigd', { name: out.category.name });
    res.json(out.category);
  });

  app.delete('/api/stock/categories/:id', requireStock, (req, res) => {
    const out = itemCategories.remove(tenantOf(req), req.params.id);
    if (!out) return fail(res, { status: 404 });
    if (out.error) return fail(res, out);
    audit(req, 'artikelcategorie_verwijderd', { name: out.name });
    res.json({ deleted: true });
  });
}

module.exports = { createItemCategoryStore, registerItemCategoryRoutes, sanitizeCategory };
