// View models of the CMS and knowledge base pages for the Vue pages in the new stack (ADR 0154, Melding: TAK-0161):
// /over-ons/, /pagina/<slug>/, /kennisbank/..., /advies/.... Resolves exactly what contentPage(), aboutPage() and the
// renderers in storefront-knowledge.js decide (which blocks, which products, headings, reading time, SEO head data) and
// returns it as plain JSON. Paths of images and links are root-less (the Vue page adds the relative root), so the same
// model also serves the /test/ address, which sits one folder deeper. The contract is frontend/shop/model.ts.

// @ts-check
const Knowledge = require('./storefront-knowledge-core');
const KnowledgePages = require('./storefront-knowledge');
const Seo = require('./seo');
const { faqEntriesOfPage, imageSrc, phoneLink, productsOfBlock } = require('./storefront-pages');
const { blocksOf } = require('./page-blocks');
const { headModelOf, layoutModelOf, listCardOf, shopName } = require('./storefront-vue-model');

/**
 * A root-less path of an image from Beheer: the address the old page builds with imageSrc() minus its relative root.
 * @param {string} reference 'asset:<file>' or 'media:<id>'.
 * @returns {string} The path below the shop root (assets/... or media/...), or an empty text without image.
 */
function imagePathOf(reference) {
  const marker = '\u0000';
  const source = imageSrc(marker, reference);
  return source.startsWith(marker) ? source.slice(marker.length) : '';
}

/**
 * The cards of the products of a page, as list cards (no packagings: the old page passes none either).
 * @param {Record<string, any>[]} products The products.
 * @param {Record<string, any>} shop The shop flags of this visitor.
 * @returns {Record<string, any>[]} The card models.
 */
function cardsOf(products, shop) {
  return products.map((product) => listCardOf(product, shop, []));
}

/**
 * The blocks of a page as the Vue page draws them (renderPageBlocks in storefront-pages.js, resolved).
 * @param {Record<string, any>[]} blocks The blocks (page-blocks.js).
 * @param {Record<string, any>} catalog The catalog for the product blocks.
 * @param {Record<string, any>} shop The shop flags of this visitor.
 * @returns {Record<string, any>[]} The blocks; a product block without products is left out like the old page does.
 */
function blockModelsOf(blocks, catalog, shop) {
  /** @type {Record<string, any>[]} */
  const models = [];
  for (const block of blocks) {
    if (block.type === 'text') models.push({ type: 'text', html: block.html });
    else if (block.type === 'image') models.push({ type: 'image', src: imagePathOf(block.image), alt: block.alt, link: block.link || '', caption: block.caption || '' });
    else if (block.type === 'products') {
      const products = productsOfBlock(block, catalog);
      if (products.length) models.push({ type: 'products', title: block.title || '', cards: cardsOf(products, shop) });
    } else if (block.type === 'faq') {
      models.push({ type: 'faq', title: block.title || '', items: block.items.map((/** @type {any} */ item) => ({ question: item.question, paragraphs: item.answer.split(/\n{2,}/).map((/** @type {string} */ part) => part.split('\n')) })) });
    } else models.push({ type: 'cta', title: block.title || '', text: block.text || '', link: block.link || '', button: block.button || '' });
  }
  return models;
}

/**
 * The company facts block of the Over ons page (aboutFacts in storefront-pages.js): only the filled-in facts.
 * @param {Record<string, any>} contact The contact data of the site content.
 * @returns {{ label: string, text: string, href: string }[]} The facts; href is set for phone and email.
 */
function factsOf(contact) {
  return [
    { label: 'Telefoon', text: String(contact.phone || ''), href: contact.phone ? phoneLink(contact.phone) : '' },
    { label: 'E-mail', text: String(contact.email || ''), href: contact.email ? `mailto:${contact.email}` : '' },
    { label: 'Adres', text: String(contact.address || ''), href: '' },
    { label: 'KvK', text: String(contact.kvk || ''), href: '' },
  ].filter((fact) => fact.text);
}

/**
 * The common part of every CMS model: layout, head, root and which scripts the page loads.
 * @param {{ content: { site: Record<string, any>, pages: any[] }, shop: Record<string, any>, groups: Record<string, any>[], plannerOn: boolean, root: string, title: string, description: string, canonicalPath: ?string, ogType?: string, jsonLd?: object[], cardCount: number }} input The page data.
 * @returns {Record<string, any>} The model without the `page` part.
 */
