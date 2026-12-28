import { flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick, reactive, ref } from 'vue'

import PaymentPlanCard from '@/components/payment-plan/PaymentPlanCard.vue'
import { planForm, planToSend } from '@/components/payment-plan/payment-rows'
import * as session from '@/session'
import BetaalschemasView from '@/views/BetaalschemasView.vue'

import QuotePaymentCard from '../QuotePaymentCard.vue'
import { QUOTE_EDITOR } from '../useQuoteEditor'

const push = vi.hoisted(() => vi.fn())
vi.mock('vue-router', async (original) => ({ ...(await original<object>()), useRoute: () => ({ params: { id: '0193a1c2-7d4e-7f00-8a00-0000000b0001' } }), useRouter: () => ({ push, beforeEach: () => () => undefined, afterEach: () => () => undefined, onError: () => () => undefined }) }))

const QUOTE = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const ROW = '0193a1c2-7d4e-7f00-8a00-0000000b0101'
const INVOICE = '0193a1c2-7d4e-7f00-8a00-0000000b0201'
const first = { pct_bp: 4000, moment: 'akkoord', due_on: null, description: null, events: [{ type: 'mail', days: 0 }] }
const last = { pct_bp: 6000, moment: 'oplevering', due_on: null, description: null, events: [] }
const schedules = {
  moments: [{ key: 'akkoord', name: 'Bij akkoord', own: false }, { key: 'oplevering', name: 'Na oplevering', own: false }, { key: 'pomp', name: 'Na de pomp', own: true }],
  schedules: [{ key: 'a', name: 'Veertig-zestig', rows: [first, last] }, { key: 'b', name: 'Alles vooraf', rows: [{ ...first, pct_bp: 10000 }] }],
  defaults: { handel: null, installatie: 'a' }, material_days: 7,
}
const saved = {
  schedule: 'Veertig-zestig', method: 'overschrijving', can_change: true,
  rows: [
    { ...first, id: ROW, moment_name: 'Bij akkoord', amount_cents: 4000, status: 'betaald', status_label: 'Betaald', can_request: false, invoices: [{ id: INVOICE, number: 'F2026-0001', total_cents: 4000, due_date: '2026-12-30', sent: true }] },
    { ...last, id: ROW.replace('0101', '0102'), moment_name: 'Na oplevering', amount_cents: 6000, status: 'wacht', status_label: 'Nog niet aan de beurt', can_request: true, invoices: [] },
  ],
}

type Answers = Record<string, [number, unknown]>
let sent: { call: string; body: unknown }[] = []

function stubFetch(answers: Answers): void {
  sent = []
  vi.stubGlobal('fetch', (input: string, init?: RequestInit) => {
    const call = `${init?.method ?? 'GET'} ${input.replace(/^https?:\/\/[^/]+/, '')}`
    sent.push({ call, body: typeof init?.body === 'string' ? JSON.parse(init.body) : null })
    const [status, body] = answers[call] ?? [404, { message: call }]
    return Promise.resolve(new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } }))
  })
}

function button(wrapper: VueWrapper, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`No button ${text}`)
  return found
}

async function mountCard(quote: Record<string, unknown>, answers: Answers = {}) {
  stubFetch({ 'GET /api/quotes/payment-schedules': [200, schedules], ...answers })
  const form = reactive({ kind: 'handel', deposit_on: false, deposit_type: 'pct', deposit_value: '', payment_plan: planForm(quote.payment_plan as never) })
  const editor = {
    form, canInvoice: ref(true), locked: ref(quote.status === 'akkoord'), preview: ref(null), amountError: () => undefined, depositOptions: [], saving: { fieldError: () => undefined },
    quote: ref({ id: QUOTE, kind: 'handel', deposit: { on: false }, ...quote }),
  }
  const wrapper = mount(QuotePaymentCard, { global: { provide: { [QUOTE_EDITOR as symbol]: editor }, stubs: { RouterLink: RouterLinkStub } } })
  await flushPromises()
  return { wrapper, form, editor }
}

beforeEach(() => {
  document.cookie = 'XSRF-TOKEN=test'
  vi.spyOn(session, 'can').mockReturnValue(true)
})
afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
  push.mockReset()
})

