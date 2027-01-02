import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { Catalogue } from '@/api/articles'

import ArticleBulkEdit from '../ArticleBulkEdit.vue'

vi.mock('@/session', () => ({ can: () => true }))

const ids = ['0193a1c2-7d4e-7f00-8a00-0000000000d1']
const categoryId = '0193a1c2-7d4e-7f00-8a00-0000000000e1'
const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const catalogue: Catalogue = {
  categories: [{ id: categoryId, parent_id: null, level: 2, name: 'Sproeiers', sort: 1, price_factor: null, archived: false, article_count: 0 }],
  brands: [],
  kinds: [],
  units: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000f1', name: 'meter' }],
  suppliers: [{ id: supplierId, name: 'Unidelta', archived: false }, { id: '0193a1c2-7d4e-7f00-8a00-0000000000b2', name: 'Oude leverancier', archived: true }],
  vat_rates: [21],
  shipping_classes: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000c1', name: 'Europallet' }],
  kpis: { articles: 0, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'cent', rounding_direction: 'nearest' },
}
const pricePreview = {
  changing: 1,
  skipped: 0,
  unknown: 0,
  basis: 'b'.repeat(64),
  cost_effective_on: null,
  scheduled: false,
  rows: [{ id: ids[0], code: 'A-1', name: 'Artikel', before: { cost: 1000, sale: 2000, factor: null }, after: { cost: 1000, sale: 2200, factor: null }, skip: null }],
  deviating: { common: null, items: [] },
}
const setPreview = {
  action: 'set',
  changing: 1,
  blocked: [],
  rows: [{ id: ids[0], code: 'A-1', name: 'Artikel', fields: [{ field: 'brand', before: null, after: 'Hunter' }, { field: 'supplier_delivers', before: false, after: true }] }],
}

/** The select that belongs to a field label in the dialog. */
function selectOf(wrapper: ReturnType<typeof mount>, label: string): ReturnType<ReturnType<typeof mount>['find']> {
  const field = wrapper.findAll('label').find((candidate) => candidate.text() === label)
  const target = field?.attributes('for')
  return wrapper.find(`#${target ?? 'missing'}`)
}

function mountDialog(): ReturnType<typeof mount> {
  return mount(ArticleBulkEdit, { props: { ids, catalogue, open: true }, attachTo: document.body })
}

