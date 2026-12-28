import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { card, customer, customerBusiness, customerPage, customerPrivate } from '@/__tests__/klanten-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import KlantenImportView from '../KlantenImportView.vue'
import KlantenView from '../KlantenView.vue'
import KlantView from '../KlantView.vue'
import { klantenRouter } from './klanten-router'

const firstPage = 'GET /api/customers?page=1&per_page=25'
const plain = customer(3, 'Petra Visser')

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('Klanten: bulk, import, adres en privacy', () => {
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

  async function mountList(routes: Routes = {}) {
    const calls = stubFetch({ [firstPage]: [200, customerPage([customerPrivate, customerBusiness])], ...routes })
    const router = await klantenRouter('/klanten')
    const wrapper = mount(KlantenView, { attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()
    return { wrapper, calls }
  }

  it('archives the ticked customers and reports what it left alone', async () => {
    const { wrapper, calls } = await mountList({
      'POST /api/customers/bulk': [200, { action: 'archive', done: 1, blocked: [{ id: customerBusiness.id, name: 'Tuinen van Dijk', reason: 'Heeft een inlog' }] }],
    })
    expect(wrapper.text()).toContain('0 klanten geselecteerd')
    await wrapper.findAll('tbody input[type="checkbox"]')[0]?.setValue(true)
    expect(wrapper.text()).toContain('1 klant geselecteerd')
    await button(wrapper, 'Archiveren').trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/customers/bulk')).toEqual({ action: 'archive', ids: [customerPrivate.id] })
    expect(wrapper.text()).toContain('1 klanten gearchiveerd')
    expect(wrapper.text()).toContain('Tuinen van Dijk: Heeft een inlog')
  })

  it('deletes for good only after the password, and shows the result', async () => {
    const { wrapper, calls } = await mountList({
      'POST /api/customers/bulk-delete': [200, { action: 'delete', done: 1, blocked: [{ id: customerBusiness.id, name: 'Tuinen van Dijk', reason: 'Deze klant heeft nog stukken' }] }],
    })
    await wrapper.findAll('tbody input[type="checkbox"]')[0]?.setValue(true)
    await button(wrapper, 'Verwijderen…').trigger('click')
    const confirm = button(wrapper, 'Definitief verwijderen')
    expect(confirm.attributes('disabled')).toBeDefined()
    await wrapper.get('input[type="password"]').setValue('geheim')
    await confirm.trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/customers/bulk-delete')).toEqual({ ids: [customerPrivate.id], password: 'geheim' })
    expect(wrapper.text()).toContain('1 klanten verwijderd')
    expect(wrapper.text()).toContain('Tuinen van Dijk: Deze klant heeft nog stukken')
  })

  it('picks every customer on the page at once', async () => {
    const { wrapper } = await mountList()
    await wrapper.get('thead input[type="checkbox"]').setValue(true)
    expect(wrapper.text()).toContain('2 klanten geselecteerd')
  })

  it('links to the import screen', async () => {
    const { wrapper } = await mountList()
    expect(wrapper.find('a.klanten-import').attributes('href')).toBe('/klanten/importeren')
  })

  it('checks a file, then writes it', async () => {
    const preview = {
      unknown: [],
      counts: { nieuw: 1, wijzigt: 0, ongewijzigd: 0, fout: 1 },
      rows: [
        { line: 2, status: 'nieuw', name: 'Jan', email: 'jan@example.com', matched_by: null, problems: [], changes: [] },
        { line: 3, status: 'fout', name: 'Piet', email: '', matched_by: null, problems: ['Adres niet gevonden'], changes: [] },
      ],
    }
    const calls = stubFetch({
      'POST /api/customers/import': [200, preview],
    })
    const wrapper = mount(KlantenImportView, { attachTo: document.body, global: { plugins: [await klantenRouter('/klanten/importeren')] } })
    const input = wrapper.get('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'klanten.xlsx')] })
    await input.trigger('change')
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/customers/import')).toEqual({ file: expect.any(File) as File })
    expect(wrapper.text()).toContain('Adres niet gevonden')
    // With a wrong row, saving waits for "Foute regels overslaan".
    expect(button(wrapper, '1 klanten opslaan').attributes('disabled')).toBeDefined()
    await wrapper.get('.check input').setValue(true)
    expect(button(wrapper, '1 klanten opslaan').attributes('disabled')).toBeUndefined()

    await button(wrapper, '1 klanten opslaan').trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/customers/import')).toEqual({ file: expect.any(File) as File, apply: '1', skip_errors: '1' })

    // Another file asks again: skipping was agreed for the first file only (Melding: TAK-0522).
    await input.trigger('change')
    await button(wrapper, 'Controleren').trigger('click')
    await flushPromises()
    expect(button(wrapper, '1 klanten opslaan').attributes('disabled')).toBeDefined()
  })

  it('fills the address from the BAG', async () => {
    const calls = stubFetch({
      [firstPage]: [200, customerPage([])],
      'GET /api/address-lookup?postcode=8071AB&house_number=1': [200, { found: true, text: 'Hoofdstraat 1\n8071 AB Nunspeet' }],
    })
    const wrapper = mount(KlantenView, { attachTo: document.body, global: { plugins: [await klantenRouter('/klanten')] } })
    await flushPromises()
    await button(wrapper, 'Nieuwe klant').trigger('click')
    const inputs = wrapper.findAll('#new-customer-form .address-row input')
    await inputs[0]?.setValue('8071AB')
    await inputs[1]?.setValue('1')
    await button(wrapper, 'Adres zoeken').trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/address-lookup?postcode=8071AB&house_number=1')
    expect((wrapper.get('#new-customer-form textarea').element as HTMLTextAreaElement).value).toBe('Hoofdstraat 1\n8071 AB Nunspeet')
  })

  it('erases personal data only after a name and a password', async () => {
    const erased = card(customer(3, 'Verwijderde persoon', { archived: true, anonymized: true }))
    const calls = stubFetch({
      [`GET /api/customers/${plain.id}`]: [200, card(plain)],
      [`GET /api/customers/${plain.id}/anonymize-preview`]: [200, { anonymized: false, blockers: [], warnings: [] }],
      [`POST /api/customers/${plain.id}/anonymize`]: [200, erased],
    })
    const wrapper = mount(KlantView, { attachTo: document.body, global: { plugins: [await klantenRouter(`/klanten/${plain.id}`)] } })
    await flushPromises()
    await button(wrapper, 'Persoonsgegevens wissen').trigger('click')
    await flushPromises()
    const fields = wrapper.findAll('form.erase input')
    await fields[0]?.setValue('Petra Visser')
    await fields[1]?.setValue('geheim')
    await wrapper.get('form.erase').trigger('submit')
    await flushPromises()
    expect(calls.sent(`POST /api/customers/${plain.id}/anonymize`)).toEqual({ confirm: 'Petra Visser', password: 'geheim' })
    expect(wrapper.text()).toContain('De persoonsgegevens zijn gewist.')
    expect(wrapper.text()).toContain('kan niet worden teruggehaald')
  })

  it('names the open invoices before erasing, and still offers the form', async () => {
    stubFetch({
      [`GET /api/customers/${plain.id}`]: [200, card(plain)],
      [`GET /api/customers/${plain.id}/anonymize-preview`]: [200, { anonymized: false, blockers: [], warnings: ['Factuur 2026-0001: € 121,00 open'] }],
    })
    const wrapper = mount(KlantView, { attachTo: document.body, global: { plugins: [await klantenRouter(`/klanten/${plain.id}`)] } })
    await flushPromises()
    await button(wrapper, 'Persoonsgegevens wissen').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Factuur 2026-0001: € 121,00 open')
    expect(wrapper.find('form.erase input').exists()).toBe(true)
  })

  it('shows what blocks erasing and offers no form', async () => {
    stubFetch({
      [`GET /api/customers/${plain.id}`]: [200, card(plain)],
      [`GET /api/customers/${plain.id}/anonymize-preview`]: [200, { anonymized: false, blockers: ['Open factuur 2026-0001'], warnings: [] }],
    })
    const wrapper = mount(KlantView, { attachTo: document.body, global: { plugins: [await klantenRouter(`/klanten/${plain.id}`)] } })
    await flushPromises()
    await button(wrapper, 'Persoonsgegevens wissen').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Open factuur 2026-0001')
    expect(wrapper.find('form.erase input').exists()).toBe(false)
  })
})
