// Kennisbank en landingspagina's van de webshop (TAK-0048): overzicht met rubrieken en zoeken, artikelpagina,
// adviesoverzicht en landingspagina. De regels (wat zichtbaar is, adressen, leestijd) staan in storefront-knowledge-core.js;
// de pagina's komen uit Beheer > Webshop-inhoud > Kennisbank & pagina's.

// @ts-check
const Knowledge = require('./storefront-knowledge-core');
const Pages = require('./storefront-pages');
const Seo = require('./seo');

const { RUBRIEK_TITLES } = Knowledge;
const { escapeHtml } = Pages;
/** Naam van de shop in titels. */
const SHOP_NAME = 'Aquatechshop.nl';
/** Enkelvoud van de rubriek voor op een kaartje. */
const RUBRIEK_SINGULAR = { installatiegidsen: 'Installatiegids', tips: 'Tip', blog: 'Blog' };
/** Het zoekveld van het overzicht is hooguit zo lang. */
const MAX_QUERY = 80;

/**
 * Een datum (JJJJ-MM-DD) als DD-MM-JJJJ.
 * @param {string} value De datum.
 * @returns {string} De datum voor de bezoeker, of een lege tekst.
 */
function dutchDate(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || ''));
  return match ? `${match[3]}-${match[2]}-${match[1]}` : '';
}

/**
 * De regel onder de titel van een kaartje: bij een gids of tip de leestijd, bij de blog de datum.
 * @param {object} page Het artikel.
 * @returns {string} Bijvoorbeeld "Installatiegids · 6 min".
 */
function cardMeta(page) {
  const label = RUBRIEK_SINGULAR[page.rubriek] || 'Artikel';
  const tail = page.rubriek === 'blog' ? dutchDate(page.publishedOn) : `${Knowledge.readingMinutes(page)} min`;
  return tail ? `${label} · ${tail}` : label;
}

/**
 * Een kaartje met omslag, titel en korte tekst.
 * @param {object} page Het artikel of de landingspagina.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @returns {string} HTML van het kaartje.
 */
function pageCard(page, root) {
  const cover = Pages.imageSrc(root, page.cover);
  const meta = Knowledge.typeOf(page) === 'artikel' ? cardMeta(page) : 'Advies';
  return `<a class="kb-card" href="${root}${escapeHtml(Knowledge.pagePathOf(page))}">${cover ? `<img loading="lazy" src="${cover}" alt="">` : '<span class="kb-cover-empty" aria-hidden="true"></span>'}<span class="kb-card-body"><span class="kb-meta">${escapeHtml(meta)}</span><strong>${escapeHtml(page.title)}</strong>${page.intro ? `<span class="kb-intro">${escapeHtml(page.intro)}</span>` : ''}</span></a>`;
}

/**
 * Het overzicht van de kennisbank: kaartjes, filterknoppen per rubriek en een zoekveld.
 * @param {{ pages: object[], groups: object[], rubriek?: string, query?: string, today: string }} input De pagina's, de hoofdcategorieën, de gekozen rubriek (leeg = alles), de zoekterm en de datum van vandaag.
 * @returns {string} De HTML-pagina; een rubriek zonder artikelen geeft een lege lijst.
 */
function knowledgeIndexPage({ pages, groups, rubriek = '', query = '', today }) {
  const root = rubriek ? '../../' : '../';
  const all = Knowledge.articlesOf(pages, today);
  const needle = query.trim().toLowerCase().slice(0, MAX_QUERY);
  const shown = all.filter((page) => (!rubriek || page.rubriek === rubriek) && (!needle || `${page.title} ${page.intro || ''}`.toLowerCase().includes(needle)));
  const chips = [['', 'Alles'], ...Object.entries(RUBRIEK_TITLES).filter(([key]) => all.some((page) => page.rubriek === key))]
    .map(([key, label]) => `<a class="kb-chip" href="${root}kennisbank/${key ? `${key}/` : ''}"${key === rubriek ? ' aria-current="true"' : ''}>${escapeHtml(label)}</a>`).join('');
  const title = rubriek ? RUBRIEK_TITLES[rubriek] : 'Kennisbank';
  const body = `<div class="wrap"><nav class="crumbs" aria-label="Kruimelpad"><a href="${root}">Shop</a> › ${rubriek ? `<a href="${root}kennisbank/">Kennisbank</a> › <span>${escapeHtml(title)}</span>` : '<span>Kennisbank</span>'}</nav>
<h1>${escapeHtml(title)}</h1>
<form class="kb-search" method="get" action="${root}kennisbank/" role="search"><input type="search" name="q" value="${escapeHtml(query.slice(0, MAX_QUERY))}" placeholder="Zoek in de kennisbank" aria-label="Zoek in de kennisbank" maxlength="${MAX_QUERY}"><button class="button" type="submit">Zoeken</button></form>
<nav class="kb-chips" aria-label="Rubrieken">${chips}</nav>
${shown.length ? `<div class="kb-grid">${shown.map((page) => pageCard(page, root)).join('')}</div>` : '<p class="sc-muted">Geen artikelen gevonden.</p>'}
</div>`;
  const clean = !needle;
  return Pages.layout({ root, groups, wide: true, canonicalPath: clean ? `kennisbank/${rubriek ? `${rubriek}/` : ''}` : null, title: `${title} – ${SHOP_NAME}`, description: `Advies, installatiegidsen en tips van ${SHOP_NAME}.`, body });
}

