import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { signIn } from '@/__tests__/fake-api'
import { serve } from '@/__tests__/json-server'
import { WORK_ORDER_ID as ID, workOrderDetail } from '@/__tests__/work-order-fixtures'

import { nextStep, type NextStepRights } from '../next-step'
import WerkorderView from '../WerkorderView.vue'

/** The work order opens with the next step, customer and planning; every other part is one line (Melding: TAK-0472). */
const one = `/api/workorders/${ID}`

async function mountView(order: Record<string, unknown> = {}, put: () => unknown = () => workOrderDetail(order), more: Parameters<typeof serve>[0] = {}): Promise<VueWrapper> {
  serve({ [`GET ${one}`]: () => workOrderDetail(order), 'GET /api/workorder-staff': () => ({ data: [] }), [`PUT ${one}`]: put, ...more })
  const empty = { render: () => null }
  const router = createRouter({ history: createMemoryHistory(), routes: [
    { path: '/werkorders', name: 'workorders', component: empty }, { path: '/werkorders/:id', name: 'workorder', component: empty },
    { path: '/facturen/:id', name: 'invoice', component: empty },
  ] })
  await router.push(`/werkorders/${ID}`)
  const wrapper = mount(WerkorderView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

const line = (wrapper: VueWrapper, part: string) => wrapper.get(`#${part} .ui-fold__toggle`)
const isOpen = (wrapper: VueWrapper, part: string): boolean => line(wrapper, part).attributes('aria-expanded') === 'true'
const button = (wrapper: VueWrapper, text: string) => wrapper.findAll('button').find((candidate) => candidate.text() === text)

describe('calm work order screen', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    localStorage.clear()
    Element.prototype.scrollIntoView = vi.fn()
    await signIn()
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    window.location.hash = ''
    vi.unstubAllGlobals()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('says what was booked after the draft invoice (Melding: TAK-0528)', async () => {
    const draft = { id: ID, number: null, status: 'concept', kind: 'factuur', total_cents: 12100, credited: false, later: { hours_hundredths: 450, materials: 1, extra_hours_hundredths: 200 } }
    const wrapper = await mountView({ status: 'gereed', costing_final: true, invoices: [draft] })
    expect(line(wrapper, 'facturen').text()).toContain('controleer de uren en het materiaal')
    expect(wrapper.text()).toContain('Na de conceptfactuur is nog geboekt: controleer het concept')
    expect(wrapper.get('#facturen').text()).toContain('Na dit concept is nog geboekt of gewijzigd: 4,5 uur en 1 materiaalregel.')
    expect(wrapper.get('#facturen').text()).toContain('Na dit concept is 2 uur meerwerk toegevoegd.')
  })

  it('opens with every part closed as a line with a summary, and customer and planning to read', async () => {
    const wrapper = await mountView()
    expect(wrapper.get('h1').text()).toBe('Aanleg achtertuin')
    const lines = wrapper.findAll('.ui-fold__toggle')
    expect(lines.every((found) => found.attributes('aria-expanded') === 'false')).toBe(true)
    const texts = Object.fromEntries(lines.map((found) => [found.get('.ui-fold__title').text(), found.find('.ui-fold__summary').exists() ? found.get('.ui-fold__summary').text() : '']))
    expect(texts).toMatchObject({
      Werkinstructies: 'Eerst de sleuven.', 'Bijzonderheden locatie': 'Geen bijzonderheden', Werkstappen: '0 van 1 klaar', Materialen: '1 artikel, 0 verzameld',
      'Uren en materiaalverbruik': '1:30 u geboekt', "Foto's": "Nog geen foto's", Oplevering: 'Nog niet afgetekend', 'Overige kosten': 'Geen', Facturen: 'Nog geen factuur',
      'Interne notitie': 'Geen notitie',
    })
    expect(wrapper.get('#planning').text()).toContain('Maandag 14 december 2026')
    expect(wrapper.get('#planning').text()).toContain('08:00 tot 12:00, 1 werkdag')
    expect(wrapper.get('#planning').text()).toContain('nog niemand')
    expect(wrapper.find('#planning input').exists()).toBe(false)
    expect(wrapper.find('#klant input').exists()).toBe(false)
    expect(button(wrapper, 'Opslaan')).toBeUndefined()
  })

  it('keeps typed input in a closed line, marks it and offers Opslaan', async () => {
    const wrapper = await mountView()
    await line(wrapper, 'werkinstructies').trigger('click')
    await line(wrapper, 'locatie').trigger('click')
    expect(isOpen(wrapper, 'werkinstructies') && isOpen(wrapper, 'locatie')).toBe(true)
    await wrapper.get('#werkinstructies textarea').setValue('Hek op slot')
    await line(wrapper, 'werkinstructies').trigger('click')
    expect(isOpen(wrapper, 'werkinstructies')).toBe(false)
    expect(line(wrapper, 'werkinstructies').text()).toContain('Niet opgeslagen')
    expect(line(wrapper, 'locatie').text()).not.toContain('Niet opgeslagen')
    expect(button(wrapper, 'Opslaan')).toBeDefined()
    await line(wrapper, 'werkinstructies').trigger('click')
    expect(wrapper.get<HTMLTextAreaElement>('#werkinstructies textarea').element.value).toBe('Hek op slot')
  })

  it('opens the line with a number that cannot be read when saving', async () => {
    const wrapper = await mountView()
    await wrapper.get('#werkstappen input[aria-label="Geplande uren"]').setValue('drie')
    expect(line(wrapper, 'werkstappen').text()).toContain('Controleer')
    await button(wrapper, 'Opslaan')?.trigger('click')
    expect(isOpen(wrapper, 'werkstappen')).toBe(true)
  })

  it('opens the form with the field the server refused', async () => {
    const wrapper = await mountView({}, () => new Response(JSON.stringify({ message: 'Fout', errors: { planned_date: ['Kies een geldige datum.'], instructions: ['Te lang.'] } }), { status: 422 }))
    await wrapper.get('select[aria-label="Status"]').setValue('bezig')
    await button(wrapper, 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('#planning').text()).toContain('Kies een geldige datum.')
    expect(isOpen(wrapper, 'werkinstructies')).toBe(true)
  })

  it('puts back only the planning on Annuleren', async () => {
    const wrapper = await mountView()
    await wrapper.get('#werkinstructies textarea').setValue('Hek op slot')
    await wrapper.get('button[aria-label="Planning bewerken"]').trigger('click')
    await wrapper.get('#planning input[type="date"]').setValue('2026-12-21')
    await button(wrapper, 'Annuleren')?.trigger('click')
    expect(wrapper.get('#planning').text()).toContain('14 december')
    expect(wrapper.get<HTMLTextAreaElement>('#werkinstructies textarea').element.value).toBe('Hek op slot')
  })

  it('brings the user from the next step to the field or the line', async () => {
    const wrapper = await mountView()
    await button(wrapper, 'Uitvoerder kiezen')?.trigger('click')
    await flushPromises()
    expect(document.activeElement?.closest('#planning')).not.toBeNull()
    expect(document.activeElement?.tagName).toBe('SELECT')

    const planned = await mountView({ crew: 'Jan' })
    await button(planned, 'Werkstappen openen')?.trigger('click')
    expect(isOpen(planned, 'werkstappen')).toBe(true)
  })

  it('forgets a refused save when Annuleren leaves nothing to save', async () => {
    const wrapper = await mountView({}, () => new Response(JSON.stringify({ message: 'Fout', errors: { planned_date: ['Kies een geldige datum.'] } }), { status: 422 }))
    await wrapper.get('button[aria-label="Planning bewerken"]').trigger('click')
    await wrapper.get('#planning input[type="date"]').setValue('2026-12-21')
    await button(wrapper, 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('#planning').text()).toContain('Kies een geldige datum.')
    await button(wrapper, 'Annuleren')?.trigger('click')
    expect(wrapper.find('.wo-save').exists()).toBe(false)
    await wrapper.get('button[aria-label="Planning bewerken"]').trigger('click')
    expect(wrapper.get('#planning').text()).not.toContain('Kies een geldige datum.')
  })

  it('stops asking to judge Meerwerk that a colleague decided before the reload', async () => {
    const sent = {
      id: ID, kind: 'artikel', status: 'verstuurd', status_label: 'Wacht op goedkeuring', article_id: null, code: '', description: 'Knie', unit: 'st', quantity_hundredths: 100,
      created_by_name: 'Installateur', created_at: '2026-12-22T09:00:00Z', submitted_at: null, invoiced: false, to_bill: false, editable: false, unit_price_cents: 250, amount_cents: 250,
    }
    let lines = [sent]
    const extras = () => ({ data: lines, can_edit: true, can_decide: true, totals: { articles_cents: 250, hours_cents: 0, total_cents: 250, approved_cents: 0 } })
    const wrapper = await mountView({ status: 'gereed' }, () => new Response(JSON.stringify({ message: 'Deze werkorder is intussen door iemand anders gewijzigd.', code: 'conflict' }), { status: 409 }), { [`GET ${one}/extras`]: extras })
    expect(button(wrapper, 'Meerwerk openen')).toBeDefined()
    lines = []
    await wrapper.get('#werkinstructies textarea').setValue('Hek op slot')
    await wrapper.get('.wo-save button').trigger('click')
    await flushPromises()
    await wrapper.get('.wo-save .ui-alert button').trigger('click')
    await flushPromises()
    expect(button(wrapper, 'Meerwerk openen')).toBeUndefined()
  })

  it('ignores an address that is found after Annuleren', async () => {
    let answer: (value: unknown) => void = () => undefined
    const wrapper = await mountView({}, undefined, { 'GET /api/address-lookup': () => new Promise((resolve) => { answer = resolve }) })
    const before = wrapper.get('#klant').text()
    await wrapper.get('button[aria-label="Klant en adres bewerken"]').trigger('click')
    const field = (label: string) => wrapper.findAll('#klant label').find((found) => found.text().startsWith(label))?.attributes('for') ?? ''
    await wrapper.get(`[id="${field('Postcode')}"]`).setValue('8071AB')
    const number = wrapper.get(`[id="${field('Huisnr.')}"]`)
    await number.setValue('12')
    await number.trigger('blur')
    await button(wrapper, 'Annuleren')?.trigger('click')
    answer({ found: true, text: 'Hoofdstraat 12\n8071 AB Nunspeet' })
    await flushPromises()
    expect(wrapper.get('#klant').text()).toBe(before)
    expect(button(wrapper, 'Opslaan')).toBeUndefined()
  })

  it('opens the photos when the address asks for them', async () => {
    window.location.hash = '#fotos'
    const wrapper = await mountView()
    expect(isOpen(wrapper, 'fotos')).toBe(true)
  })

  it('lets a line open without the right to change anything', async () => {
    await signIn(['werkorders.inzien'])
    const wrapper = await mountView()
    expect(wrapper.text()).toContain('Alleen inzien')
    expect(wrapper.find('.wo-next').exists()).toBe(false)
    expect(wrapper.find('button[aria-label="Planning bewerken"]').exists()).toBe(false)
    await line(wrapper, 'werkinstructies').trigger('click')
    expect(isOpen(wrapper, 'werkinstructies')).toBe(true)
    expect(wrapper.get('#werkinstructies fieldset').attributes('disabled')).toBeDefined()
    expect(line(wrapper, 'werkinstructies').element.closest('fieldset')).toBeNull()
  })
})

describe('next step of a work order', () => {
  const all: NextStepRights = { edit: true, plan: true, cost: true, invoice: true }
  const installer: NextStepRights = { edit: true, plan: false, cost: false, invoice: false }
  type Order = Parameters<typeof nextStep>[0]
  const step = (done: boolean): Order['data']['steps'][number] => ({ id: 's', phase: 'uitvoering', title: 'Graven', details: '', hours: 1, actual_hours: null, done, post_id: '' })
  const report = (completed: string | null): Order['data']['report'] => ({ notes: '', completed_on: completed, signed_by: '' })
  const base: Order = { status: 'gepland', assignee_id: ID, crew: null, planned_date: '2026-12-14', quote_id: null, costing_final: false, invoices: [], data: { steps: [step(true)], report: report(null) } }
  const target = (order: Partial<Order>, rights = all, waiting = 0) => nextStep({ ...base, ...order }, rights, waiting, '2026-12-14')?.target ?? null
  const invoice = (number: string | null, credited = false, kind = 'factuur') => ({ id: ID, number, status: 'x', kind, total_cents: 1, credited })

  it('takes the first step that is open, in order', () => {
    const open = { steps: [step(true), step(false)], report: report(null) }
    expect(target({ assignee_id: null, planned_date: null, data: open }, all, 1)).toBe('uitvoerder')
    expect(target({ assignee_id: null, crew: 'Jan', planned_date: null, data: open }, all, 1)).toBe('datum')
    expect(target({ data: open }, all, 1)).toBe('werkstappen')
    expect(target({}, all, 1)).toBe('meerwerk')
    expect(target({})).toBe('oplevering')
    expect(target({ data: { steps: [step(true)], report: report('2026-12-14') } })).toBe('gereed')
    expect(target({ data: { steps: [step(true)], report: report('') } })).toBe('oplevering')
    expect(target({ planned_date: null, data: { steps: [], report: report('') } }, installer)).toBeNull()
    expect(target({ status: 'gereed', assignee_id: null }, all, 1)).toBe('meerwerk')
    expect(target({ status: 'gereed' })).toBe('nacalculatie')
    expect(target({ status: 'gereed', costing_final: true })).toBe('facturen')
    expect(target({ status: 'gereed', costing_final: true, invoices: [invoice(null)] })).toBe('facturen')
    expect(target({ status: 'gereed', costing_final: true, invoices: [invoice(null, false, 'credit'), invoice('F1', true)] })).toBe('facturen')
    expect(nextStep({ ...base, status: 'gereed', costing_final: true, invoices: [invoice(null, false, 'credit'), invoice('F1', true)] }, all, 0, '2026-12-14')?.text).toBe('Maak de factuur')
    expect(target({ status: 'gereed', costing_final: true, quote_id: ID })).toBeNull()
    expect(target({ status: 'gereed', costing_final: true, invoices: [invoice('F1')] })).toBeNull()
  })

  it('skips what the user may not do, and a cancelled or future job without steps has none', () => {
    expect(target({ assignee_id: null, planned_date: null, data: { steps: [step(false)], report: report(null) } }, installer)).toBe('werkstappen')
    expect(target({ status: 'gereed' }, installer)).toBeNull()
    expect(target({ status: 'geannuleerd', assignee_id: null })).toBeNull()
    expect(target({ planned_date: '2026-12-20', data: { steps: [], report: report(null) } })).toBeNull()
    expect(target({ data: { steps: [], report: report(null) } })).toBe('oplevering')
  })
})
