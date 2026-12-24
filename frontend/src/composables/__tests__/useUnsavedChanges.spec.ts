/* eslint-disable vue/one-component-per-file -- test fixtures */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { createMemoryHistory, createRouter, RouterView } from 'vue-router'

import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'

import { provideUnsavedGuard, useDirtyBlock } from '../useUnsavedChanges'

/** A block with its own state and a "save" that takes the current state as clean. */
const Block = defineComponent({
  props: { label: { type: String, required: true } },
  setup(props) {
    const text = ref('start')
    const block = useDirtyBlock(props.label, () => text.value)
    block.markClean()
    return () => h('div', [
      h('input', { value: text.value, onInput: (event: Event) => { text.value = (event.target as HTMLInputElement).value } }),
      h('button', { class: `save-${props.label}`, onClick: () => { block.markClean() } }, 'save'),
    ])
  },
})

const Screen = defineComponent({
  setup() {
    const guard = provideUnsavedGuard()
    return () => h('div', [h(Block, { label: 'Basis' }), h(Block, { label: 'Leveranciers' }), h(UnsavedChangesDialog, { labels: guard.asking.value, onStay: guard.stay, onLeave: guard.leave })])
  },
})

/** A screen with a block of its own, next to nothing else. */
const Single = defineComponent({
  setup() {
    const guard = provideUnsavedGuard()
    const text = ref('start')
    useDirtyBlock('Factuur', () => text.value).markClean()
    return () => h('div', [h('input', { onInput: () => { text.value = 'anders' } }), h(UnsavedChangesDialog, { labels: guard.asking.value, onStay: guard.stay, onLeave: guard.leave })])
  },
})

async function setup() {
  Object.assign(HTMLDialogElement.prototype, {
    showModal(this: HTMLDialogElement) { this.setAttribute('open', '') },
    close(this: HTMLDialogElement) { this.removeAttribute('open') },
  })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/a', component: Screen },
      { path: '/single', component: Single },
      { path: '/b', component: { render: () => h('p', 'elders') } },
    ],
  })
  await router.push('/a')
  const wrapper = mount({ render: () => h(RouterView) }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { router, wrapper }
}

describe('useUnsavedChanges', () => {
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('asks about a block that the screen itself holds', async () => {
    const { router, wrapper } = await setup()
    await router.push('/single')
    await flushPromises()
    await wrapper.get('input').trigger('input')
    void router.push('/b')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/single')
    expect(wrapper.text()).toContain('Factuur')
    await wrapper.findAll('button').find((button) => button.text() === 'Verlaten zonder opslaan')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/b')
  })

  it('lets you leave when nothing changed', async () => {
    const { router } = await setup()
    await router.push('/b')
    expect(router.currentRoute.value.path).toBe('/b')
  })

  it('names the dirty blocks, stays on "Blijven" and leaves on "Verlaten zonder opslaan"', async () => {
    const { router, wrapper } = await setup()
    await wrapper.findAll('input')[1]?.setValue('gewijzigd')
    const going = router.push('/b')
    await flushPromises()
    expect(wrapper.text()).toContain('Je hebt niet-opgeslagen wijzigingen in: Leveranciers.')
    expect(wrapper.text()).not.toContain('Basis,')
    await wrapper.findAll('button').find((button) => button.text() === 'Blijven')?.trigger('click')
    await going
    expect(router.currentRoute.value.path).toBe('/a')
    expect((wrapper.findAll('input')[1]?.element as HTMLInputElement).value).toBe('gewijzigd')
    const again = router.push('/b')
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Verlaten zonder opslaan')?.trigger('click')
    await again
    expect(router.currentRoute.value.path).toBe('/b')
  })

  it('stays when the browser closes the question itself, and asks again at the next try (TAK-0460)', async () => {
    const { router, wrapper } = await setup()
    await wrapper.findAll('input')[0]?.setValue('gewijzigd')
    const dialog = wrapper.get<HTMLDialogElement>('dialog')
    for (const attempt of [1, 2]) {
      void router.push('/b')
      await flushPromises()
      expect(dialog.element.open, `attempt ${String(attempt)}`).toBe(true)
      // A second Escape in a row: the browser closes the dialog without asking.
      dialog.element.close()
      await dialog.trigger('close')
      await flushPromises()
      expect(router.currentRoute.value.path).toBe('/a')
    }
    wrapper.unmount()
  })

  it('saving one block removes only that block; changing back removes the mark', async () => {
    const { router, wrapper } = await setup()
    await wrapper.findAll('input')[0]?.setValue('x')
    await wrapper.findAll('input')[1]?.setValue('y')
    await wrapper.get('.save-Leveranciers').trigger('click')
    const going = router.push('/b')
    await flushPromises()
    expect(wrapper.text()).toContain('wijzigingen in: Basis.')
    await wrapper.findAll('button').find((button) => button.text() === 'Blijven')?.trigger('click')
    await going
    await wrapper.findAll('input')[0]?.setValue('start')
    await router.push('/b')
    expect(router.currentRoute.value.path).toBe('/b')
  })

  it('asks the browser to confirm closing the tab only while something is dirty', async () => {
    const { wrapper } = await setup()
    const clean = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(clean)
    expect(clean.defaultPrevented).toBe(false)
    await wrapper.findAll('input')[0]?.setValue('x')
    const dirty = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(dirty)
    expect(dirty.defaultPrevented).toBe(true)
  })
})
