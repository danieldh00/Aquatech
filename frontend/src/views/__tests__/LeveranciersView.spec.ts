import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import LeveranciersView from '../LeveranciersView.vue'

const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000000d1'

const summary = { id: supplierId, name: 'Groothandel Noord', code: 'GN', contact_name: 'Piet', email: 'inkoop@example.com', phone: null, city: 'Zwolle', archived: false }
const detail = {
  ...summary,
  order_email: 'bestel@example.com', currency: 'EUR', website: null, address: null, postal_code: null, country: 'Nederland', customer_no: null, vat_no: null, chamber_no: null, iban: null,
  payment_days: 30, min_order_amount_cents: 15000, franco_amount_cents: null, default_discount_pct: '5.00', notes: '', price_factor: null, vat_status: null, vat_checked_at: null, vat_name: null,
  contacts: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000d2', name: 'Piet', role: 'inkoop', email: null, phone: null, mobile: null }],
}
const page = (data: unknown[]) => ({ data, total: data.length, page: 1, per_page: 25 })
const firstPage = 'GET /api/suppliers?page=1&per_page=25'

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({ [firstPage]: [200, page([summary])], [`GET /api/suppliers/${supplierId}`]: [200, detail], ...routes })
  const wrapper = mount(LeveranciersView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('LeveranciersView', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('lists the suppliers', async () => {
    const { wrapper } = await mountWith()
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(1)
    expect(rows[0]?.text()).toContain('Groothandel Noord')
    expect(rows[0]?.text()).toContain('Zwolle')
  })

  it('shows the archive on request', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/suppliers?status=archief&page=1&per_page=25': [200, page([{ ...summary, archived: true }])] })
    await wrapper.findAll('select')[0]?.setValue('archief')
    await flushPromises()
    expect(calls).toContain('GET /api/suppliers?status=archief&page=1&per_page=25')
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('Gearchiveerd')
  })

  it('opens a supplier with its amounts in euros and saves it', async () => {
    const { wrapper, calls } = await mountWith({ [`PUT /api/suppliers/${supplierId}`]: [200, detail] })
    await button(wrapper, 'Bewerken').trigger('click')
    await flushPromises()
    const form = wrapper.get('#supplier-form')
    expect(form.findAll('input').map((input) => (input.element as HTMLInputElement).value)).toContain('150,00')
    await form.findAll('input').find((input) => (input.element as HTMLInputElement).value === '150,00')?.setValue('1.250,50')
    await form.trigger('submit')
    await flushPromises()
    expect(calls.sent(`PUT /api/suppliers/${supplierId}`)).toMatchObject({ min_order_amount_cents: 125050, franco_amount_cents: null, payment_days: 30 })
    expect(wrapper.text()).toContain('De gegevens van Groothandel Noord zijn opgeslagen.')
  })

  it('leaves the code to the server on a new supplier and warns an admin once before another code is saved (Melding: TAK-0054)', async () => {
    const { wrapper, calls } = await mountWith({ [`PUT /api/suppliers/${supplierId}`]: [200, detail] })
    await button(wrapper, '+ Leverancier').trigger('click')
    const codeOf = (form: ReturnType<typeof wrapper.get>) => {
      const label = form.findAll('label').find((candidate) => candidate.text().startsWith('Code'))
      return form.get(`#${label?.attributes('for') ?? ''}`)
    }
    expect(codeOf(wrapper.get('#supplier-form')).attributes('placeholder')).toBe('Wordt automatisch ingevuld')
    document.body.innerHTML = ''

    const edit = await mountWith({ [`PUT /api/suppliers/${supplierId}`]: [200, detail] })
    await button(edit.wrapper, 'Bewerken').trigger('click')
    await flushPromises()
    const form = edit.wrapper.get('#supplier-form')
    await codeOf(form).setValue('NIEUW')
    await form.trigger('submit')
    await flushPromises()
    expect(edit.calls).not.toContain(`PUT /api/suppliers/${supplierId}`)
    expect(edit.wrapper.text()).toContain('Een ander nummer van de leverancier kan verwijzingen breken')
    await form.trigger('submit')
    await flushPromises()
    expect(edit.calls).toContain(`PUT /api/suppliers/${supplierId}`)
    expect(calls).not.toContain(`PUT /api/suppliers/${supplierId}`)
  })

  it('does not let a user without the right to manage change the code (Melding: TAK-0054)', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: ['voorraad'] }] }))
    const { wrapper } = await mountWith()
    await button(wrapper, 'Bewerken').trigger('click')
    await flushPromises()
    const form = wrapper.get('#supplier-form')
    const label = form.findAll('label').find((candidate) => candidate.text().startsWith('Code'))
    expect(form.get(`#${label?.attributes('for') ?? ''}`).attributes('disabled')).toBeDefined()
  })

  it('checks the saved VAT number with VIES and shows the result with the date', async () => {
    const withVat = { ...detail, vat_no: 'NL123456789B01' }
    const checked = { ...withVat, vat_status: 'geldig', vat_checked_at: '2026-12-12T10:00:00Z', vat_name: 'GROOTHANDEL NOORD BV' }
    const { wrapper, calls } = await mountWith({
      [`GET /api/suppliers/${supplierId}`]: [200, withVat],
      [`POST /api/suppliers/${supplierId}/vat-check`]: [200, checked],
    })
    await button(wrapper, 'Bewerken').trigger('click')
    await flushPromises()
    await button(wrapper, 'Btw-nummer controleren (VIES)').trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/suppliers/${supplierId}/vat-check`)
    expect(wrapper.text()).toContain('geldig, op naam van GROOTHANDEL NOORD BV')
    expect(wrapper.text()).toContain('Eigen naam: Groothandel Noord')
  })

  it('looks up a VAT number on a new supplier and fills the empty name and address', async () => {
    const lookup = { vat_number: 'NL123456789B01', status: 'geldig', checked_at: '2026-12-12T10:00:00Z', name: 'BOSTA BV', address: 'Industrieweg 1, 1234 AB STAD' }
    const { wrapper, calls } = await mountWith({ 'GET /api/suppliers/vat-lookup?vat_number=NL123456789B01': [200, lookup] })
    await button(wrapper, '+ Leverancier').trigger('click')
    const form = wrapper.get('#supplier-form')
    const label = form.findAll('label').find((candidate) => candidate.text().startsWith('Btw-nummer'))
    await form.get(`#${label?.attributes('for') ?? ''}`).setValue('NL123456789B01')
    await button(wrapper, 'Btw-nummer controleren (VIES)').trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/suppliers/vat-lookup?vat_number=NL123456789B01')
    const values = form.findAll('input').map((input) => (input.element as HTMLInputElement).value)
    expect(values).toContain('BOSTA BV')
    expect(values).toContain('Industrieweg 1, 1234 AB STAD')
    expect(wrapper.text()).toContain('geldig, op naam van BOSTA BV')
  })

  it('requires country, currency and order e-mail before asking the server', async () => {
    const { wrapper, calls } = await mountWith()
    await button(wrapper, '+ Leverancier').trigger('click')
    const form = wrapper.get('#supplier-form')
    await form.findAll('input')[0]?.setValue('Nieuw BV')
    await form.trigger('submit')
    await flushPromises()
    expect(calls).not.toContain('POST /api/suppliers')
    expect(form.text()).toContain('Dit veld is verplicht.')
    expect(form.find('select').exists()).toBe(true)
  })

  it('refuses an amount it cannot read without asking the server', async () => {
    const { wrapper, calls } = await mountWith()
    await button(wrapper, '+ Leverancier').trigger('click')
    const form = wrapper.get('#supplier-form')
    await form.findAll('input')[0]?.setValue('Nieuw BV')
    const minOrder = form.findAll('input').find((input) => input.attributes('inputmode') === 'decimal' && (input.element as HTMLInputElement).value === '' && input.element.closest('.ui-field')?.textContent.includes('Minimale') === true)
    await minOrder?.setValue('twaalf')
    await form.trigger('submit')
    await flushPromises()
    expect(calls).not.toContain('POST /api/suppliers')
    expect(form.text()).toContain('Geen geldig bedrag.')
  })

  it('shows why a supplier in use cannot be deleted', async () => {
    const { wrapper } = await mountWith({ [`DELETE /api/suppliers/${supplierId}`]: [422, { message: 'In gebruik', errors: { supplier: ['Deze leverancier is in gebruik; archiveer hem.'] } }] })
    await button(wrapper, 'Bewerken').trigger('click')
    await flushPromises()
    await button(wrapper, 'Verwijderen').trigger('click')
    await button(wrapper, 'Ja, verwijderen').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Deze leverancier is in gebruik; archiveer hem.')
  })

  it('asks for the name of a contact with only an e-mail address, and leaves an empty row out (TAK-0388)', async () => {
    const { wrapper, calls } = await mountWith({ [`PUT /api/suppliers/${supplierId}`]: [200, detail] })
    await button(wrapper, 'Bewerken').trigger('click')
    await flushPromises()
    await button(wrapper, '+ Contactpersoon').trigger('click')
    const rows = () => wrapper.findAll('.contact')
    await rows().pop()?.get('input[type="email"]').setValue('jan@example.com')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Vul de naam in, of haal deze contactpersoon weg.')
    expect(calls).not.toContain(`PUT /api/suppliers/${supplierId}`)

    await rows().pop()?.get('input[type="email"]').setValue('')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT /api/suppliers/${supplierId}`)
  })

  it('drops a late VIES answer when another form is open (TAK-0532)', async () => {
    const saved = { ...detail, vat_no: 'NL123456789B01' }
    const { wrapper } = await mountWith({ [`GET /api/suppliers/${supplierId}`]: [200, saved] })
    const fetchNow = globalThis.fetch
    let answer: ((response: Response) => void) | undefined
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) =>
      init?.method === 'POST' ? new Promise<Response>((resolve) => { answer = resolve }) : fetchNow(input, init))
    await button(wrapper, 'Bewerken').trigger('click')
    await flushPromises()
    await button(wrapper, 'Btw-nummer controleren (VIES)').trigger('click')
    await flushPromises()
    await button(wrapper, 'Annuleren').trigger('click')
    await button(wrapper, '+ Leverancier').trigger('click')
    if (answer === undefined) throw new Error('VIES was not asked')
    answer(new Response(JSON.stringify({ ...saved, vat_status: 'geldig', vat_name: 'Noord BV' }), { status: 200 }))
    await flushPromises()
    expect(wrapper.text()).toContain('Nieuwe leverancier')
    expect(wrapper.text()).not.toContain('Noord BV')
    expect(wrapper.findAll('button').some((candidate) => candidate.text() === 'Archiveren')).toBe(false)
  })

  it('saves typed discount rules together with the supplier and stays open when they are wrong (TAK-0532)', async () => {
    const rules = `/api/purchasing/suppliers/${supplierId}/discount-rules`
    const { wrapper, calls } = await mountWith({
      [`PUT /api/suppliers/${supplierId}`]: [200, detail],
      [`GET ${rules}`]: [200, { default_discount_pct: '5.00', rules: [{ article_id: null, article_code: 'KBI.20.12', category_id: null, discount_pct: '30.00' }] }],
      [`PUT ${rules}`]: [200, { default_discount_pct: '5.00', rules: [] }],
      'GET /api/articles/catalogue': [200, {
        categories: [], brands: [], kinds: [], units: [], suppliers: [], vat_rates: [21],
        kpis: { articles: 0, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
        price_settings: { default_factor: null, rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
      }],
    })
    await button(wrapper, 'Bewerken').trigger('click')
    await flushPromises()
    const pct = wrapper.get('.rule input[inputmode="decimal"]')
    await pct.setValue('abc')
    await wrapper.get('#supplier-form').trigger('submit')
    await flushPromises()
    expect(calls).not.toContain(`PUT /api/suppliers/${supplierId}`)
    expect(wrapper.text()).toContain('De inkoopkortingen konden niet worden opgeslagen.')

    await pct.setValue('35')
    await wrapper.get('#supplier-form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT ${rules}`)
    expect(calls).toContain(`PUT /api/suppliers/${supplierId}`)
    expect(wrapper.text()).toContain('zijn opgeslagen.')
  })
})
