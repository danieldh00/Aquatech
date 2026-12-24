// Where the blocks of a page stand (ADR 0177). Text, pictures, article lists, questions and buttons stand in the white card
// of the page, as they always did; the big sections and every block with a background take the full width. So a page is
// a row of parts: cards with the blocks between two full-width ones, and full-width blocks.
import type { CmsBlock } from './model'

/** A block with its place on the page (used in the ids of its questions). */
export interface PlacedBlock {
  block: CmsBlock
  position: number
}

export type FlowPart = { card: true; blocks: PlacedBlock[] } | { card: false; block: PlacedBlock }

const CARD_TYPES: readonly string[] = ['text', 'image', 'products', 'faq', 'cta', 'empty']

/**
 * The key of a block in a list: its place, or in the page editor its own key (so a moved block keeps its element).
 * @param placed The block.
 * @returns The key.
 */
export function blockKey(placed: PlacedBlock): string | number {
  return placed.block.editKey ?? placed.position
}

/**
 * Splits the blocks of a page in the first card and the parts after it.
 * @param blocks The blocks in order.
 * @returns `lead`: the blocks before the first full-width one (they go in the card with the title); `rest`: what follows.
 */
export function flowOf(blocks: CmsBlock[]): { lead: PlacedBlock[]; rest: FlowPart[] } {
  const lead: PlacedBlock[] = []
  const rest: FlowPart[] = []
  const inCard = (block: CmsBlock | undefined): boolean => block !== undefined && CARD_TYPES.includes(block.type) && !block.look?.bg
  blocks.forEach((block, position) => {
    const placed = { block, position }
    const last = rest[rest.length - 1]
    // Empty space stands in the card only between two blocks of that card; anywhere else it separates the parts.
    const card = block.type === 'space'
      ? (last?.card ?? lead.length > 0) && inCard(blocks.slice(position).find(({ type }) => type !== 'space'))
      : inCard(block)
    if (card && last === undefined) lead.push(placed)
    else if (card && last?.card) last.blocks.push(placed)
    else rest.push(card ? { card, blocks: [placed] } : { card, block: placed })
  })
  return { lead, rest }
}
