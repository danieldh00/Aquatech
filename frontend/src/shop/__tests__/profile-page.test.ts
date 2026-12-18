// Mijn profiel of a webshop customer (Melding: TAK-0172): the page part comes from Laravel (ProfilePageController), the
// layout from a storefront view model. Proves the forms, the notices and the confirm page draw what the controller
// expects (field names, action, escaping), with the shared account classes of the shop.
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import AccountPage from '../pages/AccountPage.vue'
import { accountPageHead } from '../pages/account-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { AccountPageContent, AccountPageModel } from '../model'
import { GROUPS } from './account-fixtures'

const require = createRequire(import.meta.url)
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
const Models = require(`${WEBSHOP}storefront-vue-account-model.js`) as Record<string, (input: unknown) => AccountPageModel>
const { DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as { DEFAULT_SITE: Record<string, unknown> }

/**
 * The model as Laravel builds it: the layout of e-mail-bevestigen/ with the page part, root and title of the profile.
 * @param page The page part.
 * @param root Relative path to the shop root.
 * @returns The model.
 */
function modelWith(page: AccountPageContent, root = '../../'): AccountPageModel {
  const build = Models.verifyModel
  if (!build) throw new Error('verifyModel is missing')
  const layout = build({ link: null, content: { site: DEFAULT_SITE, pages: [] }, shop: {}, groups: GROUPS, plannerOn: false })
  const model = JSON.parse(JSON.stringify(layout)) as AccountPageModel
  return { ...model, head: { ...model.head, title: 'Mijn profiel – Aquatechshop.nl' }, root, scripts: { page: '' }, page }
}

/**
 * The page rendered by Vue.
 * @param model The model.
 * @returns The HTML.
 */
async function render(model: AccountPageModel): Promise<string> {
  const body = stripVueMarkers(await renderToString(createSSRApp(AccountPage, { model, rootPrefix: '' })))
  const { head, bodyOpen } = accountPageHead(model, '')
  return shopDocument(head, bodyOpen, body)
}

const PROFILE: Extract<AccountPageContent, { kind: 'profile' }> = { kind: 'profile', notice: '', form: '', error: '', name: 'Jan "de" Tuin', phone: '06 1234', email: 'jan@example.nl', newEmail: '', emailVerified: true }

describe('Mijn profiel', () => {
  it('draws three forms that post to the page itself, with the field names the controller reads', async () => {
    const html = await render(modelWith(PROFILE))
    expect(html.match(/<form method="post" action=".\/" class="account-form">/g)).toHaveLength(3)
    for (const action of ['gegevens', 'e-mail', 'wachtwoord']) expect(html).toContain(`name="actie" value="${action}"`)
    for (const field of ['naam', 'telefoon', 'email', 'huidig_wachtwoord', 'wachtwoord', 'wachtwoord2']) expect(html).toContain(`name="${field}"`)
    expect(html).toContain('value="Jan &quot;de&quot; Tuin"')
    expect(html).toContain('<strong>jan@example.nl</strong>.')
    expect(html).toContain('href="../../account/"')
    expect(html).toContain('<meta name="robots" content="noindex, follow">')
    expect(html).not.toContain('rel="canonical"')
    expect(html).not.toContain('account-link.js')
    expect(html).not.toContain('role="alert"')
  })

  it('shows a notice, and an error only above the form it belongs to', async () => {
    const html = await render(modelWith({ ...PROFILE, notice: 'Je gegevens zijn opgeslagen.', form: 'wachtwoord', error: 'Je huidige wachtwoord klopt niet.', emailVerified: false }))
    expect(html).toContain('<p class="form-info" role="status">Je gegevens zijn opgeslagen.</p>')
    expect(html.match(/role="alert"/g)).toHaveLength(1)
    expect(html.indexOf('Je huidige wachtwoord klopt niet.')).toBeGreaterThan(html.indexOf('<h2>Wachtwoord</h2>'))
    expect(html).toContain('(nog niet bevestigd)')
  })

  it('the confirm page posts the link fields once the button is pressed, and explains a dead link', async () => {
    const link = [{ name: 'id', value: 'u1' }, { name: 'email', value: 'nieuw@example.nl' }, { name: 'exp', value: '1' }, { name: 'sig', value: 'a"b' }]
    const confirm = await render(modelWith({ kind: 'email-change', state: 'confirm', email: 'nieuw@example.nl', link }, '../../../'))
    expect(confirm).toContain('<form method="post" action="./" class="account-form">')
    expect(confirm).toContain('value="a&quot;b"')
    expect(confirm).toContain('href="../../../account/profiel/"')
    const invalid = await render(modelWith({ kind: 'email-change', state: 'invalid', email: '', link: [] }, '../../../'))
    expect(invalid).not.toContain('<form method="post" action="./"')
    expect(invalid).toContain('Deze link werkt niet meer.')
  })
})
