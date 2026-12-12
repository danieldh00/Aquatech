import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { customerBusiness, customerPage, customerPrivate } from '@/__tests__/klanten-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import KlantenView from '../KlantenView.vue'
import { klantenRouter } from './klanten-router'

const firstPage = 'GET /api/customers?page=1&per_page=25'

async function mountWith(routes: Routes = {}, path = '/klanten') {
  const calls = stubFetch({ [firstPage]: [200, customerPage([customerPrivate, customerBusiness])], ...routes })
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const router = await klantenRouter(path)
  const wrapper = mount(KlantenView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls, router, fetchSpy }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('KlantenView', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    vi.useRealTimers()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('lists the customers with group and sign-in in words', async () => {
    const { wrapper } = await mountWith()
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(2)
    expect(rows[0]?.text()).toContain('Jan de Boer')
    expect(rows[0]?.text()).toContain('Particulier')
    expect(rows[0]?.text()).toContain('Kan inloggen')
    expect(rows[1]?.text()).toContain('Tuinen van Dijk B.V.')
    expect(rows[1]?.text()).toContain('Groothandel')
    expect(rows[0]?.get('a').attributes('href')).toBe(`/klanten/${customerPrivate.id}`)
  })

  it('searches on the server after a short pause in typing', async () => {
    vi.useFakeTimers()
    const { wrapper, calls } = await mountWith({ 'GET /api/customers?q=bo&page=1&per_page=25': [200, customerPage([customerPrivate])] })
    await wrapper.get('input[type="search"]').setValue('b')
    await wrapper.get('input[type="search"]').setValue('bo')
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    expect(calls.filter((call) => call.includes('q='))).toEqual(['GET /api/customers?q=bo&page=1&per_page=25'])
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
  })

  it('creates a customer and opens its card', async () => {
    const { wrapper, router, fetchSpy } = await mountWith({ 'POST /api/customers': [201, { customer: customerPrivate }] })
    await button(wrapper, 'Nieuwe klant').trigger('click')
    await wrapper.get('#new-customer-form input').setValue('Jan de Boer')
    await wrapper.get('#new-customer-form').trigger('submit')
    await flushPromises()
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'POST')
    expect(JSON.parse(call?.[1]?.body as string)).toMatchObject({ name: 'Jan de Boer', customer_group: 'particulier', company_name: null })
    expect(router.currentRoute.value.fullPath).toBe(`/klanten/${customerPrivate.id}`)
  })

  it('shows the field errors of a refused customer', async () => {
    const { wrapper } = await mountWith({ 'POST /api/customers': [422, { message: 'Ongeldig', errors: { name: ['Vul een naam in.'] } }] })
    await button(wrapper, 'Nieuwe klant').trigger('click')
    await wrapper.get('#new-customer-form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Vul een naam in.')
  })

  it('sends an old link with ?id= straight to the card', async () => {
    const { router } = await mountWith({}, `/klanten?id=${customerPrivate.id}`)
    expect(router.currentRoute.value.fullPath).toBe(`/klanten/${customerPrivate.id}`)
  })
})
