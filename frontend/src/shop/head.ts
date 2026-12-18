// The <head> and the opening <body> tag of a shop page, as the old layout() in storefront-pages.js writes them:
// title, meta, noindex or canonical/OpenGraph/JSON-LD, icon, the two stylesheets, the deferred scripts and the
// body attributes for analytics. Built as text because Vue does not render <head> or <script> elements.
import type { HeadModel, LayoutModel, MenuCategory } from './model'
import { assetUrl } from './format'

/** The HTML entity per character that must be escaped. */
const ENTITIES: Record<string, string> = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }

/**
 * Makes text safe for HTML text and attributes.
 * @param value The text.
 * @returns The escaped text.
 */
export function escapeHtml(value: string): string {
  return value.replace(/[&<>"']/g, (character) => ENTITIES[character] ?? character)
}

/**
 * Whether the desktop menu has a flyout somewhere (then menu.js is loaded).
 * @param categories The categories of one level.
 * @returns true when a visible category has visible children.
 */
function hasFlyout(categories: MenuCategory[]): boolean {
  return categories.some((category) => !category.hidden && category.children.some((child) => !child.hidden))
}

/** What the page tells the head about its body. */
export interface HeadOptions {
  /** Whether the page loads the script for the subartikel and packaging choice lists. */
  subItemScript: boolean
  /** Whether the page has product cards (then kaartaantal.js is loaded). */
  productCards: boolean
  /** Page scripts that come before the common scripts (the old layout's `script`, one or a list). */
  extraScript?: string | string[]
  /** Address of an automatic redirect (the old layout's `refresh`), relative to the page; empty or absent without. */
  refresh?: string
  /** Whether the page has a canonical path (false = it may show personal data, masked for Clarity). */
  canonical: boolean
}

/**
 * The attributes on <body> with which analytiek.js loads the measurements after consent; empty without measuring.
 * @param layout The layout model.
 * @param root Relative path to the shop start page.
 * @param events The events of the page as JSON (empty without analytics).
 * @param privatePage Whether all text is masked for Clarity.
 * @returns The attributes with a leading space, or empty text.
 */
function analyticsAttributes(layout: LayoutModel, root: string, events: string, privatePage: boolean): string {
  const { shop } = layout
  if (!shop.analytics && !shop.clarity) return ''
  const group = shop.wholesale ? 'groothandel' : shop.business ? 'zakelijk' : 'particulier'
  const json = shop.analytics ? events : ''
  const tools = `${shop.analytics ? ` data-shop-analytics="${escapeHtml(shop.analytics)}"` : ''}${shop.clarity ? ` data-shop-clarity="${escapeHtml(shop.clarity)}"` : ''}`
  const mask = privatePage ? ' data-clarity-mask="True"' : ''
  return `${tools}${mask} data-customer-group="${group}" data-privacy-url="${escapeHtml(root)}pagina/privacyverklaring/"${shop.staff ? ' data-internal="1"' : ''}${json ? ` data-shop-events="${escapeHtml(json)}"` : ''}`
}

/**
 * The search engine lines: noindex, or canonical, OpenGraph, Twitter card and JSON-LD once the shop is open for search engines.
 * @param head The head model.
 * @returns The lines, each ending in a newline (empty when there is nothing to set).
 */
function seoLines(head: HeadModel): string {
  if (head.noindex) return '<meta name="robots" content="noindex, follow">\n'
  const { seo } = head
  if (!seo) return ''
  return `<link rel="canonical" href="${escapeHtml(seo.url)}">
<meta property="og:site_name" content="Aquatechshop.nl">
<meta property="og:locale" content="nl_NL">
<meta property="og:type" content="${escapeHtml(seo.ogType)}">
<meta property="og:title" content="${escapeHtml(head.title)}">
<meta property="og:description" content="${escapeHtml(head.description)}">
<meta property="og:url" content="${escapeHtml(seo.url)}">
<meta property="og:image" content="${escapeHtml(seo.image)}">
<meta name="twitter:card" content="${seo.twitterCard}">
${seo.jsonLd ? `<script type="application/ld+json">${seo.jsonLd}</script>\n` : ''}`
}

/**
 * The inner HTML of <head> and the opening <body> tag of a shop page.
 * @param head The head model of the page.
 * @param layout The layout model.
 * @param root Relative path to the shop start page.
 * @param options What the page body contains.
 * @returns The head HTML and the body tag.
 */
export function renderHead(head: HeadModel, layout: LayoutModel, root: string, options: HeadOptions): { head: string; bodyOpen: string } {
  const { shop, version } = layout
  const asset = (name: string): string => assetUrl(root, version, name)
  const flyout = layout.groups.some((group) => hasFlyout(group.categories))
  const scripts = [
    ...(flyout ? ['menu.js'] : []),
    ...(options.subItemScript ? ['subartikelen.js'] : []),
    ...(Array.isArray(options.extraScript) ? options.extraScript : options.extraScript ? [options.extraScript] : []),
    'zoeksuggesties.js',
    'btw-wissel.js',
    ...(options.productCards ? ['kaartaantal.js'] : []),
    ...(shop.analytics || shop.clarity ? ['analytiek.js'] : []),
    ...(shop.captcha ? ['captcha.js'] : []),
  ]
  const html = `
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${escapeHtml(head.title)}</title>
<meta name="description" content="${escapeHtml(head.description)}">
<meta name="google-site-verification" content="F-Mvae4wYP79oJ8bT2t-gPrw6Jr-dgUAFkOBetYB1ic">
${seoLines(head)}${options.refresh ? `<meta http-equiv="refresh" content="0;url=${escapeHtml(options.refresh)}">\n` : ''}<link rel="icon" type="image/png" href="${asset('favicon.png')}">
<link rel="stylesheet" href="${asset('brand.css')}">
<link rel="stylesheet" href="${asset('winkel.css')}">
${scripts.map((name) => `<script src="${asset(name)}" defer></script>\n`).join('')}`
  return { head: html, bodyOpen: `<body${analyticsAttributes(layout, root, head.events, !options.canonical)}>` }
}
