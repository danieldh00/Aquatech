import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import type { Article } from '@/api/articles'

import ArticleAliases from '../ArticleAliases.vue'
import { article, ids, recordFetch } from './fixtures'

const withAliases = article({ aliases: [{ alias: 'OUD-1', kind: 'oud' }, { alias: 'OUD-2', kind: 'oud' }] }) as unknown as Article

function mountIt(value: Article | ReturnType<typeof article> = withAliases) {
  return mount(ArticleAliases, { props: { article: value }, attachTo: document.body })
}

describe('ArticleAliases', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the aliases as chips and removes one', async () => {
    const wrapper = mountIt()
    expect(wrapper.findAll('.aliases__chip')).toHaveLength(2)
    await wrapper.get('button[aria-label="OUD-1 verwijderen"]').trigger('click')
    expect(wrapper.findAll('.aliases__chip').map((chip) => chip.text().replace('×', '').trim())).toEqual(['OUD-2'])
  })

  it('adds a trimmed alias once, ignores empty and duplicates, and adds with Enter', async () => {
    const wrapper = mountIt()
    const input = wrapper.get('input')
    await input.setValue('  NIEUW  ')
    await wrapper.findAll('button').find((button) => button.text() === 'Toevoegen')?.trigger('click')
    expect(wrapper.findAll('.aliases__chip')).toHaveLength(3)
    await input.setValue('NIEUW')
    await input.trigger('keydown.enter')
    await input.setValue('   ')
    await input.trigger('keydown.enter')
    expect(wrapper.findAll('.aliases__chip')).toHaveLength(3)
    expect((input.element as HTMLInputElement).value).toBe('')
  })

  it('saves the list, including a typed but not yet added alias, and emits the saved article', async () => {
    const saved = article({ aliases: [{ alias: 'A', kind: 'oud' }] })
    const requests = recordFetch(200, saved)
    const wrapper = mountIt(article())
    await wrapper.get('input').setValue('A')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(requests).toEqual([{ method: 'PUT', path: `/api/articles/${ids.article}/aliases`, body: { aliases: ['A'] } }])
    expect(wrapper.emitted('saved')?.[0]?.[0]).toMatchObject({ id: ids.article })
  })

  it('shows the 422 messages and does not emit', async () => {
    recordFetch(422, { message: 'Ongeldig', errors: { 'aliases.0': ['Dit nummer is al van een ander artikel.'] } })
    const wrapper = mountIt()
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Dit nummer is al van een ander artikel.')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('refreshes the chips when another article arrives', async () => {
    const wrapper = mountIt()
    await wrapper.setProps({ article: article({ aliases: [{ alias: 'ANDERS', kind: 'oud' }] }) as unknown as Article })
    expect(wrapper.text()).toContain('ANDERS')
    expect(wrapper.text()).not.toContain('OUD-1')
  })
})
