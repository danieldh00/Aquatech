import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { cellText, horsepowerFromKw, isHorsepower } from '@/api/specifications'
import { stubFetch } from '@/__tests__/fake-api'

import ArticleSpecifications from '../ArticleSpecifications.vue'

const groupId = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const subId = '0193a1c2-7d4e-7f00-8a00-0000000a0002'
const categoryId = '0193a1c2-7d4e-7f00-8a00-0000000c0001'
const kwId = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const pkId = '0193a1c2-7d4e-7f00-8a00-0000000e0002'
const voltId = '0193a1c2-7d4e-7f00-8a00-0000000e0003'

/** A category row as the server sends it. */
function attribute(id: string, name: string, unit: string, extra: Record<string, unknown> = {}) {
  return {
    id, name, type: 'getal', unit, choices: [], multiple: false, customer_help: '', position: 0, required: false, filter: false, filter_position: 0,
    filter_mode: 'range', filter_step: null, own: true, source_category_id: categoryId, own_default: [], default_values: [], ...extra,
  }
}

const grid = (subValues: Record<string, string[]> = {}, groupValues: Record<string, string[]> = { [voltId]: ['230'] }) => ({
  category_id: categoryId,
  attributes: [attribute(kwId, 'Vermogen', 'kW'), attribute(pkId, 'Vermogen', 'pk'), attribute(voltId, 'Spanning', 'V', { required: true })],
  group: { id: groupId, code: 'EB.DW', name: 'Ebara DW', label: '', new: false, values: groupValues },
  rows: [{ id: subId, code: 'EB.DW.1', name: 'Ebara DW 0,37', label: '0,37 kW', new: false, values: subValues }],
})

describe('specification helpers', () => {
  it('turns kW into pk with two decimals and a Dutch comma', () => {
    expect(horsepowerFromKw('0,37')).toBe('0,5')
    expect(horsepowerFromKw('0,55')).toBe('0,75')
    expect(horsepowerFromKw('abc')).toBe('')
    expect(isHorsepower({ type: 'getal', unit: 'PK' })).toBe(true)
  })

  it('shows stored values the Dutch way', () => {
    expect(cellText({ type: 'getal' }, ['0.37'])).toBe('0,37')
    expect(cellText({ type: 'janee' }, ['ja'])).toBe('Ja')
    expect(cellText({ type: 'keuzelijst' }, ['1"', '5/4"'])).toBe('1"; 5/4"')
  })
})

