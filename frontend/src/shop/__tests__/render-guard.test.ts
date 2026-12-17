/* eslint-disable vue/one-component-per-file -- tiny throwaway components for the test */
// A component that throws while rendering must make the render fail, not leave a cut-off page (the live home page
// once lost its header this way when the view model of an older storefront lacked a field).
import { createSSRApp, defineComponent, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import { guardRender } from '../render-guard'
import { fillRights } from '../context'
import type { LayoutModel } from '../model'

const Broken = defineComponent({ render: () => h('p', (undefined as unknown as { can: { beheer: string } }).can.beheer) })
const Page = defineComponent({ render: () => h('header', [h('span', 'ok'), h(Broken), h('nav', 'menu')]) })
const Fine = defineComponent({ render: () => h('header', [h('span', 'ok')]) })

describe('render guard', () => {
  it('throws the component error after the render', async () => {
    const app = createSSRApp(Page)
    const guard = guardRender(app)
    await renderToString(app)
    expect(() => { guard.assertClean(); }).toThrow(/beheer|undefined/)
  })

  it('stays silent for a clean render', async () => {
    const app = createSSRApp(Fine)
    const guard = guardRender(app)
    expect(await renderToString(app)).toBe('<header><span>ok</span></header>')
    expect(() => { guard.assertClean(); }).not.toThrow()
  })
})

describe('rights of an older storefront', () => {
  it('derives the rights map from the visitor flags and denies what is missing', () => {
    const layout = { shop: { staff: true, canStock: false, business: true } } as unknown as LayoutModel
    fillRights(layout)
    expect(layout.can).toEqual({ beheer: true, stock: false, businessPrices: true, wholesale: false })
  })

  it('keeps a rights map that is there', () => {
    const can = { beheer: false, stock: true, businessPrices: false, wholesale: false }
    const layout = { can, shop: { staff: true } } as unknown as LayoutModel
    fillRights(layout)
    expect(layout.can).toBe(can)
  })
})
