import { describe, expect, it } from 'vitest'

import { BLOCK_KINDS, BLOCK_TYPES, blocksForServer, blocksFrom, duplicate, newBlock, setAt, valueAt } from '../editor-blocks'
import { placeAt, textOf } from '../page-frame'

const view = { assets: [], defaults: { site: {}, home: { blocks: [{ type: 'hero', title: 'Standaardkop', look: {} }] }, menu: { roots: [] }, about_body: '', legal: {} } }

describe('blocks of the page editor', () => {
  it('keeps every field of a stored block and stores the look only where it differs', () => {
    const stored = [{ type: 'cta', title: 'Kop', text: '', link: '', button: '', look: { bg: 'navy', phone: false } }, { type: 'quote', text: 'Water' }, { type: 'later', title: 'x' }]
    const blocks = blocksFrom(stored)
    expect(blocks.map((block) => block.type)).toEqual(['cta', 'quote'])
    expect(blocks[0]?.look).toEqual({ bg: 'navy', space: '', pc: true, phone: false })
    expect(blocksForServer(blocks)).toEqual([stored[0], { type: 'quote', text: 'Water', look: {} }])
  })

  it('starts a section of the start page with the standard content', () => {
    expect(newBlock('hero', view).data.title).toBe('Standaardkop')
    expect(newBlock('split', view).data.title).not.toBe('')
  })

  it('gives every new block the fields of its panel', () => {
    for (const type of BLOCK_TYPES) {
      const { data } = newBlock(type, view)
      for (const field of BLOCK_KINDS[type].fields.filter(({ kind }) => kind !== 'hint')) expect(data, `${type}.${field.key}`).toHaveProperty(field.key)
    }
  })

  it('copies a block without a link to the original', () => {
    const [block] = blocksFrom([{ type: 'columns', items: [{ title: 'Een', text: '' }] }])
    if (block === undefined) throw new Error('no block')
    const twin = duplicate(block)
    setAt(twin.data, 'items.0.title', 'Twee')
    expect(valueAt(block.data, 'items.0.title')).toBe('Een')
    expect(twin.uid).not.toBe(block.uid)
  })
})

describe('the page in the frame', () => {
  it('drops above the first block whose middle is lower than the pointer', () => {
    const boxes = [{ left: 0, top: 0, width: 10, height: 100 }, { left: 0, top: 100, width: 10, height: 300 }]
    expect([placeAt(boxes, 20), placeAt(boxes, 60), placeAt(boxes, 260), placeAt(boxes, 900)]).toEqual([0, 1, 2, 2])
    expect(placeAt([], 40)).toBe(0)
  })

  it('reads typed text with its line breaks', () => {
    const element = document.createElement('p')
    element.innerHTML = 'Een&nbsp;regel<br>twee <b>vet</b><br>'
    expect(textOf(element)).toBe('Een regel\ntwee vet')
  })
})
