import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { ALL_RIGHTS } from '@/__tests__/all-rights'
import { fakeApi, owner, routeFetcher, signIn, type Routes } from '@/__tests__/fake-api'
import { handDocumentToNewOrder } from '@/api/purchasing'
import { articleId, lineId, orderDetail, orderId, supplierId } from '@/__tests__/purchasing-fixtures'
import { askConfirm as askConfirmDialog } from '@/components/ui/ask-confirm'
import { refreshSession, resetSessionForTests } from '@/session'

import InkooporderView from '../InkooporderView.vue'

vi.mock('@/components/ui/ask-confirm', () => ({ askConfirm: vi.fn(() => Promise.resolve(true)) }))
const askConfirm = vi.mocked(askConfirmDialog)

const show = `GET /api/purchasing/orders/${orderId}`
const files = `/api/stock/files/orders/${orderId}`
const orderFile = {
  id: '0193a1c2-7d4e-7f00-8a00-000000130001', block: 'inkoop', kind: 'orderbevestiging', name: 'bevestiging.pdf', size: 8, created_at: '2027-01-02T10:00:00+01:00', by: 'Eigenaar', freight_invoice: null,
}
const receive = `POST /api/purchasing/orders/${orderId}/receive`
const suppliers = { data: [{ id: supplierId, name: 'Groothandel Noord', code: null, contact_name: null, email: null, phone: null, city: null, archived: false }], total: 1, page: 1, per_page: 200 }

/** Like stubFetch, but also keeps the request bodies; the route table can be changed between requests. */
function stubWithBodies(routes: Routes) {
  const calls: string[] = []
  const bodies: unknown[] = []
  const keys: (string | null)[] = []
  const answer = routeFetcher(routes, calls)
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    if (typeof init?.body === 'string') bodies.push(JSON.parse(init.body))
    if (init?.method === 'POST') keys.push(new Headers(init.headers).get('Idempotency-Key'))
    return answer(input, init)
  })
  return { calls, bodies, keys }
}

