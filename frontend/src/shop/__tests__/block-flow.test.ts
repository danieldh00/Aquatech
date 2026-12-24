import { describe, expect, it } from 'vitest'

import { flowOf } from '../block-flow'
import type { CmsBlock } from '../model'

const text: CmsBlock = { type: 'text', html: '<p>Tekst</p>' }
const quote: CmsBlock = { type: 'quote', head: 'Water', last: '' }
const space: CmsBlock = { type: 'space', size: 'ruim' }

/**
 * The parts of a page in short: the positions of the blocks per card, and a bare position for a full-width block.
 * @param blocks The blocks.
 * @returns The first card and the parts after it.
 */
function partsOf(blocks: CmsBlock[]): unknown[] {
  const { lead, rest } = flowOf(blocks)
  return [lead.map(({ position }) => position), ...rest.map((part) => (part.card ? part.blocks.map(({ position }) => position) : part.block.position))]
}

describe('empty space on a page (Melding: TAK-0457)', () => {
  it('stands in the card between two blocks of that card', () => {
    expect(partsOf([text, space, space, text])).toEqual([[0, 1, 2, 3]])
    expect(partsOf([quote, text, space, text])).toEqual([[], 0, [1, 2, 3]])
  })

  it('stands outside the card at the end of the page and next to a section', () => {
    expect(partsOf([text, space])).toEqual([[0], 1])
    expect(partsOf([text, space, quote, space, text])).toEqual([[0], 1, 2, 3, [4]])
  })
})
