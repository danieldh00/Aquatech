import { describe, expect, it } from 'vitest'

import { parseDescription } from '../description-format'

describe('parseDescription', () => {
  it('makes headings, paragraphs, bold text and lists', () => {
    const blocks = parseDescription('## Kenmerken\n\nEen **sterke** pomp\nmet twee regels\n\n* eerste\n- tweede\n• derde')
    expect(blocks.map((block) => block.kind)).toEqual(['heading', 'paragraph', 'list'])
    expect(blocks[1]).toMatchObject({ lines: [[{ text: 'Een ', bold: false }, { text: 'sterke', bold: true }, { text: ' pomp', bold: false }], [{ text: 'met twee regels' }]] })
    expect(blocks[2]).toMatchObject({ items: [[{ text: 'eerste' }], [{ text: 'tweede' }], [{ text: 'derde' }]] })
  })

  it('keeps old texts and shows no HTML', () => {
    expect(parseDescription('')).toEqual([])
    const [block] = parseDescription('<b>x</b> \r\nregel')
    expect(block).toMatchObject({ kind: 'paragraph', lines: [[{ text: '<b>x</b>' }], [{ text: 'regel' }]] })
  })

  it('starts a list after a paragraph and a paragraph after a list', () => {
    expect(parseDescription('tekst\n* punt\nweer tekst').map((block) => block.kind)).toEqual(['paragraph', 'list', 'paragraph'])
  })
})