async function mountAt(id: string, routes: Routes, query: Record<string, string> = {}) {
  const table: Routes = { 'GET /api/suppliers?page=1&per_page=200': [200, suppliers], ...routes }
  const stub = stubWithBodies(table)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/inkooporders', name: 'purchase-orders', component: { template: '<div />' } },
      { path: '/inkooporders/:id', name: 'purchase-order', component: InkooporderView },
    ],
  })
  await router.push({ name: 'purchase-order', params: { id }, query })
  await router.isReady()
  const wrapper = mount(InkooporderView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, table, router, ...stub }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('InkooporderView', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    restoreDialog = stubDialogMethods()
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    restoreDialog()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('books a receipt with the open quantity and what it had seen', async () => {
    const { wrapper, calls, bodies } = await mountAt(orderId, {
      [show]: [200, orderDetail()],
      [receive]: [200, orderDetail({ status: 'ontvangen', open_quantity: '0' }, { received_quantity: '10', open_quantity: '0' })],
    })
    const input = wrapper.get('input[aria-label="Nu ontvangen UD.KBI.20.12"]')
    expect((input.element as HTMLInputElement).value).toBe('10')
    await input.setValue('4,5')
    await button(wrapper, 'Ontvangst boeken').trigger('click')
    await flushPromises()
    expect(calls).toContain(receive)
    expect(bodies[bodies.length - 1]).toEqual({ lines: [{ line_id: lineId, quantity: '4.5', seen: '0' }] })
    expect(wrapper.text()).toContain('volledig ontvangen')
  })

  it('asks before receiving more than is open and then sends allow_over', async () => {
    const { wrapper, table, bodies } = await mountAt(orderId, {
      [show]: [200, orderDetail()],
      [receive]: [409, { message: 'Van Koppeling staat nog 10 open; meer ontvangen vraagt om een bevestiging.', code: 'over_received' }],
    })
    await wrapper.get('input[aria-label="Nu ontvangen UD.KBI.20.12"]').setValue('12')
    await button(wrapper, 'Ontvangst boeken').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('meer ontvangen vraagt om een bevestiging')

    table[receive] = [200, orderDetail({ status: 'ontvangen' }, { received_quantity: '12', open_quantity: '0' })]
    await button(wrapper, 'Ja, toch ontvangen').trigger('click')
    await flushPromises()
    expect(bodies[bodies.length - 1]).toEqual({ lines: [{ line_id: lineId, quantity: '12', seen: '0' }], allow_over: true })
    expect(wrapper.text()).not.toContain('Ja, toch ontvangen')
  })

  it('reloads the order when it changed meanwhile', async () => {
    const { wrapper, calls } = await mountAt(orderId, {
      [show]: [200, orderDetail()],
      [receive]: [409, { message: 'De inkooporder is intussen gewijzigd of ontvangen. Open hem opnieuw.', code: 'changed' }],
    })
    await button(wrapper, 'Ontvangst boeken').trigger('click')
    await flushPromises()
    expect(calls.filter((call) => call === show)).toHaveLength(2)
    expect(wrapper.text()).toContain('intussen gewijzigd')
  })

  it('shows the backup supplier of a line', async () => {
    const { wrapper } = await mountAt(orderId, {
      [show]: [200, orderDetail({ status: 'concept' }, { backup: { preferred_supplier_name: 'Hunter', extra_per_unit_cents: 15, extra_cents: 150 } })],
    })
    expect(wrapper.text()).toContain('Backup-leverancier: voorkeur Hunter')
    expect(wrapper.text()).toMatch(/€\s0,15/)
  })

  it('shows the purchase pack of a line and keeps it when saving', async () => {
    const packed = orderDetail({ status: 'concept' }, { quantity: '40', open_quantity: '40', unit_cost_cents: 90, amount_cents: 3600, pack: { name: 'doos', qty: 40, count: '1' } })
    const { wrapper, bodies } = await mountAt(orderId, {
      [show]: [200, packed],
      [`PUT /api/purchasing/orders/${orderId}`]: [200, packed],
    })
    expect(wrapper.text()).toContain('1 × doos van 40 st')
    await button(wrapper, 'Opslaan').trigger('click')
    await flushPromises()
    const body = bodies[bodies.length - 1] as { lines: Record<string, unknown>[] }
    expect(body.lines[0]).toMatchObject({ article_id: articleId, quantity: '40', unit_cost_cents: 90, pack_name: 'doos', pack_qty: 40 })
  })

  it('shows a pack without a whole number of packs', async () => {
    const { wrapper } = await mountAt(orderId, {
      [show]: [200, orderDetail({ status: 'concept' }, { pack: { name: 'zak', qty: 10, count: null } })],
    })
    expect(wrapper.text()).toContain('Verpakking: zak van 10 st')
  })

  it('asks before a phased-out article goes on the order (Melding: TAK-0589)', async () => {
    const article = {
      id: articleId, code: 'OUD-1', name: 'Koppeling', unit: 'st', ean: null, category_id: null, sub_group_id: null, is_group: false, group_id: null,
      sub_items_count: 0, cost_price_cents: 120, sale_price_cents: 228, price_mode: 'factor', archived: false, phase_out: true,
    }
    const { wrapper } = await mountAt('nieuw', { 'GET /api/articles?q=oud&page=1&per_page=20': [200, { data: [article], total: 1, page: 1, per_page: 20 }] }, { direct: '1' })
    await wrapper.get('select').setValue(supplierId)
    await wrapper.get('input[type="search"]').setValue('oud')
    await new Promise((resolve) => setTimeout(resolve, 350))
    await flushPromises()
    askConfirm.mockResolvedValueOnce(false)
    await button(wrapper, 'Toevoegen').trigger('click')
    await flushPromises()
    expect(wrapper.find('input[aria-label="Aantal OUD-1"]').exists()).toBe(false)
    askConfirm.mockResolvedValueOnce(true)
    await button(wrapper, 'Toevoegen').trigger('click')
    await flushPromises()
    expect(wrapper.find('input[aria-label="Aantal OUD-1"]').exists()).toBe(true)
  })

  it('creates a receipt without an order from a searched article', async () => {
    const article = {
      id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling', unit: 'st', ean: null, category_id: null, sub_group_id: null, is_group: false, group_id: null,
      sub_items_count: 0, cost_price_cents: 120, sale_price_cents: 228, price_mode: 'factor', archived: false,
    }
    const created = orderDetail({ id: orderId, status: 'ontvangen', origin: 'ontvangst' })
    const { wrapper, bodies, router } = await mountAt('nieuw', {
      'GET /api/articles?q=kop&page=1&per_page=20': [200, { data: [article, { ...article, id: supplierId, code: 'GROEP', is_group: true }], total: 2, page: 1, per_page: 20 }],
      'POST /api/purchasing/orders/received': [201, created],
      [show]: [200, created],
    }, { direct: '1' })
    expect(wrapper.find('h1').text()).toBe('Ontvangst zonder order')
    await wrapper.get('select').setValue(supplierId)
    await wrapper.get('input[type="search"]').setValue('kop')
    // Real time: the search waits for typing to stop (fake timers would confuse Vue's event timestamps).
    await new Promise((resolve) => setTimeout(resolve, 350))
    await flushPromises()
    expect(wrapper.text()).not.toContain('GROEP')
    await button(wrapper, 'Toevoegen').trigger('click')
    expect(wrapper.text()).toContain('de prijs van deze leverancier wordt ingevuld')
    await wrapper.get('input[aria-label="Aantal UD.KBI.20.12"]').setValue('3')
    await button(wrapper, 'Ontvangst boeken').trigger('click')
    await flushPromises()
    expect(bodies[bodies.length - 1]).toEqual({
      supplier_id: supplierId, expected_on: null, notes: '', supplier_reference: '',
      lines: [{ article_id: articleId, quantity: '3', unit_cost_cents: null, supplier_sku: '' }],
    })
    expect(router.currentRoute.value.params.id).toBe(orderId)
  })

  it('sends a failed receipt again with the same key, so it is booked once', async () => {
    const article = {
      id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling', unit: 'st', ean: null, category_id: null, sub_group_id: null, is_group: false, group_id: null,
      sub_items_count: 0, cost_price_cents: 120, sale_price_cents: 228, price_mode: 'factor', archived: false,
    }
    const store = 'POST /api/purchasing/orders/received'
    const { wrapper, table, keys } = await mountAt('nieuw', {
      'GET /api/articles?q=kop&page=1&per_page=20': [200, { data: [article], total: 1, page: 1, per_page: 20 }],
      [store]: [500, { message: 'Server Error' }],
      [show]: [200, orderDetail()],
    }, { direct: '1' })
    await wrapper.get('select').setValue(supplierId)
    await wrapper.get('input[type="search"]').setValue('kop')
    await new Promise((resolve) => setTimeout(resolve, 350))
    await flushPromises()
    await button(wrapper, 'Toevoegen').trigger('click')
    await wrapper.get('input[aria-label="Aantal UD.KBI.20.12"]').setValue('3')
    await button(wrapper, 'Ontvangst boeken').trigger('click')
    await flushPromises()

    table[store] = [201, orderDetail({ status: 'ontvangen', origin: 'ontvangst' })]
    await button(wrapper, 'Ontvangst boeken').trigger('click')
    await flushPromises()
    expect(keys).toHaveLength(2)
    expect(keys[0]).toMatch(/^[\w-]{8,}$/)
    expect(keys[1]).toBe(keys[0])
  })

  it('offers the packs of the supplier for an article added by hand', async () => {
    const article = {
      id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling', unit: 'st', ean: null, category_id: null, sub_group_id: null, is_group: false, group_id: null,
      sub_items_count: 0, cost_price_cents: 120, sale_price_cents: 228, price_mode: 'factor', archived: false,
    }
    const created = orderDetail({ id: orderId, status: 'ontvangen', origin: 'ontvangst' })
    const { wrapper, bodies } = await mountAt('nieuw', {
      'GET /api/articles?q=kop&page=1&per_page=20': [200, { data: [article], total: 1, page: 1, per_page: 20 }],
      [`GET /api/purchasing/suppliers/${supplierId}/packs?article_id=${articleId}`]: [200, { packs: [{ name: 'doos', qty: 40, supplier_sku: 'X-40', cost_price_cents: 3600 }] }],
      'POST /api/purchasing/orders/received': [201, created],
      [show]: [200, created],
    }, { direct: '1' })
    await wrapper.get('select').setValue(supplierId)
    await wrapper.get('input[type="search"]').setValue('kop')
    await new Promise((resolve) => setTimeout(resolve, 350))
    await flushPromises()
    await button(wrapper, 'Toevoegen').trigger('click')
    await flushPromises()
    const choice = wrapper.get('select[aria-label="Verpakking UD.KBI.20.12"]')
    expect(choice.text()).toContain('doos van 40 st')
    await choice.setValue('0')
    expect(wrapper.text()).toContain('Prijs per stuk en artikelnummer volgen uit de verpakking.')
    expect((wrapper.get('input[aria-label="Aantal UD.KBI.20.12"]').element as HTMLInputElement).value).toBe('40')
    await choice.setValue('')
    expect(wrapper.text()).not.toContain('volgen uit de verpakking')
    await choice.setValue('0')
    await button(wrapper, 'Ontvangst boeken').trigger('click')
    await flushPromises()
    expect(bodies[bodies.length - 1]).toMatchObject({
      lines: [{ article_id: articleId, quantity: '40', unit_cost_cents: null, supplier_sku: '', pack_name: 'doos', pack_qty: 40 }],
    })
  })

  it('warns about a quantity that is no full box and rounds it up with one click (TAK-0672)', async () => {
    const other = '0193a1c2-7d4e-7f00-8a00-0000000000ee'
    const concept = orderDetail({ status: 'concept' }, { quantity: '25', open_quantity: '25' })
    const perBox = (supplier: string): string => `GET /api/purchasing/suppliers/${supplier}/order-quantities?article_ids[]=${articleId}`
    const { wrapper, bodies, calls } = await mountAt(orderId, {
      'GET /api/suppliers?page=1&per_page=200': [200, { ...suppliers, data: [...suppliers.data, { ...suppliers.data[0], id: other, name: 'Ander' }] }],
      [show]: [200, concept],
      [perBox(supplierId)]: [200, { order_quantities: [{ article_id: articleId, order_qty: 20 }] }],
      [perBox(other)]: [200, { order_quantities: [] }],
      [`PUT /api/purchasing/orders/${orderId}`]: [200, concept],
    })
    const quantity = wrapper.get('input[aria-label="Aantal UD.KBI.20.12"]')
    expect(wrapper.text()).toContain('Gaat per 20.')
    // The typed number can still be saved.
    await button(wrapper, 'Opslaan').trigger('click')
    await flushPromises()
    expect(bodies[bodies.length - 1]).toMatchObject({ lines: [{ quantity: '25' }] })
    await button(wrapper, 'Maak er 40 van').trigger('click')
    expect((quantity.element as HTMLInputElement).value).toBe('40')
    for (const [typed, warned] of [['40', false], ['60', false], ['12,5', true], ['', false], ['61', true]] as const) {
      await quantity.setValue(typed)
      expect({ typed, warned: wrapper.text().includes('Gaat per 20.') }).toEqual({ typed, warned })
    }
    const supplier = wrapper.get('select')
    await supplier.setValue(other)
    await flushPromises()
    expect(wrapper.text()).not.toContain('Gaat per')
    await supplier.setValue(supplierId)
    await flushPromises()
    expect(wrapper.text()).toContain('Gaat per 20.')
    expect(calls.filter((call) => call === perBox(supplierId))).toHaveLength(1)
  })

  it('says nothing about boxes at a receipt or a line in a purchase pack', async () => {
    const { wrapper, calls } = await mountAt(orderId, { [show]: [200, orderDetail()] })
    expect(calls.some((call) => call.includes('order-quantities'))).toBe(false)
    wrapper.unmount()
    const packed = await mountAt(orderId, {
      [show]: [200, orderDetail({ status: 'concept' }, { quantity: '10', open_quantity: '10', pack: { name: 'zak', qty: 10, count: '1' } })],
      [`GET /api/purchasing/suppliers/${supplierId}/order-quantities?article_ids[]=${articleId}`]: [200, { order_quantities: [{ article_id: articleId, order_qty: 20 }] }],
    })
    expect(packed.wrapper.text()).not.toContain('Gaat per')
  })

  it('fills a receipt from a supplier document and sends the freight', async () => {
    const proposal = {
      kind: 'orderbevestiging', supplier_id: supplierId, supplier_name: 'Groothandel Noord', document_number: '2026-4411', document_date: '2026-12-01', freight_cents: 8500,
      lines: [
        { description: 'Koppeling', supplier_sku: 'K-1', ean: '', quantity: '4', unit: 'st', unit_cost_cents: 11990, discount_pct: '45', article_id: articleId, article_code: 'UD.KBI.20.12', article_name: 'Koppeling', article_unit: 'stuk', match: 'suggestion' },
        { description: 'Onbekend ding', supplier_sku: '', ean: '', quantity: '1', unit: '', unit_cost_cents: null, discount_pct: null, article_id: null, article_code: null, article_name: null, article_unit: null, match: 'none' },
      ],
    }
    const { wrapper, bodies, calls } = await mountAt('nieuw', {
      'POST /api/purchasing/documents/read': [200, { proposal }],
      'POST /api/purchasing/orders/received': [201, orderDetail()],
      [`GET ${files}`]: [200, { data: [] }],
      [`POST ${files}`]: [201, { data: [orderFile] }],
      [show]: [200, orderDetail()],
    }, { direct: '1' })
    const input = wrapper.get('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['%PDF-1.4'], 'bevestiging.pdf', { type: 'application/pdf' })] })
    await input.trigger('change')
    await flushPromises()
    expect(wrapper.text()).toContain('1 regels ingelezen, waarvan 1 op omschrijving gekoppeld')
    expect(wrapper.text()).toContain('Onbekend ding')
    expect((wrapper.get('input[aria-label="Aantal UD.KBI.20.12"]').element as HTMLInputElement).value).toBe('4')
    await button(wrapper, 'Ontvangst boeken').trigger('click')
    await flushPromises()
    expect(bodies[bodies.length - 1]).toMatchObject({ freight_cents: 8500, supplier_reference: '2026-4411', lines: [{ quantity: '4', unit_cost_cents: 11990, supplier_sku: 'K-1' }] })
    // The document that was read stays with the receipt (Melding: TAK-0677).
    expect(calls).toContain(`POST ${files}`)
    expect(wrapper.get('[data-test="order-files"]').text()).toContain('bevestiging.pdf')
  })

  it('shows the files of an order only with the right for purchase prices', async () => {
    const routes: Routes = { [show]: [200, orderDetail({ status: 'besteld' })], [`GET ${files}`]: [200, { data: [orderFile] }] }
    const { wrapper } = await mountAt(orderId, routes)
    expect(wrapper.get('[data-test="order-files"] a').attributes('href')).toBe(`/api/stock/files/${orderFile.id}`)
    wrapper.unmount()
    await signIn(ALL_RIGHTS.filter((right) => right !== 'gegevens.inkoopprijzen'))
    const without = await mountAt(orderId, routes)
    expect(without.wrapper.find('[data-test="order-files"]').exists()).toBe(false)
    expect(without.calls).not.toContain(`GET ${files}`)
  })

  it('shows the error when the document cannot be read', async () => {
    const { wrapper } = await mountAt('nieuw', { 'POST /api/purchasing/documents/read': [409, { code: 'disabled', message: 'Inlezen met AI staat uit.' }] }, { direct: '1' })
    const input = wrapper.get('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['%PDF-1.4'], 'x.pdf', { type: 'application/pdf' })] })
    await input.trigger('change')
    await flushPromises()
    expect(wrapper.text()).toContain('Inlezen met AI staat uit.')
  })

  /** Fills in a new order and orders it at once, with this answer to the ordering. */
  async function placeNew(place: [number, unknown]) {
    const mounted = await mountAt('nieuw', {
      'POST /api/purchasing/orders': [201, orderDetail({ status: 'concept' })],
      [`POST /api/purchasing/orders/${orderId}/place`]: place,
      [show]: [200, orderDetail()],
    })
    await mounted.wrapper.get('select').setValue(supplierId)
    await button(mounted.wrapper, 'Bestellen').trigger('click')
    await flushPromises()
    return mounted
  }

  it('moves to the order after ordering a new one directly (TAK-0388)', async () => {
    const { wrapper, router } = await placeNew([200, orderDetail()])
    expect(router.currentRoute.value.params.id).toBe(orderId)
    expect(wrapper.text()).toContain('is besteld')
    expect(wrapper.find('input[aria-label="Nu ontvangen UD.KBI.20.12"]').exists()).toBe(true)
  })

  it('moves to the saved concept and says why when ordering a new one fails (TAK-0388)', async () => {
    const { wrapper, router } = await placeNew([409, { message: 'Deze order heeft geen regels.', code: 'empty' }])
    expect(router.currentRoute.value.params.id).toBe(orderId)
    expect(wrapper.text()).toContain('Deze order heeft geen regels.')
  })

  const forCustomer = { web_order_id: '0193a1c2-7d4e-7f00-8a00-0000000f0101', origin: 'klantorder', delivery: null, parcels: [], supplier_link: null, mail_sent_at: null, mail_sent_to: '' }

  it('orders to the address on the screen, also when that was not saved yet (TAK-0661)', async () => {
    const address = { name: 'Klant', street: 'Dorpsstraat 1', postcode: '1234 AB', city: 'Nunspeet', country: 'NL' }
    const concept = orderDetail({ status: 'concept', ...forCustomer, delivery: { kind: 'klant', address, lines: [] } })
    const put = `PUT /api/purchasing/orders/${orderId}/delivery`
    const place = `POST /api/purchasing/orders/${orderId}/place`
    const routes: Record<string, [number, unknown]> = {
      [show]: [200, concept],
      [put]: [422, { message: 'Ongeldig', errors: { 'delivery.street': ['Vul dit in.'] } }],
      [`PUT /api/purchasing/orders/${orderId}`]: [200, concept],
      [place]: [200, { ...concept, status: 'besteld' }],
    }
    const { wrapper, table, calls } = await mountAt(orderId, routes)
    const street = wrapper.findAll('input').find((input) => input.element.value === 'Dorpsstraat 1')
    await street?.setValue('')
    await button(wrapper, 'Bestellen').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Het afleveradres kon niet worden opgeslagen.')
    expect(calls).not.toContain(place)
    table[put] = [200, concept]
    await street?.setValue('Achterom 2')
    await button(wrapper, 'Bestellen').trigger('click')
    await flushPromises()
    expect(calls).toContain(place)
  })

  it('saves the typed lines before a concept is mailed to the supplier (TAK-0388)', async () => {
    const mail = `GET /api/purchasing/orders/${orderId}/mail`
    const update = `PUT /api/purchasing/orders/${orderId}`
    const { wrapper, table, calls, bodies } = await mountAt(orderId, {
      [show]: [200, orderDetail({ status: 'concept', ...forCustomer })],
      [update]: [422, { message: 'Ongeldig', errors: { lines: ['Ongeldig'] } }],
      [mail]: [200, { to: 'a@b.nl', subject: 'Order', text: 'Beste', sent_at: null, sent_to: '' }],
    })
    await wrapper.get('input[aria-label="Aantal UD.KBI.20.12"]').setValue('20')
    await button(wrapper, 'Goedkeuren en versturen').trigger('click')
    await flushPromises()
    expect(calls).not.toContain(mail)
    expect(wrapper.text()).toContain('De wijzigingen in de inkooporder konden niet worden opgeslagen.')

    table[update] = [200, orderDetail({ status: 'concept', ...forCustomer }, { quantity: '20' })]
    await button(wrapper, 'Goedkeuren en versturen').trigger('click')
    await flushPromises()
    expect(bodies[bodies.length - 1]).toMatchObject({ lines: [{ quantity: '20' }] })
    expect(calls.indexOf(mail)).toBeGreaterThan(calls.lastIndexOf(update))
  })

  it('keeps typed receive quantities when the link of the supplier is made (TAK-0388)', async () => {
    const { wrapper } = await mountAt(orderId, {
      [show]: [200, orderDetail(forCustomer)],
      [`POST /api/purchasing/orders/${orderId}/supplier-link`]: [200, orderDetail({ ...forCustomer, supplier_link: { url: 'https://hub.test/app/track#t=abc', expires_at: '2027-04-01T00:00:00Z' } })],
    })
    await wrapper.get('input[aria-label="Nu ontvangen UD.KBI.20.12"]').setValue('4')
    await button(wrapper, 'Link maken').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De nieuwe link staat klaar.')
    expect((wrapper.get('input[aria-label="Nu ontvangen UD.KBI.20.12"]').element as HTMLInputElement).value).toBe('4')
  })

  it('asks before leaving with unsaved lines (TAK-0388)', async () => {
    const { wrapper, router } = await mountAt(orderId, { [show]: [200, orderDetail({ status: 'concept' })] })
    await wrapper.get('input[aria-label="Aantal UD.KBI.20.12"]').setValue('20')
    void router.push('/inkooporders')
    await flushPromises()
    expect(router.currentRoute.value.params.id).toBe(orderId)
    expect(document.body.textContent).toContain('niet-opgeslagen wijzigingen in: Inkooporder.')
  })

  const value = (wrapper: ReturnType<typeof mount>, label: string) => (wrapper.get(`input[aria-label="${label}"]`).element as HTMLInputElement).value
  const otherSupplier = '0193a1c2-7d4e-7f00-8a00-0000000f0009'
  const twoSuppliers = { ...suppliers, data: [...suppliers.data, { ...suppliers.data[0], id: otherSupplier, name: 'Rain' }], total: 2 }

  it('drops the price and number of the old supplier when another one is chosen (TAK-0532)', async () => {
    const { wrapper, bodies } = await mountAt(orderId, {
      'GET /api/suppliers?page=1&per_page=200': [200, twoSuppliers],
      [show]: [200, orderDetail({ status: 'concept' }, { pack: { name: 'doos', qty: 10, count: '1' } })],
      [`PUT /api/purchasing/orders/${orderId}`]: [200, orderDetail({ status: 'concept' })],
    })
    await wrapper.get('select').setValue(otherSupplier)
    expect(value(wrapper, 'Prijs per eenheid UD.KBI.20.12')).toBe('')
    await wrapper.get('select').setValue(supplierId)
    expect(value(wrapper, 'Prijs per eenheid UD.KBI.20.12')).toBe('1,20')
    expect(wrapper.text()).toContain('1 × doos van 10 st')

    await wrapper.get('input[aria-label="Prijs per eenheid UD.KBI.20.12"]').setValue('1,50')
    await wrapper.get('select').setValue(otherSupplier)
    await button(wrapper, 'Opslaan').trigger('click')
    await flushPromises()
    expect(bodies[bodies.length - 1]).toMatchObject({ supplier_id: otherSupplier })
    expect((bodies[bodies.length - 1] as { lines: unknown[] }).lines).toEqual([{ article_id: articleId, quantity: '10', unit_cost_cents: 150, supplier_sku: '' }])
  })

  /** Reads a document with one line on a new order; `packs` as the server counted them. */
  async function readLine(line: Record<string, unknown>, query: Record<string, string> = {}, freight: number | null = null) {
    const proposal = {
      kind: 'factuur', supplier_id: supplierId, supplier_name: 'Groothandel Noord', document_number: '', document_date: null, freight_cents: freight,
      lines: [{ description: 'Koppeling', supplier_sku: 'K-1', ean: '', quantity: '2', unit: 'zak', unit_cost_cents: 1100, discount_pct: null, article_id: articleId, article_code: 'UD.KBI.20.12', article_name: 'Koppeling', article_unit: 'st', match: 'sure', ...line }],
    }
    if (query.direct === undefined) handDocumentToNewOrder(new File(['%PDF-1.4'], 'factuur.pdf', { type: 'application/pdf' }))
    const mounted = await mountAt('nieuw', { 'POST /api/purchasing/documents/read': [200, { proposal }] }, query)
    if (query.direct === undefined) return mounted
    const input = mounted.wrapper.get('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['%PDF-1.4'], 'factuur.pdf', { type: 'application/pdf' })] })
    await input.trigger('change')
    await flushPromises()
    return mounted
  }

  it('counts a document line in packs as pieces (TAK-0532)', async () => {
    const pack = { name: 'Zak', qty: 10, supplier_sku: 'Z-10', cost_price_cents: 1100, quantity: '20', unit_cost_cents: 110 }
    const { wrapper } = await readLine({ packs: [pack] }, { direct: '1' })
    expect(value(wrapper, 'Aantal UD.KBI.20.12')).toBe('20')
    expect(value(wrapper, 'Prijs per eenheid UD.KBI.20.12')).toBe('1,10')
    expect(value(wrapper, 'Artikelnummer leverancier UD.KBI.20.12')).toBe('K-1')
    expect(wrapper.text()).toContain('Document: 2 zak. Omgerekend naar st.')

    await wrapper.get('select[aria-label="Verpakking UD.KBI.20.12"]').setValue('')
    expect(value(wrapper, 'Aantal UD.KBI.20.12')).toBe('2')
    expect(value(wrapper, 'Prijs per eenheid UD.KBI.20.12')).toBe('11,00')
    expect(wrapper.text()).toContain('controleer het aantal en de prijs')
  })

  it('asks for a check when the document counts in a unit without a pack (TAK-0532)', async () => {
    const { wrapper } = await readLine({ packs: [] }, { direct: '1' })
    expect(value(wrapper, 'Aantal UD.KBI.20.12')).toBe('2')
    expect(wrapper.text()).toContain('Document: 2 zak. Deze regel telt per st: controleer het aantal en de prijs.')
  })

  it('fills a quantity with three decimals the Dutch way and names the freight of an order (TAK-0532)', async () => {
    const { wrapper } = await readLine({ quantity: '2.125', unit: 'stuks' }, {}, 8500)
    expect(value(wrapper, 'Aantal UD.KBI.20.12')).toBe('2,125')
    expect(wrapper.text()).not.toContain('Document: ')
    expect(wrapper.text()).toMatch(/Op het document staat €\s85,00 vracht: vul die na de ontvangst in/)
  })

  it('finishes an order that the supplier delivered to the customer (TAK-0532)', async () => {
    const direct = { ...forCustomer, delivery: { kind: 'klant', address: null, lines: [] } }
    const deliver = `POST /api/purchasing/orders/${orderId}/delivered`
    const { wrapper, calls } = await mountAt(orderId, {
      [show]: [200, orderDetail(direct)],
      [deliver]: [200, orderDetail({ ...direct, status: 'ontvangen' }, { received_quantity: '10', open_quantity: '0' })],
    })
    expect(wrapper.text()).not.toContain('Ontvangst boeken')
    expect(wrapper.find('input[aria-label="Nu ontvangen UD.KBI.20.12"]').exists()).toBe(false)
    await button(wrapper, 'Geleverd bij klant').trigger('click')
    expect(calls).not.toContain(deliver)
    await button(wrapper, 'Ja, geleverd').trigger('click')
    await flushPromises()
    expect(calls).toContain(deliver)
    expect(wrapper.text()).toContain('is afgerond als geleverd bij de klant')
  })
})
