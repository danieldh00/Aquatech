import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { orderSummary, supplierId } from '@/__tests__/purchasing-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import { takeHandedDocument } from '@/api/purchasing'
import { saveFile } from '@/utils/save-file'

import InkoopordersView from '../InkoopordersView.vue'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

const firstPage = 'GET /api/purchasing/orders?status=open&page=1&per_page=25'
const suppliers = 'GET /api/suppliers?page=1&per_page=200'
const page = (data: unknown[]) => ({ data, total: data.length, page: 1, per_page: 25 })

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({
    [firstPage]: [200, page([orderSummary])],
    [suppliers]: [200, { data: [{ id: supplierId, name: 'Groothandel Noord', code: null, contact_name: null, email: null, phone: null, city: null, archived: false }], total: 1, page: 1, per_page: 200 }],
    ...routes,
  })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/inkooporders', name: 'purchase-orders', component: InkoopordersView },
      { path: '/inkooporders/:id', name: 'purchase-order', component: { template: '<div />' } },
    ],
  })
  await router.push('/inkooporders')
  await router.isReady()
  const wrapper = mount(InkoopordersView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls, router }
}

describe('InkoopordersView', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights, 'voorraad'] }] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists the open orders with status, total and a link', async () => {
    const { wrapper, calls } = await mountWith()
    expect(calls).toContain(firstPage)
    const row = wrapper.findAll('tbody tr')[0]
    expect(row?.text()).toContain('IO2026-0001')
    expect(row?.text()).toContain('Groothandel Noord')
    expect(row?.text()).toContain('Besteld')
    expect(row?.text()).toMatch(/€\s12,00/)
    expect(row?.find('a').attributes('href')).toContain(`/inkooporders/${orderSummary.id}`)
  })

  it('filters on status and supplier on the server', async () => {
    const byStatus = 'GET /api/purchasing/orders?status=ontvangen&page=1&per_page=25'
    const bySupplier = `GET /api/purchasing/orders?status=ontvangen&supplier_id=${supplierId}&page=1&per_page=25`
    const { wrapper, calls } = await mountWith({ [byStatus]: [200, page([])], [bySupplier]: [200, page([])] })
    const [status, supplier] = wrapper.findAll('select')
    await status?.setValue('ontvangen')
    await flushPromises()
    expect(calls).toContain(byStatus)
    expect(wrapper.text()).toContain('Geen inkooporders gevonden.')
    await supplier?.setValue(supplierId)
    await flushPromises()
    expect(calls).toContain(bySupplier)
  })

  it('shows only receipts without an order when asked', async () => {
    const receipts = 'GET /api/purchasing/orders?status=open&origin=ontvangst&page=1&per_page=25'
    const { wrapper, calls } = await mountWith({ [receipts]: [200, page([])] })
    await wrapper.find('input[type="checkbox"]').setValue(true)
    await flushPromises()
    expect(calls).toContain(receipts)
  })

  it('filters on the creation date and exports the same filters to Excel', async () => {
    const dated = 'GET /api/purchasing/orders?status=open&from=2026-03-01&to=2026-03-31&page=1&per_page=25'
    const exported = 'GET /api/purchasing/orders/export?status=open&from=2026-03-01&to=2026-03-31&page=1&per_page=25'
    const { wrapper, calls } = await mountWith({ [dated]: [200, page([])], [exported]: [200, 'PK'] })
    await wrapper.find('#io-from').setValue('2026-03-01')
    await wrapper.find('#io-to').setValue('2026-03-31')
    await flushPromises()
    expect(calls).toContain(dated)
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Excel')
    await button?.trigger('click')
    await flushPromises()
    expect(calls.some((call) => call.startsWith('GET /api/purchasing/orders/export?') && call.includes('from=2026-03-01'))).toBe(true)
    expect(saveFile).toHaveBeenCalled()
  })

  it('starts a receipt without an order', async () => {
    const { wrapper, router } = await mountWith()
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Ontvangst zonder order')
    await button?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/inkooporders/nieuw?direct=1')
  })

  it('hands a picked supplier document to a new order', async () => {
    const { wrapper, router } = await mountWith()
    const file = new File(['%PDF'], 'bevestiging.pdf', { type: 'application/pdf' })
    const input = wrapper.get('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
    await input.trigger('change')
    await flushPromises()
    expect(router.currentRoute.value.params.id).toBe('nieuw')
    expect(takeHandedDocument()).toBe(file)
    expect(takeHandedDocument()).toBeNull()
  })
})
