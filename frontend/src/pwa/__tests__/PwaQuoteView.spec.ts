import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn, stubFetch } from '@/__tests__/fake-api'

import { pwaActions } from '../in-pwa'
import { pwaRoutes } from '../router'
import PwaQuoteView from '../views/PwaQuoteView.vue'

/** The kind of a Snelle offerte (Melding: TAK-0360): hours only on Installatie, and the kind decides the prices. */
const CUSTOMER = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
const ARTICLE = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const customer = {
  id: CUSTOMER, name: 'Jan Tuin', company_name: null, contact: null, email: null, phone: null, address: null, payment_days: null, language: null, vat_number: null, vat_valid: false,
}
const settings = {
  number_prefix: 'O', valid_days: 30, hourly_rate_cents: 6500, hourly_cost_cents: null, min_margin_bp: null, markup_bp: 0, vat_rate: 21, call_out_cents: 0,
  intro: null, terms: null, mail_subject: null, mail_text: null, deposit_invoice: true, title: 'Offerte', trade_title: 'Offerte', trade_intro: null, trade_terms: null,
  trade_mail_subject: null, trade_mail_text: null, terms_line: null, trade_terms_line: null, departure_address: '', km_rate_cents: null, travel_rate_cents: null, day_hours_hundredths: 800, installers_per_van: 2,
  default_installers: 1, travel_in_day: false, helpers: [],
}
const hit = { id: ARTICLE, code: 'RB1804', name: 'Pop-up 1804', unit: 'st', unit_price_cents: 1000, vat_rate: 21 }

interface Draft { kind: string; lines: { section: string; unit_price_cents: number }[] }

async function mountQuote(quoteKind: 'handel' | 'installatie'): Promise<{ wrapper: VueWrapper; previews: Draft[]; calls: string[] }> {
  const previews: Draft[] = []
  const calls = stubFetch({
    'GET /api/quotes/settings': [200, settings],
    'GET /api/quotes/customers?q=Jan%20Tuin': [200, { data: [{ ...customer, quote_kind: quoteKind }] }],
    [`GET /api/quotes/articles?q=RB1804&customer_id=${CUSTOMER}&kind=handel`]: [200, { data: [hit] }],
    'POST /api/quotes/article-facts': [200, { data: [{ ...hit, unit_price_cents: 1200, minutes_hundredths: null, category: null }] }],
    'POST /api/quotes/preview': [422, { message: 'Niet nodig.' }],
  })
  const inner = globalThis.fetch
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    if (typeof init?.body === 'string' && JSON.stringify(input).includes('/preview')) previews.push(JSON.parse(init.body) as Draft)
    return inner(input, init)
  })
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push(`/offerte?klant=${CUSTOMER}&naam=Jan%20Tuin`)
  await router.isReady()
  const wrapper = mount(PwaQuoteView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, previews, calls }
}

async function pause(): Promise<void> {
  await vi.advanceTimersByTimeAsync(350)
  await flushPromises()
}

const kindOf = (wrapper: VueWrapper): string => wrapper.get<HTMLSelectElement>('select').element.value

