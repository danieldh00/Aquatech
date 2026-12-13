// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { mountPlannerNav } from '../nav'

vi.mock('@/api/search', () => ({
  search: vi.fn(() =>
    Promise.resolve([{ key: 'customers', title: 'Klanten', items: [{ id: '1', title: 'Jansen', subtitle: 'Nunspeet', href: '/klanten/1' }] }]),
  ),
}))

describe('planner sidebar', () => {
  beforeEach(() => {
    document.body.innerHTML = '<div class="topbar"></div>'
    document.body.className = ''
  })

  it('has a search field that lists hits as links into the app', async () => {
    mountPlannerNav({ rights: ['plannen'] })
    const input = document.querySelector<HTMLInputElement>('.at-search-input')
    expect(input).not.toBeNull()
    if (input === null) return
    input.value = 'jans'
    input.dispatchEvent(new Event('input'))
    await vi.waitFor(() => {
      expect(document.querySelector('.at-search-item')?.getAttribute('href')).toMatch(/\/klanten\/1$/)
    })
    expect(document.querySelector('.at-search-results')?.hasAttribute('hidden')).toBe(false)
  })

  it('Ctrl+K unfolds the rail and focuses the field', () => {
    mountPlannerNav({ rights: ['plannen'] })
    expect(document.body.classList.contains('nav-compact')).toBe(true)
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true }))
    expect(document.activeElement).toBe(document.querySelector('.at-search-input'))
  })
})
