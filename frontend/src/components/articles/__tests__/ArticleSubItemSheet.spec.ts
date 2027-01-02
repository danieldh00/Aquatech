import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import type { Article, SubItemRowCheck } from '@/api/articles'
import type { SeriesVariants } from '@/api/specifications'

import ArticleSeriesVariantDialog from '../ArticleSeriesVariantDialog.vue'
import ArticleSubItems from '../ArticleSubItems.vue'
import { pastedColumn } from '../useSubItemSheet'
import { article, ids } from './fixtures'

const sub = (id: string, code: string, value: string) => ({ id, code, name: `DAB S4 ${value}`, manufacturer_code: '', sub_values: { Variant: value }, sale_price_cents: 100, archived: false })
const group = () => article({ id: ids.group, code: 'S4', name: 'DAB S4', is_group: true, sub_group_id: null, options: [{ name: 'Variant', values: ['4/9', '4/15'] }], sub_items: [sub(ids.article, 'S4.9', '4/9'), sub(ids.packaging, 'S4.15', '4/15')] }) as unknown as Article

const answer = (extra: Partial<SubItemRowCheck> = {}): SubItemRowCheck => ({ action: 'save', message: '', linkable: false, article: null, ...extra })

const madeId = '00000000-0000-4000-8000-000000000020'
const noPdf: SeriesVariants = { pdf: false, all_read: true, missing: [], unstocked: [], numbers: [] }

/** Every reading of the PDFs: each one is an AI request. */
let readings: string[] = []
/** What "Toevoegen" sent. */
let additions: unknown[] = []
/** What the server answers to "Toevoegen" instead of making the variant. */
let refusal: Response | null = null

/** Answers the check with one judgement per row and the save with the group or an error. */
function server(judge: (row: Record<string, unknown>) => SubItemRowCheck, save: () => Response = () => Response.json(group()), pdf: SeriesVariants = noPdf, last: SeriesVariants | null = null) {
  const requests: { method: string; rows: Record<string, unknown>[] }[] = []
  vi.stubGlobal('fetch', vi.fn((url: string, init: RequestInit) => {
    if (url.endsWith('/documents/variants')) {
      if (init.method === 'POST') readings.push(url)
      return Promise.resolve(Response.json(init.method === 'POST' ? pdf : { variants: last }))
    }
    if (url.endsWith('/series-variants')) additions.push(JSON.parse(init.body as string))
    if (url.endsWith('/series-variants') && refusal !== null) return Promise.resolve(refusal)
    if (url.endsWith('/series-variants')) return Promise.resolve(Response.json({ row: { id: madeId, code: 'NIEUW-4-20', name: 'DAB S4 4/20', label: '4/20', new: true, values: {} } }, { status: 201 }))
    if (url.endsWith('/unstocked-variants')) return Promise.resolve(Response.json({ id: madeId, name: '4/25' }, { status: 201 }))
    if (url.includes('/unstocked-variants/')) return Promise.resolve(new Response(null, { status: 204 }))
    const { rows } = JSON.parse(init.body as string) as { rows: Record<string, unknown>[] }
    requests.push({ method: init.method ?? 'GET', rows })
    return Promise.resolve(init.method === 'PUT' ? save() : Response.json({ rows: rows.map(judge) }))
  }))
  return requests
}

async function mountIt(variants: SeriesVariants | null = null): Promise<VueWrapper> {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/artikelen/artikel/:id', name: 'article', component: { template: '<div />' } }] })
  await router.push({ name: 'article', params: { id: ids.group } })
  const wrapper: VueWrapper = mount(ArticleSubItems, { props: { group: group(), variants, 'onUpdate:variants': (value: SeriesVariants | null) => wrapper.setProps({ variants: value }) }, attachTo: document.body, global: { plugins: [router] } })
  return wrapper
}

async function paste(wrapper: VueWrapper, place: number, text: string): Promise<void> {
  await wrapper.findAll('[data-number-input]')[place]?.trigger('paste', { clipboardData: { getData: () => text } })
  await vi.advanceTimersByTimeAsync(500)
  await flushPromises()
}

const numbers = (wrapper: VueWrapper): string[] => wrapper.findAll<HTMLInputElement>('[data-number-input]').map((input) => input.element.value)
const button = (wrapper: VueWrapper, text: string) => wrapper.findAll('button').find((item) => item.text() === text)

