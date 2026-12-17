import { afterEach, describe, expect, it, vi } from 'vitest'

import { api } from '@/api/http'
import { earlyData, warmScreen } from '@/router/screens-lazy'

describe('screens-lazy', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('starts the first data of a main screen at once for a signed-in route', () => {
    const prefetch = vi.spyOn(api, 'prefetch').mockImplementation(() => undefined)

    warmScreen('home', false)

    expect(prefetch).toHaveBeenCalledWith('/api/status')
  })

  it('loads no data for a public route or a screen without early data', () => {
    const prefetch = vi.spyOn(api, 'prefetch').mockImplementation(() => undefined)

    warmScreen('home', true)
    warmScreen('login', false)

    expect(prefetch).not.toHaveBeenCalled()
    expect(Object.keys(earlyData)).toContain('news')
  })
})
