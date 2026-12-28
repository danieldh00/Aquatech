import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { card, customer, customerBusiness, customerPrivate } from '@/__tests__/klanten-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import KlantView from '../KlantView.vue'
import { klantenRouter } from './klanten-router'

const noLogin = customer(3, 'Petra Visser')
const base = (row = noLogin) => `/api/customers/${row.id}`

async function mountWith(routes: Routes, row = noLogin) {
  const calls = stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const router = await klantenRouter(`/klanten/${row.id}`)
  const wrapper = mount(KlantView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls, fetchSpy }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

function sentBody(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  const body = call?.[1]?.body
  return typeof body === 'string' ? JSON.parse(body) : null
}

describe('KlantView', () => {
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

  it('shows the card with VIES check, wholesale and debtor number', async () => {
    const { wrapper } = await mountWith(
      { [`GET ${base(customerBusiness)}`]: [200, card(customerBusiness, { debtor: { id: '0193a1c2-7d4e-7f00-8a00-0000000e0001', number: 1001 } })] },
      customerBusiness,
    )
    expect(wrapper.text()).toContain('NL123456789B01')
    expect(wrapper.text()).toContain('TUINEN VAN DIJK B.V.')
    expect(wrapper.text()).toContain('12,5%')
    expect(wrapper.text()).toContain('1001')
  })

  it('saves the card with the whole form', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      [`GET ${base()}`]: [200, card(noLogin)],
      [`PUT ${base()}`]: [200, card({ ...noLogin, phone: '0698765432' })],
    })
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy, 'PUT')).toMatchObject({ name: 'Petra Visser', wholesale: false, wholesale_discount_bp: 0, reminders_off: false })
    expect(wrapper.text()).toContain('De klant is opgeslagen.')
  })

  it('answers an open business request with approve or reject', async () => {
    const asked = { ...noLogin, business_requested: true, company_name: 'Tuin BV', kvk_number: '12345678' }
    const { wrapper, fetchSpy } = await mountWith({
      [`GET ${base()}`]: [200, card(asked)],
      [`PUT ${base()}`]: [200, card({ ...asked, business_requested: false, customer_group: 'zakelijk' })],
    })
    expect(wrapper.text()).toContain('Aanvraag zakelijk')
    await button(wrapper, 'Goedkeuren').trigger('click')
    await flushPromises()
    expect(sentBody(fetchSpy, 'PUT')).toMatchObject({ customer_group: 'zakelijk', business_decision: 'approve' })
    expect(wrapper.text()).toContain('Zakelijk account goedgekeurd')
    expect(wrapper.text()).not.toContain('De klant vroeg een zakelijk account aan.')
  })

  it('sends a rejection as a rejection (TAK-0547)', async () => {
    const asked = { ...noLogin, business_requested: true, company_name: 'Tuin BV', kvk_number: '12345678' }
    const { wrapper, fetchSpy } = await mountWith({ [`GET ${base()}`]: [200, card(asked)], [`PUT ${base()}`]: [200, card({ ...asked, business_requested: false })] })
    await button(wrapper, 'Afwijzen').trigger('click')
    await flushPromises()
    expect(sentBody(fetchSpy, 'PUT')).toMatchObject({ business_decision: 'reject' })
  })

  it('invites a customer and shows the answer of the server', async () => {
    const { wrapper, calls } = await mountWith({
      [`GET ${base()}`]: [200, card(noLogin)],
      [`POST ${base()}/invite`]: [200, { ...card({ ...noLogin, login: 'uitgenodigd' }), message: 'Uitnodiging verstuurd naar klant3@example.com.' }],
    })
    await button(wrapper, 'Uitnodigen').trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST ${base()}/invite`)
    expect(wrapper.text()).toContain('Uitnodiging verstuurd naar klant3@example.com.')
    expect(wrapper.text()).toContain('Uitnodiging opnieuw sturen')
  })

  it('asks a second click before disabling the sign-in', async () => {
    const { wrapper, calls } = await mountWith(
      {
        [`GET ${base(customerPrivate)}`]: [200, card(customerPrivate)],
        [`POST ${base(customerPrivate)}/login/disable`]: [200, card({ ...customerPrivate, login: 'uitgeschakeld' })],
      },
      customerPrivate,
    )
    await button(wrapper, 'Inlog uitschakelen').trigger('click')
    expect(calls).not.toContain(`POST ${base(customerPrivate)}/login/disable`)
    await button(wrapper, 'Ja, uitschakelen').trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST ${base(customerPrivate)}/login/disable`)
    expect(wrapper.text()).toContain('Inlog inschakelen')
  })

  it('hides the sign-in actions without the right beheer', async () => {
    const { wrapper } = await mountWith({ [`GET ${base()}`]: [200, card(noLogin, { may_manage: false })] })
    expect(wrapper.findAll('button').some((candidate) => candidate.text() === 'Uitnodigen')).toBe(false)
  })

  it('says so when the customer does not exist', async () => {
    const { wrapper } = await mountWith({})
    expect(wrapper.text()).toContain('niet')
  })

  it('reads the wholesale discount in Dutch notation and refuses a text instead of saving 0%', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      [`GET ${base(customerBusiness)}`]: [200, card(customerBusiness)],
      [`PUT ${base(customerBusiness)}`]: [200, card(customerBusiness)],
    }, customerBusiness)
    const discount = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '12,5')
    await discount?.setValue('veel')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy, 'PUT')).toBeNull()
    expect(wrapper.text()).toContain('Geen geldig getal')

    await discount?.setValue('7,5%')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy, 'PUT')).toMatchObject({ wholesale_discount_bp: 750 })
  })

  it('keeps typed fields when an action answers with the card (Melding: TAK-0394)', async () => {
    const { wrapper } = await mountWith({
      [`GET ${base()}`]: [200, card(noLogin)],
      [`POST ${base()}/invite`]: [200, { ...card({ ...noLogin, login: 'uitgenodigd' }), message: 'Uitnodiging verstuurd.' }],
    })
    const name = wrapper.findAll('form input').find((input) => (input.element as HTMLInputElement).value === 'Petra Visser')
    await name?.setValue('Petra Visser-Jansen')
    await button(wrapper, 'Uitnodigen').trigger('click')
    await flushPromises()
    expect((name?.element as HTMLInputElement).value).toBe('Petra Visser-Jansen')
    expect(wrapper.text()).toContain('Uitnodiging opnieuw sturen')
  })
})
