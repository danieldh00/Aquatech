import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { leaveApp } from '@/utils/leave'

import KoppelenView from '../KoppelenView.vue'

vi.mock('@/utils/leave', () => ({ leaveApp: vi.fn() }))

const REQUEST = 'b'.repeat(32)
const consent = {
  data: {
    app: 'Claude',
    host: 'claude.ai',
    account: 'Eigenaar',
    scopes: [{ key: 'offertes.concept', label: 'Concept-offertes aanmaken' }, { key: 'klanten.lezen', label: 'Klanten zoeken' }],
  },
}

async function mountAt(query: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/koppelen', component: KoppelenView }] })
  await router.push(`/koppelen${query}`)
  const wrapper = mount(KoppelenView, { global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('KoppelenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.clearAllMocks()
  })

  it('shows the app, the account and only the scopes from the server', async () => {
    const { wrapper } = await mountAt(`?aanvraag=${REQUEST}`, { [`GET /api/ai-connector/requests/${REQUEST}`]: [200, consent] })
    expect(wrapper.text()).toContain('Claude koppelen aan AquaTech')
    expect(wrapper.text()).toContain('Eigenaar')
    expect(wrapper.text()).toContain('claude.ai')
    expect(wrapper.findAll('.scopes li').map((item) => item.text())).toEqual(['Concept-offertes aanmaken', 'Klanten zoeken'])
  })

  it('says "alleen concepten" only when the app cannot book or create directly', async () => {
    const url = `GET /api/ai-connector/requests/${REQUEST}`
    const concepts = await mountAt(`?aanvraag=${REQUEST}`, { [url]: [200, consent] })
    expect(concepts.wrapper.text()).toContain('De app maakt alleen concepten')

    for (const key of ['werkregistratie.boeken', 'klanten.aanmaken']) {
      const data = { ...consent.data, scopes: [...consent.data.scopes, { key, label: key }] }
      const { wrapper } = await mountAt(`?aanvraag=${REQUEST}`, { [url]: [200, { data }] })
      expect(wrapper.text()).not.toContain('alleen concepten')
      expect(wrapper.text()).toContain('staat meteen in AquaTech')
    }
  })

  it('allows and sends the browser back to the app', async () => {
    const target = 'https://claude.ai/api/mcp/auth_callback?code=c&state=s'
    const { wrapper, calls } = await mountAt(`?aanvraag=${REQUEST}`, {
      [`GET /api/ai-connector/requests/${REQUEST}`]: [200, consent],
      [`POST /api/ai-connector/requests/${REQUEST}`]: [200, { redirect: target }],
    })
    await button(wrapper, 'Toestaan').trigger('click')
    await flushPromises()
    expect(calls.sent(`POST /api/ai-connector/requests/${REQUEST}`)).toEqual({ decision: 'allow' })
    expect(leaveApp).toHaveBeenCalledWith(target)
    expect(button(wrapper, 'Weigeren').attributes('disabled')).toBeDefined()
  })

  it('tells an expired request and stays in the app', async () => {
    const { wrapper, calls } = await mountAt(`?aanvraag=${REQUEST}`, {
      [`GET /api/ai-connector/requests/${REQUEST}`]: [200, consent],
      [`POST /api/ai-connector/requests/${REQUEST}`]: [404, { message: 'weg' }],
    })
    await button(wrapper, 'Weigeren').trigger('click')
    await flushPromises()
    expect(calls.sent(`POST /api/ai-connector/requests/${REQUEST}`)).toEqual({ decision: 'deny' })
    expect(wrapper.text()).toContain('verlopen of al afgehandeld')
    expect(leaveApp).not.toHaveBeenCalled()
  })

  it('explains a refusal and an error from the server redirect', async () => {
    const refused = await mountAt(`?aanvraag=${REQUEST}`, { [`GET /api/ai-connector/requests/${REQUEST}`]: [403, { message: 'nee' }] })
    expect(refused.wrapper.text()).toContain('de AI-koppeling staat uit')
    expect(refused.wrapper.find('button').exists()).toBe(false)

    const unknown = await mountAt('?fout=onbekende_app', {})
    expect(unknown.wrapper.text()).toContain('niet (meer) bekend')
    expect(unknown.calls).toEqual([])

    const missing = await mountAt('', {})
    expect(missing.wrapper.text()).toContain('geen aanvraag')
  })
})