function baseOf({ content, shop, groups, plannerOn, root, title, description, canonicalPath, ogType = 'website', jsonLd = [], cardCount }) {
  return {
    layout: layoutModelOf(content, shop, groups, plannerOn),
    head: { ...headModelOf(shop, { title, description, canonicalPath, ogImage: '', ogType, jsonLd }), events: '' },
    canonical: canonicalPath != null,
    root,
    scripts: { subItems: false, productCards: cardCount > 0 },
  };
}

/**
 * The model of a fixed page from Beheer (contentPage) at /pagina/<slug>/ or the own Over ons page.
 * @param {{ page: any, groups: Record<string, any>[], catalog: Record<string, any>, content: { site: Record<string, any>, pages: any[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of contentPage().
 * @returns {Record<string, any>} The view model (frontend/shop/model.ts, CmsPageModel).
 */
function contentPageModel({ page, groups, catalog, content, shop, plannerOn }) {
  const blocks = blocksOf(page);
  const models = blockModelsOf(blocks, catalog, shop);
  const faq = Seo.faqJsonLd(faqEntriesOfPage(page, blocks));
  const isAbout = page.slug === 'over-ons';
  const cardCount = models.reduce((total, block) => total + (block.cards ? block.cards.length : 0), 0);
  return {
    ...baseOf({ content, shop, groups, plannerOn, root: isAbout ? '../' : '../../', title: Seo.pageTitleOf(page.seoTitle, `${page.title} \u2013 ${shopName}`), description: page.description || `${page.title} bij ${shopName}.`, canonicalPath: isAbout ? 'over-ons/' : `pagina/${page.slug}/`, jsonLd: faq ? [faq] : [], cardCount }),
    page: { kind: isAbout ? 'about-own' : 'content', title: page.title, blocks: models, facts: isAbout ? factsOf(content.site.contact) : [] },
  };
}

/**
 * The model of the default Over ons page (aboutPage): the fixed text; only the company facts come from the settings.
 * @param {{ groups: Record<string, any>[], content: { site: Record<string, any>, pages: any[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of aboutPage().
 * @returns {Record<string, any>} The view model.
 */
function aboutPageModel({ groups, content, shop, plannerOn }) {
  return {
    ...baseOf({ content, shop, groups, plannerOn, root: '../', title: `Over ons \u2013 ${shopName}`, description: 'Aquatechshop.nl is ontstaan vanuit HVT Beregening: scherpe tarieven, een eigen technische dienst en levering op locatie.', canonicalPath: 'over-ons/', cardCount: 0 }),
    page: { kind: 'about', title: 'Over ons', blocks: [], facts: factsOf(content.site.contact) },
  };
}

/**
 * A card of the knowledge base overview (pageCard in storefront-knowledge.js, resolved).
 * @param {any} page The article or landing page.
 * @returns {{ path: string, cover: string, meta: string, title: string, intro: string }} The card; cover is a root-less path.
 */
function kbCardOf(page) {
  return { path: Knowledge.pagePathOf(page), cover: imagePathOf(page.cover), meta: Knowledge.typeOf(page) === 'artikel' ? KnowledgePages.cardMeta(page) : 'Advies', title: page.title, intro: page.intro || '' };
}

/**
 * The model of the knowledge base overview, a rubriek page or the search in it.
 * @param {{ pages: any[], groups: Record<string, any>[], rubriek?: string, query?: string, today: string, content: { site: Record<string, any>, pages: Record<string, any>[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of knowledgeIndexPage().
 * @returns {Record<string, any>} The view model.
 */
function knowledgeIndexModel({ pages, groups, rubriek = '', query = '', today, content, shop, plannerOn }) {
  const all = Knowledge.articlesOf(pages, today);
  const needle = query.trim().toLowerCase().slice(0, KnowledgePages.MAX_QUERY);
  const shown = all.filter((page) => (!rubriek || page.rubriek === rubriek) && (!needle || `${page.title} ${page.intro || ''}`.toLowerCase().includes(needle)));
  const chips = [['', 'Alles'], ...Object.entries(Knowledge.RUBRIEK_TITLES).filter(([key]) => all.some((page) => page.rubriek === key))]
    .map(([key, label]) => ({ key, label, path: `kennisbank/${key ? `${key}/` : ''}`, current: key === rubriek }));
  const title = rubriek ? Knowledge.RUBRIEK_TITLES[rubriek] : 'Kennisbank';
  return {
    ...baseOf({ content, shop, groups, plannerOn, root: rubriek ? '../../' : '../', title: `${title} \u2013 ${shopName}`, description: `Advies, installatiegidsen en tips van ${shopName}.`, canonicalPath: needle ? null : `kennisbank/${rubriek ? `${rubriek}/` : ''}`, cardCount: 0 }),
    page: { kind: 'knowledge-index', title, rubriek, query: query.slice(0, KnowledgePages.MAX_QUERY), maxQuery: KnowledgePages.MAX_QUERY, chips, cards: shown.map(kbCardOf) },
  };
}

