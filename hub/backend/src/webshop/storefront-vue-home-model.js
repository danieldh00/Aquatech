// View model of the shop home page for the Vue page in the new stack (ADR 0154, Melding: TAK-0163).
// Resolves exactly what homePage() in storefront-pages.js decides for one request (which blocks, which products and
// banners, the image variants, the SEO head data) and returns it as plain JSON. Paths of images and links are root-less
// (the Vue page adds the relative root), so the same model serves the real and the /test/ address.
// The contract is frontend/shop/model.ts (HomePageModel).

// @ts-check
const Seo = require('./seo');
const { DEFAULT_SITE } = require('./shop-content');
const { groupShowcase, imageParts, imageSrc } = require('./storefront-pages');
const { headModelOf, layoutModelOf, listCardOf, pickItem, shopName } = require('./storefront-vue-model');

/**
 * The address of a button from Beheer: a full address as it is, a path in the shop below the root, or the fallback.
 * @param {string} link The link from Beheer (empty = the fallback).
 * @param {string} fallback The default destination (root-less).
 * @returns {string} The address; the page adds its relative root to a path.
 */
function linkOf(link, fallback) {
  return link || fallback;
}

/**
 * The root-less path of an image from Beheer (imageSrc without its relative root).
 * @param {string} reference 'asset:<file>' or 'media:<id>'.
 * @returns {string} The path, or an empty text without image.
 */
function pathOf(reference) {
  const marker = '\u0000';
  const source = imageSrc(marker, reference);
  return source.startsWith(marker) ? source.slice(marker.length) : '';
}

/**
 * The absolute address of the hero image for sharing (homeImage in storefront-pages.js).
 * @param {Record<string, any>} shop The shop flags of this visitor.
 * @param {string} reference The hero image reference.
 * @returns {string} The address, empty without web address or image.
 */
function shareImageOf(shop, reference) {
  const source = imageSrc('', reference);
  return shop.baseUrl && source ? Seo.absoluteUrl(shop.baseUrl, source) : '';
}

/**
 * The model of the home page.
 * @param {{ catalog: Record<string, any>, content: { site: Record<string, any>, pages: Record<string, any>[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of homePage() plus the visitor's flags.
 * @returns {Record<string, any>} The view model (frontend/shop/model.ts, HomePageModel).
 */
