// Proves that the Vue account pages draw exactly the same documents as the old account renderers in the Node storefront
// (ADR 0154, Melding: TAK-0168): the same inputs go through the old renderer and through the view model, and both
// documents are compared as normalized DOM; the view model carries every decision the old page makes.
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest'
import AccountFormAnswer from '../components/account/AccountFormAnswer.vue'
import AccountPage from '../pages/AccountPage.vue'
import { accountPageHead } from '../pages/account-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { AccountPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { accountScenarios, GROUPS, type AccountKind, type AccountScenario } from './account-fixtures'

const require = createRequire(import.meta.url)
// The old storefront loads the mailer through contact.js; the frontend has no nodemailer and the page never mails.
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
type Renderer = (...args: unknown[]) => string
const Pages = require(`${WEBSHOP}storefront-pages.js`) as { renderWith: (content: unknown, render: () => string, shop: unknown) => string }
const AccountPages = require(`${WEBSHOP}storefront-account-pages.js`) as Record<string, Renderer>
const OrderPages = require(`${WEBSHOP}storefront-order-pages.js`) as Record<string, Renderer>
const ListPages = require(`${WEBSHOP}storefront-project-list-pages.js`) as Record<string, Renderer>
const QuotePages = require(`${WEBSHOP}storefront-shop-quote-pages.js`) as Record<string, Renderer>
const Models = require(`${WEBSHOP}storefront-vue-account-model.js`) as Record<string, (input: unknown) => AccountPageModel>
const { DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as { DEFAULT_SITE: Record<string, unknown> }

const CONTENT = { site: { ...DEFAULT_SITE, contact: { phone: '0341 25 22 11', kvk: '12345678', address: 'Straat 1', email: 'info@example.nl' } }, pages: [] }

/**
 * A renderer of an old page module; fails the test when the module no longer has it.
 * @param pages The loaded module.
 * @param name The exported function.
 * @returns The renderer.
 */
function rendererOf(pages: Record<string, Renderer>, name: string): Renderer {
  const renderer = pages[name]
  if (!renderer) throw new Error(`${name} is missing`)
  return renderer
}

/**
 * One named scenario; fails the test when it does not exist.
 * @param name The scenario name.
 * @returns The scenario.
 */
function scenarioOf(name: string): AccountScenario {
  const scenario = accountScenarios()[name]
  if (!scenario) throw new Error(`${name} is missing`)
  return scenario
}

/**
 * The old page body of a scenario, as the route in storefront.js calls the renderer.
 * @param kind The page.
 * @param state The state of the route.
 * @returns The HTML page.
 */
function oldBody(kind: AccountKind, state: Record<string, unknown>): string {
  const notice = typeof state.notice === 'string' ? state.notice : ''
  switch (kind) {
    case 'login': return rendererOf(AccountPages, 'loginPage')(state, GROUPS)
    case 'register': return rendererOf(AccountPages, 'registerPage')(state, GROUPS)
    case 'forgot': return rendererOf(AccountPages, 'forgotPage')(state, GROUPS)
    case 'reset': return rendererOf(AccountPages, 'resetPage')(state, GROUPS)
    case 'verify': return rendererOf(AccountPages, 'verifyPage')(state, GROUPS)
    case 'account': { const { viewer, ...options } = state; return rendererOf(AccountPages, 'accountPage')(viewer, GROUPS, options) }
    case 'orders': return rendererOf(OrderPages, 'ordersPage')(state.list, GROUPS, { page: state.page ?? 1, pageSize: state.pageSize ?? 25, backorders: state.backorders ?? [] })
    case 'projectLists': return rendererOf(ListPages, 'projectListsPage')(state.result, GROUPS, notice)
    case 'projectList': return rendererOf(ListPages, 'projectListPage')(state.list, GROUPS, notice)
    case 'shopQuotes': return rendererOf(QuotePages, 'shopQuotesPage')(state.result, GROUPS, notice)
    case 'quoteForm': return rendererOf(ListPages, 'quoteFormPage')(state, GROUPS)
    default: return rendererOf(QuotePages, 'shopQuotePage')(state.quote, GROUPS, notice)
  }
}

/**
 * The old page as sendPage() sends it: planner link filled in.
 * @param scenario The inputs.
 * @returns The HTML.
 */
function oldPage(scenario: AccountScenario): string {
  const html = Pages.renderWith(CONTENT, () => oldBody(scenario.kind, scenario.state), scenario.shop)
  return html.replace(/<!--planner:([^>]*)-->/g, (_, root: string) => (scenario.plannerOn ? `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>` : ''))
}

/**
 * The view model through JSON, as Laravel passes it.
 * @param scenario The inputs.
 * @returns The model.
 */
function modelOf(scenario: AccountScenario): AccountPageModel {
  const build = Models[`${scenario.kind}Model`]
  if (!build) throw new Error(`No model for ${scenario.kind}`)
  const model = build({ ...scenario.state, content: CONTENT, shop: scenario.shop, groups: GROUPS, plannerOn: scenario.plannerOn })
  return JSON.parse(JSON.stringify(model)) as AccountPageModel
}

/**
 * The new page rendered by Vue.
 * @param scenario The inputs.
 * @param rootPrefix Extra relative path (the /test/ address).
 * @returns The HTML.
 */
async function newPage(scenario: AccountScenario, rootPrefix = ''): Promise<string> {
  const model = modelOf(scenario)
  const body = stripVueMarkers(await renderToString(createSSRApp(AccountPage, { model, rootPrefix })))
  const { head, bodyOpen } = accountPageHead(model, rootPrefix)
  return shopDocument(head, bodyOpen, body)
}

// The forms carry the moment the page was made (formStamp): one fixed clock for both renderers.
beforeAll(() => { vi.useFakeTimers({ toFake: ['Date'] }); vi.setSystemTime(new Date('2026-12-17T12:00:00Z')) })
afterAll(() => { vi.useRealTimers() })

describe('Account pages in Vue equal the old pages', () => {
  it.each(Object.entries(accountScenarios()))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })

  it('every page is noindex and never has a canonical address', async () => {
    for (const scenario of Object.values(accountScenarios())) {
      const html = await newPage(scenario)
      expect(html).toContain('<meta name="robots" content="noindex, follow">')
      expect(html).not.toContain('rel="canonical"')
    }
  })

  it('the /test/ address only adds one step to the relative root', async () => {
    const html = await newPage(scenarioOf('account consumer'), '../')
    expect(html).toContain('href="../../bestellingen/"')
    expect(html).toContain('action="../../uitloggen/"')
  })

  it('a customer gets no buttons into the app (TAK-0170), staff keep planner and profile', async () => {
    const customer = await newPage(scenarioOf('account consumer'))
    expect(customer).not.toMatch(/app\/(beregening|portaal|profiel)\//)
    // Customers have Mijn profiel in the shop itself (TAK-0172).
    expect(customer).toContain('<a class="button secondary" href="profiel/">Mijn profiel</a>')
    const staff = await newPage(scenarioOf('account no email, staff, nothing on'))
    expect(staff).toContain('href="../app/beregening/"')
    expect(staff).toContain('href="../app/profiel/"')
    expect(staff).not.toContain('app/portaal/')
    expect(staff).not.toContain('href="profiel/"')
  })

  it('a link field is escaped, never raw HTML', async () => {
    const html = await newPage(scenarioOf('reset with API link'))
    expect(html).toContain('value="tok&quot;en"')
  })
})