describe('payment moments on a quote', () => {
  it('fills the rows of the chosen schedule, warns above half and shows a changed schedule as adjusted', async () => {
    const { wrapper, form } = await mountCard({ status: 'concept', payment_plan: null })
    const schema = wrapper.get('select')
    await schema.setValue('b')
    expect(planToSend(form.payment_plan)).toEqual({ schedule: 'Alles vooraf', method: 'overschrijving', rows: [{ ...first, pct_bp: 10000 }] })
    expect(wrapper.text()).toContain('Je vraagt meer dan de helft bij akkoord.')
    await wrapper.get('input[inputmode="decimal"]').setValue('40')
    expect(wrapper.text()).toContain('De termijnen zijn samen 40%.')
    await button(wrapper, '+ Termijn').trigger('click')
    expect(form.payment_plan?.rows[1]?.percentage).toBe('60')
    expect(wrapper.text()).not.toContain('De termijnen zijn samen')
    expect(schema.text()).toContain('Alles vooraf (aangepast)')
    await schema.setValue('')
    expect(form.payment_plan).toBeNull()
  })

  it('takes the default schedule of the other kind, but keeps a choice', async () => {
    const { form } = await mountCard({ status: 'concept', payment_plan: null })
    form.kind = 'installatie'
    await nextTick()
    expect(form.payment_plan?.schedule).toBe('Veertig-zestig')
    const chosen = await mountCard({ status: 'concept', payment_plan: { schedule: 'Alles vooraf', method: 'online', rows: [{ ...first, pct_bp: 10000, invoices: [] }] } })
    chosen.form.kind = 'installatie'
    await nextTick()
    expect(chosen.form.payment_plan?.schedule).toBe('Alles vooraf')
  })

  it('shows the statuses after the acceptance and prepares the invoice of an instalment', async () => {
    const { wrapper } = await mountCard({ status: 'akkoord', payment_plan: saved }, { [`POST /api/quotes/${QUOTE}/instalments/${ROW.replace('0101', '0102')}/invoice`]: [201, { invoice_id: INVOICE }] })
    expect(wrapper.text()).toContain('Betaald')
    expect(wrapper.text()).toContain('Factuur F2026-0001')
    await button(wrapper, 'Factuur klaarzetten').trigger('click')
    await flushPromises()
    expect(push).toHaveBeenCalledWith({ name: 'invoice', params: { id: INVOICE } })
  })

  it('changes what is not invoiced yet after the acceptance, with the ids of the instalments', async () => {
    const { wrapper } = await mountCard({ status: 'akkoord', payment_plan: saved }, { [`PUT /api/quotes/${QUOTE}/instalments`]: [200, { data: saved }] })
    await button(wrapper, 'Betaalmomenten wijzigen').trigger('click')
    const percentages = wrapper.findAll('input[inputmode="decimal"]')
    expect(percentages.map((input) => (input.element as HTMLInputElement).disabled)).toEqual([true, false])
    await percentages[1]?.setValue('50')
    expect((button(wrapper, 'Betaalmomenten opslaan').element as HTMLButtonElement).disabled).toBe(true)
    await percentages[1]?.setValue('60')
    await button(wrapper, 'Betaalmomenten opslaan').trigger('click')
    await flushPromises()
    expect(sent.find(({ call }) => call.startsWith('PUT'))?.body).toMatchObject({ schedule: 'Veertig-zestig', rows: [{ id: ROW, pct_bp: 4000 }, { pct_bp: 6000 }] })
    expect(wrapper.text()).toContain('Betaalmomenten wijzigen')
  })
})

describe('payment moments on an order or work order', () => {
  it('shows the statuses, and nothing for a quote without them or one that cannot be read', async () => {
    const mountPlan = async (answer: [number, unknown]) => {
      stubFetch({ [`GET /api/quotes/${QUOTE}/instalments`]: answer })
      const wrapper = mount(PaymentPlanCard, { props: { quoteId: QUOTE }, global: { stubs: { RouterLink: RouterLinkStub } } })
      await flushPromises()
      return wrapper.text()
    }
    expect(await mountPlan([200, { data: saved }])).toContain('Nog niet aan de beurt')
    expect(await mountPlan([200, { data: null }])).toBe('')
    expect(await mountPlan([404, { message: 'Niet gevonden' }])).toBe('')
  })
})

describe('Beheer > Betaalschema\'s', () => {
  it('saves schedules, own moments and defaults, and not while a schedule is not 100%', async () => {
    stubFetch({ 'GET /api/quotes/payment-schedules': [200, schedules], 'PUT /api/quotes/payment-schedules': [200, schedules] })
    const wrapper = mount(BetaalschemasView, { global: { stubs: { RouterLink: RouterLinkStub } } })
    await flushPromises()
    await button(wrapper, '+ Schema').trigger('click')
    expect(wrapper.text()).toContain('Geef elk schema een naam.')
    const names = wrapper.findAll('.ui-card').filter((card) => card.text().includes('Naam van het schema'))
    await names[2]?.get('input').setValue('Nieuw')
    await wrapper.findAll('select')[0]?.setValue('b')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    const body = sent.find(({ call }) => call.startsWith('PUT'))?.body
    expect(body).toMatchObject({ moments: [{ key: 'pomp', name: 'Na de pomp' }], defaults: { handel: 'b', installatie: 'a' }, material_days: 7 })
    expect((body as typeof schedules).schedules[2]).toMatchObject({ name: 'Nieuw', rows: [{ pct_bp: 10000, moment: 'oplevering' }] })
    expect(wrapper.text()).toContain("De betaalschema's zijn opgeslagen.")

    await wrapper.get('input[inputmode="decimal"]').setValue('30')
    expect(wrapper.text()).toContain('Schema "Veertig-zestig": De termijnen zijn samen 90%.')
    expect((button(wrapper, 'Opslaan').element as HTMLButtonElement).disabled).toBe(true)
  })
})
