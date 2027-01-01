import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import type { Article, SubItemRowCheck } from '@/api/articles'

import ArticleSubItems from '../ArticleSubItems.vue'
import { pastedColumn } from '../useSubItemSheet'
import { article, ids } from './fixtures'

const sub = (id: string, code: string, value: string) => ({ id, code, name: `DAB S4 ${value}`, manufacturer_code: '', sub_values: { Variant: value }, sale_price_cents: 100, archived: false })
const group = () => article({ id: ids.group, code: 'S4', name: 'DAB S4', is_group: true, sub_group_id: null, options: [{ name: 'Variant', values: ['4/9', '4/15'] }], sub_items: [sub(ids.article, 'S4.9', '4/9'), sub(ids.packaging, 'S4.15', '4/15')] }) as unknown as Article

const answer = (extra: Partial<SubItemRowCheck> = {}): SubItemRowCheck => ({ action: 'save', message: '', linkable: false, article: null, ...extra })

/** Answers the check with one judgement per row and the save with the group or an error. */
function server(judge: (row: Record<string, unknown>) => SubItemRowCheck, save: () => Response = () => Response.json(group())) {
  const requests: { method: string; rows: Record<string, unknown>[] }[] = []
  vi.stubGlobal('fetch', vi.fn((_url: string, init: RequestInit) => {
    const { rows } = JSON.parse(init.body as string) as { rows: Record<string, unknown>[] }
    requests.push({ method: init.method ?? 'GET', rows })
    return Promise.resolve(init.method === 'PUT' ? save() : Response.json({ rows: rows.map(judge) }))
  }))
  return requests
}

async function mountIt(): Promise<VueWrapper> {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/artikelen/artikel/:id', name: 'article', component: { template: '<div />' } }] })
  await router.push({ name: 'article', params: { id: ids.group } })
  return mount(ArticleSubItems, { props: { group: group() }, attachTo: document.body, global: { plugins: [router] } })
}

async function paste(wrapper: VueWrapper, place: number, text: string): Promise<void> {
  await wrapper.findAll('[data-number-input]')[place]?.trigger('paste', { clipboardData: { getData: () => text } })
  await vi.advanceTimersByTimeAsync(500)
  await flushPromises()
}

const numbers = (wrapper: VueWrapper): string[] => wrapper.findAll<HTMLInputElement>('[data-number-input]').map((input) => input.element.value)
const button = (wrapper: VueWrapper, text: string) => wrapper.findAll('button').find((item) => item.text() === text)

describe('Fabrikantnummers in the Subartikelen list (TAK-0643)', () => {
  beforeEach(() => {
    document.cookie = 'XSRF-TOKEN=test'
    vi.useFakeTimers()
  })
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('takes the first column of a pasted block and keeps empty cells in their place', () => {
    expect(pastedColumn('1\tPomp\r\n\r\n 3 \r\n')).toEqual(['1', '', '3'])
  })

  it('fills the list from the clicked row down, makes new rows of the rest and saves nothing by itself', async () => {
    const requests = server((row) => (row.id === null ? answer({ action: 'incomplete', message: 'Nieuw. Vul de code en de optiewaarde in.' }) : answer()))
    const wrapper = await mountIt()
    expect(wrapper.text()).toContain('Klik in het eerste vak en plak (Ctrl+V) een kolom uit Excel')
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
    await flushPromises()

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

  it('refuses a pasted column that is too long', async () => {
    server(() => answer())
    const wrapper = await mountIt()
    await paste(wrapper, 0, Array.from({ length: 201 }, (_, index) => String(index + 1)).join('\n'))
    expect(wrapper.text()).toContain('hoogstens 200')
    expect(numbers(wrapper)).toEqual(['', ''])
  })
})
