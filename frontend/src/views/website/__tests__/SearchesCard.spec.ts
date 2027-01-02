import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch } from '@/__tests__/fake-api'

import SearchesCard from '../SearchesCard.vue'

const url = '/api/website/searches/paginas/een'
const row = (name: string) => ({ name, clicks: 0, impressions: 20, position: 30, elsewhere: false, missing: [] })

async function open(answer: unknown, search = 'tweede') {
  stubFetch({
    [`GET ${url}`]: [200, { searches: answer }],
    [`POST ${url}/suggest`]: [200, { title: '', description: 'Nieuw', heading: 'Kop', paragraphs: ['Tekst & meer'], questions: [], dropped: false }],
  })
  const wrapper = mount(SearchesCard, { props: { kind: 'paginas', id: 'een', search } })
  await flushPromises()
  return { wrapper }
}

describe('the searches of a page', () => {
  beforeEach(() => signIn())
  afterEach(() => { vi.unstubAllGlobals() })

  it('has no card when Google names none', async () => {
    expect((await open(null)).wrapper.text()).toBe('')
  })

  it('puts the chosen search first and adds a proposal to the text once', async () => {
    const { wrapper } = await open({ rows: [row('eerste'), row('tweede')], total: 2, ai: true, fields: [{ name: 'text1', label: 'Tekst 1' }, { name: 'text2', label: 'Tekst 2' }] })
    expect(wrapper.get('tbody tr').text()).toContain('tweede')
    const press = async (text: string) => {
      await wrapper.findAll('button').find((button) => button.text() === text)?.trigger('click')
      await flushPromises()
    }
    await press('Voorstel laten schrijven')
    await press('Invullen')
    await press('Onderaan toevoegen')
    expect(wrapper.emitted('fill')).toEqual([['meta_description', 'Nieuw']])
    expect(wrapper.emitted('add')).toEqual([['text2', '<h2>Kop</h2><p>Tekst &amp; meer</p>']])
    expect(wrapper.text()).toContain('Toegevoegd onder Tekst 2')
    expect(wrapper.text()).not.toContain('Onderaan toevoegen')
  })
})