describe('Fabrikantcodes in the Subartikelen list (TAK-0643)', () => {
  beforeEach(() => {
    document.cookie = 'XSRF-TOKEN=test'
    readings = []
    additions = []
    refusal = null
    HTMLDialogElement.prototype.showModal = function showModal(this: HTMLDialogElement) { this.setAttribute('open', '') }
    HTMLDialogElement.prototype.close = function close(this: HTMLDialogElement) { this.removeAttribute('open') }
    vi.useFakeTimers()
  })
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the variants that were found before without reading the PDF again (TAK-0639)', async () => {
    const last: SeriesVariants = { pdf: true, all_read: true, missing: [{ name: '4/20', source: 'serie.pdf', doubt: '', title: 'DAB S4 4/20 [M of T?]', value: '4/20' }], unstocked: [{ id: madeId, name: '4/25' }], numbers: [{ number: '777', name: '4/20', article: null }] }
    server(() => answer(), undefined, noPdf, last)
    const wrapper = await mountIt()
    await flushPromises()
    expect(wrapper.find('button[aria-label="4/20 toevoegen"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('1 variant wordt niet gevoerd')

    await paste(wrapper, 0, '777\n778')
    expect(wrapper.text()).toContain('Volgens PDF hoort dit bij 4/20.')
    expect(readings).toHaveLength(0)

    // A PDF that is added while the article is open was not in it: pasting numbers reads again.
    server(() => answer(), undefined, { ...last, missing: [] }, { ...last, all_read: false })
    expect(wrapper.find('button[aria-label="4/20 toevoegen"]').exists()).toBe(true)
    await paste(wrapper, 0, '777\n778')
    expect(readings).toHaveLength(1)
    expect(wrapper.find('button[aria-label="4/20 toevoegen"]').exists()).toBe(false)
  })

  it('takes the first column of a pasted block and keeps empty cells in their place', () => {
    expect(pastedColumn('1\tPomp\r\n\r\n 3 \r\n')).toEqual(['1', '', '3'])
  })

  it('fills the list from the clicked row down, makes new rows of the rest and saves nothing by itself', async () => {
    const requests = server((row) => (row.id === null ? answer({ action: 'incomplete', message: 'Nieuw. Vul de code en de optiewaarde in.' }) : answer()))
    const wrapper = await mountIt()
    expect(wrapper.text()).toContain('klik in het eerste vak onder Fabrikantcode en plak (Ctrl+V) een kolom uit Excel')
    expect(button(wrapper, 'Opslaan')).toBeUndefined()

    await paste(wrapper, 0, '60141234\r\n60141235\r\n60141236\r\n')

    expect(numbers(wrapper)).toEqual(['60141234', '60141235', '60141236'])
    expect(wrapper.text()).toContain('DAB S4 4/9')
    expect(wrapper.findAll('tbody tr')[2]?.text()).toContain('Nieuw')
    expect(wrapper.text()).toContain('Vul de code en de optiewaarde in')
    expect(requests.map((request) => request.method)).toEqual(['POST'])

    await button(wrapper, 'Annuleren')?.trigger('click')
    expect(numbers(wrapper)).toEqual(['', ''])
  })

  it('saves the changed and new rows together', async () => {
    const requests = server(() => answer())
    const wrapper = await mountIt()
    await paste(wrapper, 1, '60141235\n60141236')
    await wrapper.get('input[placeholder="Code"]').setValue('S4.20')
    await wrapper.get('input[aria-label="Optiewaarde in dropdown van nieuw nummer 60141236"]').setValue('4/20')
    await button(wrapper, 'Opslaan')?.trigger('click')
    // What would be typed now is thrown away with the draft.
    expect(wrapper.findAll<HTMLInputElement>('.ui-input').slice(0, 5).every((input) => input.element.disabled)).toBe(true)
    await flushPromises()
    expect(wrapper.findAll<HTMLInputElement>('[data-number-input]').some((input) => input.element.disabled)).toBe(false)

    const saved = requests.find((request) => request.method === 'PUT')
    expect(saved?.rows).toMatchObject([{ id: ids.packaging, number: '60141235' }, { id: null, number: '60141236', code: 'S4.20', value: '4/20', confirmed: false }])
    expect(wrapper.emitted('saved')).toHaveLength(1)
    expect(button(wrapper, 'Opslaan')).toBeUndefined()
  })

  it('lets the user link the article that looks like it, or make it new after all', async () => {
    const alike = { id: '00000000-0000-4000-8000-000000000077', code: 'WC-77', name: 'DAB S4 4/20' }
    const requests = server((row) => {
      if (row.id !== null) return answer()
      if (row.link_id === alike.id) return answer({ action: 'link', message: 'WC-77 wordt gekoppeld', article: alike })
      return row.confirmed === true ? answer({ action: 'create' }) : answer({ action: 'ask', message: 'Twijfel: lijkt op WC-77', linkable: true, article: alike })
    })
    const wrapper = await mountIt()
    await paste(wrapper, 1, '1\n2')
    await button(wrapper, 'Koppelen')?.trigger('click')
    await vi.advanceTimersByTimeAsync(500)
    expect(requests[requests.length - 1]?.rows[1]).toMatchObject({ link_id: alike.id })
    expect(wrapper.find('input[placeholder="Code"]').exists()).toBe(false)

    await button(wrapper, 'Niet koppelen')?.trigger('click')
    await vi.advanceTimersByTimeAsync(500)
    await button(wrapper, 'Toch nieuw')?.trigger('click')
    await vi.advanceTimersByTimeAsync(500)
    expect(requests[requests.length - 1]?.rows[1]).toMatchObject({ link_id: null, confirmed: true })
  })

  it('keeps everything in the list and names the row when saving is refused', async () => {
    server(() => answer({ action: 'refuse', message: 'Dit nummer hoort al bij S4.15' }), () => Response.json({ message: 'x', errors: { 'rows.0': ['Dit nummer hoort al bij S4.15'] } }, { status: 422 }))
    const wrapper = await mountIt()
    await paste(wrapper, 0, '7\n')
    await button(wrapper, 'Opslaan')?.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Er is niets opgeslagen')
    expect(wrapper.text()).toContain('Dit nummer hoort al bij S4.15')
    expect(numbers(wrapper)[0]).toBe('7')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('says which number the PDF has at another variant, and asks for the specifications after saving', async () => {
    const saved = { ...group(), sub_items: group().sub_items.map((row, index) => ({ ...row, manufacturer_code: ['60141235', '60141234'][index] ?? '' })) }
    server(() => answer(), () => Response.json(saved), { ...noPdf, pdf: true, numbers: [{ number: '6014 1234', name: '4/9', article: ids.article }, { number: '60141235', name: '4/15', article: ids.packaging }, { number: '60141236', name: '4/20', article: null }] })
    const wrapper = await mountIt()
    await paste(wrapper, 0, '60141235\n60141234\n060141236')
    const rows = wrapper.findAll('tbody tr').map((row) => row.text())
    expect(rows[0]).toContain('Volgens PDF hoort dit bij 4/15.')
    expect(rows[1]).toContain('Volgens PDF hoort dit bij 4/9.')
    expect(rows[2]).toContain('Volgens PDF is dit 4/20.')
    await paste(wrapper, 0, '60141234\n60141235')
    expect(wrapper.text()).not.toContain('Volgens PDF hoort')
    await button(wrapper, 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(wrapper.emitted('numbered')).toEqual([[[ids.article, ids.packaging]]])
  })

  it('proposes the numbers of a PDF that was read just now in the empty fields, and says when it has none', async () => {
    const filled = { ...group(), sub_items: group().sub_items.map((row, index) => ({ ...row, manufacturer_code: index === 1 ? '555' : '' })) }
    const requests = server(() => answer())
    const read = (numbers: SeriesVariants['numbers'], readAt?: number): SeriesVariants => ({ ...noPdf, pdf: true, numbers, ...(readAt === undefined ? {} : { read_at: readAt }) })
    const both = [{ number: '60141234', name: '4/9', article: ids.article }, { number: '60141235', name: '4/15', article: ids.packaging }]
    // A reading that the server kept fills nothing in by itself.
    const wrapper = await mountIt(read(both))
    await wrapper.setProps({ group: filled })
    expect(numbers(wrapper)).toEqual(['', '555'])
    await wrapper.setProps({ variants: read(both, 1) })
    expect(numbers(wrapper)).toEqual(['60141234', '555'])
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('Uit de PDF. Controleer de code.')
    expect(wrapper.text()).not.toContain('Geen fabrikantcodes')
    await vi.advanceTimersByTimeAsync(500)
    expect(requests.map(({ method }) => method)).not.toContain('PUT')
    await button(wrapper, 'Annuleren')?.trigger('click')
    expect(numbers(wrapper)).toEqual(['', '555'])

    // Two numbers for one sub-article, or one that stands at another row already: left empty.
    await wrapper.setProps({ variants: read([...both, { number: '60141299', name: '4/9', article: ids.article }], 2) })
    expect(numbers(wrapper)).toEqual(['', '555'])
    await wrapper.setProps({ variants: read([{ number: '0555', name: '4/9', article: ids.article }], 3) })
    expect(numbers(wrapper)).toEqual(['', '555'])
    // The AI put it at 4/9, but the PDF names another type.
    await wrapper.setProps({ variants: read([{ number: '60141236', name: '4/20', article: ids.article }], 5) })
    expect(numbers(wrapper)).toEqual(['', '555'])
    // "S4" in our name does not make 9/4 or 1/9 a 4/9.
    await wrapper.setProps({ variants: read([{ number: '60141236', name: '9/4', article: ids.article }], 6) })
    expect(numbers(wrapper)).toEqual(['', '555'])
    await wrapper.setProps({ variants: read([], 4) })
    expect(wrapper.text()).toContain('Geen fabrikantcodes in deze PDF gevonden.')
  })

  it('does not take 14/15 for 4/15, by article or by name', async () => {
    const longer = { ...group(), sub_items: [sub(ids.article, 'S4.15', '4/15'), sub(ids.packaging, 'S14.15', '14/15')] }
    server(() => answer())
    const wrapper = await mountIt({ ...noPdf, pdf: true, numbers: [{ number: '1', name: '4/15', article: ids.article }, { number: '2', name: '4/15', article: null }] })
    await wrapper.setProps({ group: longer })
    for (const number of ['1', '2']) {
      await wrapper.findAll('[data-number-input]')[1]?.setValue(number)
      expect(wrapper.findAll('tbody tr')[1]?.text()).toContain('Volgens PDF hoort dit bij 4/15.')
    }
    await wrapper.findAll('[data-number-input]')[0]?.setValue('2')
    expect(wrapper.findAll('tbody tr')[0]?.text()).not.toContain('Volgens PDF')
  })

  it('shows the variants that only the PDF has in the same list, to add or not to stock (TAK-0639)', async () => {
    const requests = server((row) => answer(row.number === '888' ? { action: 'link', message: 'Bestaat al', article: { id: madeId, code: 'LOS', name: 'Losse pomp' } } : {}))
    const wrapper = await mountIt({ pdf: true, all_read: true, missing: [{ name: '4/20', source: 'serie.pdf', doubt: '', title: 'DAB S4 4/20 [M of T?]', value: '4/20' }, { name: '4/25', source: 'serie.pdf', doubt: 'Lijkt op "4/15".', title: '', value: '' }], unstocked: [], numbers: [{ number: '777', name: '4/20', article: null }, { number: '888', name: '4/25', article: null }] })
    // Two sub-articles and two variants.
    expect(wrapper.findAll('tbody tr')).toHaveLength(4)
    expect(wrapper.text()).toContain('Controleer: Lijkt op "4/15".')
    expect(numbers(wrapper)).toHaveLength(2)

    // First its name and option value to check; a part that is not in the PDF has to be filled in.
    await wrapper.get('button[aria-label="4/20 toevoegen"]').trigger('click')
    await flushPromises()
    expect(wrapper.emitted('added')).toBeUndefined()
    const dialog = () => wrapper.findComponent(ArticleSeriesVariantDialog)
    expect(dialog().findAll<HTMLInputElement>('input').map((input) => input.element.value)).toEqual(['DAB S4 4/20 [M of T?]', '4/20'])
    expect(dialog().text()).toContain('Vul eerst in wat tussen [ ] staat.')
    expect(dialog().text()).toContain('Bestaand subartikel: DAB S4 4/9')
    expect(button(dialog(), 'Opslaan')?.attributes('disabled')).toBeDefined()
    await button(dialog(), 'Annuleren')?.trigger('click')
    expect(dialog().exists()).toBe(false)
    await wrapper.get('button[aria-label="4/20 toevoegen"]').trigger('click')
    await flushPromises()
    await dialog().get('input').setValue('DAB S4 4/20 M')
    await button(dialog(), 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(dialog().exists()).toBe(false)
    expect(additions).toEqual([{ name: '4/20', title: 'DAB S4 4/20 M', value: '4/20' }])
    expect(wrapper.emitted('added')).toHaveLength(1)
    const made = { ...sub(madeId, 'NIEUW-4-20', '4/20') }
    await wrapper.setProps({ group: { ...group(), sub_items: [...group().sub_items, made] } })
    // The number of the PDF is a proposal until Opslaan.
    expect(numbers(wrapper)).toEqual(['', '', '777'])
    await vi.advanceTimersByTimeAsync(500)
    expect(requests[requests.length - 1]).toMatchObject({ method: 'POST', rows: [{ id: madeId, number: '777' }] })

    await wrapper.get('button[aria-label="4/25 niet voeren"]').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('1 variant wordt niet gevoerd')
    await wrapper.get('button[aria-label="4/25 toch voeren"]').trigger('click')
    await flushPromises()

    // Its number exists: no second article, but a row that links the existing one.
    await wrapper.get('button[aria-label="4/25 toevoegen"]').trigger('click')
    await flushPromises()
    expect(wrapper.emitted('added')).toHaveLength(1)
    expect(numbers(wrapper)).toEqual(['', '', '777', '888'])
    expect(wrapper.find('button[aria-label="4/25 toevoegen"]').exists()).toBe(false)
  })

  it('adds a variant with one click when its name and value are certain, and asks when they are not (TAK-0639)', async () => {
    server(() => answer())
    const certain = { name: '4/20', source: 'serie.pdf', doubt: '', title: 'DAB S4 4/20 M', value: '4/20 M' }
    const found = (missing: SeriesVariants['missing']): SeriesVariants => ({ pdf: true, all_read: true, missing, unstocked: [], numbers: [] })
    const wrapper = await mountIt(found([certain]))
    const dialog = () => wrapper.findComponent(ArticleSeriesVariantDialog)
    const add = async (): Promise<void> => {
      await wrapper.get('button[aria-label="4/20 toevoegen"]').trigger('click')
      await flushPromises()
    }
    await add()
    expect(dialog().exists()).toBe(false)
    expect(additions).toEqual([{ name: '4/20', title: 'DAB S4 4/20 M', value: '4/20 M' }])
    expect(wrapper.emitted('added')).toHaveLength(1)
    expect(wrapper.text()).toContain('4/20 is toegevoegd als "DAB S4 4/20 M".')

    // It looks like one that is there, or the option value is taken: then it is asked first.
    await wrapper.setProps({ variants: found([{ ...certain, doubt: 'Lijkt op "4/15".' }]) })
    await add()
    expect(dialog().text()).toContain('Controleer: Lijkt op "4/15".')
    expect(additions).toHaveLength(1)
    await button(dialog(), 'Annuleren')?.trigger('click')
    await wrapper.setProps({ variants: found([certain]) })
    refusal = Response.json({ message: 'Bestaat al.', errors: { value: ['Er is al een subartikel met deze waarde.'] } }, { status: 422 })
    await add()
    expect(dialog().text()).toContain('Er is al een subartikel met deze waarde.')
    expect(wrapper.emitted('added')).toHaveLength(1)
  })

  it('refuses a pasted column that is too long', async () => {
    server(() => answer())
    const wrapper = await mountIt()
    await paste(wrapper, 0, Array.from({ length: 201 }, (_, index) => String(index + 1)).join('\n'))
    expect(wrapper.text()).toContain('hoogstens 200')
    expect(numbers(wrapper)).toEqual(['', ''])
  })

  it('makes only new rows of what is pasted in the field for new codes', async () => {
    const requests = server((row) => (row.number === '999' ? answer({ action: 'refuse', message: 'S4.9 DAB S4 4/9 staat al in deze lijst.', article: { id: ids.article, code: 'S4.9', name: 'DAB S4 4/9' } }) : answer({ action: 'incomplete', message: 'Nieuw.' })))
    const wrapper = await mountIt()
    const field = () => wrapper.get<HTMLInputElement>('[data-new-number-input]')
    const pasteNew = async (text: string) => {
      await field().trigger('paste', { clipboardData: { getData: () => text } })
      await vi.advanceTimersByTimeAsync(500)
      await flushPromises()
    }
    await paste(wrapper, 0, '100\n')

    // 0100 is the number of S4.9, 201 is in it twice and 999 is the number of a supplier of S4.9.
    await pasteNew('201\r\n0100\r\n\r\n 201\r\n202\r\n999\r\n')
    expect(numbers(wrapper)).toEqual(['100', '', '201', '202'])
    expect(wrapper.text()).toContain('Staat al in de lijst en is niet toegevoegd: 0100 (S4.9), 201 (nieuwe rij), 999 (S4.9).')
    expect(wrapper.text()).toContain('Er staan 2 nieuwe rijen onderaan de lijst.')

    await pasteNew('203')
    expect(numbers(wrapper)).toEqual(['100', '', '201', '202', '203'])
    await field().setValue('204')
    await field().trigger('keydown', { key: 'Enter' })
    await field().trigger('blur')
    expect(numbers(wrapper)).toEqual(['100', '', '201', '202', '203', '204'])
    expect(field().element.value).toBe('')
    expect(requests.every((request) => request.method === 'POST')).toBe(true)

    await pasteNew(Array.from({ length: 200 }, (_, index) => String(index + 1000)).join('\n'))
    expect(wrapper.text()).toContain('hoogstens 200')
    expect(numbers(wrapper)).toHaveLength(6)

    await button(wrapper, 'Annuleren')?.trigger('click')
    expect(numbers(wrapper)).toEqual(['', ''])
    expect(wrapper.text()).not.toContain('niet toegevoegd')
  })

  it('has the field for new codes above the list, in sight before anything is pasted', async () => {
    server(() => answer())
    const wrapper = await mountIt()
    const field = wrapper.get('[data-new-number-input]').element
    expect(wrapper.get(`label[for="${field.id}"]`).text()).toBe('Codes van nieuwe subartikelen')
    expect(field.compareDocumentPosition(wrapper.get('table').element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    expect(wrapper.findAll('tbody tr')).toHaveLength(2)
  })

  it('fills nothing in at the existing rows when the PDF is read for new codes', async () => {
    const row = group().sub_items[0]
    const pdf: SeriesVariants = { pdf: true, all_read: true, missing: [], unstocked: [], numbers: [{ number: '777', name: '4/9', article: row?.id ?? '' }] }
    server(() => answer({ action: 'incomplete', message: 'Nieuw.' }), undefined, pdf)
    const wrapper = await mountIt()
    await wrapper.get('[data-new-number-input]').trigger('paste', { clipboardData: { getData: () => '888' } })
    await vi.advanceTimersByTimeAsync(500)
    await flushPromises()
    expect(readings).toHaveLength(1)
    expect(numbers(wrapper)).toEqual(['', '', '888'])
    // A reading that was not for new codes still proposes.
    await wrapper.setProps({ variants: { ...pdf, read_at: 2 } })
    await flushPromises()
    expect(numbers(wrapper)[0]).toBe('777')
  })

  it('takes the typed code along with Opslaan, and the press on a button does not move the list', async () => {
    const requests = server(() => answer())
    const wrapper = await mountIt()
    await wrapper.get('[data-new-number-input]').trigger('paste', { clipboardData: { getData: () => '888' } })
    await vi.advanceTimersByTimeAsync(500)
    await flushPromises()
    const press = (text: string): boolean => button(wrapper, text)?.element.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true })) ?? true
    await wrapper.get('[data-new-number-input]').setValue('889')
    expect([press('Opslaan'), press('Annuleren')]).toEqual([false, false])
    await button(wrapper, 'Opslaan')?.trigger('click')
    await vi.advanceTimersByTimeAsync(500)
    await flushPromises()
    expect(requests.slice(-1)[0]?.rows.map((item) => item.number)).toEqual(['888', '889'])
  })

  it('throws the typed code away with Annuleren', async () => {
    server(() => answer())
    const wrapper = await mountIt()
    await paste(wrapper, 0, '100\n')
    await wrapper.get('[data-new-number-input]').setValue('889')
    await button(wrapper, 'Annuleren')?.trigger('click')
    await wrapper.get('[data-new-number-input]').trigger('blur')
    expect(numbers(wrapper)).toEqual(['', ''])
  })
})
