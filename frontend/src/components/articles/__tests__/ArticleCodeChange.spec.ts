import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { Article } from '@/api/articles'

import ArticleCodeChange from '../ArticleCodeChange.vue'
import { article, ids } from './fixtures'

vi.mock('@/session', () => ({ can: () => true }))

function value(extra: Record<string, unknown> = {}): Article {
  return article(extra)
}

describe('ArticleCodeChange', () => {
  beforeEach(() => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists old codes with date and user', () => {
    const wrapper = mount(ArticleCodeChange, { props: { article: value({ aliases: [{ alias: 'OUD-1', kind: 'oud', created_at: '2026-12-16T10:00:00+00:00', by: 'Justin' }, { alias: '8712', kind: 'ean' }] }) } })
    expect(wrapper.text()).toContain('OUD-1')
    expect(wrapper.text()).toContain('Justin')
    expect(wrapper.text()).not.toContain('8712')
  })

  it('shows the warning and posts the new code', async () => {
    const calls = stubFetch({ [`POST /api/articles/${ids.article}/change-code`]: [200, article({ code: 'NIEUW.1' })] })
    const wrapper = mount(ArticleCodeChange, { props: { article: value() }, attachTo: document.body })
    await wrapper.find('button').trigger('click')
    expect(document.body.textContent).toContain('Oude code blijft vindbaar.')
    await wrapper.find('input').setValue('NIEUW.1')
    await wrapper.findAll('button').find((button) => button.text() === 'Wijzigen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/articles/${ids.article}/change-code`)
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })
})
