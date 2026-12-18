"""Writes the flow-run Excel: one row per inventory function with the automatic GET result, manual verdicts and flows.

Usage: python3 report.py inventory.json report.xlsx
Inputs in $FLOWRUN_WORK: map.json (map-routes.py), res-get.json (run-get.mjs), flows.jsonl (flows/*.mjs) and optionally
verdicts.json {row id: [result, evidence, melding]} with manual verdicts (triage of "needs review", rechecked rows).
"""
import collections
import json
import os
import sys

from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill
from openpyxl.utils import get_column_letter

WORK = os.environ.get('FLOWRUN_WORK', '/tmp/flowrun')


def load(name, default):
    """Reads a JSON file from the work folder, or the default when it is not there."""
    path = os.path.join(WORK, name)
    return json.load(open(path)) if os.path.exists(path) else default


def add_sheet(workbook, title, head, rows):
    """Adds a sheet with a styled header row, filter, frozen top row and fitted column widths."""
    sheet = workbook.create_sheet(title)
    sheet.append(head)
    for row in rows:
        sheet.append(row)
    for cell in sheet[1]:
        cell.font = Font(bold=True, color='FFFFFF')
        cell.fill = PatternFill('solid', fgColor='1B3768')
    sheet.freeze_panes = 'A2'
    sheet.auto_filter.ref = sheet.dimensions
    for index, label in enumerate(head, 1):
        width = max([len(str(label))] + [len(str(row[index - 1] or '')) for row in rows])
        sheet.column_dimensions[get_column_letter(index)].width = min(max(10, width + 2), 70)


def main():
    """Builds the report from the inventory and the outcomes in the work folder."""
    inventory = json.load(open(sys.argv[1]))
    target = sys.argv[2]
    routes = {row['id']: row for row in load('map.json', [])}
    gets = {row['id']: row for row in load('res-get.json', [])}
    verdicts = load('verdicts.json', {})
    rows = []
    for item in inventory:
        route = routes.get(item['id'], {})
        if item.get('status') == 'bewust weg':
            result, evidence, melding = 'skipped (bewust weg)', '', ''
        elif item['id'] in verdicts:
            result, evidence, melding = verdicts[item['id']]
        elif item['id'] in gets:
            probe = gets[item['id']]
            result = probe['result'] if probe['result'] != 'different' else 'needs review'
            evidence, melding = f"old {probe.get('oldStatus')} / new {probe.get('newStatus')}; {probe.get('note', '')}", ''
        else:
            result, evidence, melding = 'not probed', '', ''
        rows.append([item['id'], item.get('domein'), item.get('categorie'), item.get('functie'), item.get('oud_bron'), item.get('nieuw_bron'),
                     item.get('status'), ' '.join(route.get('old_route') or []), ' | '.join(' '.join(x) for x in route.get('new_routes') or []),
                     result, evidence, melding])
    flows = []
    path = os.path.join(WORK, 'flows.jsonl')
    if os.path.exists(path):
        flows = [[line['flow'], line['what'], line['result'], line['evidence'], line['at']] for line in map(json.loads, open(path))]
    count = collections.Counter(row[9] for row in rows)
    in_scope = len(rows) - count['skipped (bewust weg)'] - count['bewust weg']
    proven = count['same'] + count['by design'] + count['present']
    summary = [[key, value] for key, value in sorted(count.items())]
    summary += [['In scope', in_scope], ['Proven (same, by design, present)', proven], ['% proven', f'{proven / max(in_scope, 1):.1%}']]
    workbook = Workbook()
    workbook.remove(workbook.active)
    add_sheet(workbook, 'Summary', ['Measure', 'Value'], summary)
    add_sheet(workbook, 'Functions', ['Id', 'Domain', 'Category', 'Function', 'Old source', 'New source', 'Inventory status', 'Old route',
                                      'New route', 'Result', 'Evidence', 'Melding'], rows)
    add_sheet(workbook, 'Flows', ['Flow', 'What', 'Result', 'Evidence', 'At'], flows)
    workbook.save(target)


main()