/**
 * Het blok "Benodigde producten": de gekoppelde artikelen die de webshop kent.
 * @param {object} page Het artikel of de landingspagina.
 * @param {object} catalog De catalogus.
 * @returns {object[]} De producten.
 */
function linkedProducts(page, catalog) {
  const byCodes = (page.codes || []).length ? Pages.productsOfBlock({ mode: 'codes', codes: page.codes }, catalog) : [];
  const byCategory = (page.categories || []).flatMap((category) => Pages.productsOfBlock({ mode: 'category', category, limit: 8 }, catalog));
  return [...new Map([...byCodes, ...byCategory].map((product) => [product.code, product])).values()];
}

/**
 * Strips markup from a heading until no tag is left (also nested or broken tags).
 * @param {string} html Heading HTML.
 * @returns {string} Plain text without angle brackets.
 */
function plainText(html) {
  let text = String(html);
  let previous;
  do {
    previous = text;
    text = text.replace(/<[^<>]*>/g, '');
  } while (text !== previous);
  return text.replace(/[<>]/g, '').trim();
}

/**
 * Geeft elke H2 in de tekstblokken een id en verzamelt de koppen voor "In dit artikel".
 * @param {object[]} blocks De blokken van het artikel.
 * @returns {{ blocks: object[], headings: { id: string, text: string }[] }} De blokken met id's en de koppen.
 */
function withHeadingIds(blocks) {
  const headings = [];
  const marked = blocks.map((block) => {
    if (block.type !== 'text') return block;
    const html = block.html.replace(/<h2>([\s\S]*?)<\/h2>/g, (_match, inner) => {
      const id = `kop-${headings.length + 1}`;
      headings.push({ id, text: plainText(inner) });
      return `<h2 id="${id}">${inner}</h2>`;
    });
    return { ...block, html };
  });
  return { blocks: marked, headings };
}

/**
 * Een artikel van de kennisbank.
 * @param {{ page: object, groups: object[], catalog: object }} input Het artikel, de hoofdcategorieën en de catalogus.
 * @returns {string} De HTML-pagina.
 */
function articlePage({ page, groups, catalog }) {
  const root = '../../../';
  const cover = Pages.imageSrc(root, page.cover);
  const products = linkedProducts(page, catalog);
  const rubriek = Object.hasOwn(RUBRIEK_TITLES, page.rubriek) ? page.rubriek : 'tips';
  const date = dutchDate(page.publishedOn);
  const { blocks, headings } = withHeadingIds(page.blocks || []);
  const toc = headings.length > 1 ? `<nav class="kb-toc" aria-label="In dit artikel"><h2>In dit artikel</h2><ol>${headings.map((heading) => `<li><a href="#${heading.id}">${escapeHtml(heading.text)}</a></li>`).join('')}</ol></nav>` : '';
  const body = `<div class="wrap"><nav class="crumbs" aria-label="Kruimelpad"><a href="${root}">Shop</a> › <a href="${root}kennisbank/">Kennisbank</a> › <a href="${root}kennisbank/${rubriek}/">${escapeHtml(RUBRIEK_TITLES[rubriek])}</a> › <span>${escapeHtml(page.title)}</span></nav>
<div class="kb-article${products.length || toc ? ' with-side' : ''}">
<article class="cms-page kb-main"><h1>${escapeHtml(page.title)}</h1>
<p class="kb-meta">${escapeHtml(RUBRIEK_SINGULAR[rubriek])}${date ? ` · ${escapeHtml(date)}` : ''} · ${Knowledge.readingMinutes(page)} min lezen</p>
${cover ? `<img class="kb-cover" src="${cover}" alt="">` : ''}
${page.intro ? `<p class="kb-lead">${escapeHtml(page.intro)}</p>` : ''}
${Pages.renderPageBlocks(blocks, root, catalog)}
</article>
${products.length || toc ? `<aside class="kb-side">${toc}${products.length ? `<section class="cms-products"><h2>Benodigde producten</h2><div class="product-grid">\n${products.map((product) => Pages.productCard(product, root)).join('\n')}\n</div></section>` : ''}</aside>` : ''}
</div></div>`;
  const jsonLd = [{ '@context': 'https://schema.org', '@type': 'Article', headline: page.title, description: page.intro || page.description || undefined, datePublished: page.publishedOn || undefined, publisher: { '@type': 'Organization', name: SHOP_NAME } }];
  return Pages.layout({ root, groups, wide: true, canonicalPath: Knowledge.pagePathOf(page), jsonLd, title: Seo.pageTitleOf(page.seoTitle, `${page.title} – ${SHOP_NAME}`), description: page.description || page.intro || `${page.title} bij ${SHOP_NAME}.`, body });
}

