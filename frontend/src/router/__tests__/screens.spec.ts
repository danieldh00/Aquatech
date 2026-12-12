import { defineComponent } from 'vue'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { statusPreload } from '@/api/status'
import { isScreenName, screens, warmScreen } from '@/router/screens'

describe('screens', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('knows its own names only', () => {
    expect(isScreenName('home')).toBe(true)
    expect(isScreenName('toString')).toBe(false)
    expect(isScreenName(undefined)).toBe(false)
  })

  it('starts the code and the data of a private screen together', () => {
    const load = vi.spyOn(screens.home, 'load').mockResolvedValue({ default: defineComponent({}) })
    const warm = vi.spyOn(statusPreload, 'warm').mockImplementation(() => undefined)
    screens.home.warm = statusPreload.warm

    warmScreen('home', false)

    expect(load).toHaveBeenCalledOnce()
    expect(warm).toHaveBeenCalledOnce()
  })

  it('never loads data for a public screen or an unknown route', () => {
    const load = vi.spyOn(screens.login, 'load').mockRejectedValue(new Error('offline'))
    const warm = vi.spyOn(statusPreload, 'warm').mockImplementation(() => undefined)

    warmScreen('login', true)
    warmScreen('bestaat-niet', false)

    expect(load).toHaveBeenCalledOnce()
    expect(warm).not.toHaveBeenCalled()
  })
})
