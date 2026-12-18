// Proves that the Vue planner sign-up page draws exactly the same document as plannerPage() in the Node storefront
// (ADR 0154, Melding: TAK-0179): the same inputs go through the old renderer and through the view model (plannerModel),
// and both documents are compared as normalized DOM.
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest'
import { golden } from './golden'
import AccountPage from '../pages/AccountPage.vue'
import { accountPageHead } from '../pages/account-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { AccountPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { CONSUMER } from './product-fixtures'

const CAPTCHA = { ...CONSUMER, captcha: 'site-key', analytics: 'G-ABCDEF12', clarity: 'abc123' }

/** The states of the page: empty, after an error with the values filled in, with captcha and analytics. */
const SCENARIOS: Record<string, { state: Record<string, unknown>; shop: Record<string, unknown> }> = {
  'empty': { state: {}, shop: CONSUMER },
  'error with values': { state: { error: 'Dit e-mailadres heeft al een <account>.', displayName: 'Jan "de" Vries', email: 'jan@example.nl' }, shop: CONSUMER },
  'captcha and analytics': { state: {}, shop: CAPTCHA },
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
  const model = modelOf({ state, shop })
  const body = stripVueMarkers(await renderToString(createSSRApp(AccountPage, { model, rootPrefix })))
  const { head, bodyOpen } = accountPageHead(model, rootPrefix)
  return shopDocument(head, bodyOpen, body)
}

// The form carries the moment the page was made (formStamp): one fixed clock for both renderers.
beforeAll(() => { vi.useFakeTimers({ toFake: ['Date'] }); vi.setSystemTime(new Date('2026-12-17T12:00:00Z')) })
afterAll(() => { vi.useRealTimers() })

const oldPage = golden<[{ state: Record<string, unknown>; shop: Record<string, unknown> }], string>('planner-page', 'oldPage')
const modelOf = golden<[{ state: Record<string, unknown>; shop: Record<string, unknown> }], AccountPageModel>('planner-page', 'modelOf')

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
