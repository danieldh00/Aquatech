import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch } from '@/__tests__/fake-api'

import WebsitecijfersView from '../WebsitecijfersView.vue'

const url = 'GET /api/site-figures'
const period = (visits: number) => ({
  from: '04-12-2026', until: '31-12-2026', since: '29-12-2026', now: { requests: 3, visits, views: 90 }, before: { requests: 1, visits: null, views: null },
  bars: [{ from: '30-12', until: '30-12', requests: 1, visits: null }, { from: '31-12', until: '31-12', requests: 2, visits }],
  pages: [{ path: '/beregening/nunspeet', views: 12, visits: 8 }], sources: [{ label: 'Google', visits: 30, requests: 2 }], contact: { phone: 4, whatsapp: 1 },
})
const found = { clicks: 5, impressions: 200, position: 8.4 }
const figures = {
  here: false,
  visits: { sent_at: new Date().toISOString(), figures: { 7: period(11), 28: period(1240), 91: period(91), 364: period(364) } },
  search: { sent_at: new Date().toISOString(), figures: { from: '01-12-2026', until: '28-12-2026', now: found, before: { clicks: 0, impressions: 0, position: 0 }, queries: [{ name: 'beregening nunspeet', ...found }], pages: [{ name: '/beregening/nunspeet', ...found }] } },
}

async function open() {
  const wrapper = mount(WebsitecijfersView)
  await flushPromises()
  return wrapper
}

describe('websitecijfers', () => {
  beforeEach(() => signIn())
  afterEach(() => { vi.unstubAllGlobals() })

  it('shows the figures of four weeks and of another period', async () => {
    stubFetch({ [url]: [200, figures] })
    const wrapper = await open()
    expect(wrapper.text()).toContain('1.240')
    expect(wrapper.text()).toContain('Aanvragen · 1 in de periode ervoor')
    expect(wrapper.text()).toContain('Niet geteld')
    expect(wrapper.text()).toContain('2,5%')
    expect(wrapper.text()).toContain('beregening nunspeet')
    expect(wrapper.get('a[href="https://aquatechservice.nl/beregening/nunspeet"]').attributes('rel')).toBe('noopener')
    expect(wrapper.text()).not.toContain('al een tijd geen nieuwe cijfers')
    await wrapper.get('#websitecijfers-periode').setValue('7')
    expect(wrapper.text()).not.toContain('1.240')
  })

  it('says when nothing came in yet, when Google is missing and when the figures are old', async () => {
    stubFetch({ [url]: [200, { here: false, visits: null, search: null }] })
    expect((await open()).text()).toContain('nog geen cijfers gestuurd')
    stubFetch({ [url]: [200, { here: false, visits: { ...figures.visits, sent_at: '2026-01-01T10:00:00Z' }, search: null }] })
    const old = await open()
    expect(old.text()).toContain('al een tijd geen nieuwe cijfers')
    expect(old.text()).toContain('nog geen cijfers van Google')
  })

  it('has a tab for Google and for Clarity when this Hub shows the website', async () => {
    const own = { ...period(40), rate: 0.05, clicks: { since: null, now: { phone: 0, whatsapp: 0 }, before: null, bars: [] }, cookies: { since: '30-12-2026', now: { shown: 10, agreed: 4, refused: 2 }, before: null, bars: [] } }
    const clarity = { sessions: 20, scroll: 0.5, seconds: 65, dead_clicks: 5, rage_clicks: 0, quick_backs: 0, errors: 0 }
    const rows = Array.from({ length: 16 }, (_, index) => ({ name: `zoek ${String(index)}`, clicks: 1, impressions: 20, position: index + 3, page: index === 1 ? '/contact' : null }))
    stubFetch({
      [url]: [200, { here: true, visits: { ...figures.visits, figures: { 7: own, 28: own, 91: own, 364: own } }, search: null }],
      'GET /api/website/figures/google': [200, {
        site: 'sc-domain:aquatechservice.nl', checked: null, error: null, pages: [{ key: '/contact', label: 'Contact', kind: 'paginas', id: 'een', index: { indexed: false, state: 'Onbekend bij Google', crawled: null } }],
        report: { from: '01-12-2026', until: '28-12-2026', now: found, before: found, queries: rows, pages: [], sitemaps: [], area: null, outside: [] },
      }],
      'GET /api/website/figures/clarity?days=28': [200, { connected: true, error: null, url: 'https://clarity.microsoft.com/projects', since: '29-12-2026', site: { path: '*', ...clarity }, pages: [{ path: '', ...clarity }] }],
    })
    const wrapper = mount(WebsitecijfersView, { global: { stubs: { RouterLink: RouterLinkStub } } })
    const tab = async (name: string) => {
      await wrapper.findAll('[role="tab"]').find((button) => button.text() === name)?.trigger('click')
      await vi.dynamicImportSettled()
      await flushPromises()
    }
    await flushPromises()
    expect(wrapper.text()).toContain('5,0%')
    expect(wrapper.text()).toContain('40,0%')
    expect(wrapper.text()).toContain('Nog geen klik geteld')
    expect(wrapper.text()).not.toContain('nog geen cijfers van Google')

    await tab('Google')
    expect(wrapper.text()).toContain('0 van 1 pagina\'s staan in Google')
    expect(wrapper.text()).toContain('Onbekend bij Google')
    expect(wrapper.text()).not.toContain('zoek 15')
    await wrapper.findAll('button').find((button) => button.text() === 'Alle 16 tonen')?.trigger('click')
    expect(wrapper.text()).toContain('zoek 15')
    expect(wrapper.findAllComponents(RouterLinkStub).map((link) => link.props('to') as unknown)).toContainEqual({ path: '/website/paginas/een', query: { zoekopdracht: 'zoek 1' } })

    await tab('Clarity')
    expect(wrapper.text()).toContain('1:05')
    expect(wrapper.text()).toContain('25,0% van de bezoeken')
    expect(wrapper.text()).toContain('Overige adressen')
  })
})