/**
 * Het overzicht van de landingspagina's (/advies/).
 * @param {{ pages: object[], groups: object[], today: string }} input De pagina's, de hoofdcategorieën en de datum van vandaag.
 * @returns {string} De HTML-pagina.
 */
function adviceIndexPage({ pages, groups, today }) {
  const root = '../';
  const landings = Knowledge.landingsOf(pages, today);
  const body = `<div class="wrap"><nav class="crumbs" aria-label="Kruimelpad"><a href="${root}">Shop</a> › <span>Advies</span></nav>
<h1>Advies</h1>
${landings.length ? `<div class="kb-grid">${landings.map((page) => pageCard(page, root)).join('')}</div>` : '<p class="sc-muted">Er zijn nog geen adviespagina\'s.</p>'}
</div>`;
  return Pages.layout({ root, groups, wide: true, canonicalPath: 'advies/', title: `Advies – ${SHOP_NAME}`, description: `Advies per onderwerp van ${SHOP_NAME}.`, body });
}

/**
 * Een landingspagina: kop met titel, inleiding en knoppen (de blokken), producten en "Lees ook".
 * @param {{ page: object, pages: object[], groups: object[], catalog: object, today: string }} input De pagina, alle pagina's, de hoofdcategorieën, de catalogus en de datum van vandaag.
 * @returns {string} De HTML-pagina.
 */
function landingPage({ page, pages, groups, catalog, today }) {
  const root = '../../';
  const products = linkedProducts(page, catalog);
  const mine = new Set([...(page.codes || []), ...(page.categories || [])]);
  const reads = Knowledge.articlesOf(pages, today).filter((article) => [...(article.codes || []), ...(article.categories || [])].some((key) => mine.has(key))).slice(0, 4);
  const body = `<div class="wrap"><nav class="crumbs" aria-label="Kruimelpad"><a href="${root}">Shop</a> › <a href="${root}advies/">Advies</a> › <span>${escapeHtml(page.title)}</span></nav>
<section class="kb-hero"><h1>${escapeHtml(page.title)}</h1>${page.intro ? `<p class="kb-lead">${escapeHtml(page.intro)}</p>` : ''}</section>
<article class="cms-page">${Pages.renderPageBlocks(page.blocks || [], root, catalog)}</article>
${products.length ? `<section class="cms-products"><h2>Populaire producten</h2><div class="product-grid">\n${products.map((product) => Pages.productCard(product, root)).join('\n')}\n</div></section>` : ''}
${reads.length ? `<section class="kb-read"><h2>Lees ook</h2><ul>${reads.map((article) => `<li><a href="${root}${escapeHtml(Knowledge.pagePathOf(article))}">${escapeHtml(article.title)}</a></li>`).join('')}</ul></section>` : ''}
</div>`;
  return Pages.layout({ root, groups, wide: true, canonicalPath: Knowledge.pagePathOf(page), title: Seo.pageTitleOf(page.seoTitle, `${page.title} – ${SHOP_NAME}`), description: page.description || page.intro || `${page.title} bij ${SHOP_NAME}.`, body });
}

module.exports = { linkedProducts, withHeadingIds, MAX_QUERY, RUBRIEK_SINGULAR, knowledgeIndexPage, articlePage, adviceIndexPage, landingPage, cardMeta, dutchDate };
