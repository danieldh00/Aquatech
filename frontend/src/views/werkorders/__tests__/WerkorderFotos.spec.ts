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
})
