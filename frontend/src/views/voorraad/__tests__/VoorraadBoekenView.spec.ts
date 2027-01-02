import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'
import { rememberBookSelection } from '@/api/stockBooking'
import { saveFile } from '@/utils/save-file'

import VoorraadBoekenView from '../VoorraadBoekenView.vue'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

const first = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const second = '0193a1c2-7d4e-7f00-8a00-0000000e0002'
const ids = [first, second]
const category = '0193a1c2-7d4e-7f00-8a00-0000000c0001'
const catalogue = {
  categories: [{ id: category, parent_id: null, level: 1, name: 'Unidelta tyleen koppelingen', sort: 0, price_factor: null, archived: false, article_count: 2 }],
  brands: [],
  kinds: [],
  units: [],
  suppliers: [],
  vat_rates: [21, 9, 0],
  kpis: { articles: 2, article_groups: 1, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'none', rounding_direction: 'up' },
}
const lines = [
  { article_id: ids[0], code: '14-1', name: '16 x 1/2', unit: 'st', group_code: '14', group_name: 'Unidelta PE knie', on_hand: '0', cost_price_cents: 112, transport_cost_cents: 3, landed_cents: 115 },
  { article_id: ids[1], code: '14-2', name: '20 x 1/2', unit: 'st', group_code: '14', group_name: 'Unidelta PE knie', on_hand: '12', cost_price_cents: 118, transport_cost_cents: 3, landed_cents: 121 },
]
const preview = {
  counts: { wijzigt: 1, ongewijzigd: 0, overgeslagen: 0, fout: 0 },
  totals: { value_difference_cents: 5600, without_price: 0 },
  rows: [{ line: 2, code: '14-1', name: '16 x 1/2', status: 'wijzigt', problems: [], warnings: [], changes: [{ label: 'Voorraad', from: '0', to: '50 (+50)' }], value_difference_cents: 5600 }],
}
const bookLinesPath = 'POST /api/stock/book-lines'

/** The screen guards leaving, so it needs a router. */
function mountView() {
  router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<div />' } }, { path: '/ergens', component: { template: '<div />' } }] })
  return mount(VoorraadBoekenView, { attachTo: document.body, global: { plugins: [router] } })
}
let router: Router

/** Signs in a user with exactly these rights. */
async function signIn(...rights: string[]) {
  resetSessionForTests()
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights }] }))
}

