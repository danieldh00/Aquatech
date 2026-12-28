import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { SortState } from '../sort'
import { sortRows } from '@/components/ui/sort'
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
    expect(headers.map((header) => header.text().replace(' ↕', ''))).toEqual(['Naam', 'Aantal', 'Vlag'])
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

  it('makes a sortable header a button with aria-sort and flips the direction', async () => {
    const sortable = [{ key: 'name', label: 'Naam', sortable: true }, { key: 'count', label: 'Aantal', sortable: true }, { key: 'flag', label: 'Vlag' }]
    const wrapper = mount(UiTable<Row>, { props: { columns: sortable, rows, rowKey: (row: Row) => row.id, sort: undefined, 'onUpdate:sort': (value: SortState | undefined) => wrapper.setProps({ sort: value }) } })
    const headers = wrapper.findAll('th')
    expect(headers.map((header) => header.attributes('aria-sort'))).toEqual(['none', 'none', undefined])
    expect(headers[2]?.find('button').exists()).toBe(false)

    await headers[0]?.find('button').trigger('click')
    expect(wrapper.findAll('th')[0]?.attributes('aria-sort')).toBe('ascending')
    await wrapper.findAll('th')[0]?.find('button').trigger('click')
    expect(wrapper.findAll('th')[0]?.attributes('aria-sort')).toBe('descending')
    expect(wrapper.findAll('th')[0]?.text()).toContain('▼')
    await wrapper.findAll('th')[1]?.find('button').trigger('click')
    expect(wrapper.findAll('th')[1]?.attributes('aria-sort')).toBe('ascending')
    expect(wrapper.findAll('th')[0]?.attributes('aria-sort')).toBe('none')
  })
})

describe('UiTable default sorting', () => {
  interface Item { id: string; name: string; amount: string; day: string; qty: number | null }
  const items: Item[] = [
    { id: '1', name: 'b10', amount: '€ 1.234,50', day: '03-12-2026', qty: 5 },
    { id: '2', name: 'b9', amount: '€ 99,00', day: '14-01-2026', qty: null },
    { id: '3', name: 'A', amount: '€ 100,00', day: '01-02-2027', qty: 20 },
  ]
  const cols = [
    { key: 'name', label: 'Naam' },
    { key: 'amount', label: 'Bedrag' },
    { key: 'day', label: 'Datum' },
    { key: 'qty', label: 'Aantal' },
    { key: 'pick', label: '' },
    { key: 'fixed', label: 'Vast', sortable: false },
  ]
  const column = (wrapper: ReturnType<typeof mountItems>, index: number) => wrapper.findAll('tbody tr').map((row) => row.findAll('td')[index]?.text())
  function mountItems() {
    return mount(UiTable<Item>, { props: { columns: cols, rows: items, rowKey: (row: Item) => row.id } })
  }

  it('sorts every column by default, except opt-out and unlabeled', () => {
    const wrapper = mountItems()
    expect(wrapper.findAll('th').map((header) => header.find('button').exists())).toEqual([true, true, true, true, false, false])
  })

  it('sorts dates with a month name by date, with and without a time (TAK-0442)', () => {
    const days = ['2 mrt 2026', '14 jan 2026', '1 dec 2025, 10:30', '1 dec 2025, 09:15', '3 jan 2027']
    const sorted = sortRows(days.map((day) => ({ day })), { key: 'day', direction: 'asc' }).map((row) => row.day)
    expect(sorted).toEqual(['1 dec 2025, 09:15', '1 dec 2025, 10:30', '14 jan 2026', '2 mrt 2026', '3 jan 2027'])
  })

  it('sorts text numerically, money and nl dates as values, empty last', async () => {
    const wrapper = mountItems()
    await wrapper.findAll('th')[0]?.find('button').trigger('click')
    expect(column(wrapper, 0)).toEqual(['A', 'b9', 'b10'])
    await wrapper.findAll('th')[1]?.find('button').trigger('click')
    expect(column(wrapper, 1)).toEqual(['€ 99,00', '€ 100,00', '€ 1.234,50'])
    await wrapper.findAll('th')[2]?.find('button').trigger('click')
    expect(column(wrapper, 2)).toEqual(['14-01-2026', '03-12-2026', '01-02-2027'])
    await wrapper.findAll('th')[3]?.find('button').trigger('click')
    expect(column(wrapper, 3)).toEqual(['5', '20', ''])
    await wrapper.findAll('th')[3]?.find('button').trigger('click')
    expect(column(wrapper, 3)).toEqual(['20', '5', ''])
  })
})

describe('UiTable slot-filled columns', () => {
  interface Line { id: string; total_cents: number; label: string }
  const lines: Line[] = [
    { id: '1', total_cents: 500, label: 'x' },
    { id: '2', total_cents: 100, label: 'y' },
    { id: '3', total_cents: 300, label: 'z' },
  ]
  const slot = { 'cell-total': '<template #cell-total="{ row }">€ {{ row.total_cents / 100 }}</template>', 'cell-calc': '<template #cell-calc="{ row }">{{ row.total_cents }}</template>' }
  const base = [{ key: 'label', label: 'Naam' }]

  it('sorts on sortKey and sortValue, hides the button when no value exists', async () => {
    const columns = [...base, { key: 'total', label: 'Totaal', sortKey: 'total_cents' }, { key: 'calc', label: 'Calc', sortValue: (row: Line) => -row.total_cents }, { key: 'dead', label: 'Dood' }]
    const wrapper = mount(UiTable<Line>, { props: { columns, rows: lines, rowKey: (row: Line) => row.id }, slots: slot })
    expect(wrapper.findAll('th').map((header) => header.find('button').exists())).toEqual([true, true, true, false])
    await wrapper.findAll('th')[1]?.find('button').trigger('click')
    expect(wrapper.findAll('tbody tr').map((row) => row.findAll('td')[1]?.text())).toEqual(['€ 1', '€ 3', '€ 5'])
    await wrapper.findAll('th')[2]?.find('button').trigger('click')
    expect(wrapper.findAll('tbody tr').map((row) => row.findAll('td')[2]?.text())).toEqual(['500', '300', '100'])
  })

  it('keeps sorting itself with v-model:row-sort and reports the choice (Melding: TAK-0545)', async () => {
    const columns = [{ key: 'label', label: 'Naam' }]
    const wrapper = mount(UiTable<Line>, { props: { columns, rows: lines, rowKey: (row: Line) => row.id, rowSort: { key: 'label', direction: 'desc' } } })
    const labels = () => wrapper.findAll('tbody tr').map((row) => row.text())
    expect(labels()).toEqual(['z', 'y', 'x'])
    await wrapper.get('th button').trigger('click')
    expect(wrapper.emitted('update:rowSort')).toHaveLength(1)
  })
})
