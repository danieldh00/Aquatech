import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { createMemoryHistory, createRouter, RouterView } from 'vue-router'

import { fakeApi, owner } from '@/__tests__/fake-api'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { routes } from '@/router/routes'
import { refreshSession, resetSessionForTests } from '@/session'

import BeheerLayout from '../BeheerLayout.vue'

/** A settings screen with one field, like Kleuren or Betalen. */
const Form = defineComponent({
  setup() {
    const text = ref('')
    useDirtyBlock('Kleuren', () => text.value).markClean()
    return () => h('input', { name: 'field', value: text.value, onInput: (event: Event) => { text.value = (event.target as HTMLInputElement).value } })
  },
})

async function open(path: string, me: Record<string, unknown> = {}) {
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, ...me }] }))
  const router = createRouter({
    history: createMemoryHistory(),
    routes: routes.map((route) => (route.name === undefined || 'redirect' in route ? { path: route.path, redirect: '/' } : { path: route.path, name: route.name, component: route.name === 'theme' ? Form : { template: '<div />' } })),
  })
  await router.push(path)
  const wrapper = mount({ render: () => h(BeheerLayout, null, { default: () => h(RouterView) }) }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  const tabs = () => wrapper.findAll('.sales-tab').map((tab) => tab.text())
  return { router, wrapper, tabs }
}

describe('BeheerLayout tabs (Melding: TAK-0471)', () => {
  beforeEach(() => {
    resetSessionForTests()
    // jsdom has no modal dialogs.
    Object.assign(HTMLDialogElement.prototype, {
      showModal(this: HTMLDialogElement) { this.setAttribute('open', '') },
      close(this: HTMLDialogElement) { this.removeAttribute('open') },
    })
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it.each([
    ['/beheer/kleuren', 'Huisstijl', 'Kleuren'],
    ['/beheer/documentopmaak', 'Huisstijl', 'Documentopmaak'],
    ['/beheer/mailopmaak', 'Huisstijl', 'Mail-opmaak'],
    ['/beheer/webshop/betalen', 'Betalen (Mollie)', 'Betalen'],
    ['/beheer/koppelingen/mollie', 'Betalen (Mollie)', 'Mollie'],
    ['/beheer/systeem/logboek', 'Logboeken', 'Logboek'],
    ['/beheer/beveiliging/auditlog', 'Logboeken', 'Auditlog'],
  ])('%s marks the entry %s and opens the tab %s', async (path, entry, tab) => {
    const { wrapper } = await open(path)
    expect(wrapper.get('.beheer-item[aria-current="page"]').text()).toBe(entry)
    expect(wrapper.get('.sales-tab[aria-current="page"]').text()).toBe(tab)
    wrapper.unmount()
  })

  it('shows no tabs on a screen of its own', async () => {
    const { wrapper, tabs } = await open('/beheer/modules')
    expect(tabs()).toEqual([])
    wrapper.unmount()
  })

  it('makes only the tabs read-only that have a right to edit', async () => {
    const rights = ['instellingen.inzien', 'systeem.inzien']
    const readOnly = await open('/beheer/koppelingen/mollie', { rights })
    expect(readOnly.wrapper.find('fieldset[disabled]').exists()).toBe(true)
    // The links to the other tab stay outside the read-only part.
    expect(readOnly.wrapper.find('fieldset .sales-tab').exists()).toBe(false)
    readOnly.wrapper.unmount()
    const log = await open('/beheer/systeem/logboek', { rights })
    expect(log.wrapper.find('fieldset[disabled]').exists()).toBe(false)
    log.wrapper.unmount()
  })

  it('asks before a click on another tab drops typed input', async () => {
    const { wrapper, router } = await open('/beheer/kleuren')
    await wrapper.get('input[name="field"]').setValue('#123456')
    void router.push('/beheer/documentopmaak')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/beheer/kleuren')
    expect(document.body.textContent).toContain('niet-opgeslagen wijzigingen in: Kleuren')
    const button = (text: string) => [...document.querySelectorAll('button')].find((candidate) => candidate.textContent.trim() === text)
    button('Blijven')?.click()
    await flushPromises()
    expect((wrapper.get('input[name="field"]').element as HTMLInputElement).value).toBe('#123456')

    void router.push('/beheer/documentopmaak')
    await flushPromises()
    button('Verlaten zonder opslaan')?.click()
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/beheer/documentopmaak')
    wrapper.unmount()
  })

  it('asks once when the way out redirects, like the menu link Beheer', async () => {
    const { wrapper, router } = await open('/beheer/kleuren')
    router.addRoute({ path: '/doorsturen', component: { template: '<div />' }, beforeEnter: () => ({ name: 'users' }) })
    const leave = async () => {
      void router.push('/doorsturen')
      await flushPromises()
      const button = [...document.querySelectorAll('button')].find((candidate) => candidate.textContent.trim() === 'Verlaten zonder opslaan')
      button?.click()
      await flushPromises()
    }
    await wrapper.get('input[name="field"]').setValue('#123456')
    await leave()
    expect(router.currentRoute.value.path).toBe('/beheer/gebruikers')

    // The answer counts for that one time: the next form asks again.
    await router.push('/beheer/kleuren')
    await flushPromises()
    await wrapper.get('input[name="field"]').setValue('#654321')
    void router.push('/beheer/gebruikers')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/beheer/kleuren')
    wrapper.unmount()
  })
})
