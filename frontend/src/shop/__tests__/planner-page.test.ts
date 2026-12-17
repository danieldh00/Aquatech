// Proves that the Vue planner sign-up page draws exactly the same document as plannerPage() in the Node storefront
// (ADR 0154, Melding: TAK-0179): the same inputs go through the old renderer and through the view model (plannerModel),
// and both documents are compared as normalized DOM.
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest'
import AccountPage from '../pages/AccountPage.vue'
import { accountPageHead } from '../pages/account-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { AccountPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { GROUPS } from './account-fixtures'
import { CONSUMER } from './product-fixtures'

const require = createRequire(import.meta.url)
// The old storefront loads the mailer through contact.js; the frontend has no nodemailer and the page never mails.
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
const Pages = require(`${WEBSHOP}storefront-pages.js`) as { renderWith: (content: unknown, render: () => string, shop: unknown) => string }
const { plannerPage } = require(`${WEBSHOP}storefront-account-pages.js`) as { plannerPage: (state: unknown, groups: unknown) => string }
const { plannerModel } = require(`${WEBSHOP}storefront-vue-account-model.js`) as { plannerModel: (input: unknown) => AccountPageModel }
const { DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as { DEFAULT_SITE: Record<string, unknown> }

const CONTENT = { site: { ...DEFAULT_SITE, contact: { phone: '0341 25 22 11', kvk: '12345678', address: 'Straat 1', email: 'info@example.nl' } }, pages: [] }
const CAPTCHA = { ...CONSUMER, captcha: 'site-key', analytics: 'G-ABCDEF12', clarity: 'abc123' }

/** The states of the page: empty, after an error with the values filled in, with captcha and analytics. */
const SCENARIOS: Record<string, { state: Record<string, unknown>; shop: Record<string, unknown> }> = {
  'empty': { state: {}, shop: CONSUMER },
  'error with values': { state: { error: 'Dit e-mailadres heeft al een <account>.', displayName: 'Jan "de" Vries', email: 'jan@example.nl' }, shop: CONSUMER },
  'captcha and analytics': { state: {}, shop: CAPTCHA },
}

/**
 * The old page as sendPage() sends it: planner link filled in (the planner is on, or this page would be a 404).
 * @param scenario The inputs.
 * @param scenario.state The page state.
 * @param scenario.shop The visitor's flags.
 * @returns The HTML.
 */
function oldPage({ state, shop }: { state: Record<string, unknown>; shop: Record<string, unknown> }): string {
  return Pages.renderWith(CONTENT, () => plannerPage(state, GROUPS), shop).replace(/<!--planner:([^>]*)-->/g, (_, root: string) => `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>`)
}

/**
 * The new document rendered by Vue from the model, after a JSON round trip as Laravel passes it.
 * @param scenario The inputs.
 * @param scenario.state The page state.
 * @param scenario.shop The visitor's flags.
 * @param rootPrefix Extra relative path (the /test/ address).
 * @returns The HTML.
 */
async function newPage({ state, shop }: { state: Record<string, unknown>; shop: Record<string, unknown> }, rootPrefix = ''): Promise<string> {
  const model = JSON.parse(JSON.stringify(plannerModel({ ...state, content: CONTENT, shop, groups: GROUPS, plannerOn: true }))) as AccountPageModel
  const body = stripVueMarkers(await renderToString(createSSRApp(AccountPage, { model, rootPrefix })))
  const { head, bodyOpen } = accountPageHead(model, rootPrefix)
  return shopDocument(head, bodyOpen, body)
}

// The form carries the moment the page was made (formStamp): one fixed clock for both renderers.
beforeAll(() => { vi.useFakeTimers({ toFake: ['Date'] }); vi.setSystemTime(new Date('2026-12-17T12:00:00Z')) })
afterAll(() => { vi.useRealTimers() })

describe('Planner sign-up page in Vue equals the old page', () => {
  it.each(Object.entries(SCENARIOS))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })

  it('is noindex, has no canonical address and escapes the values', async () => {
    const html = await newPage(SCENARIOS['error with values'] ?? { state: {}, shop: CONSUMER })
    expect(html).toContain('<meta name="robots" content="noindex, follow">')
    expect(html).not.toContain('rel="canonical"')
    expect(html).toContain('value="Jan &quot;de&quot; Vries"')
    expect(html).toContain('heeft al een &lt;account&gt;.')
  })

  it('the /test/ address only adds one step to the relative root; the form posts to the page itself', async () => {
    const html = await newPage(SCENARIOS.empty ?? { state: {}, shop: CONSUMER }, '../')
    expect(html).toContain('href="../../inloggen/?volgende=planner"')
    expect(html).toContain('<form method="post" action="./" class="account-form">')
  })
})
