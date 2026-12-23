import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import CustomerOnAccountCard from '../CustomerOnAccountCard.vue'

const ID = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
const PATH = `/api/customers/${ID}/on-account`

function putBody(fetchSpy: ReturnType<typeof vi.spyOn>): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
  return call === undefined ? null : JSON.parse(call[1]?.body as string)
}

async function mountCard(onAccount: Record<string, unknown>, answer: Record<string, unknown> = onAccount) {
  stubFetch({ [`GET ${PATH}`]: [200, { on_account: onAccount }], [`PUT ${PATH}`]: [200, { on_account: answer }] })
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(CustomerOnAccountCard, { props: { customerId: ID }, attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

describe('CustomerOnAccountCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('is off by default and allows on account with a maximum in cents', async () => {
    const { wrapper, fetchSpy } = await mountCard(
      { allowed: false, limit_cents: null, open_cents: 0, overdue: false },
      { allowed: true, limit_cents: 250050, open_cents: 84500, overdue: true },
    )
    expect(wrapper.text()).toContain('Deze klant betaalt vooraf.')
    expect(wrapper.find('input[inputmode="decimal"]').exists()).toBe(false)

    await wrapper.get('input[type="checkbox"]').setValue(true)
    await wrapper.get('input[inputmode="decimal"]').setValue('2500,50')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toEqual({ allowed: true, limit_cents: 250050 })
    expect(wrapper.text()).toContain('845,00')
    expect(wrapper.text()).toContain('Er is een verlopen factuur.')
  })

  it('sends no maximum for an empty field and refuses a wrong amount', async () => {
    const { wrapper, fetchSpy } = await mountCard({ allowed: true, limit_cents: 1000, open_cents: 0, overdue: false })
    await wrapper.get('input[inputmode="decimal"]').setValue('abc')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toBeNull()
    await wrapper.get('input[inputmode="decimal"]').setValue('')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toEqual({ allowed: true, limit_cents: null })
  })
})
