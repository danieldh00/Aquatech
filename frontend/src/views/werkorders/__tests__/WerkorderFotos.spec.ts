import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import WerkorderFotos from '../WerkorderFotos.vue'

describe('WerkorderFotos', () => {
  afterEach(() => {
    window.location.hash = ''
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('scrolls to the photos when the address asks for them (Melding: TAK-0395)', async () => {
    stubFetch({})
    const seen: string[] = []
    Element.prototype.scrollIntoView = function (this: Element) { seen.push(this.id) }
    window.location.hash = '#fotos'
    mount(WerkorderFotos, { props: { workOrderId: '0193a1c2-7d4e-7f00-8a00-0000000c0201' }, attachTo: document.body })
    await flushPromises()
    expect(seen).toEqual(['fotos'])
  })

  it('follows the photos while the blocks around them fill, until the user scrolls (Melding: TAK-0395)', async () => {
    stubFetch({})
    let grow = (): void => undefined
    const disconnect = vi.fn()
    vi.stubGlobal('ResizeObserver', class {
      constructor(callback: () => void) { grow = callback }
      observe = vi.fn()
      disconnect = disconnect
    })
    const scroll = vi.fn()
    Element.prototype.scrollIntoView = scroll
    window.location.hash = '#fotos'
    const main = document.body.appendChild(document.createElement('main'))
    const wrapper = mount(WerkorderFotos, { props: { workOrderId: '0193a1c2-7d4e-7f00-8a00-0000000c0201' }, attachTo: main })
    await flushPromises()
    grow()
    expect(scroll).toHaveBeenCalledTimes(2)
    window.dispatchEvent(new Event('wheel'))
    expect(disconnect).toHaveBeenCalledTimes(1)
    wrapper.unmount()
  })
})
