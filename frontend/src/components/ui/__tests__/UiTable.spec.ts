import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiTable from '../UiTable.vue'

interface Row {
  id: string
  name: string
  count: number
  flag: boolean
}

const columns = [
  { key: 'name', label: 'Naam', width: 'large' },
  { key: 'count', label: 'Aantal', align: 'right', width: 'small' },
  { key: 'flag', label: 'Vlag', width: 'medium' },
] as const

const rows: Row[] = [
  { id: 'a', name: 'Alfa', count: 3, flag: true },
  { id: 'b', name: 'Beta', count: 0, flag: false },
]

function build(extra: Record<string, unknown> = {}, slots: Record<string, string> = {}) {
  return mount(UiTable<Row>, { props: { columns, rows, rowKey: (row: Row) => row.id, ...extra }, slots })
}

describe('UiTable', () => {
  it('renders headers with scope col and text/number cells', () => {
    const wrapper = build()
    const headers = wrapper.findAll('th')
    expect(headers.map((header) => header.text())).toEqual(['Naam', 'Aantal', 'Vlag'])
    expect(headers.every((header) => header.attributes('scope') === 'col')).toBe(true)
    const cells = wrapper.findAll('tbody tr')[0]?.findAll('td').map((cell) => cell.text())
    expect(cells).toEqual(['Alfa', '3', ''])
  })

  it('applies alignment and width classes', () => {
    const header = build().findAll('th')[1]
    expect(header?.classes()).toContain('ui-table--right')
    expect(header?.classes()).toContain('ui-table--w-small')
  })

  it('uses a cell slot with the row', () => {
    const wrapper = build({}, { 'cell-name': '<template #cell-name="{ row }"><b>{{ row.name }}!</b></template>' })
    expect(wrapper.findAll('tbody tr')[1]?.get('b').text()).toBe('Beta!')
  })

  it('has a visually hidden caption and a labelled scroll region', () => {
    const wrapper = build({ caption: 'Klanten' })
    expect(wrapper.get('caption').text()).toBe('Klanten')
    expect(wrapper.get('[role="region"]').attributes('aria-label')).toBe('Klanten')
  })

  it('shows the empty text when there are no rows', () => {
    const wrapper = build({ rows: [], empty: 'Geen klanten.' })
    expect(wrapper.text()).toContain('Geen klanten.')
    expect(build({ rows: [] }).text()).toContain('Geen gegevens.')
  })
})
