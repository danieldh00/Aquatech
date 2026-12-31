import { flushPromises, mount } from '@vue/test-utils'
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
    stubFetch({ [url]: [200, { visits: null, search: null }] })
    expect((await open()).text()).toContain('nog geen cijfers gestuurd')
    stubFetch({ [url]: [200, { visits: { ...figures.visits, sent_at: '2026-01-01T10:00:00Z' }, search: null }] })
    const old = await open()
    expect(old.text()).toContain('al een tijd geen nieuwe cijfers')
    expect(old.text()).toContain('nog geen cijfers van Google')
  })
})
