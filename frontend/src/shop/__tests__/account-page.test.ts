// Proves that the Vue account pages draw exactly the same documents as the old account renderers in the Node storefront
// (ADR 0154, Melding: TAK-0168): the same inputs go through the old renderer and through the view model, and both
// documents are compared as normalized DOM; the view model carries every decision the old page makes.
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest'
import { golden } from './golden'
import AccountFormAnswer from '../components/account/AccountFormAnswer.vue'
import AccountPage from '../pages/AccountPage.vue'
import { accountPageHead } from '../pages/account-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { AccountPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { accountScenarios, GROUPS, type AccountScenario } from './account-fixtures'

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

const oldPage = golden<[AccountScenario], string>('account-page', 'oldPage')
const modelOf = golden<[AccountScenario], AccountPageModel>('account-page', 'modelOf')

describe('Account pages in Vue equal the old pages', () => {
  it.each(Object.entries(accountScenarios()))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })

  it('names the e-mail address once when it is the user name too (Melding: TAK-0425)', async () => {
    const page = { ...modelOf(scenarioOf('account consumer')) }
    const html = async (username: string) => {
      const model = { ...page, page: { ...page.page, username, email: 'jan@example.nl' } } as AccountPageModel
      return stripVueMarkers(await renderToString(createSSRApp(AccountPage, { model, rootPrefix: '' })))
    }
    expect(await html('jan@example.nl')).toContain('(jan@example.nl).')
    expect(await html('jan')).toContain('(jan, jan@example.nl).')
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
    const old = golden<unknown[], string>('account-page', 'notFoundPage')('../../../../', GROUPS).replace(/>\s+</g, '><')
    expect(old).toContain(await answerOf({ kind: 'not-found', home: '../../../../' }))
  })

  it('an order without access equals guestNoAccessPage', async () => {
    const old = golden<unknown[], string>('account-page', 'guestNoAccessPage')(GROUPS).replace(/>\s+</g, '><')
    expect(old).toContain(await answerOf({ kind: 'no-order-access', home: '../../' }))
  })

  it('the planner sign-up awaiting confirmation equals checkMailPage (TAK-0181)', async () => {
    const old = golden<unknown[], string>('account-page', 'checkMailPage')({ email: 'jan&co@tuin.example' }, GROUPS).replace(/>\s+</g, '><').replace(/\n/g, '')
    expect(old).toContain((await answerOf({ kind: 'check-mail', email: 'jan&co@tuin.example', home: '../' })).replace(/\n/g, ''))
  })
})
