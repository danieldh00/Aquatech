import { describe, expect, it } from 'vitest'

import { applyMove, forServer, looseCategories, matchFrom, movesOf, placeCategory, rename, toEditable } from '../menu-model'

/** A heading with three categories, the last with a subcategory. */
function tree() {
  return toEditable([
    { group: 'beregening', name: 'Beregening', slug: 'beregening', children: [
      { name: 'Sproeiers', slug: 'sproeiers' },
      { name: 'Druppelslang', slug: 'druppelslang' },
      { name: 'Pompen', slug: 'pompen', match: ['Pomp & techniek'], children: [{ name: 'Dompelpompen', slug: 'dompelpompen' }] },
    ] },
  ])
}

const names = (roots: ReturnType<typeof tree>) => roots[0]?.children.map((node) => node.name)

describe('menu model', () => {
  it('moves categories as the old editor did', () => {
    const roots = tree()
    expect(movesOf(roots, [0])).toMatchObject({ up: false, down: false, out: false, into: false, add: true })
    expect(movesOf(roots, [0, 0])).toMatchObject({ up: false, down: true, out: false, into: false })

    applyMove(roots, [0, 1], 'up')
    expect(names(roots)).toEqual(['Druppelslang', 'Sproeiers', 'Pompen'])
    applyMove(roots, [0, 1], 'into')
    expect(names(roots)).toEqual(['Druppelslang', 'Pompen'])
    expect(roots[0]?.children[0]?.children.map((node) => node.name)).toEqual(['Sproeiers'])
    applyMove(roots, [0, 0, 0], 'out')
    expect(names(roots)).toEqual(['Druppelslang', 'Sproeiers', 'Pompen'])
    applyMove(roots, [0, 2], 'add')
    expect(roots[0]?.children[2]?.children.map((node) => node.name)).toEqual(['Dompelpompen', 'Nieuwe categorie'])
    applyMove(roots, [0, 0], 'remove')
    expect(names(roots)).toEqual(['Sproeiers', 'Pompen'])
    applyMove(roots, [0], 'remove')
    expect(roots).toHaveLength(1)
  })

  it('keeps the layout of a renamed category and sends only server fields', () => {
    const roots = tree()
    const first = roots[0]?.children[0]
    if (first === undefined) throw new Error('missing node')
    rename(first, 'Sproeikoppen')
    expect(first.match).toEqual(['Sproeiers'])
    expect(matchFrom(' A | | B ')).toEqual(['A', 'B'])
    const sent = forServer(roots)
    expect(sent[0]).toMatchObject({ group: 'beregening', name: 'Beregening' })
    expect(sent[0]?.children).toHaveLength(3)
    expect(JSON.stringify(sent)).not.toContain('uid')
  })

  it('lists and places shop categories that are not in the tree', () => {
    const roots = tree()
    const unplaced = [{ name: 'Zwembadtechniek', count: 2, group: 'beregening' }, { name: 'Pomp en techniek', count: 1, group: null }]
    expect(looseCategories(unplaced, roots).map((entry) => entry.name)).toEqual(['Zwembadtechniek'])
    placeCategory(roots, unplaced[0] as (typeof unplaced)[number])
    const added = roots[0]?.children ?? []
    expect(added[added.length - 1]).toMatchObject({ name: 'Zwembadtechniek', match: ['Zwembadtechniek'], isNew: true })
    expect(looseCategories(unplaced, roots)).toEqual([])
  })

  it('keeps a category with only the name of a heading loose, as the shop does', () => {
    const roots = tree()
    const heading = { name: 'Beregening', count: 3, group: 'beregening' }
    expect(looseCategories([heading], roots)).toEqual([heading])
  })
})
