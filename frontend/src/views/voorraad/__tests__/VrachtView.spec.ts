import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import VrachtView from '../VrachtView.vue'

const layerId = '0193a1c2-7d4e-7f00-8a00-000000120001'
const articleId = '0193a1c2-7d4e-7f00-8a00-0000000e0006'
const resolved = { mode: 'percentage', pct: '3', per_quantity: null, unit: '', source: 'standaard', warning: null }
const layer = {
  layer_id: layerId, article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling', received_at: '2026-12-10T09:00:00+01:00',
  quantity: '100', unit_cost_cents: 120, freight_cents: 360, freight_source: 'geschat', note: 'inkoop:IO2026-0004', invoices: '',
}
const plan = {
  amount_cents: 9000, basis: 'inkoopwaarde', warnings: [],
  lines: [{ layer_id: layerId, article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling', quantity: '100', unit_cost_cents: 120, rule: resolved, amount_cents: 9000 }],
}

const baseRoutes: Routes = {
  'GET /api/stock/freight/settings': [200, { default_pct: '3', units: [{ key: 'europallet', label: 'Europallet', ldm: '0.4' }] }],
  'GET /api/stock/freight/invoices': [200, { data: [] }],
  'GET /api/stock/freight/layers': [200, { data: [layer] }],
}

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({ ...baseRoutes, ...routes })
  const wrapper = mount(VrachtView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
}

/** The input under a field label. */
function field(wrapper: Awaited<ReturnType<typeof mountWith>>['wrapper'], label: string) {
  const labelElement = wrapper.findAll('label').find((element) => element.text().startsWith(label))
  return wrapper.get(`#${labelElement?.attributes('for') ?? 'missing'}`)
}

describe('VrachtView', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the setting and the receipts with their estimated freight', async () => {
    const { wrapper } = await mountWith()
    expect((field(wrapper, 'Standaardpercentage').element as HTMLInputElement).value).toBe('3')
    expect(wrapper.text()).toContain('UD.KBI.20.12 Koppeling')
    expect(wrapper.text()).toContain('(geschat)')
    expect(wrapper.text()).toContain('Nog geen vrachtfacturen geboekt.')
  })

  it('asks for an amount and a receipt before showing the split', async () => {
    const { wrapper, calls } = await mountWith()
    await wrapper.findAll('button').find((button) => button.text() === 'Verdeling tonen')?.trigger('click')
    expect(wrapper.text()).toContain('Vul een bedrag in en kies minstens één ontvangst.')
    expect(calls).not.toContain('POST /api/stock/freight/preview')
  })

  it('keeps the chosen file with the invoice after booking, and shows what failed', async () => {
    const restore = stubDialogMethods()
    const path = '/api/stock/files/freight-invoices/0193a1c2-7d4e-7f00-8a00-000000120002'
    const { wrapper, calls } = await mountWith({
      'POST /api/stock/freight/preview': [200, plan],
      'POST /api/stock/freight/invoices': [201, { ...plan, id: '0193a1c2-7d4e-7f00-8a00-000000120002' }],
      [`POST ${path}`]: [422, { message: 'x', errors: { file: ['Dit bestand is geen PDF.'] } }],
      [`GET ${path}`]: [200, { data: [] }],
    })
    await field(wrapper, 'Bedrag excl. btw').setValue('90,00')
    await field(wrapper, 'Factuurnummer').setValue('VF-1')
    await wrapper.get(`input[aria-label="Ontvangst UD.KBI.20.12 kiezen"]`).setValue(true)
    const input = wrapper.get('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'vf.pdf')] })
    await input.trigger('change')
    expect(wrapper.text()).toContain('vf.pdf')
    await wrapper.findAll('button').find((button) => button.text() === 'Verdeling tonen')?.trigger('click')
    await flushPromises()
    await wrapper.findAll('form')[1]?.trigger('submit')
    await flushPromises()
    expect(calls.sent(`POST ${path}`)).toMatchObject({ block: 'vracht', kind: 'vrachtfactuur' })
    expect(wrapper.text()).toContain('Vrachtfactuur VF-1 geboekt.')
    const dialog = wrapper.get('dialog[aria-label="Bestanden bij vrachtfactuur VF-1"]')
    expect(dialog.text()).toContain('Niet bewaard: Dit bestand is geen PDF.')
    restore()
  })

  it('shows the split and books the invoice', async () => {
    const { wrapper, calls } = await mountWith({
      'POST /api/stock/freight/preview': [200, plan],
      'POST /api/stock/freight/invoices': [201, { ...plan, id: '0193a1c2-7d4e-7f00-8a00-000000120002' }],
    })
    await field(wrapper, 'Bedrag excl. btw').setValue('90,00')
    await field(wrapper, 'Factuurnummer').setValue('VF-1')
    await wrapper.get(`input[aria-label="Ontvangst UD.KBI.20.12 kiezen"]`).setValue(true)
    await wrapper.findAll('button').find((button) => button.text() === 'Verdeling tonen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Verdeeld naar inkoopwaarde.')
    expect(wrapper.text()).toContain('3% (standaardpercentage)')
    await wrapper.findAll('form')[1]?.trigger('submit')
    await flushPromises()
    expect(calls.sent('POST /api/stock/freight/invoices')).toEqual({ amount_cents: 9000, carrier: '', invoice_date: '', invoice_number: 'VF-1', layer_ids: [layerId], note: '' })
    expect(wrapper.text()).toContain('Vrachtfactuur VF-1 geboekt.')
  })

  it('shows a duplicate invoice in general', async () => {
    const { wrapper } = await mountWith({ 'POST /api/stock/freight/invoices': [409, { message: 'Deze vrachtfactuur is al geboekt.', code: 'duplicate_invoice' }] })
    await field(wrapper, 'Bedrag excl. btw').setValue('90')
    await wrapper.get(`input[aria-label="Ontvangst UD.KBI.20.12 kiezen"]`).setValue(true)
    await wrapper.findAll('form')[1]?.trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Deze vrachtfactuur is al geboekt.')
  })

  it('disables saving the setting without the right beheer', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: ['voorraad'] }] }))
    const { wrapper } = await mountWith()
    expect(wrapper.text()).toContain('Opslaan kan alleen met het recht Beheer.')
    expect(field(wrapper, 'Standaardpercentage').attributes('disabled')).toBeDefined()
  })

  it('sends the key of every unit back, so the freight rules keep finding it (Melding: TAK-0525)', async () => {
    const settings = { default_pct: '3', units: [{ key: 'container-40ft', label: '40ft container', ldm: '12' }] }
    const { wrapper } = await mountWith({ 'GET /api/stock/freight/settings': [200, settings], 'PUT /api/stock/freight/settings': [200, settings] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    await field(wrapper, 'Standaardpercentage').setValue('4')
    await wrapper.findAll('button').find((button) => button.text() === '+ Eenheid')?.trigger('click')
    const added = wrapper.findAll('.unit-row')[1]?.findAll('input')
    await added?.[0]?.setValue('Rolcontainer')
    await added?.[1]?.setValue('0,8')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    const put = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(put?.[1]?.body as string)).toEqual({ default_pct: '4', units: [{ key: 'container-40ft', label: '40ft container', ldm: '12' }, { label: 'Rolcontainer', ldm: '0.8' }] })
  })
})
