import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticlePumpCurve from '../ArticlePumpCurve.vue'

const groupId = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const small = '0193a1c2-7d4e-7f00-8a00-0000000a0002'
const large = '0193a1c2-7d4e-7f00-8a00-0000000a0003'
const missing = '0193a1c2-7d4e-7f00-8a00-0000000a0004'

type Point = { flow: number; head: number }
const block = (points: Point[] = []) => ({
  on: true,
  rows: [
    { id: small, code: 'S4-9', name: 'Pomp', label: '4/9', points },
    { id: large, code: 'S4-14', name: 'Pomp', label: '4/14', points: [] as Point[] },
    { id: missing, code: 'S4-27', name: 'Pomp', label: '4/27', points: [] as Point[] },
  ],
})
const proposal = (article: string, extra: Record<string, unknown> = {}) => ({ article, status: 'found', points: [{ flow: 0, head: 96 }, { flow: 1.8, head: 87 }], source: 'serie.pdf', row: 'S4 4/14', doubt: '', ...extra })

/** Mounts the card and keeps what is sent. */
async function open(routes: Record<string, [number, unknown]>): Promise<{ wrapper: VueWrapper; sent: { url: string; body: unknown }[] }> {
  stubFetch(routes)
  const sent: { url: string; body: unknown }[] = []
  const realFetch = globalThis.fetch
  vi.stubGlobal('fetch', (input: string, init?: RequestInit) => {
    if (typeof init?.body === 'string') sent.push({ url: input, body: JSON.parse(init.body) })
    return realFetch(input, init)
  })
  const wrapper = mount(ArticlePumpCurve, { props: { articleId: groupId }, attachTo: document.body })
  await flushPromises()
  return { wrapper, sent }
}

const press = async (wrapper: VueWrapper, label: string, index = 0): Promise<void> => {
  await wrapper.findAll('button').filter((button) => button.text() === label)[index]?.trigger('click')
  await flushPromises()
}
const values = (wrapper: VueWrapper, id: number): string[] => wrapper.findAll('.pump-curve')[id]?.findAll('input').map((input) => input.element.value) ?? []
const SHOW = `GET /api/articles/${groupId}/pump-curves`
const SAVE = `PUT /api/articles/${groupId}/pump-curves`
const READ = `POST /api/articles/${groupId}/documents/pump-curves`

describe('ArticlePumpCurve', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows nothing when the category does not have the switch on', async () => {
    const { wrapper } = await open({ [SHOW]: [200, { on: false, rows: [] }] })
    expect(wrapper.text()).toBe('')
  })

  it('saves only the changed pump, without empty rows, and reads a comma', async () => {
    const { wrapper, sent } = await open({ [SHOW]: [200, block([{ flow: 0, head: 62 }, { flow: 1.8, head: 56 }])], [SAVE]: [200, block()] })
    expect(values(wrapper, 0)).toEqual(['0', '62', '1,8', '56'])
    await wrapper.get('[aria-label="Punt 2 weghalen"]').trigger('click')
    await press(wrapper, '+ Punt toevoegen')
    await press(wrapper, '+ Punt toevoegen')
    const inputs = wrapper.findAll('.pump-curve')[0]?.findAll('input') ?? []
    await inputs[4]?.setValue('3,0')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(sent).toEqual([])
    expect(wrapper.text()).toContain('Vul dit veld ook in.')

    await wrapper.findAll('.pump-curve')[0]?.findAll('input')[3]?.setValue('49')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(sent[0]?.body).toEqual({ curves: { [small]: [{ flow: '0', head: '62' }, { flow: '3.0', head: '49' }] } })
    expect(wrapper.text()).toContain('De pompcurve is opgeslagen.')
  })

  it('fills the pumps without points from the PDF, marks doubt and stores nothing', async () => {
    const { wrapper, sent } = await open({
      [SHOW]: [200, block([{ flow: 0, head: 62 }, { flow: 1.8, head: 56 }])],
      [READ]: [200, { proposals: [proposal(large, { doubt: 'Afgelezen uit een getekende grafiek.' })] }],
    })
    await press(wrapper, 'Uit PDF lezen')
    expect(sent.map(({ body }) => body)).toEqual([{ articles: [large, missing] }])
    expect(values(wrapper, 0)).toEqual(['0', '62', '1,8', '56'])
    expect(values(wrapper, 1)).toEqual(['0', '96', '1,8', '87'])
    expect(wrapper.findAll('.pump-curve')[1]?.text()).toContain('Controleer')
    expect(wrapper.text()).toContain('Afgelezen uit een getekende grafiek.')
    expect(wrapper.text()).toContain('Punten gevonden voor 1 van 2 pompen.')
    expect(wrapper.text()).toContain('Niet gevonden: 4/27.')

    // After a change by hand the points are no longer those of the PDF.
    await wrapper.findAll('.pump-curve')[1]?.findAll('input')[1]?.setValue('95')
    expect(wrapper.text()).not.toContain('Afgelezen uit')
  })

  it('leaves a pump empty and says so when the row is not clear', async () => {
    const { wrapper } = await open({ [SHOW]: [200, block()], [READ]: [200, { proposals: [proposal(small, { status: 'row_unknown', points: [] })] }] })
    await press(wrapper, 'Uit PDF lezen')
    expect(values(wrapper, 0)).toEqual([])
    expect(wrapper.text()).toContain('Niet duidelijk welke rij bij deze pomp hoort. Leeg gelaten.')
    expect(wrapper.text()).toContain('Geen punten gevonden om in te vullen.')
  })

  it('puts a message of the server at its point', async () => {
    const { wrapper } = await open({
      [SHOW]: [200, block([{ flow: 0, head: 62 }, { flow: 1.8, head: 56 }])],
      [SAVE]: [422, { message: 'Controleer de invoer.', errors: { [`curves.${small}.1.head`]: ['Te hoog.'] } }],
    })
    await wrapper.findAll('.pump-curve')[0]?.findAll('input')[3]?.setValue('99999')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.findAll('.pump-curve__point')[2]?.text()).toContain('Te hoog.')
  })
})