function homePageModel({ catalog, content, shop, plannerOn }) {
  const { hero, banners: bannerBlock, columns: columnBlock, quote: quoteBlock, benefits: benefitBlock, brands: brandBlock, business: businessBlock } = content.site;
  const first = catalog.groups[0];
  const heroButton = hero.button || (hero.title && first ? `Bekijk ${first.name.toLowerCase()}` : '');
  const empty = !catalog.products.length;
  const subItemScript = !empty && [...catalog.bestsellers, ...catalog.featured].some((/** @type {any} */ product) => product.subItems);
  const base = {
    layout: layoutModelOf(content, shop, catalog.groups, plannerOn),
    head: {
      ...headModelOf(shop, { title: `${shopName} \u2013 alles voor uw tuinberegening`, description: 'Sproeiers, druppelslang, leidingen en pompen voor tuinberegening van AquaTech Service.', canonicalPath: '', ogImage: shareImageOf(shop, hero.image), ogType: 'website', jsonLd: shop.baseUrl ? Seo.organizationJsonLd(/** @type {any} */ (content.site), shop.baseUrl, shopName, shareImageOf(shop, hero.image)) : [] }),
      events: '',
    },
    canonical: true,
    root: '',
  };
  const heroModel = {
    image: imageParts(hero.image),
    defaultImage: hero.image === DEFAULT_SITE.hero.image,
    title: hero.title || '',
    text: hero.text || '',
    button: heroButton,
    href: linkOf(hero.link, first ? `groep/${first.slug}/` : ''),
  };
  if (empty) return { ...base, scripts: { subItems: false, productCards: false }, page: { kind: 'home', empty: true, hero: heroModel } };

  const tiles = catalog.groups.map((/** @type {any} */ group) => {
    const showcase = groupShowcase(group, catalog.products);
    return { slug: group.slug, name: group.name, image: showcase ? String(showcase.image) : '' };
  });
  /**
   * The card models of a list of products.
   * @param {any[]} list The products.
   * @returns {Record<string, any>[]} The cards.
   */
  const cardsOf = (/** @type {any[]} */ list) => list.map((product) => listCardOf(product, shop, []));
  const tabs = catalog.bestsellers.length && catalog.featured.length;
  const popular = tabs
    ? { mode: 'tabs', best: cardsOf(catalog.bestsellers), featured: cardsOf(catalog.featured) }
    : catalog.featured.length ? { mode: 'single', best: [], featured: cardsOf(catalog.featured) } : { mode: 'none', best: [], featured: [] };
  const banners = bannerBlock.enabled && bannerBlock.items.length
    ? bannerBlock.items.map((/** @type {any} */ item) => ({ href: linkOf(item.link, ''), image: imageParts(item.image), title: item.title || '', button: item.button || '' }))
    : [];
  // A subartikel code points at the artikelgroep it belongs to.
  const byCode = new Map(catalog.products.map((/** @type {any} */ product) => [product.code, product]));
  const bySlug = new Map(catalog.products.map((/** @type {any} */ product) => [product.slug, product]));
  for (const subItem of catalog.subItemProducts || []) {
    if (!byCode.has(subItem.code) && bySlug.has(subItem.articleGroupSlug)) byCode.set(subItem.code, bySlug.get(subItem.articleGroupSlug));
  }
  const columns = columnBlock.enabled ? columnBlock.items.map((/** @type {any} */ column) => {
    const group = catalog.groups.find((/** @type {any} */ candidate) => candidate.slug === column.group);
    const items = column.codes.length
      ? column.codes.map((/** @type {string} */ code) => byCode.get(code)).filter((/** @type {any} */ product) => product && product.image)
      : group ? catalog.products.filter((/** @type {any} */ product) => product.groupSlug === group.slug && product.image).slice(0, 3) : [];
    return { title: column.title, group: group ? group.slug : '', rows: items.map((/** @type {any} */ product) => pickItem(product, Boolean(shop.business))) };
  }) : [];
  const benefits = benefitBlock.enabled && benefitBlock.items.length
    ? benefitBlock.items.map((/** @type {any} */ item) => ({ image: item.image ? pathOf(item.image) : '', title: item.title, text: item.text }))
    : [];
  const brands = brandBlock.enabled && brandBlock.items.length
    ? { title: brandBlock.title || '', items: brandBlock.items.map((/** @type {any} */ item) => ({ image: pathOf(item.image), name: item.name })) }
    : null;
  const quoteWords = quoteBlock.enabled && quoteBlock.text ? String(quoteBlock.text).trim().split(/\s+/) : [];
  const quoteLast = quoteWords.length > 1 ? /** @type {string} */ (quoteWords.pop()) : '';
  const quote = quoteWords.length || quoteLast ? { head: quoteWords.join(' '), last: quoteLast } : null;
  const withForm = Boolean(businessBlock.form && shop.businessForm);
  const business = businessBlock.enabled ? {
    image: imageParts(businessBlock.image),
    title: businessBlock.title,
    text: businessBlock.text || '',
    button: businessBlock.button || '',
    href: linkOf(businessBlock.link, 'registreren/'),
    form: withForm ? { sent: String(shop.businessSent || '') } : null,
  } : null;
  return {
    ...base,
    scripts: { subItems: Boolean(subItemScript), productCards: catalog.featured.length > 0 },
    page: { kind: 'home', empty: false, hero: heroModel, tiles, popular, banners, columns, benefits, brands, quote, business },
  };
}

module.exports = { homePageModel };