describe('Snelle offerte', () => {
  beforeEach(async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    await signIn()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    localStorage.clear()
    document.body.innerHTML = ''
    pwaActions.value = []
  })

  it('takes the kind of the customer and sends hours on an Installatie quote', async () => {
    const { wrapper, previews } = await mountQuote('installatie')
    expect(kindOf(wrapper)).toBe('installatie')
    await wrapper.get('.pwa-hours input').setValue('2')
    await wrapper.get('.pwa-hours').trigger('submit')
    await pause()
    expect(previews[previews.length - 1]).toMatchObject({ kind: 'installatie', lines: [{ section: 'arbeid', unit_price_cents: 6500 }] })
  })

  it('offers no hours on Handel, and switching the kind updates the prices and drops the hours', async () => {
    const { wrapper, previews } = await mountQuote('handel')
    expect(kindOf(wrapper)).toBe('handel')
    expect(wrapper.find('.pwa-hours').exists()).toBe(false)
    await wrapper.get('input[placeholder="Code of naam"]').setValue('RB1804')
    await pause()
    await wrapper.findAll('button').find((button) => button.text().includes('Pop-up 1804'))?.trigger('click')
    await pause()
    expect(previews[previews.length - 1]).toMatchObject({ kind: 'handel', lines: [{ unit_price_cents: 1000, price_manual: false }] })

    await wrapper.get('select').setValue('installatie')
    await flushPromises()
    await wrapper.get('.pwa-hours input').setValue('1')
    await wrapper.get('.pwa-hours').trigger('submit')
    await pause()
    expect(previews[previews.length - 1]).toMatchObject({ kind: 'installatie', lines: [{ unit_price_cents: 1200 }, { section: 'arbeid' }] })

    await wrapper.get('select').setValue('handel')
    await pause()
    expect(previews[previews.length - 1]?.lines).toHaveLength(1)
  })

  it('gives an article that was searched before the customer was chosen the price of that customer', async () => {
    const { wrapper, previews } = await mountQuote('handel')
    const inner = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      const url = typeof input === 'string' ? input : ''
      if (url.startsWith('/api/quotes/articles?q=RB1804&kind=')) return Promise.resolve(new Response(JSON.stringify({ data: [{ ...hit, unit_price_cents: 5000 }] }), { status: 200 }))
      return inner(input, init)
    })
    // Without a customer first.
    await wrapper.findAll('button').find((button) => button.text() === 'Wijzigen')?.trigger('click')
    await wrapper.get('input[placeholder="Code of naam"]').setValue('RB1804')
    await pause()
    expect(wrapper.text()).toContain('50,00')
    await wrapper.get('input[type="search"]').setValue('Jan Tuin')
    await pause()
    await wrapper.findAll('button').find((button) => button.text().includes('Jan Tuin'))?.trigger('click')
    await pause()
    await wrapper.findAll('button').find((button) => button.text().includes('Pop-up 1804'))?.trigger('click')
    await pause()
    expect(previews[previews.length - 1]).toMatchObject({ lines: [{ unit_price_cents: 1000 }] })
  })

  it('keeps the last good number and says so while an hour rate or quantity cannot be read', async () => {
    const { wrapper, previews, calls } = await mountQuote('installatie')
    await wrapper.get('.pwa-hours input').setValue('2,5')
    await wrapper.get('.pwa-hours').trigger('submit')
    await pause()
    const quantity = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '2,5')
    await quantity?.setValue('veel')
    await quantity?.trigger('change')
    await pause()
    expect(quantity?.attributes('aria-invalid')).toBe('true')
    pwaActions.value.find((action) => action.label === 'Concept opslaan')?.run?.()
    await flushPromises()
    expect(calls).not.toContain('POST /api/quotes')
    expect(previews[previews.length - 1]?.lines).toHaveLength(1)
  })

  it('saves the changed quantity, and a retry after a lost answer has the same key (TAK-0547)', async () => {
    const { wrapper } = await mountQuote('handel')
    await wrapper.get('input[placeholder="Code of naam"]').setValue('RB1804')
    await pause()
    await wrapper.findAll('button').find((button) => button.text().includes('Pop-up 1804'))?.trigger('click')
    const quantity = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '1')
    await quantity?.setValue('25')
    await quantity?.trigger('change')
    await pause()
    const inner = globalThis.fetch
    const saved: { body: unknown; key: string | undefined }[] = []
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (input !== '/api/quotes' || typeof init?.body !== 'string') return inner(input, init)
      saved.push({ body: JSON.parse(init.body), key: (init.headers as Record<string, string>)['Idempotency-Key'] })
      return Promise.reject(new TypeError('Failed to fetch'))
    })
    for (let attempt = 0; attempt < 2; attempt++) {
      pwaActions.value.find((action) => action.label === 'Concept opslaan')?.run?.()
      await flushPromises()
    }
    expect(saved).toHaveLength(2)
    expect(saved[0]?.body).toMatchObject({ customer_id: CUSTOMER, lines: [{ article_id: ARTICLE, quantity: '25' }] })
    expect(saved[0]?.key).toMatch(/^[0-9a-f-]{36}$/)
    expect(saved[1]?.key).toBe(saved[0]?.key)
  })

  it('does not save prices of the other kind when they could not be updated', async () => {
    const { wrapper, calls } = await mountQuote('handel')
    await wrapper.get('input[placeholder="Code of naam"]').setValue('RB1804')
    await pause()
    await wrapper.findAll('button').find((button) => button.text().includes('Pop-up 1804'))?.trigger('click')
    const inner = globalThis.fetch
    let reachable = false
    const saved: Draft[] = []
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      const url = typeof input === 'string' ? input : ''
      if (url.endsWith('/article-facts') && !reachable) return Promise.reject(new TypeError('Failed to fetch'))
      if (url === '/api/quotes' && typeof init?.body === 'string') saved.push(JSON.parse(init.body) as Draft)
      return inner(input, init)
    })
    const save = async (): Promise<void> => {
      pwaActions.value.find((action) => action.label === 'Concept opslaan')?.run?.()
      await flushPromises()
    }
    await wrapper.get('select').setValue('installatie')
    await flushPromises()
    await save()
    expect(saved).toHaveLength(0)
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)

    reachable = true
    await save()
    expect(saved).toMatchObject([{ kind: 'installatie', lines: [{ unit_price_cents: 1200 }] }])
    expect(calls).toContain('POST /api/quotes')
  })
})
