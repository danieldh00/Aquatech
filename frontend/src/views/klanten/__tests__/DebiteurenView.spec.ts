import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { customerPrivate, debtor, debtorPage } from '@/__tests__/klanten-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'
import { saveFile } from '@/utils/save-file'

import DebiteurenView from '../DebiteurenView.vue'
import { klantenRouter } from './klanten-router'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

const linked = debtor(1, 'Jan de Boer', { customer_id: customerPrivate.id, contact: 'Jan' })
const loose = debtor(2, 'Losse koper')

async function mountWith(routes: Routes = {}, path = '/debiteuren') {
  const calls = stubFetch({ 'GET /api/debtors?page=1&per_page=25': [200, debtorPage([linked, loose])], ...routes })
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const router = await klantenRouter(path)
  const wrapper = mount(DebiteurenView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls, fetchSpy }
}

describe('DebiteurenView', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('lists the debtors with number and a link to the customer', async () => {
    const { wrapper } = await mountWith()
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(2)
    expect(rows[0]?.text()).toContain('1000')
    expect(rows[0]?.get('a').attributes('href')).toBe(`/klanten/${customerPrivate.id}`)
    expect(rows[1]?.find('a').exists()).toBe(false)
  })

  it('exports the debtors of the current search to Excel', async () => {
    const { calls, wrapper } = await mountWith({ 'GET /api/debtors/export': [200, 'PK'] })
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/debtors/export')
    expect(saveFile).toHaveBeenCalledTimes(1)
  })

  it('starts with the search from the customer card', async () => {
    const { calls, wrapper } = await mountWith({ 'GET /api/debtors?q=1000&page=1&per_page=25': [200, debtorPage([linked])] }, '/debiteuren?zoek=1000')
    expect(calls).toContain('GET /api/debtors?q=1000&page=1&per_page=25')
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
  })

  it('changes a debtor and sends empty fields as null', async () => {
    const { wrapper, fetchSpy } = await mountWith({ [`PUT /api/debtors/${loose.id}`]: [200, { ...loose, contact: 'Kees' }] })
    const edit = wrapper.findAll('tbody tr')[1]?.get('button')
    await edit?.trigger('click')
    const inputs = wrapper.findAll('#debtor-form input')
    await inputs[1]?.setValue('Kees')
    await wrapper.get('#debtor-form').trigger('submit')
    await flushPromises()
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(call?.[1]?.body as string)).toEqual({ name: 'Losse koper', contact: 'Kees', address: null, email: 'klant2@example.com', phone: null, vat_number: null })
    expect(wrapper.findAll('tbody tr')[1]?.text()).toContain('Kees')
  })

  it('keeps the invoice totals of the row after a change (Melding: TAK-0394)', async () => {
    const totals = { ...loose, invoice_count: 3, open_cents: 12345, last_invoice: '2026-12-01' }
    const { wrapper } = await mountWith({ 'GET /api/debtors?page=1&per_page=25': [200, debtorPage([linked, totals])], [`PUT /api/debtors/${loose.id}`]: [200, { ...loose, contact: 'Kees' }] })
    await wrapper.findAll('tbody tr')[1]?.get('button').trigger('click')
    await wrapper.get('#debtor-form').trigger('submit')
    await flushPromises()
    expect(wrapper.findAll('tbody tr')[1]?.text()).toContain('123,45')
  })
})
