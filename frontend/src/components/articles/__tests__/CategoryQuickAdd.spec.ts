import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { Category } from '@/api/articles'

import CategoryQuickAdd from '../CategoryQuickAdd.vue'

const mainId = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
const secondId = '0193a1c2-7d4e-7f00-8a00-0000000000c2'
const createdId = '0193a1c2-7d4e-7f00-8a00-0000000000c9'

function category(id: string, level: number, parentId: string | null, name: string): Category {
  return { id, parent_id: parentId, level, name, sort: 1, price_factor: null, archived: false, article_count: 0 }
}

const categories = [category(mainId, 1, null, 'Beregening'), category(secondId, 2, mainId, 'Sproeiers')]

function mountIt() {
  return mount(CategoryQuickAdd, { props: { categories }, attachTo: document.body })
}

async function open(wrapper: ReturnType<typeof mountIt>) {
  await wrapper.get('button').trigger('click')
}

function submit(wrapper: ReturnType<typeof mountIt>) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === 'Categorie aanmaken en kiezen')
  if (found === undefined) throw new Error('submit button not found')
  return found
}

describe('CategoryQuickAdd', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows only a button until it is opened and closes again on cancel', async () => {
    const wrapper = mountIt()
    expect(wrapper.find('fieldset').exists()).toBe(false)
    await open(wrapper)
    expect(wrapper.find('fieldset').exists()).toBe(true)
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Annuleren')?.trigger('click')
    expect(wrapper.find('fieldset').exists()).toBe(false)
  })

  it('asks for a main category and a name before it posts anything', async () => {
    const calls = stubFetch({})
    const wrapper = mountIt()
    await open(wrapper)
    await submit(wrapper).trigger('click')
    expect(wrapper.text()).toContain('Kies een hoofdcategorie')
    await wrapper.get('select').setValue(mainId)
    await submit(wrapper).trigger('click')
    expect(wrapper.text()).toContain('Geef de tweede categorie een naam.')
    expect(calls).toEqual([])
  })

  it('makes a new second category under an existing main one and reports it', async () => {
    const calls = stubFetch({ 'POST /api/articles/categories': [201, { id: createdId }] })
    const wrapper = mountIt()
    await open(wrapper)
    await wrapper.get('select').setValue(mainId)
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('Druppelaars')
    await submit(wrapper).trigger('click')
    await flushPromises()
    expect(calls).toEqual(['POST /api/articles/categories'])
    expect(wrapper.emitted('created')).toEqual([[createdId]])
    expect(wrapper.find('fieldset').exists()).toBe(false)
  })

  it('creates a new main, second and third category one after the other', async () => {
    const calls = stubFetch({ 'POST /api/articles/categories': [201, { id: createdId }] })
    const wrapper = mountIt()
    await open(wrapper)
    await wrapper.get('select').setValue('__new__')
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('Pompen')
    await inputs[1]?.setValue('Dompelpompen')
    await inputs[2]?.setValue('230 V')
    await submit(wrapper).trigger('click')
    await flushPromises()
    expect(calls).toHaveLength(3)
    expect(wrapper.emitted('created')).toHaveLength(1)
  })

  it('refuses an existing second category without a third name', async () => {
    const calls = stubFetch({})
    const wrapper = mountIt()
    await open(wrapper)
    await wrapper.get('select').setValue(mainId)
    await wrapper.findAll('select')[1]?.setValue(secondId)
    await submit(wrapper).trigger('click')
    expect(wrapper.text()).toContain('Er is niets nieuws')
    expect(calls).toEqual([])
  })

  it('forgets the chosen second category when the main category changes', async () => {
    const otherId = '0193a1c2-7d4e-7f00-8a00-0000000000c3'
    const calls: string[] = []
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      calls.push(`${init?.method ?? 'GET'} ${url}`)
      bodies.push(init?.body === undefined ? null : JSON.parse(init.body as string))
      return Promise.resolve(new Response(JSON.stringify({ id: createdId }), { status: 201, headers: { 'content-type': 'application/json' } }))
    })
    const wrapper = mount(CategoryQuickAdd, {
      props: { categories: [...categories, category(otherId, 1, null, 'Pompen')] },
      attachTo: document.body,
    })
    await open(wrapper)
    await wrapper.get('select').setValue(mainId)
    await wrapper.findAll('select')[1]?.setValue(secondId)
    await wrapper.get('select').setValue(otherId)
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('Dompelpompen')
    await submit(wrapper).trigger('click')
    await flushPromises()
    expect(calls).toHaveLength(1)
    expect(bodies[0]).toMatchObject({ parent_id: otherId, name: 'Dompelpompen' })
  })

  it('does not create the new main category twice after a failed second step', async () => {
    let count = 0
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', (_url: string, init?: RequestInit) => {
      count += 1
      bodies.push(JSON.parse(init?.body as string))
      if (count === 2) return Promise.resolve(new Response(JSON.stringify({ message: 'Mislukt' }), { status: 500, headers: { 'content-type': 'application/json' } }))
      return Promise.resolve(new Response(JSON.stringify({ id: createdId }), { status: 201, headers: { 'content-type': 'application/json' } }))
    })
    const wrapper = mountIt()
    await open(wrapper)
    await wrapper.get('select').setValue('__new__')
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('Pompen')
    await inputs[1]?.setValue('Dompelpompen')
    await submit(wrapper).trigger('click')
    await flushPromises()
    await wrapper.findAll('input')[0]?.setValue('Dompelpompen')
    await submit(wrapper).trigger('click')
    await flushPromises()
    expect(bodies.filter((body) => (body as { parent_id: string | null }).parent_id === null)).toHaveLength(1)
  })
})