/**
 * The model of a knowledge base article.
 * @param {{ page: any, groups: Record<string, any>[], catalog: Record<string, any>, content: { site: Record<string, any>, pages: any[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of articlePage().
 * @returns {Record<string, any>} The view model.
 */
function articleModel({ page, groups, catalog, content, shop, plannerOn }) {
  const products = KnowledgePages.linkedProducts(page, catalog);
  const rubriek = Object.hasOwn(Knowledge.RUBRIEK_TITLES, page.rubriek) ? page.rubriek : 'tips';
  const { blocks, headings } = KnowledgePages.withHeadingIds(page.blocks || []);
  const models = blockModelsOf(blocks, catalog, shop);
  const cards = cardsOf(products, shop);
  const cardCount = cards.length + models.reduce((total, block) => total + (block.cards ? block.cards.length : 0), 0);
  const jsonLd = [{ '@context': 'https://schema.org', '@type': 'Article', headline: page.title, description: page.intro || page.description || undefined, datePublished: page.publishedOn || undefined, publisher: { '@type': 'Organization', name: shopName } }];
  return {
    ...baseOf({ content, shop, groups, plannerOn, root: '../../../', title: Seo.pageTitleOf(page.seoTitle, `${page.title} \u2013 ${shopName}`), description: page.description || page.intro || `${page.title} bij ${shopName}.`, canonicalPath: Knowledge.pagePathOf(page), jsonLd, cardCount }),
    page: {
      kind: 'article', title: page.title, rubriek, rubriekTitle: Knowledge.RUBRIEK_TITLES[rubriek],
      meta: `${KnowledgePages.RUBRIEK_SINGULAR[rubriek]}${KnowledgePages.dutchDate(page.publishedOn) ? ` \u00b7 ${KnowledgePages.dutchDate(page.publishedOn)}` : ''} \u00b7 ${Knowledge.readingMinutes(page)} min lezen`,
      cover: imagePathOf(page.cover), intro: page.intro || '', blocks: models, headings, products: cards,
    },
  };
}

/**
 * The model of the advice overview (/advies/).
 * @param {{ pages: any[], groups: Record<string, any>[], today: string, content: { site: Record<string, any>, pages: Record<string, any>[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of adviceIndexPage().
 * @returns {Record<string, any>} The view model.
 */
function adviceIndexModel({ pages, groups, today, content, shop, plannerOn }) {
  return {
    ...baseOf({ content, shop, groups, plannerOn, root: '../', title: `Advies \u2013 ${shopName}`, description: `Advies per onderwerp van ${shopName}.`, canonicalPath: 'advies/', cardCount: 0 }),
    page: { kind: 'advice-index', title: 'Advies', cards: Knowledge.landingsOf(pages, today).map(kbCardOf) },
  };
}

/**
 * The model of a landing page.
 * @param {{ page: any, pages: any[], groups: Record<string, any>[], catalog: Record<string, any>, today: string, content: { site: Record<string, any>, pages: Record<string, any>[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of landingPage().
 * @returns {Record<string, any>} The view model.
 */
function landingModel({ page, pages, groups, catalog, today, content, shop, plannerOn }) {
  const products = KnowledgePages.linkedProducts(page, catalog);
  const mine = new Set([...(page.codes || []), ...(page.categories || [])]);
  const reads = Knowledge.articlesOf(pages, today).filter((article) => [...(article.codes || []), ...(article.categories || [])].some((key) => mine.has(key))).slice(0, 4);
  const models = blockModelsOf(page.blocks || [], catalog, shop);
  const cards = cardsOf(products, shop);
  const cardCount = cards.length + models.reduce((total, block) => total + (block.cards ? block.cards.length : 0), 0);
  return {
    ...baseOf({ content, shop, groups, plannerOn, root: '../../', title: Seo.pageTitleOf(page.seoTitle, `${page.title} \u2013 ${shopName}`), description: page.description || page.intro || `${page.title} bij ${shopName}.`, canonicalPath: Knowledge.pagePathOf(page), cardCount }),
    page: { kind: 'landing', title: page.title, intro: page.intro || '', blocks: models, products: cards, reads: reads.map((article) => ({ path: Knowledge.pagePathOf(article), title: article.title })) },
  };
}

module.exports = { contentPageModel, aboutPageModel, knowledgeIndexModel, articleModel, adviceIndexModel, landingModel };
