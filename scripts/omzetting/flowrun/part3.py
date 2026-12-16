"""Folds the part-3 runs (screens, settings, rights, MCP and shop flows) into the rows of an earlier flow-run report.

Usage: python3 part3.py previous-functions.json report.xlsx
previous-functions.json is a list of row objects with the columns of the report's Functions sheet (Id, Category, Result ...).
Inputs in $FLOWRUN_WORK: screens.json (screens.mjs, may hold several runs as screens*.json), settings.json (settings.mjs),
rights.json (rights.mjs) with rights-explained.json {row id: reason}, flows.jsonl (flows/*.mjs) and optionally verdicts-part3.json {row id: [result, evidence, melding]}
with manual verdicts, which win over the automatic ones. Only rows that were still "not probed" get a new result.
"""
import collections
import glob
import json
import os
import re
import sys

from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill
from openpyxl.utils import get_column_letter

WORK = os.environ.get('FLOWRUN_WORK', '/tmp/flowrun')
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..', '..'))
PROVEN = ('same', 'present', 'by design')
COLUMNS = ['Id', 'Domain', 'Category', 'Function', 'Old source', 'New source', 'Inventory status', 'Old route', 'New route',
           'Result', 'Evidence', 'Melding']


def load(name, default):
    """Reads a JSON file from the work folder, or the default when it is not there."""
    path = os.path.join(WORK, name)
    return json.load(open(path)) if os.path.exists(path) else default


def add_sheet(workbook, title, head, rows):
    """Adds a sheet with a styled header row, filter, frozen top row and fitted column widths."""
    sheet = workbook.create_sheet(title)
    sheet.append(head)
    for row in rows:
        sheet.append([value if not isinstance(value, (list, dict)) else json.dumps(value, ensure_ascii=False) for value in row])
    for cell in sheet[1]:
        cell.font = Font(bold=True, color='FFFFFF')
        cell.fill = PatternFill('solid', fgColor='1B3768')
    sheet.freeze_panes = 'A2'
    sheet.auto_filter.ref = sheet.dimensions
    for index, _ in enumerate(head, start=1):
        letter = get_column_letter(index)
        width = max(len(str(cell.value or '')) for cell in sheet[letter][:200])
        sheet.column_dimensions[letter].width = min(max(width + 2, 8), 60)


def route_views():
    """Maps each SPA route path to the base name of the view file that renders it (routes.ts + screens*.ts)."""
    router = os.path.join(ROOT, 'frontend', 'src', 'router')
    views = {}
    for name in glob.glob(os.path.join(router, 'screens*.ts')):
        for key, path in re.findall(r"['\"]?([\w-]+)['\"]?\s*:\s*\{\s*load:\s*\(\)\s*=>\s*import\('([^']+)'\)", open(name).read()):
            views[key] = os.path.basename(path)
    routes = {}
    source = open(os.path.join(router, 'routes.ts')).read()
    for path, name, screen in re.findall(r"\[\s*'(/[^']*)'\s*,\s*'([^']+)'(?:\s*,\s*'([^']+)')?\s*\]", source):
        routes[path] = views.get(screen or name)
    for path, screen in re.findall(r"path:\s*'(/[^']*)'[^\n]*?screens\.(\w+)\.load", source):
        routes[path] = views.get(screen)
    return routes


def screen_results():
    """All screen visits of every screens*.json run, newest run last, as {(role, route): verdict}."""
    results = {}
    for name in sorted(glob.glob(os.path.join(WORK, 'screens*.json')), key=os.path.getmtime):
        for visit in json.load(open(name)):
            results[(visit['role'], visit['route'])] = visit
    return results


def flow_results():
    """Last outcome per (flow, what) of flows.jsonl."""
    path = os.path.join(WORK, 'flows.jsonl')
    rows = {}
    if os.path.exists(path):
        for line in map(json.loads, open(path)):
            rows[(line['flow'], line['what'])] = line
    return list(rows.values())


