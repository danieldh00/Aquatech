import { describe, expect, it } from 'vitest'

import { blocksFrom } from '@/page-builder/blocks'

import { blocksForServer, newShopBlock, SHOP_BLOCKS } from '../editor-blocks'

const view = { assets: [], defaults: { site: {}, home: { blocks: [{ type: 'hero', title: 'Standaardkop', look: {} }] }, menu: { roots: [] }, about_body: '', legal: {} } }

describe('blocks of the shop', () => {
  it('keeps every field of a stored block and stores the look only where it differs', () => {
    const stored = [{ type: 'cta', title: 'Kop', text: '', link: '', button: '', look: { bg: 'navy', phone: false } }, { type: 'quote', text: 'Water' }, { type: 'later', title: 'x' }]
    const blocks = blocksFrom(SHOP_BLOCKS, stored)
    expect(blocks.map((block) => block.type)).toEqual(['cta', 'quote'])
    expect(blocks[0]?.look).toEqual({ bg: 'navy', space: '', pc: true, phone: false })
    expect(blocksForServer(blocks)).toEqual([stored[0], { type: 'quote', text: 'Water', look: {} }])
  })

  it('starts a section of the start page with the standard content', () => {
    expect(newShopBlock('hero', view).data.title).toBe('Standaardkop')
    expect(newShopBlock('split', view).data.title).not.toBe('')
  })

  it('gives every new block the fields of its panel', () => {
    for (const [type, kind] of Object.entries(SHOP_BLOCKS.kinds)) {
      const { data } = newShopBlock(type, view)
      for (const field of kind.fields.filter((known) => known.kind !== 'hint')) expect(data, `${type}.${field.key}`).toHaveProperty(field.key)
    }
  })
})
