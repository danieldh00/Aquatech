// The faq block groups its questions by topic (anchor chips + a heading per topic) and stays a plain list without topics.
import { mount } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { describe, expect, it } from 'vitest'
import CmsBlocks from '../components/CmsBlocks.vue'
import { provideShop } from '../context'
import type { CmsBlock, LayoutModel } from '../model'

const item = (question: string, topic?: string) => ({ ...(topic ? { topic } : {}), question, paragraphs: [['Antwoord']] })

function render(items: ReturnType<typeof item>[]) {
  const blocks = [{ type: 'faq', title: '', items }] as CmsBlock[]
  const host = defineComponent({
    setup() {
      provideShop({ layout: { shop: {}, site: {} } as unknown as LayoutModel, root: '../../' })
      return () => h(CmsBlocks, { blocks: blocks.map((block, position) => ({ block, position })) })
    },
  })
  return mount(host)
}

describe('faq block', () => {
  it('groups by topic in order of first appearance', () => {
    const wrapper = render([item('A?', 'Bezorgen'), item('B?', 'Retourneren'), item('C?', 'Bezorgen')])
    expect(wrapper.findAll('.faq-topics a').map((link) => link.text())).toEqual(['Bezorgen', 'Retourneren'])
    expect(wrapper.find('.faq-group').findAll('summary').map((summary) => summary.text())).toEqual(['A?', 'C?'])
    expect(wrapper.find('.faq-topics a').attributes('href')).toBe(`#${wrapper.find('.faq-group').attributes('id') ?? ''}`)
  })

  it('stays a plain list without topics', () => {
    const wrapper = render([item('A?'), item('B?')])
    expect(wrapper.find('.faq-topics').exists()).toBe(false)
    expect(wrapper.findAll('details')).toHaveLength(2)
  })
})
