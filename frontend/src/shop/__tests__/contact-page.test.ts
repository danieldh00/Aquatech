// Proves that the Vue contact page draws exactly the same document as contactPage() in the Node storefront (ADR 0154,
// Melding: TAK-0171): the same inputs go through the old renderer and through the view model, and both documents are
// compared as normalized DOM; the view model carries every decision the old page makes.
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import ContactPage from '../pages/ContactPage.vue'
import { contactPageHead } from '../pages/contact-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { ContactPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { CONSUMER } from './product-fixtures'

const require = createRequire(import.meta.url)
// The old storefront loads the mailer through contact.js; the frontend has no nodemailer and the page never mails.
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
const Pages = require(`${WEBSHOP}storefront-pages.js`) as { renderWith: (content: unknown, render: () => string, shop: unknown) => string; contactPage: (state: unknown, groups: unknown) => string }
const { contactPageModel } = require(`${WEBSHOP}storefront-vue-contact-model.js`) as { contactPageModel: (input: unknown) => ContactPageModel }
const { DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as { DEFAULT_SITE: Record<string, unknown> }

const GROUPS = [
  { slug: 'beregening', name: 'Beregening', count: 44, intro: '', categories: [{ slug: 'druppelslangen', name: 'Druppelslangen', hidden: false, children: [] }] },
  { slug: 'pomp-techniek', name: 'Pomp techniek', count: 3, intro: '', categories: [] },
]
const CONTACT = { phone: '0341 25 22 11', kvk: '12345678', address: 'Straat 1, 8070 AA Nunspeet', email: 'info@example.nl' }

interface Scenario {
  state: { formOn: boolean; sent?: boolean; error?: string; values?: Record<string, string>; openedAt: number }
  contact: Record<string, string>
  shop: Record<string, unknown>
  plannerOn: boolean
}

const OPENED = 1766000000123
const base: Scenario = { state: { formOn: true, openedAt: OPENED }, contact: CONTACT, shop: CONSUMER, plannerOn: true }
const FILLED = { name: 'Jan "de" <Boer>', email: 'jan@example.nl', phone: '0612345678', orderNumber: 'W-1001', subject: 'bestelling', message: 'Mijn pakket\nis & blijft "weg" <b>' }
const scenarios: Record<string, Scenario> = {
  'form on': base,
  'form off (no mail server)': { ...base, state: { formOn: false, openedAt: OPENED } },
  'message sent': { ...base, state: { formOn: true, sent: true, openedAt: OPENED } },
  'error with the values filled in': { ...base, state: { formOn: true, error: 'Het formulier is te snel verstuurd & wacht <even>.', values: FILLED, openedAt: OPENED } },
  'error with only a subject': { ...base, state: { formOn: true, error: 'Controleer je gegevens.', values: { subject: 'overig' }, openedAt: OPENED } },
  'no phone and no email in Beheer': { ...base, contact: { ...CONTACT, phone: '', email: '' } },
  'only a phone number': { ...base, contact: { ...CONTACT, email: '' } },
  'only an email address': { ...base, contact: { ...CONTACT, phone: '' } },
  'indexing, analytics and captcha': { ...base, shop: { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/', analytics: 'G-ABCDEF12', clarity: 'abc123def', captcha: 'site-key', footerMethods: ['ideal'] } },
  'planner off': { ...base, plannerOn: false },
  'business visitor': { ...base, shop: { ...CONSUMER, business: true, exclVat: true, wholesale: true } },
  'ordering counter in the header': { ...base, shop: { ...CONSUMER, cartCount: 4 } },
}

/**
 * The content from Beheer of a scenario.
 * @param scenario The inputs.
 * @returns The content.
 */
function contentOf(scenario: Scenario): { site: Record<string, unknown>; pages: unknown[] } {
  return { site: { ...DEFAULT_SITE, contact: scenario.contact }, pages: [] }
}

/**
 * The old page as sendPage() sends it: planner link filled in.
 * @param scenario The inputs.
 * @returns The HTML.
 */
function oldPage(scenario: Scenario): string {
  const html = Pages.renderWith(contentOf(scenario), () => Pages.contactPage(scenario.state, GROUPS), scenario.shop)
  return html.replace(/<!--planner:([^>]*)-->/g, (_, root: string) => (scenario.plannerOn ? `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>` : ''))
}

/**
 * The view model through JSON, as Laravel passes it.
 * @param scenario The inputs.
 * @returns The model.
 */
function modelOf(scenario: Scenario): ContactPageModel {
  const model = contactPageModel({ groups: GROUPS, ...scenario.state, content: contentOf(scenario), shop: scenario.shop, plannerOn: scenario.plannerOn })
  return JSON.parse(JSON.stringify(model)) as ContactPageModel
}

/**
 * The new page rendered by Vue.
 * @param scenario The inputs.
 * @param rootPrefix Extra relative path (the /test/ address).
 * @returns The HTML.
 */
async function newPage(scenario: Scenario, rootPrefix = ''): Promise<string> {
  const model = modelOf(scenario)
  const body = stripVueMarkers(await renderToString(createSSRApp(ContactPage, { model, rootPrefix: rootPrefix || undefined })))
  const { head, bodyOpen } = contactPageHead(model, rootPrefix)
  return shopDocument(head, bodyOpen, body)
}

describe('Contact page in Vue equals the old page', () => {
  it.each(Object.entries(scenarios))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })
})

describe('Contact page behaviour', () => {
  it('is indexable only with a web address and indexing on', () => {
    const open = modelOf(scenarios['indexing, analytics and captcha'] as Scenario)
    expect(open.head.noindex).toBe(false)
    expect(open.head.seo?.url).toBe('https://shop.example/contact/')
    expect(modelOf(base).head.noindex).toBe(true)
  })

  it('carries the moment the page was made, so the server can compute the fill time', () => {
    expect(modelOf(base).page.openedAt).toBe(OPENED)
  })

  it('sends the form of the /test/ preview to the real contact page', async () => {
    expect(await newPage(base, '../')).toContain('action="../../contact/"')
    expect(await newPage(base)).toContain('action="./"')
  })

  it('keeps the honeypot field and the captcha token field in the form', async () => {
    const html = await newPage(scenarios['indexing, analytics and captcha'] as Scenario)
    expect(html).toContain('name="website"')
    expect(html).toContain('name="captchaToken"')
    expect(html).toContain('data-captcha-action="contact"')
  })
})