describe('VoorraadBoekenView', () => {
  beforeEach(() => signIn('voorraad.bewerken', 'voorraad.correctie', 'gegevens.inkoopprijzen'))

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.clearAllMocks()
    sessionStorage.clear()
  })

  it('groups the categories per main category in tree order, also after choosing one (TAK-0368)', async () => {
    const uuid = (suffix: string): string => `0193a1c2-7d4e-7f00-8a00-0000000c00${suffix}`
    const row = (suffix: string, parent: string | null, level: number, sort: number, name: string) => ({ ...catalogue.categories[0], id: uuid(suffix), parent_id: parent === null ? null : uuid(parent), level, sort, name })
    // As the API sends them: per level, then by sort across all main categories.
    const mixed = [
      row('11', null, 1, 10, 'Pomp en techniek'), row('12', null, 1, 20, 'Beregening'),
      row('13', '12', 2, 10, 'Sproeiers'), row('14', '11', 2, 10, 'Bronpompen'), row('15', '12', 2, 20, 'Druppelslangen'),
      row('16', '14', 3, 10, 'Aansluitkasten'), row('17', '13', 3, 20, 'Pop-up sproeiers'),
    ]
    stubFetch({ 'GET /api/articles/catalogue': [200, { ...catalogue, categories: mixed }], 'POST /api/stock/book-lines': [200, { data: [] }] })
    const wrapper = mountView()
    await flushPromises()
    const options = (): string[] => wrapper.findAll('select').find((select) => /Kies een categorie|Categorie toevoegen/.test(select.text()))?.findAll('option').slice(1).map((option) => option.text()) ?? []
    const tree = [
      'Pomp en techniek', 'Pomp en techniek › Bronpompen', 'Pomp en techniek › Bronpompen › Aansluitkasten',
      'Beregening', 'Beregening › Sproeiers', 'Beregening › Sproeiers › Pop-up sproeiers', 'Beregening › Druppelslangen',
    ]
    expect(options()).toEqual(tree)

    await wrapper.findAll('select').find((select) => select.text().includes('Kies een categorie'))?.setValue(uuid('14'))
    await flushPromises()
    expect(options()).toEqual(tree.filter((label) => label !== 'Pomp en techniek › Bronpompen'))
  })

  it('lists nothing until a category is chosen, then lists the articles under their group', async () => {
    const calls = stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], [bookLinesPath]: [200, { data: lines }] })
    const wrapper = mountView()
    await flushPromises()
    expect(wrapper.text()).toContain('Kies een categorie of leverancier')
    expect(calls).not.toContain(bookLinesPath)

    const pick = wrapper.findAll('select').find((select) => select.text().includes('Kies een categorie'))
    await pick?.setValue(category)
    await flushPromises()

    expect(calls).toContain(bookLinesPath)
    expect(wrapper.text()).toContain('14 Unidelta PE knie')
    expect(wrapper.text()).toContain('14-2')
    expect(wrapper.get('[data-test="book-check"]').attributes('disabled')).toBeDefined()
  })

  it('shows the stock after booking, checks the filled lines and books after the check', async () => {
    rememberBookSelection(ids)
    const calls = stubFetch({
      'GET /api/articles/catalogue': [200, catalogue],
      'POST /api/stock/book-lines': [200, { data: lines }],
      'POST /api/stock/bulk-book': [200, preview],
    })
    const wrapper = mountView()
    await flushPromises()
    expect(wrapper.get('[data-test="book-selection"]').text()).toContain('2 gekozen artikelen')

    await wrapper.get('[data-test="qty-14-1"]').setValue('50')
    expect(wrapper.text()).toContain('1 regels ingevuld, 50 stuks')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-test="book-value"]').text()).toContain('56,00')
    expect(calls.filter((call) => call === 'POST /api/stock/bulk-book')).toHaveLength(1)
    expect(calls.sent('POST /api/stock/bulk-book')).toEqual({ kind: 'ontvangst', note: '', rows: [{ code: '14-1', quantity: '50', cost_price: '1.12' }] })
  })

  it('downloads the Excel of the listed articles', async () => {
    const calls = stubFetch({
      'GET /api/articles/catalogue': [200, catalogue],
      [bookLinesPath]: [200, { data: lines }],
      'POST /api/stock/book-sheet': [200, { x: 1 }],
    })
    const wrapper = mountView()
    await flushPromises()
    await wrapper.findAll('select').find((select) => select.text().includes('Kies een categorie'))?.setValue(category)
    await flushPromises()
    await wrapper.get('[data-test="book-download"]').trigger('click')
    await flushPromises()

    expect(calls).toContain('POST /api/stock/book-sheet')
    expect(saveFile).toHaveBeenCalledTimes(1)
  })

  it('books only a receipt, without any price, for a colleague without purchase prices (TAK-0350)', async () => {
    await signIn('voorraad.bewerken')
    rememberBookSelection([first])
    const hidden = lines.slice(0, 1).map((line) => ({ article_id: line.article_id, code: line.code, name: line.name, unit: line.unit, group_code: '', group_name: '', on_hand: line.on_hand }))
    stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], 'POST /api/stock/book-lines': [200, { data: hidden }] })
    const wrapper = mountView()
    await flushPromises()
    expect(wrapper.get('[data-test="book-kind"]').findAll('option').map((option) => option.text())).toEqual(['Ontvangst (erbij)'])
    expect(wrapper.get('table.book').text()).toContain('14-1')
    expect(wrapper.text()).not.toMatch(/prijs|transport|waarde/i)
  })

  it('refuses to check a quantity it cannot read and reads "1.250" as a thousand', async () => {
    rememberBookSelection(ids)
    const calls = stubFetch({
      'GET /api/articles/catalogue': [200, catalogue],
      'POST /api/stock/book-lines': [200, { data: lines }],
      'POST /api/stock/bulk-book': [200, preview],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mountView()
    await flushPromises()
    await wrapper.get('[data-test="qty-14-1"]').setValue('1.250')
    await wrapper.get('[data-test="qty-14-2"]').setValue('tien')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()
    expect(calls).not.toContain('POST /api/stock/bulk-book')
    expect(wrapper.get('[data-test="qty-14-2"]').attributes('aria-invalid')).toBe('true')

    await wrapper.get('[data-test="qty-14-2"]').setValue('')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()
    const post = fetchSpy.mock.calls.find(([url, init]) => init?.method === 'POST' && url === '/api/stock/bulk-book')
    expect(JSON.parse(post?.[1]?.body as string)).toMatchObject({ rows: [{ code: '14-1', quantity: '1250' }] })
  })

  async function filled(routes: Parameters<typeof stubFetch>[0] = {}) {
    rememberBookSelection(ids)
    stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], 'POST /api/stock/book-lines': [200, { data: lines }], 'POST /api/stock/bulk-book': [200, preview], ...routes })
    const wrapper = mountView()
    await flushPromises()
    await wrapper.get('[data-test="qty-14-1"]').setValue('10')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="book-apply"]').exists()).toBe(true)
    return wrapper
  }

  it.each([
    ['telling', '', { note: '' }],
    ['afboeken', 'breuk/verlies', { reason: 'breuk/verlies' }],
  ])('sends the chosen kind "%s" with the lines (TAK-0547)', async (kind, reason, extra) => {
    rememberBookSelection(ids)
    const calls = stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], 'POST /api/stock/book-lines': [200, { data: lines }], 'POST /api/stock/bulk-book': [200, preview] })
    const wrapper = mountView()
    await flushPromises()
    await wrapper.get('[data-test="book-kind"]').setValue(kind)
    if (reason !== '') {
      const field = wrapper.findAll('label').find((label) => label.text() === 'Reden')?.attributes('for') ?? ''
      await wrapper.get(`[id="${field}"]`).setValue(reason)
    }
    await wrapper.get('[data-test="qty-14-1"]').setValue('10')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/stock/bulk-book')).toMatchObject({ kind, rows: [{ code: '14-1', quantity: '10' }], ...extra })
  })

  it('keeps chosen files for the receipt until it is booked, then uploads them to that booking (TAK-0677)', async () => {
    const wrapper = await filled()
    const input = wrapper.get('[data-test="files-pick-inkoop"] input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['%PDF-1.4'], 'pakbon.pdf')] })
    await input.trigger('change')
    const answer = (body: unknown, status = 200) => Promise.resolve(new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } }))
    // A file that only changes other fields: an article was updated, but there is no receipt (TAK-0689).
    const booked = { updated: 1, unchanged: 0, skipped: 0, failed: [], already_booked: [] as unknown[], receipts: 0 }
    let batch = ''
    const uploads: string[] = []
    vi.stubGlobal('fetch', vi.fn((url: string, init?: RequestInit) => {
      if (url.startsWith('/api/stock/files/')) {
        if (init?.method === 'POST') uploads.push(url)
        return answer({ data: [] })
      }
      if (url !== '/api/stock/bulk-book') return answer({ data: lines })
      const body = JSON.parse(init?.body as string) as { batch?: string }
      if (body.batch === undefined) return answer(preview)
      batch = body.batch
      return answer(booked)
    }))
    await wrapper.get('[data-test="book-apply"]').trigger('click')
    await flushPromises()
    expect(uploads).toEqual([])
    expect(wrapper.find('[data-test="booked-files"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="book-files"]').text()).toContain('pakbon.pdf')

    booked.receipts = 1
    await wrapper.get('[data-test="qty-14-1"]').setValue('10')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()
    await wrapper.get('[data-test="book-apply"]').trigger('click')
    await flushPromises()
    expect(uploads).toEqual([`/api/stock/files/bookings/${batch}`])
    expect(wrapper.find('[data-test="booked-files"]').exists()).toBe(true)
    expect(wrapper.get('[data-test="book-files"]').text()).not.toContain('pakbon.pdf')
  })

  it('asks before the next booking when a file of the last one is not kept yet (TAK-0677)', async () => {
    const restore = stubDialogMethods()
    const wrapper = await filled()
    const batches: string[] = []
    const answer = (body: unknown, status = 200) => Promise.resolve(new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } }))
    vi.stubGlobal('fetch', vi.fn((url: string, init?: RequestInit) => {
      if (url.startsWith('/api/stock/files/')) return init?.method === 'POST' ? answer({ message: 'x', errors: { file: ['Te groot.'] } }, 422) : answer({ data: [] })
      if (url !== '/api/stock/bulk-book') return answer({ data: lines })
      const body = JSON.parse(init?.body as string) as { batch?: string }
      if (body.batch === undefined) return answer(preview)
      batches.push(body.batch)
      return answer({ updated: 1, unchanged: 0, skipped: 0, failed: [], already_booked: [], receipts: 1 })
    }))
    const input = wrapper.get('[data-test="files-pick-inkoop"] input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['%PDF-1.4'], 'pakbon.pdf')] })
    await input.trigger('change')
    await wrapper.get('[data-test="book-apply"]').trigger('click')
    await flushPromises()
    expect(wrapper.get('[data-test="booked-files"]').text()).toContain('Niet bewaard: Te groot.')

    await wrapper.get('[data-test="qty-14-1"]').setValue('5')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()
    const press = async (label: string): Promise<void> => {
      await wrapper.get('[data-test="book-apply"]').trigger('click')
      await flushPromises()
      Array.from(document.querySelectorAll('dialog[open] button')).find((button): button is HTMLButtonElement => button.textContent.trim() === label)?.click()
      await flushPromises()
    }
    await press('Terug')
    expect(batches).toHaveLength(1)
    expect(wrapper.get('[data-test="booked-files"]').text()).toContain('pakbon.pdf')
    await press('Toch boeken')
    expect(batches).toHaveLength(2)
    restore()
  })

  it('offers files only for a receipt, and only with the right for purchase prices (TAK-0677)', async () => {
    const wrapper = await filled()
    expect(wrapper.find('[data-test="book-files"]').exists()).toBe(true)
    await wrapper.get('[data-test="book-kind"]').setValue('telling')
    expect(wrapper.find('[data-test="book-files"]').exists()).toBe(false)
    await signIn('voorraad.bewerken', 'voorraad.correctie')
    expect((await filled()).find('[data-test="book-files"]').exists()).toBe(false)
  })

  it('drops the check when the kind, a quantity or a price changes after it', async () => {
    const wrapper = await filled()
    await wrapper.get('[data-test="book-kind"]').setValue('telling')
    expect(wrapper.find('[data-test="book-apply"]').exists()).toBe(false)
    await wrapper.get('[data-test="book-kind"]').setValue('ontvangst')
    expect(wrapper.find('[data-test="book-apply"]').exists()).toBe(true)
    await wrapper.get('[data-test="qty-14-1"]').setValue('100')
    expect(wrapper.find('[data-test="book-apply"]').exists()).toBe(false)
  })

  it('repeats a lost booking under the same key and gives changed input a new one', async () => {
    const wrapper = await filled()
    const keys: string[] = []
    const answer = (body: unknown) => Promise.resolve(new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } }))
    vi.stubGlobal('fetch', vi.fn((_url: string, init?: RequestInit) => {
      const body = JSON.parse(init?.body as string) as { batch?: string }
      if (body.batch === undefined) return answer(preview)
      keys.push(body.batch)
      return Promise.reject(new TypeError('offline'))
    }))
    await wrapper.get('[data-test="book-apply"]').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('dan wordt niets dubbel geboekt')
    await wrapper.get('[data-test="book-apply"]').trigger('click')
    await flushPromises()
    await wrapper.get('[data-test="qty-14-1"]').setValue('11')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()
    await wrapper.get('[data-test="book-apply"]').trigger('click')
    await flushPromises()

    expect(keys).toHaveLength(3)
    expect(keys[1]).toBe(keys[0])
    expect(keys[2]).not.toBe(keys[0])
  })

  it('reads a filled-in Excel file from the top of the page without a category (TAK-0407)', async () => {
    const calls = stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], 'POST /api/stock/bulk-book': [200, preview] })
    const wrapper = mountView()
    await flushPromises()
    expect(wrapper.get('[data-test="book-upload"]').attributes('disabled')).toBeUndefined()
    expect(wrapper.get('[data-test="book-download"]').attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('Downloaden kan zodra je een categorie of leverancier kiest')

    const field = wrapper.get<HTMLInputElement>('[data-test="book-file"]')
    const click = vi.spyOn(field.element, 'click').mockImplementation(() => undefined)
    await wrapper.get('[data-test="book-upload"]').trigger('click')
    expect(click).toHaveBeenCalledOnce()
    Object.defineProperty(field.element, 'files', { configurable: true, value: [new File(['x'], 'beginvoorraad.xlsx')] })
    await field.trigger('change')
    expect(wrapper.get('[data-test="book-summary"]').text()).toContain('beginvoorraad.xlsx')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()

    expect(calls).toContain('POST /api/stock/bulk-book')
    expect(wrapper.get('[data-test="book-apply"]').text()).toContain('Boeken (1)')
    await wrapper.get('[data-test="book-file-clear"]').trigger('click')
    expect(wrapper.find('[data-test="book-apply"]').exists()).toBe(false)
  })

  it('adds freight to booked receipts from the file only, and shows the freight of the whole file (TAK-0679)', async () => {
    const calls = stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], [bookLinesPath]: [200, { data: lines }], 'POST /api/stock/bulk-book': [200, { ...preview, totals: { ...preview.totals, freight_cents: 41500 } }] })
    const wrapper = mountView()
    await flushPromises()
    await wrapper.findAll('select').find((select) => select.text().includes('Kies een categorie'))?.setValue(category)
    await flushPromises()
    await wrapper.get('[data-test="qty-14-1"]').setValue('50')
    await wrapper.get('[data-test="book-kind"]').setValue('transport')
    expect(wrapper.get('[data-test="book-transport-note"]').text()).toContain('hetzelfde bestand')
    expect(wrapper.find('[data-test="qty-14-1"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="book-check"]').attributes('disabled')).toBeDefined()

    const field = wrapper.get<HTMLInputElement>('[data-test="book-file"]')
    Object.defineProperty(field.element, 'files', { configurable: true, value: [new File(['x'], 'ontvangst.xlsx')] })
    await field.trigger('change')
    await wrapper.get('[data-test="book-check"]').trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/stock/bulk-book')
    expect(wrapper.get('[data-test="book-freight"]').text().replace(/\s/g, ' ')).toContain('415,00')
  })

  it('offers freight for booked receipts only to whoever sees purchase prices (TAK-0679)', async () => {
    await signIn('voorraad.bewerken', 'voorraad.correctie')
    stubFetch({ 'GET /api/articles/catalogue': [200, catalogue] })
    const wrapper = mountView()
    await flushPromises()
    expect(wrapper.get('[data-test="book-kind"]').findAll('option').map((option) => option.attributes('value'))).toEqual(['ontvangst', 'afboeken', 'telling'])
  })

  describe('typed quantities (TAK-0530)', () => {
    const third = { ...lines[1], article_id: '0193a1c2-7d4e-7f00-8a00-0000000e0003', code: '15-1', group_code: '15', group_name: 'Kraan' }
    const other = '0193a1c2-7d4e-7f00-8a00-0000000c0002'
    const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000f0001'
    let answer: unknown[]
    let restoreDialog: () => void

    beforeEach(() => { restoreDialog = stubDialogMethods() })
    afterEach(() => {
      restoreDialog()
      document.body.innerHTML = ''
    })

    async function typed() {
      answer = lines
      const catalogueWithTwo = { ...catalogue, categories: [...catalogue.categories, { ...catalogue.categories[0], id: other, name: 'Kranen' }], suppliers: [{ id: supplierId, name: 'Leverancier A', archived: false }] }
      stubFetch({ 'GET /api/articles/catalogue': [200, catalogueWithTwo] })
      const rest = globalThis.fetch
      vi.stubGlobal('fetch', vi.fn((url: string, init?: RequestInit) => (url.endsWith('/book-lines') ? Promise.resolve(new Response(JSON.stringify({ data: answer }))) : rest(url, init))))
      const wrapper = mountView()
      await flushPromises()
      const pickCategory = async (id: string) => {
        await wrapper.findAll('select').find((select) => /Kies een categorie|Categorie toevoegen/.test(select.text()))?.setValue(id)
        await flushPromises()
      }
      await pickCategory(category)
      await wrapper.get('[data-test="qty-14-1"]').setValue('50')
      await wrapper.get('input[aria-label="Inkoopprijs voor 14-1"]').setValue('1,99')
      return { wrapper, pickCategory }
    }
    const value = (wrapper: ReturnType<typeof mountView>, selector: string) => wrapper.get<HTMLInputElement>(selector).element.value
    const answerDialog = async (text: string) => {
      const button = [...document.querySelectorAll('button')].find((item) => item.textContent.trim() === text)
      if (button === undefined) throw new Error(`button "${text}" not found`)
      button.click()
      await flushPromises()
    }

    it('stay when a category is added', async () => {
      const { wrapper, pickCategory } = await typed()
      answer = [...lines, third]
      await pickCategory(other)
      expect(value(wrapper, '[data-test="qty-14-1"]')).toBe('50')
      expect(value(wrapper, 'input[aria-label="Inkoopprijs voor 14-1"]')).toBe('1,99')
      expect(value(wrapper, 'input[aria-label="Inkoopprijs voor 15-1"]')).toBe('1,18')
    })

    it('only leave the list after a question, and a refusal puts the choice back', async () => {
      const { wrapper } = await typed()
      const supplier = () => wrapper.findAll('select').find((select) => select.text().includes('Leverancier A'))
      answer = [third]
      await supplier()?.setValue(supplierId)
      await flushPromises()
      expect(document.body.textContent).toContain('Bij 1 artikel dat uit de lijst gaat heb je al een aantal ingevuld.')
      await answerDialog('Lijst laten staan')
      expect(value(wrapper, '[data-test="qty-14-1"]')).toBe('50')
      expect(supplier()?.element.value).toBe('')

      await supplier()?.setValue(supplierId)
      await flushPromises()
      await answerDialog('Weghalen')
      expect(wrapper.find('[data-test="qty-14-1"]').exists()).toBe(false)
      expect(wrapper.find('[data-test="qty-15-1"]').exists()).toBe(true)
    })

    it('are asked about when the user leaves the screen', async () => {
      const { wrapper } = await typed()
      void router.push('/ergens')
      await flushPromises()
      expect(wrapper.text()).toContain('Je hebt niet-opgeslagen wijzigingen in: Ingevulde aantallen')
      expect(router.currentRoute.value.path).not.toBe('/ergens')
      await wrapper.get('[data-test="qty-14-1"]').setValue('')
      await router.push('/ergens')
      expect(router.currentRoute.value.path).toBe('/ergens')
    })

    it('says for a count that it applies at the moment of booking (TAK-0548)', async () => {
      const { wrapper } = await typed()
      expect(wrapper.text()).not.toContain('op het moment van boeken')
      await wrapper.get('[data-test="book-kind"]').setValue('telling')
      expect(wrapper.get('[data-test="book-count-note"]').text()).toContain('De telling geldt op het moment van boeken')
    })
  })
})