describe('ArticleSpecifications', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the group row as placeholder, fills pk from kW and sends only changed cells', async () => {
    stubFetch({
      [`GET /api/articles/${groupId}/specs`]: [200, grid()],
      [`PUT /api/articles/${groupId}/specs`]: [200, grid({ [kwId]: ['0.37'], [pkId]: ['0.5'] })],
    })
    const bodies: unknown[] = []
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
      return realFetch(input, init)
    })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Gelijk voor alle varianten')
    const subVolt = wrapper.get(`#spec-${subId}-${voltId}`)
    expect(subVolt.attributes('placeholder')).toBe('230')
    expect(subVolt.classes()).not.toContain('spec-grid__input--missing')

    const subKw = wrapper.get(`#spec-${subId}-${kwId}`)
    await subKw.setValue('0,37')
    await subKw.trigger('change')
    expect((wrapper.get(`#spec-${subId}-${pkId}`).element as HTMLInputElement).value).toBe('0,5')

    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).toEqual({ cells: { [subId]: { [kwId]: '0,37', [pkId]: '0,5' } } })
    expect(wrapper.text()).toContain('De specificaties zijn opgeslagen.')
  })

  it('marks a required cell that is empty and inherits nothing', async () => {
    const data = grid({}, {})
    stubFetch({ [`GET /api/articles/${groupId}/specs`]: [200, data] })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId } })
    await flushPromises()
    expect(wrapper.get(`#spec-${subId}-${voltId}`).classes()).toContain('spec-grid__input--missing')
  })

  /** One proposal as the server sends it. */
  function proposal(attributeId: string, extra: Record<string, unknown> = {}) {
    return {
      article: subId, attribute: attributeId, status: 'found', values: [], text: '', source: 'dab.pdf', kind: 'pdf', row: '', quote: '', converted: false, doubt: '', series: false, options: [], ...extra,
    }
  }

  async function readWith(data: unknown, proposals: unknown[], variants: unknown = { pdf: true, all_read: true, missing: [], unstocked: [], numbers: [] }) {
    const calls = stubFetch({
      [`GET /api/articles/${groupId}/specs`]: [200, data],
      [`POST /api/articles/${groupId}/documents/specs`]: [200, { proposals, model: 'x' }],
      [`POST /api/articles/${groupId}/documents/variants`]: [200, variants],
    })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId }, attachTo: document.body, global: { stubs: { RouterLink: RouterLinkStub } } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Informatie ophalen uit PDF of foto')?.trigger('click')
    await flushPromises()
    return { wrapper, calls }
  }
  const valueOf = (wrapper: Awaited<ReturnType<typeof readWith>>['wrapper'], attributeId: string) =>
    (wrapper.get(`#spec-${subId}-${attributeId}`).element as HTMLInputElement).value

  it('puts what the PDF gives in the empty cells with its source, without saving', async () => {
    const { wrapper, calls } = await readWith(grid(), [
      proposal(kwId, { values: ['0.37'], text: '370 W', converted: true, row: 'DW 0,37', quote: 'P2 370 W' }),
      // Has a value already ("Gelijk voor alle varianten"): stays.
      proposal(voltId, { values: ['400'], text: '400 V' }),
    ])
    expect(valueOf(wrapper, kwId)).toBe('0,37')
    expect(valueOf(wrapper, pkId)).toBe('0,5')
    expect(valueOf(wrapper, voltId)).toBe('')
    expect(wrapper.text()).toContain('Uit PDF dab.pdf (DW 0,37).')
    expect(wrapper.text()).toContain('Omgerekend uit 370 W.')
    expect(wrapper.find('.ui-pill').exists()).toBe(false)
    expect(wrapper.text()).toContain('1 veld ingevuld. Controleer ze en klik op "Opslaan"; er is nog niets opgeslagen.')
    expect(wrapper.text()).not.toContain('Niet gevonden')
    expect(calls.filter((call) => call.startsWith('PUT'))).toEqual([])
    // A changed value is no longer the one of the PDF.
    await wrapper.get(`#spec-${subId}-${kwId}`).setValue('0,4')
    expect(wrapper.text()).not.toContain('Uit PDF dab.pdf')
  })

  it('marks a doubt, a missing choice and an unclear row, and names what was not found', async () => {
    const { wrapper } = await readWith(grid({}, {}), [
      proposal(kwId, { values: ['0.37'], text: '0,37 kW', kind: 'foto', source: 'typeplaatje', doubt: 'De foto is onscherp.' }),
      proposal(voltId, { status: 'no_choice', text: '3x400 V' }),
    ])
    expect(wrapper.text()).toContain('Uit foto typeplaatje.')
    expect(wrapper.text()).toContain('De foto is onscherp.')
    expect(wrapper.findAll('.ui-pill')).toHaveLength(2)
    expect(wrapper.text()).toContain('"3x400 V" staat niet in de keuzelijst. Leeg gelaten.')
    expect(valueOf(wrapper, voltId)).toBe('')
    wrapper.unmount()

    const second = await readWith(grid({}, {}), [proposal(voltId, { status: 'row_unknown' })])
    expect(second.wrapper.text()).toContain('Niet duidelijk welke rij of kolom bij dit artikel hoort.')
    expect(second.wrapper.text()).toContain('Geen waarden gevonden om in te vullen.')
    expect(second.wrapper.text()).toContain('Niet gevonden: Vermogen (kW), Vermogen (pk).')
  })

  it('looks up on the internet only for what is still empty, and keeps what the PDF gave', async () => {
    const page = 'https://www.voorbeeld.nl/pomp?id=1'
    const { wrapper } = await readWith(grid({}, {}), [
      proposal(kwId, { values: ['0.37'], text: '0,37 kW' }),
      proposal(voltId, { status: 'row_unknown' }),
    ])
    const calls = stubFetch({
      [`POST /api/articles/${groupId}/specs/lookup`]: [200, { proposals: [
        proposal(kwId, { values: ['9'], text: '9 kW', kind: 'web', source: page }),
        proposal(voltId, { values: ['230'], text: '230 V', kind: 'web', source: page }),
      ], model: 'x' }],
    })
    await wrapper.findAll('button').find((button) => button.text() === 'Kenmerken opzoeken')?.trigger('click')
    await flushPromises()
    expect(calls).toEqual([`POST /api/articles/${groupId}/specs/lookup`])
    expect(valueOf(wrapper, kwId)).toBe('0,37')
    expect(valueOf(wrapper, voltId)).toBe('230')
    expect(wrapper.text()).toContain('Uit PDF dab.pdf.')
    expect(wrapper.text()).not.toContain('Niet duidelijk welke rij')
    const link = wrapper.get('.spec-source a')
    expect([link.text(), link.attributes('href'), link.attributes('rel')]).toEqual(['voorbeeld.nl', page, 'noopener noreferrer'])
    expect(wrapper.text()).toContain('1 veld ingevuld.')
  })

  it('asks nothing when every field is filled in and shows why reading failed', async () => {
    const { wrapper, calls } = await readWith(grid({ [kwId]: ['0.37'], [pkId]: ['0.5'] }), [])
    expect(wrapper.text()).toContain('Alle velden zijn al ingevuld.')
    expect(calls.filter((call) => call.startsWith('POST'))).toEqual([`POST /api/articles/${groupId}/documents/variants`])
    wrapper.unmount()

    stubFetch({
      [`GET /api/articles/${groupId}/specs`]: [200, grid()],
      [`POST /api/articles/${groupId}/documents/specs`]: [422, { code: 'no_documents', message: 'Dit artikel heeft geen PDF en geen foto.' }],
    })
    const failing = mount(ArticleSpecifications, { props: { articleId: groupId }, attachTo: document.body })
    await flushPromises()
    await failing.findAll('button').find((button) => button.text() === 'Informatie ophalen uit PDF of foto')?.trigger('click')
    await flushPromises()
    expect(failing.text()).toContain('Dit artikel heeft geen PDF en geen foto.')
    expect(failing.text()).not.toContain('Geen waarden gevonden')
  })

  it('reads a large group a few variants at a time', async () => {
    const data = grid({}, {})
    const rows = Array.from({ length: 45 }, (_, index) => ({ ...data.rows[0], id: `0193a1c2-7d4e-7f00-8a00-0000000b${String(index).padStart(4, '0')}` }))
    const { calls } = await readWith({ ...data, rows }, [])
    expect(calls.filter((call) => call.endsWith('/documents/specs'))).toHaveLength(3)
  })

  it('gives a fact of the whole series to every variant and sends the spellings on the screen along (TAK-0641)', async () => {
    const data = grid({}, {})
    const material = attribute(voltId, 'Materiaal', '', { type: 'tekst' })
    const rows = Array.from({ length: 45 }, (_, index) => ({ ...data.rows[0], id: `0193a1c2-7d4e-7f00-8a00-0000000b${String(index).padStart(4, '0')}` }))
    const last = rows[44]?.id ?? ''
    const bodies: { articles: string[]; known: unknown[] }[] = []
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      if (url.endsWith('/variants')) return Promise.resolve(new Response(JSON.stringify({ pdf: true, all_read: true, missing: [], unstocked: [], numbers: [] }), { status: 200 }))
      if (url.endsWith('/specs/dutch')) return Promise.resolve(new Response(JSON.stringify({ changes: [], problem: '' }), { status: 200 }))
      if (typeof init?.body !== 'string') return Promise.resolve(new Response(JSON.stringify({ ...data, attributes: [material], rows }), { status: 200 }))
      const body = JSON.parse(init.body) as { articles: string[]; known: unknown[] }
      bodies.push(body)
      // Only the first part names the fact; one variant of the last part has its own value.
      const proposals = body.articles.includes(last)
        ? [proposal(voltId, { article: last, values: ['RVS 316'], text: 'AISI 316' })]
        : bodies.length === 1 ? body.articles.map((article) => proposal(voltId, { article, values: ['RVS 304'], text: 'AISI 304', doubt: 'Betreft de pompas.', series: true })) : []
      return Promise.resolve(new Response(JSON.stringify({ proposals, model: 'x' }), { status: 200 }))
    })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId }, attachTo: document.body })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Informatie ophalen uit PDF of foto')?.trigger('click')
    await flushPromises()

    expect(bodies.map(({ articles }) => articles.length)).toEqual([25, 20])
    expect(bodies.map(({ known }) => known)).toEqual([[], [{ attribute: voltId, value: 'RVS 304' }]])
    const values = rows.map(({ id }) => (wrapper.get(`#spec-${id}-${voltId}`).element as HTMLInputElement).value)
    expect(values).toEqual([...Array.from({ length: 44 }, () => 'RVS 304'), 'RVS 316'])
    expect(wrapper.findAll('.ui-pill')).toHaveLength(44)
    expect(wrapper.text()).toContain('45 velden ingevuld.')
    expect(wrapper.get(`#spec-${last}-${voltId}`).attributes('title')).toBe('RVS 316')
  })

  it('puts texts that were saved in English in Dutch without saving, and says what stood there (TAK-0641)', async () => {
    const data = grid({ [voltId]: ['STAINLESS STEEL AISI 304'], [kwId]: ['1'], [pkId]: ['1.36'] }, { [voltId]: ['Oil filled'] })
    data.attributes[2] = attribute(voltId, 'Materiaal', '', { type: 'tekst' })
    const calls = stubFetch({
      [`GET /api/articles/${groupId}/specs`]: [200, data],
      [`POST /api/articles/${groupId}/specs/dutch`]: [200, { changes: [{ attribute: voltId, text: 'STAINLESS STEEL AISI 304', dutch: 'RVS 304' }, { attribute: voltId, text: 'Oil filled', dutch: 'Oliegevuld' }], problem: '' }],
      [`POST /api/articles/${groupId}/documents/variants`]: [200, { pdf: true, all_read: true, missing: [], unstocked: [], numbers: [] }],
    })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Informatie ophalen uit PDF of foto')?.trigger('click')
    await flushPromises()

    expect(valueOf(wrapper, voltId)).toBe('RVS 304')
    expect((wrapper.get(`#spec-${groupId}-${voltId}`).element as HTMLInputElement).value).toBe('Oliegevuld')
    expect(wrapper.text()).toContain('Was: STAINLESS STEEL AISI 304')
    expect(wrapper.text()).toContain('2 teksten zijn in het Nederlands gezet. Klik op "Opslaan" om dat te bewaren.')
    expect(calls.filter((call) => call.startsWith('PUT'))).toEqual([])
    // What the user types goes before it.
    await wrapper.get(`#spec-${subId}-${voltId}`).setValue('Messing')
    expect(wrapper.text()).not.toContain('Was: STAINLESS')
  })

  it('still looks for missing variants when the texts could not be put in Dutch, and says so (TAK-0641)', async () => {
    const data = grid({ [voltId]: ['Oil filled'], [kwId]: ['1'], [pkId]: ['1.36'] }, {})
    data.attributes[2] = attribute(voltId, 'Type motor', '', { type: 'tekst' })
    const replies = { [`GET /api/articles/${groupId}/specs`]: [200, data], [`POST /api/articles/${groupId}/documents/variants`]: [200, { pdf: true, all_read: true, missing: [], unstocked: [], numbers: [] }], [`POST /api/articles/${groupId}/specs/dutch`]: [200, { changes: [], problem: 'De AI-dienst is niet bereikbaar.' }], [`POST /api/articles/${groupId}/documents/specs`]: [200, { proposals: [], model: 'x' }] } satisfies Parameters<typeof stubFetch>[0]
    // Every field filled in, then one field to read; the same when the request itself fails.
    for (const [empty, status, reason] of [[false, 200, 'De AI-dienst is niet bereikbaar.'], [true, 200, 'De AI-dienst is niet bereikbaar.'], [true, 502, '']] as const) {
      if (empty) data.rows[0] = { ...grid({ [voltId]: ['Oil filled'] }).rows[0], id: subId } as (typeof data.rows)[number]
      const calls = stubFetch({ ...replies, ...(status === 502 ? { [`POST /api/articles/${groupId}/specs/dutch`]: [502, {}] } : {}) })
      const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId } })
      await flushPromises()
      await wrapper.findAll('button').find((button) => button.text() === 'Informatie ophalen uit PDF of foto')?.trigger('click')
      await flushPromises()
      expect(calls.some((call) => call.includes('/documents/variants'))).toBe(true)
      expect(wrapper.text()).toContain(`Niet alle teksten zijn nagekeken op Nederlands: ${reason}`)
      wrapper.unmount()
    }
  })

  it('shows one short line under a field of the grid, with the rest behind a click (TAK-0641)', async () => {
    const { wrapper } = await readWith(grid({}, {}), [proposal(kwId, { values: ['0.37'], text: '370 W' }), proposal(voltId, { values: ['230'], text: '230 V', doubt: 'De bron noemt ook 400 V.' })])
    const lines = wrapper.findAll('details.spec-source')
    expect(lines.map((line) => line.get('summary').text())).toEqual(['Uit PDF', 'Controleer'])
    expect(lines.every((line) => line.attributes('open') === undefined)).toBe(true)
    expect(lines[1]?.text()).toContain('De bron noemt ook 400 V.')
  })

  it('hands over which variants of the PDF are missing, and reads the values of an added one (TAK-0639)', async () => {
    const newId = '0193a1c2-7d4e-7f00-8a00-0000000a0009'
    const found = { missing: [{ name: 'DW 0,55', source: 'serie.pdf', doubt: '', title: '', value: '' }], unstocked: [], numbers: [], pdf: true, all_read: true }
    const { wrapper } = await readWith(grid({ [kwId]: ['0.37'], [pkId]: ['0.5'] }), [], found)
    expect(wrapper.emitted('update:variants')).toEqual([[{ ...found, read_at: expect.any(Number) as number }]])
    await wrapper.setProps({ variants: found })
    expect(wrapper.text()).toContain('1 variant uit de PDF staat nog niet in het systeem.')
    // Typed before, and kept when the row is added.
    await wrapper.get(`#spec-${subId}-${kwId}`).setValue('0,4')

    const calls = stubFetch({
      [`POST /api/articles/${groupId}/documents/specs`]: [200, { proposals: [proposal(kwId, { article: newId, values: ['0.55'], text: '0,55 kW' })], model: 'x' }],
    })
    await wrapper.vm.addRow({ id: newId, code: 'NIEUW-DW-0-55', name: 'Ebara DW 0,55', label: 'DW 0,55', new: true, values: {} })
    await flushPromises()
    expect((wrapper.get(`#spec-${newId}-${kwId}`).element as HTMLInputElement).value).toBe('0,55')
    expect(valueOf(wrapper, kwId)).toBe('0,4')
    expect(wrapper.text()).toContain('Niet in de webshop: vul code en prijs in')
    // Only the new row is read; the series is not compared again.
    expect(calls).toEqual([`POST /api/articles/${groupId}/documents/specs`])
  })

  it('reads the files for sub-articles that got a manufacturer number, also new ones, and keeps what is typed (TAK-0643)', async () => {
    const data = grid({}, {})
    const newId = '0193a1c2-7d4e-7f00-8a00-0000000a0009'
    stubFetch({ [`GET /api/articles/${groupId}/specs`]: [200, data] })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId }, attachTo: document.body, global: { stubs: { RouterLink: RouterLinkStub } } })
    await flushPromises()
    await wrapper.get(`#spec-${subId}-${kwId}`).setValue('0,4')
    const calls = stubFetch({
      [`GET /api/articles/${groupId}/specs`]: [200, { ...data, rows: [...data.rows, { ...data.rows[0], id: newId, code: 'EB.DW.9' }] }],
      [`POST /api/articles/${groupId}/documents/specs`]: [200, { proposals: [proposal(kwId, { article: newId, values: ['0.55'], text: '0,55 kW' })], model: 'x' }],
    })
    await wrapper.vm.readFor([subId, newId])
    await flushPromises()
    expect(calls).toEqual([`GET /api/articles/${groupId}/specs`, `POST /api/articles/${groupId}/documents/specs`])
    expect(valueOf(wrapper, kwId)).toBe('0,4')
    expect((wrapper.get(`#spec-${newId}-${kwId}`).element as HTMLInputElement).value).toBe('0,55')
  })

  it('reads variants that are added during a reading together afterwards (TAK-0639)', async () => {
    const ids = ['0193a1c2-7d4e-7f00-8a00-0000000a0011', '0193a1c2-7d4e-7f00-8a00-0000000a0012']
    stubFetch({ [`GET /api/articles/${groupId}/specs`]: [200, grid({}, {})] })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId }, attachTo: document.body, global: { stubs: { RouterLink: RouterLinkStub } } })
    await flushPromises()
    const asked: string[][] = []
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      if (url.endsWith('/variants')) return Promise.resolve(new Response(JSON.stringify({ pdf: true, all_read: true, missing: [], unstocked: [], numbers: [] }), { status: 200 }))
      asked.push((JSON.parse(typeof init?.body === 'string' ? init.body : '{}') as { articles: string[] }).articles)
      return Promise.resolve(new Response(JSON.stringify({ proposals: [], model: 'x' }), { status: 200 }))
    })
    void wrapper.findAll('button').find((button) => button.text() === 'Informatie ophalen uit PDF of foto')?.trigger('click')
    await Promise.all(ids.map((id) => wrapper.vm.addRow({ id, code: id, name: 'Ebara', label: id, new: true, values: {} })))
    await flushPromises()
    expect(asked).toEqual([[subId], ids])
  })

  it('lets the user choose between two rows of the source, for all fields at once (TAK-0641)', async () => {
    const data = grid({}, {})
    const otherId = '0193a1c2-7d4e-7f00-8a00-0000000a0008'
    const rows = [data.rows[0], { ...data.rows[0], id: otherId, code: 'EB.DW.2' }]
    const option = (label: string, value: string) => ({ label, values: [value], text: `${value} V`, quote: `In ${value}`, converted: false, doubt: '' })
    const waiting = (article: string, low: string, high: string) => proposal(voltId, { article, status: 'choose', options: [option('4OL (olie)', low), option('4GG (hars)', high)] })
    const { wrapper } = await readWith({ ...data, rows }, [waiting(subId, '4', '5'), waiting(otherId, '8', '9'), proposal(kwId, { values: ['0.37'], text: '0,37 kW' })])
    const volt = (id: string) => (wrapper.get(`#spec-${id}-${voltId}`).element as HTMLInputElement).value
    expect([volt(subId), volt(otherId)]).toEqual(['', ''])
    expect(wrapper.text()).toContain('voor alle 2 velden')
    // The other variant has no kW, while the source gave it for this one.
    expect(wrapper.text()).toContain('Niet zeker gevonden')

    await wrapper.get('.spec-source__option').trigger('click')
    expect([volt(subId), volt(otherId)]).toEqual(['4', ''])
    expect(wrapper.text()).toContain('Uit PDF dab.pdf (4OL (olie)).')
    // One field left: its own buttons are enough.
    expect(wrapper.find('.spec-read__choices').exists()).toBe(false)
    wrapper.unmount()

    const second = await readWith({ ...data, rows }, [waiting(subId, '4', '5'), waiting(otherId, '8', '9')])
    expect(second.wrapper.text()).toContain('Kies bij 2 velden welke rij van de bron klopt.')
    await second.wrapper.findAll('.spec-read__choices button').find((button) => button.text() === '4GG (hars)')?.trigger('click')
    const after = [subId, otherId].map((id) => (second.wrapper.get(`#spec-${id}-${voltId}`).element as HTMLInputElement).value)
    expect(after).toEqual(['5', '9'])
    expect(second.wrapper.text()).toContain('2 velden ingevuld. Controleer ze en klik op "Opslaan"')
    second.wrapper.unmount()

    // Adding a missing variant reads only that one: the choices at the others stay.
    const newId = '0193a1c2-7d4e-7f00-8a00-0000000a0009'
    const third = await readWith({ ...data, rows }, [waiting(subId, '4', '5'), waiting(otherId, '8', '9')])
    stubFetch({ [`POST /api/articles/${groupId}/documents/specs`]: [200, { proposals: [proposal(voltId, { article: newId, values: ['7'], text: '7 V' })], model: 'x' }] })
    await third.wrapper.vm.addRow({ id: newId, code: 'NIEUW-1', name: 'Ebara', label: 'DW 0,55', new: true, values: {} })
    await flushPromises()
    expect((third.wrapper.get(`#spec-${newId}-${voltId}`).element as HTMLInputElement).value).toBe('7')
    expect(third.wrapper.findAll('.spec-source__option')).toHaveLength(4)
    expect(third.wrapper.text()).toContain('voor alle 2 velden')
  })

  it('splits the attributes when a category has very many', async () => {
    const data = grid({}, {})
    const attributes = Array.from({ length: 70 }, (_, index) => ({ ...data.attributes[0], id: `0193a1c2-7d4e-7f00-8a00-0000000c${String(index).padStart(4, '0')}`, name: `Kenmerk ${String(index)}` }))
    const { calls } = await readWith({ ...data, attributes }, [])
    expect(calls.filter((call) => call.endsWith('/documents/specs'))).toHaveLength(2)
  })

  it('cannot save during a reading, and stops reading when the user leaves', async () => {
    const data = grid({}, {})
    const rows = Array.from({ length: 45 }, (_, index) => ({ ...data.rows[0], id: `0193a1c2-7d4e-7f00-8a00-0000000b${String(index).padStart(4, '0')}` }))
    const calls: string[] = []
    let answer: (response: Response) => void = () => undefined
    vi.stubGlobal('fetch', (_url: string, init?: RequestInit) => {
      calls.push(init?.method ?? 'GET')
      if (init?.method === 'POST') return new Promise<Response>((resolve) => { answer = resolve })
      return Promise.resolve(new Response(JSON.stringify({ ...data, rows }), { status: 200 }))
    })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId }, attachTo: document.body })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Informatie ophalen uit PDF of foto')?.trigger('click')
    await wrapper.get(`#spec-${rows[0]?.id ?? ''}-${kwId}`).setValue('0,37')
    expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeDefined()
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toEqual(['GET', 'POST'])
    wrapper.unmount()
    answer(new Response(JSON.stringify({ proposals: [], model: 'x' }), { status: 200 }))
    await flushPromises()
    expect(calls).toEqual(['GET', 'POST'])
  })

  it('lets the AI look for a value where only the default of the category counts (TAK-0629)', async () => {
    const data = grid({}, {})
    const { wrapper } = await readWith({ ...data, attributes: [attribute(voltId, 'Spanning', 'V', { default_values: ['400'] })] }, [proposal(voltId, { values: ['230'], text: '230 V' })])
    expect(valueOf(wrapper, voltId)).toBe('230')
  })

  it('shows the default of the category in grey, after the group value and the own value (TAK-0629)', async () => {
    const answer = grid({}, {})
    const withDefault = { ...answer, attributes: [attribute(voltId, 'Spanning', 'V', { required: true, default_values: ['400'] })] }
    stubFetch({ [`GET /api/articles/${groupId}/specs`]: [200, withDefault] })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId }, attachTo: document.body })
    await flushPromises()
    const cell = (id: string) => wrapper.get(`#spec-${id}-${voltId}`)
    expect(cell(groupId).attributes('placeholder')).toBe('400')
    expect(cell(subId).attributes('placeholder')).toBe('400')
    expect(cell(subId).attributes('title')).toBe('Standaardwaarde van de categorie')
    // A required cell with a default is not missing.
    expect(cell(subId).classes()).not.toContain('spec-grid__input--missing')

    await cell(groupId).setValue('230')
    expect(cell(subId).attributes('placeholder')).toBe('230')
    expect(cell(subId).attributes('title')).toBe('Gelijk voor alle varianten')
    await cell(groupId).setValue('')
    expect(cell(subId).attributes('placeholder')).toBe('400')
  })
})
