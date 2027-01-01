import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { signIn } from '@/__tests__/fake-api'

import SpecificatiesView from '../SpecificatiesView.vue'

const first = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
const second = '0193a1c2-7d4e-7f00-8a00-0000000000c2'
const attributeId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const newId = '0193a1c2-7d4e-7f00-8a00-0000000000b2'
const thirdId = '0193a1c2-7d4e-7f00-8a00-0000000000b3'
const fourthId = '0193a1c2-7d4e-7f00-8a00-0000000000b4'

const category = (id: string, name: string) => ({ id, parent_id: null, level: 2, name, sort: 1, price_factor: null, archived: false, article_count: 0 })
const catalogue = {
  categories: [category(first, 'Pompen'), category(second, 'Sproeiers')],
  brands: [], kinds: [], units: [], suppliers: [], vat_rates: [21],
  kpis: { articles: 0, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}
const attribute = (id: string, name: string) => ({ id, name, type: 'getal', unit: '', choices: [], multiple: false, customer_help: '', search_hints: '' })
const specRow = (categoryId: string, name: string) => ({
  ...attribute(attributeId, name), position: 0, required: false, filter: false, filter_position: 0, filter_mode: 'range', filter_step: null, own: true, source_category_id: categoryId,
  own_default: [] as string[], default_values: [] as string[],
})
const json = (data: unknown): Response => new Response(JSON.stringify(data), { status: 200 })

async function choose(wrapper: VueWrapper, id: string): Promise<void> {
  await wrapper.findAll('select')[0]?.setValue(id)
}

const press = async (wrapper: VueWrapper, label: string): Promise<void> => {
  await wrapper.findAll('button').filter((candidate) => candidate.text() === label).pop()?.trigger('click')
  await flushPromises()
}

describe('SpecificatiesView', () => {
  beforeEach(async () => {
    await signIn()
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
    document.cookie = 'XSRF-TOKEN=test'
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('ignores a slow answer for the category that was chosen before (TAK-0391)', async () => {
    let answerFirst: (response: Response) => void = () => undefined
    vi.stubGlobal('fetch', (url: string) => {
      if (url.endsWith('/catalogue')) return Promise.resolve(json(catalogue))
      if (url.endsWith('/spec-attributes')) return Promise.resolve(json({ attributes: [] }))
      if (url.includes(first)) return new Promise<Response>((resolve) => { answerFirst = resolve })
      return Promise.resolve(json({ category_id: second, pump_curve: false, pump_curve_from: null, attributes: [specRow(second, 'Straal')] }))
    })
    const wrapper = mount(SpecificatiesView, { attachTo: document.body })
    await flushPromises()
    await choose(wrapper, first)
    expect(wrapper.findAll('button').find((candidate) => candidate.text() === 'Opslaan')?.attributes('disabled')).toBeDefined()
    await choose(wrapper, second)
    await flushPromises()
    answerFirst(json({ category_id: first, pump_curve: false, pump_curve_from: null, attributes: [specRow(first, 'Toerental')] }))
    await flushPromises()
    expect(wrapper.text()).toContain('Straal')
    expect(wrapper.text()).not.toContain('Toerental')
  })

  it('switches the pump curve on for a category and not off where a parent has it on (TAK-0637)', async () => {
    const sent: unknown[] = []
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      if (url.endsWith('/catalogue')) return Promise.resolve(json(catalogue))
      if (url.endsWith('/spec-attributes')) return Promise.resolve(json({ attributes: [] }))
      if (typeof init?.body === 'string') sent.push(JSON.parse(init.body))
      const inherits = url.includes(second)
      return Promise.resolve(json({ category_id: inherits ? second : first, pump_curve: init?.method === 'PUT', pump_curve_from: inherits ? first : null, attributes: [] }))
    })
    const wrapper = mount(SpecificatiesView, { attachTo: document.body })
    await flushPromises()
    await choose(wrapper, first)
    await flushPromises()
    const pumpSwitch = () => wrapper.get<HTMLInputElement>('.specs__switch input')
    expect(pumpSwitch().element.checked).toBe(false)
    await pumpSwitch().setValue(true)
    await wrapper.get('.specs__save button').trigger('click')
    await flushPromises()
    expect(sent).toEqual([{ rows: [], pump_curve: true }])
    expect(pumpSwitch().element.checked).toBe(true)

    await choose(wrapper, second)
    await flushPromises()
    expect(pumpSwitch().element.checked).toBe(true)
    expect(pumpSwitch().element.disabled).toBe(true)
    expect(wrapper.get('.specs__switch').text()).toContain('van Pompen')
  })

  it('keeps unsaved rows of the category when a new kenmerk is made (TAK-0391)', async () => {
    let made = false
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      if (url.endsWith('/catalogue')) return Promise.resolve(json(catalogue))
      if (url.endsWith('/spec-attributes')) {
        if (init?.method === 'POST') {
          made = true
          return Promise.resolve(json(attribute(newId, 'Druk')))
        }
        const usage = { categories: 0, defaults: 0, articles: 0 }
        return Promise.resolve(json({ attributes: [{ ...attribute(attributeId, 'Vermogen'), ...usage }, ...(made ? [{ ...attribute(newId, 'Druk'), ...usage }] : [])] }))
      }
      return Promise.resolve(json({ category_id: first, pump_curve: false, pump_curve_from: null, attributes: [specRow(first, 'Vermogen')] }))
    })
    const wrapper = mount(SpecificatiesView, { attachTo: document.body })
    await flushPromises()
    await choose(wrapper, first)
    await flushPromises()
    const required = () => wrapper.get('.specs__row input[type="checkbox"]')
    await required().setValue(true)
    await press(wrapper, '+ Kenmerk')
    await wrapper.get('dialog input').setValue('Druk')
    await wrapper.get('dialog form').trigger('submit')
    await flushPromises()
    expect(made).toBe(true)
    expect((required().element as HTMLInputElement).checked).toBe(true)
  })

  it('shows and saves the explanation for customers and the search terms of a kenmerk (TAK-0632, TAK-0642)', async () => {
    const sent: Record<string, unknown>[] = []
    const stored = { ...attribute(attributeId, 'Opvoerhoogte'), customer_help: 'Oude uitleg', search_hints: 'In, Nennstrom' }
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      if (url.endsWith('/catalogue')) return Promise.resolve(json(catalogue))
      if (init?.method === 'PUT') {
        sent.push(JSON.parse(init.body as string) as Record<string, unknown>)
        return Promise.resolve(json(stored))
      }
      return Promise.resolve(json({ attributes: [{ ...stored, categories: 1, defaults: 0, articles: 2 }] }))
    })
    const wrapper = mount(SpecificatiesView, { attachTo: document.body })
    await flushPromises()
    await press(wrapper, 'Wijzigen')
    const field = wrapper.get('#spec-attribute-form textarea')
    expect((field.element as HTMLTextAreaElement).value).toBe('Oude uitleg')
    await field.setValue(' Hoe hoog de pomp perst. ')
    const hints = wrapper.get('#spec-attribute-form .ui-field:last-of-type textarea')
    expect((hints.element as HTMLTextAreaElement).value).toBe('In, Nennstrom')
    await hints.setValue(' In, rated current. Niet: Imax. ')
    await wrapper.get('#spec-attribute-form').trigger('submit')
    await flushPromises()
    expect(sent).toEqual([{ name: 'Opvoerhoogte', type: 'getal', unit: '', choices: [], multiple: false, customer_help: 'Hoe hoog de pomp perst.', search_hints: 'In, rated current. Niet: Imax.' }])
  })

  it('adds several kenmerken at once, without the ones the category has already (TAK-0630)', async () => {
    const usage = { categories: 0, defaults: 0, articles: 0 }
    const sent: { rows: Record<string, unknown>[] }[] = []
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      if (url.endsWith('/catalogue')) return Promise.resolve(json(catalogue))
      if (url.endsWith('/spec-attributes')) {
        return Promise.resolve(json({ attributes: [
          { ...attribute(attributeId, 'Vermogen'), ...usage }, { ...attribute(newId, 'Druk'), ...usage },
          { ...attribute(thirdId, 'Diameter'), unit: 'mm', ...usage }, { ...attribute(fourthId, 'Type pomp'), type: 'tekst', ...usage },
        ] }))
      }
      if (init?.method === 'PUT') sent.push(JSON.parse(init.body as string) as { rows: Record<string, unknown>[] })
      // Inherited from another category: may not be offered again.
      return Promise.resolve(json({ category_id: first, pump_curve: false, pump_curve_from: null, attributes: [{ ...specRow(second, 'Vermogen'), own: false }] }))
    })
    const wrapper = mount(SpecificatiesView, { attachTo: document.body })
    await flushPromises()
    await choose(wrapper, first)
    await flushPromises()
    await press(wrapper, 'Kenmerken toevoegen')
    const picker = wrapper.get('dialog[aria-label="Kenmerken toevoegen"]')
    const options = () => picker.findAll('.spec-picker__list label').map((label) => label.text())
    expect(options()).toEqual(['Druk Getal', 'Diameter (mm) Getal', 'Type pomp Tekst'])

    const all = () => picker.get('.spec-picker__option--all input')
    await all().trigger('change')
    expect(picker.text()).toContain('3 kenmerken toevoegen')
    await all().trigger('change')
    expect(picker.get('button[type="submit"]').attributes('disabled')).toBeDefined()

    // Ticked stays ticked while the search hides it.
    await picker.get('.spec-picker__list input').setValue(true)
    expect(picker.text()).toContain('1 kenmerk toevoegen')
    await picker.get('input[type="search"]').setValue('diam')
    expect(options()).toEqual(['Diameter (mm) Getal'])
    await all().trigger('change')
    expect(picker.text()).toContain('2 kenmerken toevoegen')
    await picker.get('input[type="search"]').setValue('bestaat niet')
    expect(picker.text()).toContain('Geen kenmerk gevonden.')
    await picker.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.findAll('.specs__row').map((row) => row.get('strong').text())).toEqual(['Vermogen', 'Druk', 'Diameter (mm)'])
    await wrapper.get('.specs__save button').trigger('click')
    await flushPromises()
    const added = { position: 1, required: false, filter: false, filter_position: 0, filter_mode: 'range', filter_step: null, default: '' }
    expect(sent).toEqual([{ rows: [{ ...added, spec_attribute_id: newId }, { ...added, spec_attribute_id: thirdId, position: 2 }], pump_curve: false }])
  })

  it('sets a default value per category, with the one of the parent in grey (TAK-0629)', async () => {
    const sent: { rows: Record<string, unknown>[] }[] = []
    let refuse = true
    let defaults = 0
    const parentRow = { ...specRow(second, 'Vermogen'), default_values: ['0.75'] }
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      if (url.endsWith('/catalogue')) return Promise.resolve(json({ ...catalogue, categories: [{ ...category(first, 'Pompen'), parent_id: second }, category(second, 'Techniek')] }))
      if (url.endsWith('/spec-attributes')) return Promise.resolve(json({ attributes: [{ ...attribute(attributeId, 'Vermogen'), categories: 1, defaults, articles: 0 }] }))
      if (init?.method === 'PUT') {
        sent.push(JSON.parse(init.body as string) as { rows: Record<string, unknown>[] })
        if (refuse) return Promise.resolve(new Response(JSON.stringify({ message: 'Fout', errors: { 'rows.0.default': ['Vermogen: Vul een getal in.'] } }), { status: 422 }))
        return Promise.resolve(json({ category_id: first, pump_curve: false, pump_curve_from: null, attributes: [{ ...specRow(first, 'Vermogen'), own_default: ['1.5'], default_values: ['1.5'] }] }))
      }
      return Promise.resolve(json({ category_id: url.includes(first) ? first : second, pump_curve: false, pump_curve_from: null, attributes: [{ ...parentRow, own: !url.includes(first) }] }))
    })
    const wrapper = mount(SpecificatiesView, { attachTo: document.body })
    await flushPromises()
    await choose(wrapper, first)
    await flushPromises()
    const field = () => wrapper.get(`#spec-default-${attributeId}`)
    const value = () => (field().element as HTMLInputElement).value
    const save = async () => {
      await wrapper.get('.specs__save button').trigger('click')
      await flushPromises()
    }
    expect(value()).toBe('')
    expect(field().attributes('placeholder')).toBe('0,75')

    await field().setValue('veel')
    await save()
    expect(wrapper.get('.specs__error').text()).toBe('Vermogen: Vul een getal in.')
    // The message belongs to this category only.
    await choose(wrapper, second)
    await flushPromises()
    expect(wrapper.find('.specs__error').exists()).toBe(false)
    await choose(wrapper, first)
    await flushPromises()
    refuse = false
    const remove = () => wrapper.findAll('button').find((button) => button.text() === 'Verwijderen')?.attributes('disabled')
    expect(remove()).toBeUndefined()
    defaults = 1
    await field().setValue(' 1,5 ')
    await save()
    expect(sent[sent.length - 1]?.rows).toMatchObject([{ spec_attribute_id: attributeId, default: '1,5', filter: false }])
    expect(value()).toBe('1,5')
    expect(wrapper.find('.specs__error').exists()).toBe(false)
    // An attribute with a default cannot be deleted by accident, also right after saving that default.
    expect(remove()).toBeDefined()

    // Following the parent again drops the own default.
    await press(wrapper, 'Volg bovenliggende')
    defaults = 0
    await save()
    expect(sent[sent.length - 1]?.rows).toEqual([])
    expect(remove()).toBeUndefined()
  })

  it('drops the grey pk of the parent once the category has its own kW (TAK-0629)', async () => {
    const list = (own: boolean) => [
      { ...specRow(second, 'Vermogen'), unit: 'kW', own, default_values: ['0.75'] },
      { ...specRow(second, 'Vermogen'), id: newId, unit: 'pk', own, default_values: ['1'] },
    ]
    vi.stubGlobal('fetch', (url: string) => {
      if (url.endsWith('/catalogue')) return Promise.resolve(json({ ...catalogue, categories: [{ ...category(first, 'Pompen'), parent_id: second }, category(second, 'Techniek')] }))
      if (url.endsWith('/spec-attributes')) return Promise.resolve(json({ attributes: [] }))
      return Promise.resolve(json({ category_id: url.includes(first) ? first : second, pump_curve: false, pump_curve_from: null, attributes: list(!url.includes(first)) }))
    })
    const wrapper = mount(SpecificatiesView, { attachTo: document.body })
    await flushPromises()
    await choose(wrapper, first)
    await flushPromises()
    const pk = () => wrapper.get(`#spec-default-${newId}`).attributes('placeholder')
    expect(pk()).toBe('1')
    await wrapper.get(`#spec-default-${attributeId}`).setValue('2,2')
    expect(pk()).toBe('')
  })

  it('joins a minimum and a maximum after a preview and keeps unsaved rows (TAK-0640)', async () => {
    const sent: unknown[] = []
    let merged = false
    const usage = { categories: 1, defaults: 0, articles: 1 }
    const low = attribute(attributeId, 'Min debiet')
    const high = attribute(newId, 'Max debiet')
    const other = attribute(thirdId, 'Gewicht')
    const range = { ...attribute(fourthId, 'Min - max debiet'), type: 'bereik' }
    const row = (from: { id: string }, position: number) => ({ ...specRow(first, ''), ...from, position })
    const plan = { complete: 0, incomplete: 1, wrong: 0, fingerprint: 'abc', rows: [{ kind: 'article', id: first, code: 'P-1', name: 'Pomp', low: '1.800', high: '', result: '1.800', problem: 'incomplete' }] }
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      if (url.endsWith('/catalogue')) return Promise.resolve(json(catalogue))
      if (url.endsWith('/merge-range')) {
        const body = JSON.parse(init?.body as string) as Record<string, unknown>
        sent.push(body)
        merged = 'fingerprint' in body
        return Promise.resolve(json({ ...plan, merged }))
      }
      if (url.endsWith('/spec-attributes')) return Promise.resolve(json({ attributes: (merged ? [range, other] : [low, high, { ...high, id: fourthId, name: 'Druk', unit: 'bar' }, other]).map((item) => ({ ...item, ...usage })) }))
      return Promise.resolve(json({ category_id: first, pump_curve: false, pump_curve_from: null, attributes: merged ? [row(range, 0), row(other, 2)] : [row(low, 0), row(high, 1), row(other, 2)] }))
    })
    const wrapper = mount(SpecificatiesView, { attachTo: document.body })
    await flushPromises()
    await choose(wrapper, first)
    await flushPromises()
    await wrapper.get('[aria-label="Standaardwaarde Gewicht"]').setValue('12')

    await press(wrapper, 'Samenvoegen tot bereik')
    const dialog = wrapper.get('dialog[aria-label="Samenvoegen tot bereik"]')
    await press(wrapper, 'Voorbeeld bekijken')
    expect(sent).toEqual([])
    expect(dialog.text()).toContain('Vul een naam in.')
    const selects = () => dialog.findAll('select')
    await selects()[0]?.setValue(attributeId)
    // Only another number with the same unit fits.
    expect(selects()[1]?.findAll('option').map((option) => option.text())).toEqual(['Kies een kenmerk', 'Max debiet', 'Gewicht'])
    await selects()[1]?.setValue(newId)
    await dialog.get('input').setValue('Min - max debiet')
    await press(wrapper, 'Voorbeeld bekijken')
    expect(dialog.text()).toContain('Hoogste ontbreekt')
    expect(dialog.text()).toContain('Min debiet en Max debiet verdwijnen')
    await press(wrapper, 'Samenvoegen')

    const choice = { low: attributeId, high: newId, name: 'Min - max debiet' }
    expect(sent).toEqual([choice, { ...choice, fingerprint: 'abc' }])
    expect(wrapper.text()).toContain('Min debiet en Max debiet zijn samengevoegd tot Min - max debiet.')
    expect(wrapper.findAll('.specs__row strong').map((item) => item.text())).toEqual(['Min - max debiet', 'Gewicht'])
    expect(wrapper.get<HTMLInputElement>('[aria-label="Standaardwaarde Gewicht"]').element.value).toBe('12')
  })
})
