/* eslint-disable vue/one-component-per-file -- test fixtures */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

import { pwaActions, usePwaActions } from '../in-pwa'
import PwaActionBar from '../PwaActionBar.vue'

/** The action bar shows what the open screen registers with usePwaActions, and clears it when the screen closes. */

const Blank = defineComponent({ render: () => h('div') })

function router() {
  return createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: Blank }, { path: '/tellen', component: Blank }] })
}

describe('PwaActionBar', () => {
  afterEach(() => { pwaActions.value = [] })

  it('shows a screen action as a link or button and removes it when the screen closes', async () => {
    const run = vi.fn()
    const editing = ref(false)
    const Screen = defineComponent({
      setup() {
        usePwaActions(() => (editing.value ? [] : [
          { label: 'Voorraad tellen', to: '/tellen' },
          { label: 'Nieuwe datum', primary: true, run },
        ]))
        return () => h('div')
      },
    })
    const appRouter = router()
    const bar = mount(PwaActionBar, { global: { plugins: [appRouter] } })
    const screen = mount(Screen)
    await flushPromises()

    expect(bar.get('a.pwa-action').text()).toBe('Voorraad tellen')
    const button = bar.get('button.pwa-action--primary')
    await button.trigger('click')
    expect(run).toHaveBeenCalledOnce()

    editing.value = true
    await flushPromises()
    expect(bar.findAll('.pwa-action')).toHaveLength(0)

    editing.value = false
    await flushPromises()
    expect(bar.findAll('.pwa-action')).toHaveLength(2)
    screen.unmount()
    await flushPromises()
    expect(bar.findAll('.pwa-action')).toHaveLength(0)
  })
})