describe('Form answers drawn by Laravel (TAK-0176) equal the old page bodies', () => {
  /**
   * The Vue body of a form answer, whitespace between tags removed.
   * @param page The page part Laravel passes.
   * @returns The HTML.
   */
  async function answerOf(page: { kind: 'not-found' | 'no-order-access'; home: string } | { kind: 'check-mail'; email: string; home: string }): Promise<string> {
    return stripVueMarkers(await renderToString(createSSRApp(AccountFormAnswer, { page }))).replace(/>\s+</g, '><')
  }

  it('not found equals notFoundPage', async () => {
    const old = (rendererOf(Pages as unknown as Record<string, Renderer>, 'notFoundPage')('../../../../', GROUPS)).replace(/>\s+</g, '><')
    expect(old).toContain(await answerOf({ kind: 'not-found', home: '../../../../' }))
  })

  it('an order without access equals guestNoAccessPage', async () => {
    const old = rendererOf(OrderPages, 'guestNoAccessPage')(GROUPS).replace(/>\s+</g, '><')
    expect(old).toContain(await answerOf({ kind: 'no-order-access', home: '../../' }))
  })

  it('the planner sign-up awaiting confirmation equals checkMailPage (TAK-0181)', async () => {
    const old = rendererOf(AccountPages, 'checkMailPage')({ email: 'jan&co@tuin.example' }, GROUPS).replace(/>\s+</g, '><').replace(/\n/g, '')
    expect(old).toContain((await answerOf({ kind: 'check-mail', email: 'jan&co@tuin.example', home: '../' })).replace(/\n/g, ''))
  })
})
