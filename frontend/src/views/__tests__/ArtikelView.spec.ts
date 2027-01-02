import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, signIn, stubFetch, type Routes } from '@/__tests__/fake-api'
import { cataloguePreload } from '@/api/articles'
import { askConfirm as askConfirmDialog } from '@/components/ui/ask-confirm'
import { refreshSession, resetSessionForTests } from '@/session'

import ArticleShipping from '@/components/articles/ArticleShipping.vue'
import ArticleStockHead from '@/components/articles/ArticleStockHead.vue'

import ArtikelView from '../ArtikelView.vue'

vi.mock('@/components/ui/ask-confirm', () => ({ askConfirm: vi.fn(() => Promise.resolve(true)) }))
const askConfirm = vi.mocked(askConfirmDialog)

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const groupId = '0193a1c2-7d4e-7f00-8a00-0000000000a2'
const categoryId = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000000d1'

const catalogue = {
  categories: [{ id: categoryId, parent_id: null, level: 2, name: 'Sproeiers', sort: 1, price_factor: null, archived: false, article_count: 1 }],
  brands: [],
  kinds: [],
  units: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000e1', name: 'stuk' }],
  suppliers: [{ id: supplierId, name: 'Hunter', archived: false }],
  vat_rates: [21, 9, 0],
  kpis: { articles: 2, article_groups: 1, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: '1.8000', rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

function article(overrides: Record<string, unknown> = {}) {
  return {
    id: articleId,
    code: 'UD.KBI.20.12',
    name: 'Koppeling 20 mm',
    unit: 'stuk',
    ean: null,
    category_id: categoryId,
    sub_group_id: null,
    is_group: false,
    group_id: null,
    sub_items_count: 0,
    cost_price_cents: 100,
    sale_price_cents: 250,
    price_mode: 'vast',
    archived: false,
    description: null,
    notes: null,
    main_group_id: null,
    options: null,
    sub_values: {},
    vat_rate: 21,
    revenue_group: null,
    business_price_cents: null,
    price_factor: null,
    weight_grams: null,
    unit_content: null,
    stock_managed: true, stock_display: 'auto', stock_display_days: null,
    specifications: null,
    price: { factor: '1.8000', source: 'standaard', factor_price_cents: 180, margin_pct: 60 },
    group: null,
    aliases: [],
    suppliers: [],
    packagings: [],
    stock_split: [],
    stock_loose: null,
    sub_items: [],
    ...overrides,
  }
}

const groupArticle = article({
  id: groupId,
  code: 'UD.KBI',
  name: 'Koppelingen',
  is_group: true,
  options: [{ name: 'Diameter', values: ['20', '25'] }],
  sub_items: [{ id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling 20 mm', manufacturer_code: '', sub_values: { Diameter: '20' }, sale_price_cents: 250, archived: false }],
})

async function mountWith(routes: Routes, id = articleId, query: Record<string, string> = {}) {
  const calls = stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], ...routes })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/artikelen/overzicht', name: 'articles', component: { template: '<div />' } },
      { path: '/artikelen/artikel/:id', name: 'article', component: ArtikelView },
    ],
  })
  await router.push({ name: 'article', params: { id }, query })
  await router.isReady()
  const wrapper = mount(ArtikelView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls }
}

