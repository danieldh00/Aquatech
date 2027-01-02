import { describe, expect, it } from 'vitest'

import { blockName, blocksFrom, duplicate, refusal, setAt, valueAt, type BlockSet } from '../blocks'
import { frameDocument, placeAt, textOf } from '../page-frame'

const set: BlockSet = {
  kinds: {
    columns: { label: 'Kolommen', group: 'Basis', icon: 'columns', fields: [], start: { items: [] } },
    heading: { label: 'Kop', group: 'Basis', icon: 'list', fields: [], start: { title: 'Kop' } },
    form: { label: 'Formulier', group: 'Basis', icon: 'pencil', once: true, fields: [], start: {} },
    details: { label: 'Gegevens', group: 'Basis', icon: 'pencil', fields: [], start: {} },
  },
  groups: ['Basis'],
  backgrounds: [['', 'Geen']],
  refusal: (type, used) => (type === 'details' && used.includes('form') ? 'Er staat al een formulier op de pagina' : null),
}

describe('blocks of the page builder', () => {
  it('leaves out a kind and a background that this part does not have', () => {
    const blocks = blocksFrom(set, [{ type: 'hero' }, { type: 'toString' }, { type: 'heading', title: 'Water', look: { bg: 'navy' } }])
    expect(blocks.map(({ type, look }) => [type, look.bg])).toEqual([['heading', '']])
  })

  it('says why a block cannot be added', () => {
    expect(refusal(set, 'form', ['form'])).toBe('Staat al op de pagina')
    expect(refusal(set, 'details', ['form'])).toBe('Er staat al een formulier op de pagina')
    expect(refusal(set, 'heading', ['form', 'heading'])).toBeNull()
  })

  it('calls a block by its heading, without the layout in it', () => {
    const [named, plain] = blocksFrom(set, [{ type: 'heading', title: 'Water <b>&amp; tuin</b>' }, { type: 'heading', title: ' ' }])
    if (named === undefined || plain === undefined) throw new Error('no blocks')
    expect([blockName(set, named), blockName(set, plain)]).toEqual(['Water & tuin', 'Kop'])
  })

  it('copies a block without a link to the original', () => {
    const [block] = blocksFrom(set, [{ type: 'columns', items: [{ title: 'Een', text: '' }] }])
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
    expect(textOf(element, true)).toBe('Een regel\ntwee vet')
    expect(textOf(element, false)).toBe('Een regel twee vet')
  })

  it('cannot be broken by the address of a stylesheet', () => {
    expect(frameDocument(['/a.css?x="><script>'])).not.toContain('"><script>')
  })
})
