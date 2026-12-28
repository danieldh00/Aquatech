import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { promoLabel } from '@/api/articleTerms'
import { stubFetch } from '@/__tests__/fake-api'

import ArticleShopTerms from '../ArticleShopTerms.vue'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const terms = (extra: Record<string, unknown> = {}) => ({
  article_id: articleId,
  published: false,
  promo: null,
  pack_size: 1,
  min_qty: 1,
  price_tiers: [{ min_qty: 10, discount_bp: 500 }],
  ...extra,
})

describe('ArticleShopTerms', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('saves a lowering of 20% with an end date and sends the price tiers', async () => {
    const saved = terms({ published: true, promo: { kind: 'pct', value: -2000, from: null, until: '2026-07-31', status: 'actief' } })
    const calls = stubFetch({
      [`GET /api/webshop/articles/${articleId}/terms`]: [200, terms()],
      [`PUT /api/webshop/articles/${articleId}/terms`]: [200, saved],
    })
    const bodies: unknown[] = []
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
      return realFetch(input, init)
    })
    const wrapper = mount(ArticleShopTerms, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    await wrapper.get('input[type="checkbox"]').setValue(true)
    const inputs = wrapper.findAll('input:not([type="checkbox"])')
    await inputs[0]?.setValue('  Hunter ')
    await inputs[1]?.setValue('Sproeier voor de tuin')
    await inputs[2]?.setValue('Beregen je gazon')
    await inputs[3]?.setValue('presflo, drukschakelaar')
    await inputs[8]?.setValue('20')
    await inputs[10]?.setValue('2026-07-31')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT /api/webshop/articles/${articleId}/terms`)
    expect(bodies[0]).toEqual({
      published: true,
      brand: 'Hunter',
      seo_title: 'Sproeier voor de tuin',
      seo_description: 'Beregen je gazon',
      keywords: 'presflo, drukschakelaar',
      promo: { kind: 'pct', value: -2000, from: null, until: '2026-07-31' },
      pack_size: 1,
      min_qty: 1,
      price_tiers: [{ min_qty: 10, discount_bp: 500 }],
    })
    expect(wrapper.text()).toContain('actief')
    expect(wrapper.text()).toContain('De webshopinstellingen zijn opgeslagen.')
  })

  it('adds, changes and removes wholesale tiers and refuses bad input', async () => {
    const saved = terms({ price_tiers: [{ min_qty: 10, discount_bp: 750 }, { min_qty: 50, discount_bp: 1500 }] })
    stubFetch({
      [`GET /api/webshop/articles/${articleId}/terms`]: [200, terms({ price_tiers: [{ min_qty: 10, discount_bp: 500 }, { min_qty: 20, discount_bp: 600 }] })],
      [`PUT /api/webshop/articles/${articleId}/terms`]: [200, saved],
    })
    const bodies: { price_tiers: unknown }[] = []
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body) as { price_tiers: unknown })
      return realFetch(input, init)
    })
    const wrapper = mount(ArticleShopTerms, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    const tierInputs = () => wrapper.findAll('.tier input')
    expect(tierInputs().map((input) => (input.element as HTMLInputElement).value)).toEqual(['10', '5', '20', '6'])
    // Duplicate quantity is refused without a request.
    await tierInputs()[2]?.setValue('10')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('dit aantal komt twee keer voor')
    expect(bodies).toHaveLength(0)
    // Too high a discount is refused.
    await tierInputs()[2]?.setValue('20')
    await tierInputs()[3]?.setValue('95')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('hoogstens 90%')
    // Change one, replace the other, then save.
    await tierInputs()[1]?.setValue('7,5')
    await tierInputs()[2]?.setValue('50')
    await tierInputs()[3]?.setValue('15')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]?.price_tiers).toEqual([{ min_qty: 10, discount_bp: 750 }, { min_qty: 50, discount_bp: 1500 }])
    // Remove a row and add an empty one.
    await wrapper.findAll('.tier button')[0]?.trigger('click')
    expect(wrapper.findAll('.tier')).toHaveLength(1)
    await wrapper.findAll('button').find((button) => button.text() === 'Staffel toevoegen')?.trigger('click')
    expect(wrapper.findAll('.tier')).toHaveLength(2)
  })

  it('refuses an unreadable value and clears the promo', async () => {
    const calls = stubFetch({
      [`GET /api/webshop/articles/${articleId}/terms`]: [200, terms({ promo: { kind: 'amount', value: 250, from: '2026-08-01', until: null, status: 'gepland' } })],
    })
    const wrapper = mount(ArticleShopTerms, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    const value = wrapper.findAll('input:not([type="checkbox"])')[8]
    expect((value?.element as HTMLInputElement).value).toBe('2,50')
    expect((wrapper.findAll('select')[0]?.element as HTMLSelectElement).value).toBe('omhoog')
    await value?.setValue('abc')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Vul een getal groter dan 0 in')
    expect(calls.filter((call) => call.startsWith('PUT'))).toHaveLength(0)
    await wrapper.findAll('button').find((button) => button.text() === 'Aanpassing weghalen')?.trigger('click')
    expect((wrapper.findAll('input:not([type="checkbox"])')[8]?.element as HTMLInputElement).value).toBe('')
  })

  it('shows the brand and search texts the server sent', async () => {
    stubFetch({ [`GET /api/webshop/articles/${articleId}/terms`]: [200, terms({ brand: 'Rain Bird', seo_title: 'Titel', seo_description: 'Tekst' })] })
    const wrapper = mount(ArticleShopTerms, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    const fields = wrapper.findAll('input:not([type="checkbox"])').map((input) => (input.element as HTMLInputElement).value)
    expect(fields.slice(0, 3)).toEqual(['Rain Bird', 'Titel', 'Tekst'])
  })

  it('shows the suggestions at once and takes over one proposal of the AI at a time (TAK-0463)', async () => {
    const calls = stubFetch({
      [`GET /api/webshop/articles/${articleId}/terms`]: [200, terms({ brand: 'Hunter', seo_title: '', seo_description: 'Eigen zin.', keywords: 'sproeier' })],
      [`POST /api/webshop/articles/${articleId}/seo-suggestion`]: [200, { keywords: 'sproeier, sprinkler', added: ['sprinkler'], seo_title: 'Nieuwe titel', seo_description: 'Nieuwe zin.', brand: 'Hunter', product_text: 'Een producttekst.' }],
      [`PUT /api/webshop/articles/${articleId}/terms`]: [200, terms({ brand: 'Hunter', seo_title: 'Nieuwe titel', seo_description: 'Eigen zin.', keywords: 'sproeier, sprinkler' })],
    })
    const wrapper = mount(ArticleShopTerms, { props: { articleId, name: 'Sproeier', description: '', hasImage: true }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Vul een titel voor zoekmachines in')
    expect(wrapper.text()).toContain('3 SEO-suggesties')
    expect(calls.filter((call) => call.startsWith('POST'))).toHaveLength(0)
    const values = () => wrapper.findAll('input:not([type="checkbox"])').slice(0, 4).map((input) => (input.element as HTMLInputElement).value)
    const before = ['Hunter', '', 'Eigen zin.', 'sproeier']
    await wrapper.findAll('button').find((button) => button.text() === 'Voorstel van AI')?.trigger('click')
    await flushPromises()
    expect(values()).toEqual(before)
    // The brand is the same, so there is nothing to take over.
    expect(wrapper.find('[aria-label="Merk overnemen"]').exists()).toBe(false)
    await wrapper.get('[aria-label="Titel overnemen"]').trigger('click')
    expect(values()).toEqual(['Hunter', 'Nieuwe titel', 'Eigen zin.', 'sproeier'])
    await wrapper.get('[aria-label="Zoekwoorden overnemen"]').trigger('click')
    expect(values()).toEqual(['Hunter', 'Nieuwe titel', 'Eigen zin.', 'sproeier, sprinkler'])
    await wrapper.get('[aria-label="Producttekst overnemen"]').trigger('click')
    expect(wrapper.emitted('text')).toEqual([['Een producttekst.']])
    expect(calls.filter((call) => call.startsWith('PUT'))).toHaveLength(0)
    expect(wrapper.text()).toContain('Overgenomen. Nog niet opgeslagen.')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    // Saved now, so the note is gone; the product text belongs to another card.
    expect(wrapper.text()).not.toContain('Overgenomen. Nog niet opgeslagen.')
    expect(wrapper.text()).toContain('Overgenomen in "Webshoptekst en weergave".')
  })

  it('shows a main product only the part for search engines and keeps its other terms', async () => {
    stubFetch({
      [`GET /api/webshop/articles/${articleId}/terms`]: [200, terms()],
      [`PUT /api/webshop/articles/${articleId}/terms`]: [200, terms({ seo_title: 'Slang' })],
    })
    const wrapper = mount(ArticleShopTerms, { props: { articleId, isGroup: true, name: 'Slang' }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.findAll('input')).toHaveLength(4)
    expect(wrapper.text()).not.toContain('Tijdelijke prijsaanpassing')
    await wrapper.findAll('input')[1]?.setValue('Slang')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('De webshopinstellingen zijn opgeslagen.')
  })

  it('labels the promo for the list', () => {
    expect(promoLabel({ lowered: true, status: 'actief' })).toBe('Actie actief')
    expect(promoLabel({ lowered: false, status: 'gepland' })).toBe('Aanpassing gepland')
    expect(promoLabel({ lowered: true, status: 'verlopen' })).toBe('')
    expect(promoLabel(null)).toBe('')
  })
})