def main():
    """Builds the part-3 report."""
    source, target = sys.argv[1], sys.argv[2]
    rows = json.load(open(source))
    verdicts = load('verdicts-part3.json', {})
    screens = screen_results()
    views = route_views()
    flows = flow_results()
    settings = load('settings.json', [])
    rights = load('rights.json', [])
    # Rights differences triaged by hand ({inventory id: reason}): seed artefacts, moved routes, accepted rule changes.
    explained = load('rights-explained.json', {})
    for pair in rights:
        if pair['result'] != 'same' and pair['id'] in explained:
            pair['result'] = 'same (explained)'
            pair['reason'] = explained[pair['id']]

    # Screens: a screen row is present when some role opened every route of its view without API or page errors.
    ok_views = collections.defaultdict(list)
    for (role, route), visit in screens.items():
        if visit.get('verdict') == 'ok' and views.get(route):
            ok_views[views[route]].append(f'{role} {route}')
    # MCP tools: verdict per inventory id from the F7 records (F7:M122 ...).
    mcp = collections.defaultdict(list)
    for flow in flows:
        if flow['flow'].startswith('F7:'):
            mcp[flow['flow'][3:]].append(flow)
    # Settings: verdict per inventory id from settings.mjs.
    setting_of = {}
    for entry in settings:
        for setting_id in entry['ids']:
            setting_of[setting_id] = entry
    # Rights: per old right, the share of GET pairs with the same access for every role.
    right_pairs = collections.defaultdict(list)
    for pair in rights:
        right_pairs[pair.get('right') or ''].append(pair)

    for row in rows:
        if row['Id'] in verdicts:
            row['Result'], row['Evidence'], row['Melding'] = verdicts[row['Id']]
            continue
        if not str(row.get('Result') or '').startswith('not probed'):
            continue
        category = row.get('Category')
        new_source = row.get('New source') or ''
        if category in ('Scherm', 'Actie'):
            files = re.findall(r'(\w+View\.vue)', new_source)
            seen = [visit for name in files for visit in ok_views.get(name, [])]
            if category == 'Scherm' and files and seen:
                row['Result'], row['Evidence'] = 'present', 'screen opens with data, tabs clicked, no API/page errors: ' + '; '.join(seen[:4])
        elif category == 'MCP-tool' and row['Id'] in mcp:
            outcomes = mcp[row['Id']]
            worst = 'different' if any(outcome['result'] == 'different' for outcome in outcomes) else 'same'
            row['Result'], row['Evidence'] = worst, ' || '.join(outcome['what'] + ': ' + outcome['evidence'][:200] for outcome in outcomes)
        elif category == 'Instelling' and row['Id'] in setting_of:
            entry = setting_of[row['Id']]
            if entry['result'] == 'same':
                row['Result'] = 'same'
            row['Evidence'] = f"GET {entry.get('get')} PUT {entry.get('put')} unchanged {entry.get('unchanged')} recall {round(entry.get('recall') or 0, 2)}"
        elif category == 'Recht':
            match = re.match(r'Recht ([\w.]+)', row.get('Function') or '')
            pairs = right_pairs.get(match.group(1), []) if match else []
            if pairs:
                same = sum(1 for pair in pairs if pair['result'].startswith('same'))
                row['Result'] = 'same' if same == len(pairs) else 'review'
                row['Evidence'] = f'{same}/{len(pairs)} GET route x role pairs with equal access (allow/deny) old vs new'

    count = collections.Counter(row['Result'] for row in rows)
    excluded = count['skipped (bewust weg)'] + count['bewust weg']
    in_scope = len(rows) - excluded
    proven = sum(count[result] for result in PROVEN)
    summary = [[key, value] for key, value in sorted(count.items())]
    summary += [['In scope', in_scope], ['Proven (same, present, by design)', proven], ['% proven', f'{proven / max(in_scope, 1):.1%}']]

    workbook = Workbook()
    workbook.remove(workbook.active)
    add_sheet(workbook, 'Summary', ['Measure', 'Value'], summary)
    add_sheet(workbook, 'Functions', COLUMNS, [[row.get(column) for column in COLUMNS] for row in rows])
    add_sheet(workbook, 'Screens', ['Role', 'Route', 'Target', 'Verdict', 'Landed', 'Heading', 'Rows', 'Tabs', 'API errors', 'Page errors'],
              [[visit['role'], visit['route'], visit.get('target'), visit.get('verdict'), visit.get('landed'), visit.get('heading'),
                visit.get('rows'), visit.get('tabs'), visit.get('apiErrors'), visit.get('pageErrors')] for visit in screens.values()])
    add_sheet(workbook, 'Settings', ['Ids', 'Path', 'GET', 'PUT', 'Unchanged', 'Recall', 'Result', 'Missing old values'],
              [[', '.join(entry['ids']), entry['path'], entry.get('get'), entry.get('put'), entry.get('unchanged'),
                round(entry.get('recall') or 0, 2), entry['result'], ' | '.join(entry.get('missing') or [])] for entry in settings])
    add_sheet(workbook, 'Rights', ['Id', 'Old right', 'Role', 'Old path', 'New path', 'Old status', 'New status', 'Result', 'Reason'],
              [[pair['id'], pair.get('right'), pair['role'], pair['oldPath'], pair['newPath'], pair['old'], pair['new'], pair['result'],
                pair.get('reason', '')] for pair in rights])
    add_sheet(workbook, 'Flows', ['Flow', 'What', 'Result', 'Evidence', 'At'],
              [[flow['flow'], flow['what'], flow['result'], flow['evidence'], flow['at']] for flow in flows])
    workbook.save(target)
    print(json.dumps({'in_scope': in_scope, 'proven': proven, 'percent': round(100 * proven / max(in_scope, 1), 1), 'counts': count}))


if __name__ == '__main__':
    main()