describe('ArticleBulkEdit', () => {
  beforeEach(() => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('needs a choice before it checks', () => {
    const wrapper = mountDialog()
    const check = wrapper.findAll('button').find((candidate) => candidate.text() === 'Controleren')
    expect(check?.attributes('disabled')).toBeDefined()
  })

  it('checks prices first, shows old and new and only then applies', async () => {
    const calls = stubFetch({
      'POST /api/articles/bulk-prices/preview': [200, pricePreview],
      'POST /api/articles/bulk-prices': [200, { done: 1, skipped: 0, scheduled: false }],
    })
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Verkoopprijs').setValue('raise')
    await wrapper.find('input').setValue('10')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(calls).toEqual(['POST /api/articles/bulk-prices/preview'])
    expect(wrapper.text()).toContain('1 artikel wordt aangepast')
    expect(wrapper.text()).toContain('22,00')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
    await flushPromises()
    expect(calls).toEqual(['POST /api/articles/bulk-prices/preview', 'POST /api/articles/bulk-prices'])
    expect(wrapper.emitted('done')?.[0]?.[0]).toContain('prijzen: 1 aangepast')
  })

  it('links a supplier after a check with the old and new one (TAK-0673)', async () => {
    const bodies: { url: string; body: Record<string, unknown> }[] = []
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      const body = JSON.parse(init?.body as string) as Record<string, unknown>
      bodies.push({ url, body })
      const answer = body.preview === true
        ? { changing: 1, unchanged: 2, rows: [{ id: ids[0], code: 'A-1', name: 'Artikel', before: [{ name: 'Bosta', preferred: true }], after: [{ name: 'Unidelta', preferred: true }], sale: { before: 2000, after: 3000 } }] }
        : { done: 1 }
      return Promise.resolve(new Response(JSON.stringify(answer), { status: 200, headers: { 'Content-Type': 'application/json' } }))
    })
    const wrapper = mountDialog()
    const field = selectOf(wrapper, 'Leverancier')
    expect(field.findAll('option').map((option) => option.text())).toEqual(['Geen verandering', 'Unidelta'])
    expect(wrapper.text()).not.toContain('Artikel heeft al een andere leverancier')
    await field.setValue(supplierId)
    expect((selectOf(wrapper, 'Artikel heeft al een andere leverancier').element as HTMLSelectElement).value).toBe('add')
    await selectOf(wrapper, 'Artikel heeft al een andere leverancier').setValue('replace')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('1 artikel wordt aangepast')
    expect(wrapper.text()).toContain('Bosta (voorkeur)')
    expect(wrapper.text()).toContain('Unidelta (voorkeur)')
    expect(wrapper.text()).toContain('Bij 2 artikelen verandert niets')
    expect(wrapper.text()).toContain('30,00')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
    await flushPromises()
    const choice = { ids, supplier_id: supplierId, mode: 'replace' }
    expect(bodies).toEqual([{ url: '/api/articles/bulk-supplier', body: { ...choice, preview: true } }, { url: '/api/articles/bulk-supplier', body: choice }])
    expect(wrapper.emitted('done')?.[0]?.[0]).toContain('leverancier: 1 artikel')
  })

  it('leaves the new sale price out when the category changes in the same go', async () => {
    vi.stubGlobal('fetch', (url: string) => Promise.resolve(new Response(JSON.stringify(url.includes('supplier')
      ? { changing: 1, unchanged: 0, rows: [{ id: ids[0], code: 'A-1', name: 'Artikel', before: [], after: [{ name: 'Unidelta', preferred: true }], sale: { before: 2000, after: 3000 } }] }
      : setPreview), { status: 200, headers: { 'Content-Type': 'application/json' } })))
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Leverancier').setValue(supplierId)
    await selectOf(wrapper, 'Categorie').setValue(categoryId)
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Unidelta (voorkeur)')
    expect(wrapper.text()).not.toContain('Verkoop volgens factor')
  })

  it('applies a relative price change once when a later part fails and the button is pressed again (TAK-0391)', async () => {
    const bodies: { url: string; body: Record<string, unknown> }[] = []
    let failFields = true
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      const body = JSON.parse(init?.body as string) as Record<string, unknown>
      bodies.push({ url, body })
      const answer = (status: number, data: unknown) => Promise.resolve(new Response(JSON.stringify(data), { status }))
      if (url.endsWith('/bulk-prices/preview')) return answer(200, pricePreview)
      if (url.endsWith('/bulk-prices')) return answer(200, { done: 1, skipped: 0, scheduled: false })
      if (body.preview === true) return answer(200, setPreview)
      return failFields ? answer(500, { message: 'Stuk' }) : answer(200, { action: 'set', done: 1, blocked: [] })
    })
    document.cookie = 'XSRF-TOKEN=test'
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Verkoopprijs').setValue('raise')
    await wrapper.find('input').setValue('10')
    await selectOf(wrapper, 'Laten leveren door leverancier').setValue('yes')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    // One article with two changes is not two articles.
    expect(wrapper.text()).toContain('Aantal artikelen per onderdeel: prijzen 1, gegevens 1.')
    const press = async (): Promise<void> => {
      await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
      await flushPromises()
    }
    await press()
    expect(wrapper.text()).toContain('Al gedaan: prijzen: 1 aangepast')
    expect(wrapper.emitted('partial')).toHaveLength(1)
    failFields = false
    // The page clears its selection when it reads the list again; the retry still goes to the same articles.
    await wrapper.setProps({ ids: [] })
    await press()
    expect(bodies[bodies.length - 1]?.body).toHaveProperty('ids', ids)
    const applied = bodies.filter(({ url }) => url.endsWith('/bulk-prices'))
    expect(applied).toHaveLength(1)
    expect(applied[0]?.body).toHaveProperty('basis', pricePreview.basis)
    expect(wrapper.emitted('done')?.[0]?.[0]).toContain('velden: 1 aangepast')
  })

  it('sends the effective date of the purchase price and says it is planned', async () => {
    const bodies: string[] = []
    stubFetch({
      'POST /api/articles/bulk-prices/preview': [200, { ...pricePreview, cost_effective_on: '2027-02-01', scheduled: true }],
      'POST /api/articles/bulk-prices': [200, { done: 1, skipped: 0, scheduled: true }],
    })
    const inner = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (typeof init?.body === 'string') bodies.push(init.body)
      return inner(input, init)
    })
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Inkoopprijs').setValue('raise')
    await wrapper.find('input').setValue('4')
    await wrapper.find('input[type="date"]').setValue('2027-02-01')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).toContain('"cost_effective_on":"2027-02-01"')
    expect(wrapper.text()).toContain('gaat in op 1 feb 2027')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
    await flushPromises()
    expect(wrapper.emitted('done')?.[0]?.[0]).toContain('prijzen: 1 ingepland op 1 feb 2027')
  })

  it('refuses a sale price and a factor together and an invalid amount', async () => {
    const calls = stubFetch({})
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Verkoopprijs').setValue('set')
    await selectOf(wrapper, 'Factor').setValue('set')
    for (const input of wrapper.findAll('input:not([type="file"])')) await input.setValue('2')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.text()).toContain('Kies óf een verkoopprijs óf een factor')
    await selectOf(wrapper, 'Factor').setValue('')
    await wrapper.find('input').setValue('abc')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.text()).toContain('Verkoopprijs: vul een bedrag groter dan 0 in.')
    expect(calls).toEqual([])
  })

  it('checks the other fields with old and new per article and sends them on confirm', async () => {
    const bodies: Record<string, unknown>[] = []
    vi.stubGlobal('fetch', (_url: string, init?: RequestInit) => {
      const body = JSON.parse(init?.body as string) as Record<string, unknown>
      bodies.push(body)
      const answer = body.preview === true ? setPreview : { action: 'set', done: 1, blocked: [] }
      return Promise.resolve(new Response(JSON.stringify(answer), { status: 200 }))
    })
    document.cookie = 'XSRF-TOKEN=test'
    const wrapper = mountDialog()
    await wrapper.find('input').setValue('Hunter')
    await selectOf(wrapper, 'Laten leveren door leverancier').setValue('yes')
    await selectOf(wrapper, 'Categorie').setValue(categoryId)
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).toMatchObject({ action: 'set', preview: true, brand: 'Hunter', supplier_delivers: true, category_id: categoryId })
    expect(wrapper.text()).toContain('Hunter')
    expect(wrapper.text()).toContain('Laten leveren door leverancier')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
    await flushPromises()
    expect(bodies[1]).toMatchObject({ action: 'set', brand: 'Hunter', supplier_delivers: true })
    expect(bodies[1]).not.toHaveProperty('preview')
    expect(wrapper.emitted('done')?.[0]?.[0]).toContain('velden: 1 aangepast')
  })

  it('says before saving which phased-out articles go to the archive at once (Melding: TAK-0589)', async () => {
    const bodies: Record<string, unknown>[] = []
    vi.stubGlobal('fetch', (_url: string, init?: RequestInit) => {
      bodies.push(JSON.parse(init?.body as string) as Record<string, unknown>)
      const answer = { ...setPreview, rows: [{ ...setPreview.rows[0], fields: [{ field: 'phase_out', before: false, after: true }] }], phase_out: { no_stock: 1, purchase_orders: ['IO-0001'], used_in: ['SET-1'] } }
      return Promise.resolve(new Response(JSON.stringify(answer), { status: 200 }))
    })
    document.cookie = 'XSRF-TOKEN=test'
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Uitlopend').setValue('yes')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).toMatchObject({ action: 'set', preview: true, phase_out: true })
    expect(wrapper.text()).toContain('1 artikel heeft geen voorraad en gaat meteen naar het archief')
    expect(wrapper.text()).toContain('Onderdeel van: SET-1.')
    expect(wrapper.text()).toContain('Nog in bestelling: IO-0001.')
  })

  it('sets the shipping class, or lets it follow the group or category again', async () => {
    const bodies: Record<string, unknown>[] = []
    vi.stubGlobal('fetch', (_url: string, init?: RequestInit) => {
      const body = JSON.parse(init?.body as string) as Record<string, unknown>
      bodies.push(body)
      const answer = body.preview === true ? { action: 'set', changing: 1, blocked: [], rows: [{ id: ids[0], code: 'A-1', name: 'Artikel', fields: [{ field: 'shipping_class_id', before: null, after: '0193a1c2-7d4e-7f00-8a00-0000000000c1' }] }] } : { action: 'set', done: 1, blocked: [] }
      return Promise.resolve(new Response(JSON.stringify(answer), { status: 200 }))
    })
    document.cookie = 'XSRF-TOKEN=test'
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Verzendklasse (webshop)').setValue('0193a1c2-7d4e-7f00-8a00-0000000000c1')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).toMatchObject({ action: 'set', preview: true, shipping_class_id: '0193a1c2-7d4e-7f00-8a00-0000000000c1' })
    expect(wrapper.text()).toContain('Europallet')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
    await flushPromises()
    expect(bodies[1]).toMatchObject({ action: 'set', shipping_class_id: '0193a1c2-7d4e-7f00-8a00-0000000000c1' })

    const again = mountDialog()
    await selectOf(again, 'Verzendklasse (webshop)').setValue('__follows__')
    await again.find('form').trigger('submit')
    await flushPromises()
    expect(bodies[2]).toMatchObject({ action: 'set', preview: true, shipping_class_clear: true })
    expect(bodies[2]).not.toHaveProperty('shipping_class_id')
  })

  it('shows a shipping class that is unknown to the list by its id, and works without a class list', async () => {
    const unknown = '0193a1c2-7d4e-7f00-8a00-0000000000c9'
    vi.stubGlobal('fetch', () => Promise.resolve(new Response(JSON.stringify({ action: 'set', changing: 1, blocked: [], rows: [{ id: ids[0], code: 'A-1', name: 'Artikel', fields: [{ field: 'shipping_class_id', before: unknown, after: null }] }] }), { status: 200 })))
    document.cookie = 'XSRF-TOKEN=test'
    const bare = { ...catalogue, shipping_classes: undefined }
    const wrapper = mount(ArticleBulkEdit, { props: { ids, catalogue: bare, open: true }, attachTo: document.body })
    await selectOf(wrapper, 'Verzendklasse (webshop)').setValue('__follows__')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain(unknown)
    expect(wrapper.text()).toContain('Volgt groep of categorie')
    const without = mount(ArticleBulkEdit, { props: { ids, catalogue: null, open: true }, attachTo: document.body })
    expect(selectOf(without, 'Verzendklasse (webshop)').findAll('option')).toHaveLength(2)
  })

  it('asks for the days when the stock status is nalevering and a valid offer percentage', async () => {
    const calls = stubFetch({})
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Voorraadstatus (webshop)').setValue('nalevering')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.text()).toContain('Voorraadstatus: Vul een aantal werkdagen in, of een bereik zoals 5-10.')
    await selectOf(wrapper, 'Voorraadstatus (webshop)').setValue('__keep__')
    await selectOf(wrapper, 'Aanbieding %').setValue('lower')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.text()).toContain('Aanbieding: vul een percentage groter dan 0 in')
    expect(calls).toEqual([])
  })

  it('archives through its own call after the check and goes back to step one', async () => {
    const calls = stubFetch({
      'POST /api/articles/bulk': [200, { action: 'archive', changing: 1, done: 1, blocked: [], rows: [] }],
    })
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Archief').setValue('archive')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('1 artikel wordt gearchiveerd')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Terug')?.trigger('click')
    expect(wrapper.find('form').exists()).toBe(true)
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
    await flushPromises()
    expect(calls).toEqual(['POST /api/articles/bulk', 'POST /api/articles/bulk', 'POST /api/articles/bulk'])
    expect(wrapper.emitted('done')?.[0]?.[0]).toContain('gearchiveerd: 1')
  })

  it('checks and applies an archive action and reports it', async () => {
    const calls = stubFetch({
      'POST /api/articles/bulk': [200, { action: 'archive', changing: 1, done: 1, blocked: [], rows: [] }],
    })
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Archief').setValue('archive')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('1 artikel wordt aangepast')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
    await flushPromises()
    expect(calls).toEqual(['POST /api/articles/bulk', 'POST /api/articles/bulk'])
    expect(wrapper.emitted('done')?.[0]?.[0]).toContain('gearchiveerd: 1')
  })

  it('needs days for a stock status of nalevering and a valid offer percentage', async () => {
    const calls = stubFetch({})
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Voorraadstatus (webshop)').setValue('nalevering')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.text()).toContain('Vul een aantal werkdagen in')
    await selectOf(wrapper, 'Voorraadstatus (webshop)').setValue('')
    await selectOf(wrapper, 'Aanbieding %').setValue('lower')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.text()).toContain('Aanbieding: vul een percentage')
    expect(calls).toEqual([])
  })

  it('shows what the server refuses at the check', async () => {
    stubFetch({ 'POST /api/articles/bulk': [500, { message: 'Stuk' }] })
    const wrapper = mountDialog()
    await selectOf(wrapper, 'Archief').setValue('restore')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Er ging iets mis')
  })
})