describe('ArtikelView', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    restoreDialog = stubDialogMethods()
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    cataloguePreload.take().catch(() => undefined)
  })

  afterEach(() => {
    restoreDialog()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows code and name in the title and the cards of an article', async () => {
    const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, article()] })
    expect(wrapper.get('h1').text()).toBe('UD.KBI.20.12 Koppeling 20 mm')
    const text = wrapper.text()
    expect(text).toContain('Leveranciers')
    expect(text).toContain('Verpakkingen')
    expect(text).toContain('Oude nummers')
    expect(text).not.toContain('Subartikelen')
  })

  it('shows Voorraad en locatie and saves it through the stock settings route', async () => {
    const line = {
      article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling 20 mm', unit: 'stuk', archived: false, stock_managed: true,
      location: 'A1', on_hand: '5', reserved: '1', available: '4', min_qty: '2', reorder_qty: null, below_minimum: false, shortage: false,
      value_cents: 0, value_complete: true, layers: [], movements: [], reservations: [],
    }
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const { wrapper, calls } = await mountWith({
      [`GET /api/articles/${articleId}`]: [200, article()],
      [`GET /api/stock/articles/${articleId}`]: [200, line],
      [`PUT /api/stock/articles/${articleId}/settings`]: [200, { article_id: articleId, min_qty: '3', reorder_qty: null, location: 'B2' }],
    })
    await flushPromises()
    expect(wrapper.text()).toContain('Voorraad en locatie')
    const input = wrapper.findAll('input').find((candidate) => (candidate.element as HTMLInputElement).value === 'A1')
    await input?.setValue('B2')
    const form = wrapper.findAll('form').find((candidate) => candidate.text().includes('Voorraadgegevens opslaan'))
    await form?.trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT /api/stock/articles/${articleId}/settings`)
  })

  it('shows the stock figures and Mutatie boeken for a standalone article, also when Voorraad bijhouden is off (Melding: TAK-0078)', async () => {
    const line = {
      article_id: articleId, code: 'ATN.PF230V13A', name: 'Pressflow', unit: 'st', archived: false, stock_managed: false,
      location: '', on_hand: '0', reserved: '0', available: '0', min_qty: '0', reorder_qty: null, below_minimum: false, shortage: false,
      value_cents: 0, value_complete: true, layers: [], movements: [], reservations: [],
    }
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const { wrapper } = await mountWith({
      [`GET /api/articles/${articleId}`]: [200, article({ stock_managed: false })],
      [`GET /api/stock/articles/${articleId}`]: [200, line],
    })
    await flushPromises()
    expect(wrapper.text()).toContain('Mutatie boeken')
    expect(wrapper.text()).toContain('op voorraad')
  })

  it('says why the stock figures are missing instead of hiding them (Melding: TAK-0078)', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const { wrapper } = await mountWith({
      [`GET /api/articles/${articleId}`]: [200, article()],
      [`GET /api/stock/articles/${articleId}`]: [500, { message: 'Server error' }],
    })
    await flushPromises()
    expect(wrapper.text()).toContain('Opnieuw proberen')
    expect(wrapper.text()).not.toContain('Mutatie boeken')
  })

  it('saves the data with a PUT and shows a success message', async () => {
    const { wrapper, calls } = await mountWith({
      [`GET /api/articles/${articleId}`]: [200, article()],
      [`PUT /api/articles/${articleId}`]: [200, article({ name: 'Nieuwe naam' })],
    })
    await wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'Koppeling 20 mm')?.setValue('Nieuwe naam')
    await wrapper.findAll('form').find((candidate) => candidate.text().includes('Naam'))?.trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT /api/articles/${articleId}`)
    expect(wrapper.text()).toContain('De gegevens zijn opgeslagen.')
    expect(wrapper.get('h1').text()).toBe('UD.KBI.20.12 Nieuwe naam')
  })

  describe('Uitlopend (Melding: TAK-0589)', () => {
    const facts = { no_stock: false, purchase_orders: [], used_in: [] }

    async function tick(wrapper: Awaited<ReturnType<typeof mountWith>>['wrapper']): Promise<void> {
      await wrapper.findAll('label').find((label) => label.text() === 'Uitlopend')?.find('input').setValue(true)
    }

    async function save(wrapper: Awaited<ReturnType<typeof mountWith>>['wrapper']): Promise<void> {
      await wrapper.findAll('form').find((candidate) => candidate.text().includes('Naam'))?.trigger('submit')
      await flushPromises()
    }

    it('warns about composed products and open purchase orders, and saves without a question while there is stock', async () => {
      const { wrapper, calls } = await mountWith({
        [`GET /api/articles/${articleId}`]: [200, article({ phase_out_facts: { ...facts, purchase_orders: ['IO-0001'], used_in: ['SET-1'] } })],
        [`PUT /api/articles/${articleId}`]: [200, article({ phase_out: true, phase_out_facts: facts })],
      })
      expect(wrapper.text()).not.toContain('IO-0001')
      await tick(wrapper)
      expect(wrapper.text()).toContain('Dit artikel zit in SET-1.')
      expect(wrapper.text()).toContain('Er staat nog voorraad in bestelling: IO-0001.')
      await save(wrapper)
      expect(calls).toContain(`PUT /api/articles/${articleId}`)
      expect(askConfirm).not.toHaveBeenCalled()
    })

    it('asks first when there is no stock, because saving archives it at once', async () => {
      const { wrapper, calls } = await mountWith({
        [`GET /api/articles/${articleId}`]: [200, article({ phase_out_facts: { ...facts, no_stock: true } })],
        [`PUT /api/articles/${articleId}`]: [200, article({ phase_out: true, archived: true, phase_out_archived: true, phase_out_facts: { ...facts, no_stock: true } })],
      })
      askConfirm.mockResolvedValueOnce(false)
      await tick(wrapper)
      await save(wrapper)
      expect(calls).not.toContain(`PUT /api/articles/${articleId}`)
      askConfirm.mockResolvedValueOnce(true)
      await save(wrapper)
      expect(calls).toContain(`PUT /api/articles/${articleId}`)
      expect(wrapper.text()).toContain('Het artikel is op en staat nu in het archief.')
    })

    it('is not offered on an article group', async () => {
      const { wrapper } = await mountWith({ [`GET /api/articles/${groupId}`]: [200, groupArticle] }, groupId)
      expect(wrapper.findAll('label').map((label) => label.text())).not.toContain('Uitlopend')
    })
  })

  describe('another block changes the article while Gegevens is open (TAK-0391)', () => {
    const line = {
      article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling 20 mm', unit: 'stuk', archived: false, stock_managed: true,
      location: '', on_hand: '5', reserved: '0', available: '5', min_qty: '0', reorder_qty: null, below_minimum: false, shortage: false,
      value_cents: 500, value_complete: true, layers: [], movements: [], reservations: [],
    }
    type Mounted = Awaited<ReturnType<typeof mountWith>>['wrapper']
    const inputWith = (wrapper: Mounted, value: string) => {
      const found = wrapper.findAll('input').find((candidate) => (candidate.element as HTMLInputElement).value === value)
      if (found === undefined) throw new Error(`Geen veld met "${value}"`)
      return found
    }
    const press = async (wrapper: Mounted, label: string): Promise<void> => {
      await wrapper.findAll('button').find((candidate) => candidate.text() === label)?.trigger('click')
      await flushPromises()
    }
    /** Saves Gegevens and returns the body of the PUT. */
    async function saveBody(wrapper: Mounted): Promise<Record<string, unknown>> {
      let body = ''
      vi.stubGlobal('fetch', (_url: string, init?: RequestInit) => {
        body = init?.body as string
        return Promise.resolve(new Response(JSON.stringify(article()), { status: 200 }))
      })
      await wrapper.findAll('form').find((candidate) => candidate.text().includes('Opslaan'))?.trigger('submit')
      await flushPromises()
      return JSON.parse(body) as Record<string, unknown>
    }

    it('keeps the purchase price of a receipt and the typed name at the next save, and still shows the message', async () => {
      const routes: Routes = {
        [`GET /api/articles/${articleId}`]: [200, article()],
        [`GET /api/stock/articles/${articleId}`]: [200, line],
      }
      const { wrapper } = await mountWith(routes)
      await inputWith(wrapper, 'Koppeling 20 mm').setValue('Nieuwe naam')
      stubFetch({ [`GET /api/articles/${articleId}`]: [200, article({ cost_price_cents: 175 })], [`GET /api/stock/articles/${articleId}`]: [200, { ...line, on_hand: '15' }] })
      wrapper.getComponent(ArticleStockHead).vm.$emit('booked')
      // The card stays while the new figures load, so its message is not lost (C-220).
      await wrapper.vm.$nextTick()
      expect(wrapper.findComponent(ArticleStockHead).exists()).toBe(true)
      await flushPromises()
      expect(await saveBody(wrapper)).toMatchObject({ name: 'Nieuwe naam', cost_price_cents: 175 })
    })

    it('keeps an accepted sale price at the next save', async () => {
      const proposal = { current_cents: 250, proposed_cents: 300 }
      const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, article({ price: { ...article().price, proposal } })] })
      await inputWith(wrapper, 'Koppeling 20 mm').setValue('Nieuwe naam')
      stubFetch({ 'POST /api/articles/price-proposals/accept': [200, { changed: 1 }], [`GET /api/articles/${articleId}`]: [200, article({ sale_price_cents: 300 })] })
      await press(wrapper, 'Overnemen')
      expect(await saveBody(wrapper)).toMatchObject({ name: 'Nieuwe naam', sale_price_cents: 300 })
    })

    it('keeps typed fields when the article is archived', async () => {
      const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, article()], [`POST /api/articles/${articleId}/archive`]: [200, article({ archived: true })] })
      await inputWith(wrapper, 'Koppeling 20 mm').setValue('Nieuwe naam')
      await press(wrapper, 'Archiveren')
      expect(wrapper.text()).toContain('Het artikel is gearchiveerd.')
      expect(await saveBody(wrapper)).toMatchObject({ name: 'Nieuwe naam' })
    })
  })

  it('shows the days field only for nalevering and rejects invalid days', async () => {
    const { wrapper, calls } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, article()] })
    expect(wrapper.text()).not.toContain('Levertijd bij nalevering')
    const select = wrapper.findAll('select').find((candidate) => candidate.findAll('option').some((option) => option.text() === 'In nalevering'))
    await select?.setValue('nalevering')
    expect(wrapper.text()).toContain('Levertijd bij nalevering')
    const label = wrapper.findAll('label').find((candidate) => candidate.text().includes('Levertijd bij nalevering'))
    await wrapper.get(`#${label?.attributes('for') ?? 'none'}`).setValue('10-5')
    await wrapper.findAll('form').find((candidate) => candidate.text().includes('Naam'))?.trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Vul een aantal werkdagen in, of een bereik zoals 5-10')
    expect(calls.some((call) => call.startsWith('PUT'))).toBe(false)
  })

  it('saves and shows a range of working days (Melding: TAK-0633)', async () => {
    const { wrapper } = await mountWith({
      [`GET /api/articles/${articleId}`]: [200, article({ stock_display: 'nalevering', stock_display_days: 5, stock_display_days_min: 5 })],
      [`PUT /api/articles/${articleId}`]: [200, article({ stock_display: 'nalevering', stock_display_days: 10, stock_display_days_min: 5 })],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const field = (): HTMLInputElement => {
      const label = wrapper.findAll('label').find((candidate) => candidate.text().includes('Levertijd bij nalevering (werkdagen)'))
      return wrapper.get<HTMLInputElement>(`#${label?.attributes('for') ?? 'none'}`).element
    }
    expect(field().value).toBe('5')
    await wrapper.get(`#${field().id}`).setValue('5 tot 10')
    await wrapper.findAll('form').find((candidate) => candidate.text().includes('Naam'))?.trigger('submit')
    await flushPromises()
    const body = fetchSpy.mock.calls.map(([, init]) => init).find((init) => init?.method === 'PUT')?.body
    expect(JSON.parse(body as string)).toMatchObject({ stock_display_days: 10, stock_display_days_min: 5 })
    expect(field().value).toBe('5-10')
  })

  it('rejects an invalid amount before sending', async () => {
    const { wrapper, calls } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, article()] })
    await wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '2,50')?.setValue('abc')
    await wrapper.findAll('form').find((candidate) => candidate.text().includes('Naam'))?.trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Geen geldig bedrag')
    expect(calls.some((call) => call.startsWith('PUT'))).toBe(false)
  })

  it('refuses a content per unit it cannot read and reads "1.250" as a thousand', async () => {
    const { wrapper, calls } = await mountWith({
      [`GET /api/articles/${articleId}`]: [200, article({ unit_content: '375' })],
      [`PUT /api/articles/${articleId}`]: [200, article({ unit_content: '1250' })],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const content = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '375')
    const form = wrapper.findAll('form').find((candidate) => candidate.text().includes('Naam'))
    await content?.setValue('rol')
    await form?.trigger('submit')
    await flushPromises()
    expect(calls.some((call) => call.startsWith('PUT'))).toBe(false)
    expect(wrapper.text()).toContain('Geen geldig getal')

    await content?.setValue('1.250')
    await form?.trigger('submit')
    await flushPromises()
    const put = fetchSpy.mock.calls.find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(put?.[1]?.body as string)).toMatchObject({ unit_content: '1250' })
  })

  it('shows subartikelen of an artikelgroep and hides leveranciers', async () => {
    const { wrapper } = await mountWith({ [`GET /api/articles/${groupId}`]: [200, groupArticle] }, groupId)
    const text = wrapper.text()
    expect(text).toContain('Artikelgroep')
    expect(text).toContain('Subartikelen')
    expect(text).toContain('20')
    expect(wrapper.findAll('h2').map((heading) => heading.text())).not.toContain('Leveranciers')
    expect(text).not.toContain('Verpakkingen')
  })

  it('links a subartikel to its artikelgroep', async () => {
    const sub = article({ group_id: groupId, group: { id: groupId, code: 'UD.KBI', name: 'Koppelingen' } })
    const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, sub] })
    expect(wrapper.get(`a[href="/artikelen/artikel/${groupId}"]`).text()).toBe('UD.KBI Koppelingen')
  })

  it('shows the server message when deleting is refused', async () => {
    const { wrapper } = await mountWith({
      [`GET /api/articles/${articleId}`]: [200, article()],
      [`DELETE /api/articles/${articleId}`]: [422, { message: 'x', errors: { article: ['Dit artikel is in gebruik: archiveer het.'] } }],
    })
    const remove = wrapper.findAll('button').find((button) => button.text() === 'Verwijderen')
    await remove?.trigger('click')
    await wrapper.findAll('button').find((button) => button.text().startsWith('Zeker weten'))?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Dit artikel is in gebruik: archiveer het.')
  })

  describe('new article (TAK-0138)', () => {
    const newId = '0193a1c2-7d4e-7f00-8a00-0000000000f9'

    it('shows the same cards as an existing article, empty, and no archive or delete', async () => {
      const { wrapper } = await mountWith({}, 'nieuw')
      expect(wrapper.get('h1').text()).toBe('Nieuw artikel')
      const text = wrapper.text()
      for (const title of ['Basis', 'Prijzen en prijsbepaling', 'Webshoptekst en weergave']) expect(text).toContain(title)
      expect(text).toContain('Artikelgroep')
      expect(text).toContain('Soort')
      expect(text).toContain('Omzetgroep')
      expect(text).toContain('Laten leveren door leverancier')
      expect(text).not.toContain('Archiveren')
      expect(text).not.toContain('Verwijderen')
    })

    it('makes an archived draft after the name is typed, shows every block, and saves with Opslaan', async () => {
      vi.useFakeTimers()
      const draft = article({ id: newId, code: 'ABC', name: 'Iets' })
      const { wrapper, calls } = await mountWith({
        'POST /api/articles': [201, draft],
        [`POST /api/articles/${newId}/archive`]: [200, { ...draft, archived: true }],
        [`PUT /api/articles/${newId}`]: [200, draft],
        [`POST /api/articles/${newId}/restore`]: [200, draft],
      }, 'nieuw')
      expect(wrapper.findAll('[data-testid="article-pending"]').length).toBeGreaterThan(0)
      const code = wrapper.findAll('input').find((input) => input.attributes('autocomplete') === 'off')
      await code?.setValue('ABC')
      const name = wrapper.findAll('input').filter((input) => input.attributes('autocomplete') === 'off')[1]
      await name?.setValue('Iets')
      await vi.advanceTimersByTimeAsync(1000)
      vi.useRealTimers()
      await flushPromises()
      expect(calls).toContain('POST /api/articles')
      expect(calls).toContain(`POST /api/articles/${newId}/archive`)
      for (const title of ['Verpakkingen', 'Leveranciers', 'Oude nummers']) expect(wrapper.text()).toContain(title)
      expect(wrapper.findAll('[data-testid="article-pending"]')).toHaveLength(0)
      await wrapper.findAll('form')[0]?.trigger('submit')
      await flushPromises()
      expect(calls).toContain(`PUT /api/articles/${newId}`)
      expect(calls).toContain(`POST /api/articles/${newId}/restore`)
    })

    it('shows every block of an existing article at once on "+ Artikel", before the name is typed (TAK-0166)', async () => {
      const { wrapper } = await mountWith({}, 'nieuw')
      const titles = wrapper.findAll('.ui-card__title').map((title) => title.text().replace(/^[▾▸]\s*/u, ''))
      for (const title of ['Basis', 'Prijzen en prijsbepaling', "Afbeelding en PDF's", 'Verpakkingen', 'Webshoptekst en weergave', 'Specificaties', 'Webshop',
        'Levermethode en levertijd', 'Verzending (webshop)', 'Verzendgegevens', 'Leveranciers', 'Inkoopprijs en voorraadlagen (FIFO)', 'Oude nummers', 'Vracht']) {
        expect(titles).toContain(title)
      }
      expect(wrapper.text()).toContain('Vul eerst de naam in')
      expect(titles).not.toContain('Mutatie boeken')
    })

    it('shows the blocks of an existing sub-article at once on "+ Nieuw subartikel" and says which value is missing (TAK-0166)', async () => {
      const { wrapper } = await mountWith({ [`GET /api/articles/${groupId}`]: [200, groupArticle] }, 'nieuw', { groep: groupId })
      const titles = wrapper.findAll('.ui-card__title').map((title) => title.text().replace(/^[▾▸]\s*/u, ''))
      for (const title of ['Basis', 'Prijzen en prijsbepaling', "Afbeelding en PDF's", 'Verpakkingen', 'Webshoptekst en weergave', 'Webshop', 'Levermethode en levertijd',
        'Verzending (webshop)', 'Verzendgegevens', 'Leveranciers', 'Oude nummers', 'Vracht']) {
        expect(titles).toContain(title)
      }
      // A sub-article inherits these from its group, as on an existing sub-article.
      expect(titles).not.toContain('Specificaties')
      expect(titles).not.toContain('Subartikelen')
      expect(wrapper.text()).toContain('Vul eerst')
    })

    it('makes the draft again when the kind changes after it exists', async () => {
      vi.useFakeTimers()
      const kindId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
      const draft = article({ id: newId, code: 'ABC', name: 'Iets' })
      const { wrapper, calls } = await mountWith({
        'GET /api/articles/catalogue': [200, { ...catalogue, kinds: [{ id: kindId, brand_id: null, code: 'KBI', name: 'Koppeling', sort: 1, archived: false, in_use: false }] }],
        'POST /api/articles': [201, draft],
        [`POST /api/articles/${newId}/archive`]: [200, { ...draft, archived: true }],
        [`DELETE /api/articles/${newId}`]: [204, null],
      }, 'nieuw')
      const name = wrapper.findAll('input').filter((input) => input.attributes('autocomplete') === 'off')[1]
      await name?.setValue('Iets')
      await vi.advanceTimersByTimeAsync(1000)
      await flushPromises()
      expect(calls.filter((call) => call === 'POST /api/articles')).toHaveLength(1)
      await wrapper.findAll('select')[0]?.setValue(kindId)
      await vi.advanceTimersByTimeAsync(2000)
      vi.useRealTimers()
      await flushPromises()
      expect(calls).toContain(`DELETE /api/articles/${newId}`)
      expect(calls.filter((call) => call === 'POST /api/articles')).toHaveLength(2)
    })

    it('opens as sub-article of a group (?groep=): Hoofdproduct, option values, no group or kind choice, makes the draft through the sub-item route', async () => {
      vi.useFakeTimers()
      const draft = article({ id: newId, code: 'GRP-25', name: 'Koppelingen', group_id: groupId })
      const { wrapper, calls } = await mountWith({
        [`GET /api/articles/${groupId}`]: [200, groupArticle],
        [`POST /api/articles/${groupId}/sub-items`]: [201, { ...groupArticle, created_id: newId }],
        [`GET /api/articles/${newId}`]: [200, draft],
        [`POST /api/articles/${newId}/archive`]: [200, { ...draft, archived: true }],
      }, 'nieuw', { groep: groupId })
      expect(wrapper.text()).toContain('Hoofdproduct')
      expect(wrapper.text()).not.toContain('Artikelgroep (met subartikelen')
      expect(wrapper.text()).not.toContain('Soort')
      const diameter = wrapper.findAll('label').find((label) => label.text().startsWith('Optiewaarde in dropdown'))?.attributes('for') ?? ''
      await wrapper.get(`[id="${diameter}"]`).setValue('25')
      await vi.advanceTimersByTimeAsync(1000)
      vi.useRealTimers()
      await flushPromises()
      expect(calls).toContain(`POST /api/articles/${groupId}/sub-items`)
      expect(calls).not.toContain('POST /api/articles')
    })

    it('typing an option value after the draft exists never deletes or archives the main product (TAK-0323)', async () => {
      vi.useFakeTimers()
      const draft = article({ id: newId, code: 'GRP-25', name: 'Koppelingen', group_id: groupId })
      const { wrapper, calls } = await mountWith({
        [`GET /api/articles/${groupId}`]: [200, groupArticle],
        [`POST /api/articles/${groupId}/sub-items`]: [201, { ...groupArticle, created_id: newId }],
        [`GET /api/articles/${newId}`]: [200, draft],
        [`POST /api/articles/${newId}/archive`]: [200, { ...draft, archived: true }],
        [`DELETE /api/articles/${newId}`]: [204, null],
        [`DELETE /api/articles/${groupId}`]: [422, { message: 'Deze artikelgroep heeft nog subartikelen. Archiveer hem in plaats daarvan.' }],
      }, 'nieuw', { groep: groupId })
      const field = wrapper.findAll('label').find((label) => label.text().startsWith('Optiewaarde in dropdown'))?.attributes('for') ?? ''
      await wrapper.get(`[id="${field}"]`).setValue('25')
      await vi.advanceTimersByTimeAsync(1000)
      await flushPromises()
      expect(calls).toContain(`POST /api/articles/${newId}/archive`)
      // Typing on after the draft exists: no request at all until the typing stops, then only the draft itself is replaced.
      await wrapper.get(`[id="${field}"]`).setValue('25 x')
      await wrapper.get(`[id="${field}"]`).setValue('25 x 1/2')
      expect(calls).not.toContain(`DELETE /api/articles/${newId}`)
      await vi.advanceTimersByTimeAsync(2000)
      vi.useRealTimers()
      await flushPromises()
      expect(calls.filter((call) => call === `DELETE /api/articles/${newId}`)).toHaveLength(1)
      expect(calls).not.toContain(`DELETE /api/articles/${groupId}`)
      expect(calls).not.toContain(`POST /api/articles/${groupId}/archive`)
    })

    it('copies the suppliers of the group with only the fields the route accepts, and waits while an option value is empty', async () => {
      vi.useFakeTimers()
      const link = {
        supplier_id: supplierId, supplier_name: 'Hunter', supplier_sku: 'H-1', cost_price_cents: 90, order_qty: 10, lead_days: 3, lead_days_min: 2,
        preferred: true, supplier_product_name: 'Koppeling', supplier_note: '', packs: [{ name: 'Doos', qty: 10, supplier_sku: 'H-1D', cost_price_cents: 800 }],
      }
      const draft = article({ id: newId, code: 'GRP-25', name: 'Koppelingen', group_id: groupId })
      const { wrapper, calls } = await mountWith({
        [`GET /api/articles/${groupId}`]: [200, { ...groupArticle, suppliers: [link] }],
        [`POST /api/articles/${groupId}/sub-items`]: [201, { ...groupArticle, created_id: newId }],
        [`GET /api/articles/${newId}`]: [200, draft],
        [`POST /api/articles/${newId}/archive`]: [200, { ...draft, archived: true }],
        [`PUT /api/articles/${newId}/suppliers`]: [200, draft],
      }, 'nieuw', { groep: groupId })
      const bodies: unknown[] = []
      const inner = globalThis.fetch
      vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
        if (init?.method === 'PUT') bodies.push(JSON.parse(init.body as string))
        return inner(input, init)
      })
      await vi.advanceTimersByTimeAsync(1000)
      expect(calls).not.toContain(`POST /api/articles/${groupId}/sub-items`)
      const diameter = wrapper.findAll('label').find((label) => label.text().startsWith('Optiewaarde in dropdown'))?.attributes('for') ?? ''
      await wrapper.get(`[id="${diameter}"]`).setValue('25')
      await vi.advanceTimersByTimeAsync(1000)
      vi.useRealTimers()
      await flushPromises()
      expect(calls).toContain(`PUT /api/articles/${newId}/suppliers`)
      const sent = (bodies[0] as { suppliers: Record<string, unknown>[] }).suppliers[0]
      expect(sent).not.toHaveProperty('supplier_name')
      expect(sent).toMatchObject({ supplier_id: supplierId, preferred: true, packs: [{ name: 'Doos', qty: 10 }] })
    })

    it('shows a notice when the supplier copy fails and Annuleren goes back to the group', async () => {
      vi.useFakeTimers()
      const link = {
        supplier_id: supplierId, supplier_name: 'Hunter', supplier_sku: null, cost_price_cents: null, order_qty: null, lead_days: null, lead_days_min: null,
        preferred: false, supplier_product_name: '', supplier_note: '', packs: [],
      }
      const draft = article({ id: newId, code: 'GRP-25', name: 'Koppelingen', group_id: groupId })
      const { wrapper, calls } = await mountWith({
        [`GET /api/articles/${groupId}`]: [200, { ...groupArticle, suppliers: [link] }],
        [`POST /api/articles/${groupId}/sub-items`]: [201, { ...groupArticle, created_id: newId }],
        [`GET /api/articles/${newId}`]: [200, draft],
        [`POST /api/articles/${newId}/archive`]: [200, { ...draft, archived: true }],
        [`PUT /api/articles/${newId}/suppliers`]: [422, { message: 'Nee' }],
        [`DELETE /api/articles/${newId}`]: [204, null],
      }, 'nieuw', { groep: groupId })
      const diameter = wrapper.findAll('label').find((label) => label.text().startsWith('Optiewaarde in dropdown'))?.attributes('for') ?? ''
      await wrapper.get(`[id="${diameter}"]`).setValue('25')
      await vi.advanceTimersByTimeAsync(1000)
      vi.useRealTimers()
      await flushPromises()
      expect(wrapper.text()).toContain('konden niet worden gekopieerd')
      await wrapper.findAll('button').find((button) => button.text() === 'Annuleren')?.trigger('click')
      await flushPromises()
      expect(calls).toContain(`DELETE /api/articles/${newId}`)
    })

    it('with ?groep= Opslaan before the draft makes a sub-article, not a loose article, and asks for every option value first', async () => {
      const created = article({ id: newId, code: 'GRP-25', name: 'Koppelingen 25', group_id: groupId })
      const { wrapper, calls } = await mountWith({
        [`GET /api/articles/${groupId}`]: [200, groupArticle],
        [`POST /api/articles/${groupId}/sub-items`]: [201, { ...groupArticle, created_id: newId }],
        [`GET /api/articles/${newId}`]: [200, created],
        [`PUT /api/articles/${newId}`]: [200, created],
      }, 'nieuw', { groep: groupId })
      await wrapper.findAll('form')[0]?.trigger('submit')
      await flushPromises()
      expect(wrapper.text()).toContain('Vul elke waarde van het hoofdproduct in.')
      expect(calls).not.toContain(`POST /api/articles/${groupId}/sub-items`)
      const diameter = wrapper.findAll('label').find((label) => label.text().startsWith('Optiewaarde in dropdown'))?.attributes('for') ?? ''
      await wrapper.get(`[id="${diameter}"]`).setValue('25')
      const bodies: string[] = []
      const inner = globalThis.fetch
      vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
        if (init?.method === 'PUT') bodies.push(init.body as string)
        return inner(input, init)
      })
      await wrapper.findAll('form')[0]?.trigger('submit')
      await flushPromises()
      expect(JSON.parse(bodies[0] ?? '{}')).toMatchObject({ name: 'Koppelingen 25' })
      expect(calls).toContain(`POST /api/articles/${groupId}/sub-items`)
      expect(calls).toContain(`PUT /api/articles/${newId}`)
      expect(calls).not.toContain('POST /api/articles')
    })

    it('saves with the code on the screen, also when that was changed just before Opslaan (Melding: TAK-0525)', async () => {
      vi.useFakeTimers()
      const draft = article({ id: newId, code: 'AB', name: 'Iets' })
      const { wrapper, calls } = await mountWith({
        'POST /api/articles': [201, draft],
        [`POST /api/articles/${newId}/archive`]: [200, { ...draft, archived: true }],
        [`DELETE /api/articles/${newId}`]: [204, null],
      }, 'nieuw')
      const fields = () => wrapper.findAll('input').filter((input) => input.attributes('autocomplete') === 'off')
      await fields()[0]?.setValue('AB')
      await fields()[1]?.setValue('Iets')
      await vi.advanceTimersByTimeAsync(1000)
      expect(calls).toContain(`POST /api/articles/${newId}/archive`)
      const fetchSpy = vi.spyOn(globalThis, 'fetch')
      await fields()[0]?.setValue('AB-123')
      await wrapper.findAll('form')[0]?.trigger('submit')
      await vi.advanceTimersByTimeAsync(3000)
      vi.useRealTimers()
      await flushPromises()
      const sent = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).filter(([, init]) => (init?.method ?? 'GET') !== 'GET').map(([url, init]) => `${init?.method ?? ''} ${url}`)
      expect(sent).toEqual([`DELETE /api/articles/${newId}`, 'POST /api/articles'])
      const post = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'POST')
      expect(JSON.parse(post?.[1]?.body as string)).toMatchObject({ code: 'AB-123' })
    })

    it('makes no draft for who may not remove it, and Annuleren just leaves (Melding: TAK-0525)', async () => {
      await signIn(['artikelen.inzien', 'artikelen.bewerken'])
      vi.useFakeTimers()
      const { wrapper, calls } = await mountWith({}, 'nieuw')
      await wrapper.findAll('input').filter((input) => input.attributes('autocomplete') === 'off')[1]?.setValue('Iets')
      await vi.advanceTimersByTimeAsync(2000)
      vi.useRealTimers()
      expect(calls).not.toContain('POST /api/articles')
      expect(wrapper.text()).toContain('Sla het artikel eerst op')
      await wrapper.findAll('button').find((button) => button.text() === 'Annuleren')?.trigger('click')
      await flushPromises()
      expect(wrapper.vm.$router.currentRoute.value.name).toBe('articles')
    })

    it('creates the article in one go when Opslaan comes before the draft', async () => {
      const created = article({ id: newId, code: 'ABC', name: 'Iets' })
      const { wrapper, calls } = await mountWith({ 'POST /api/articles': [201, created] }, 'nieuw')
      const fields = wrapper.findAll('input').filter((input) => input.attributes('autocomplete') === 'off')
      await fields[0]?.setValue('ABC')
      await fields[1]?.setValue('Iets')
      await wrapper.findAll('form')[0]?.trigger('submit')
      await flushPromises()
      expect(calls).toContain('POST /api/articles')
    })
  })

  describe('Kostprijs and price proposal (Melding: TAK-0165)', () => {
    const withProposal = article({
      price_mode: 'factor',
      sale_price_cents: 8292,
      price: {
        factor: '4.0000', source: 'standaard', factor_price_cents: 8540, margin_pct: 74.3, margin_cents: 6157, cost_cents: 2135,
        transport_source: 'factuur', transport_at: '2026-12-10T09:30:00+01:00', proposal: { proposed_cents: 8540, current_cents: 8292 },
      },
    })

    it('shows the Kostprijs, the margin in % and per unit and the origin of the transport cost', async () => {
      const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, withProposal] })
      expect(wrapper.get('[data-testid="cost-price"]').text()).toContain('21,35')
      const margin = wrapper.get('[data-testid="margin"]').text()
      expect(margin).toContain('74,3%')
      expect(margin).toContain('61,57')
      expect(wrapper.text()).toContain('werkelijk, levering')
      expect(wrapper.text()).toContain('Kostprijs × factor')
    })

    it('Overnemen and Negeren call the proposal routes and keep the screen', async () => {
      const { wrapper, calls } = await mountWith({
        [`GET /api/articles/${articleId}`]: [200, withProposal],
        'POST /api/articles/price-proposals/accept': [200, { changed: 1 }],
        'POST /api/articles/price-proposals/dismiss': [200, { changed: 1 }],
      })
      const box = wrapper.get('[data-testid="price-proposal"]')
      expect(box.text()).toContain('85,40')
      expect(box.text()).toContain('82,92')
      const [take, ignore] = box.findAll('button')
      await take?.trigger('click')
      await flushPromises()
      expect(calls).toContain('POST /api/articles/price-proposals/accept')
      expect(wrapper.text()).toContain('De voorgestelde verkoopprijs is overgenomen.')
      await ignore?.trigger('click')
      await flushPromises()
      expect(calls).toContain('POST /api/articles/price-proposals/dismiss')
    })

    it('shows no proposal and the plain transport hint without a delivery', async () => {
      const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, article()] })
      expect(wrapper.find('[data-testid="price-proposal"]').exists()).toBe(false)
      expect(wrapper.text()).toContain('Volgt de vracht van de laatste levering.')
    })
  })

  it('asks before leaving with a changed name: the own form of the screen is guarded too (TAK-0388)', async () => {
    const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, article()] })
    await wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'Koppeling 20 mm')?.setValue('Nieuwe naam')
    const router = wrapper.vm.$router
    void router.push({ name: 'articles' })
    await flushPromises()
    expect(router.currentRoute.value.name).not.toBe('articles')
    expect(document.body.textContent).toContain('niet-opgeslagen wijzigingen in: Gegevens.')
  })

  /** The input with this label. */
  function byLabel(wrapper: Awaited<ReturnType<typeof mountWith>>['wrapper'], label: string) {
    const element = wrapper.findAll('label').find((candidate) => candidate.text().startsWith(label))
    return wrapper.get<HTMLInputElement>(`#${element?.attributes('for') ?? 'missing'}`)
  }

  it('sends the loaded prices and, when they changed meanwhile, shows the new ones and keeps what was typed (Melding: TAK-0525)', async () => {
    const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, article({ cost_price_cents: 1000, sale_price_cents: 1500 })] })
    await byLabel(wrapper, 'Naam').setValue('Betere naam')
    stubFetch({
      [`PUT /api/articles/${articleId}`]: [409, { message: 'De prijzen zijn intussen gewijzigd.', code: 'changed' }],
      [`GET /api/articles/${articleId}`]: [200, article({ cost_price_cents: 1400, sale_price_cents: 2100 })],
    })
    await wrapper.findAll('form')[0]?.trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('intussen gewijzigd')
    expect(byLabel(wrapper, 'Naam').element.value).toBe('Betere naam')

    stubFetch({ [`PUT /api/articles/${articleId}`]: [200, article({ cost_price_cents: 1400, sale_price_cents: 2100 })] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    await wrapper.findAll('form')[0]?.trigger('submit')
    await flushPromises()
    const put = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    const body = JSON.parse(put?.[1]?.body as string) as Record<string, unknown>
    expect(body).toMatchObject({ name: 'Betere naam', cost_price_cents: 1400, sale_price_cents: 2100, loaded: { cost_price_cents: 1400, sale_price_cents: 2100, price_mode: 'vast' } })
    expect(body).not.toHaveProperty('specifications')
    expect(body).not.toHaveProperty('options')
  })

  it('keeps the weight saved in Verzendgegevens when the article is saved after it (Melding: TAK-0525)', async () => {
    const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}`]: [200, article()] })
    await byLabel(wrapper, 'Naam').setValue('Betere naam')
    await byLabel(wrapper, 'Gewicht (gram)').setValue('10')
    stubFetch({
      [`GET /api/articles/${articleId}`]: [200, article({ weight_grams: 25000 })],
      [`PUT /api/articles/${articleId}`]: [200, article({ weight_grams: 25000 })],
    })
    wrapper.getComponent(ArticleShipping).vm.$emit('saved', 25000)
    await flushPromises()
    expect(byLabel(wrapper, 'Gewicht (gram)').element.value).toBe('25000')
    expect(byLabel(wrapper, 'Naam').element.value).toBe('Betere naam')
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    await wrapper.findAll('form')[0]?.trigger('submit')
    await flushPromises()
    const put = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(put?.[1]?.body as string)).toMatchObject({ weight_grams: 25000 })
  })
})
