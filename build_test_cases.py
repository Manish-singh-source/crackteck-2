from openpyxl import load_workbook
from openpyxl.styles import Font, PatternFill, Border, Side, Alignment
from openpyxl.formatting.rule import CellIsRule, FormulaRule
from openpyxl.worksheet.table import Table, TableStyleInfo
from openpyxl.utils import get_column_letter
from pathlib import Path
import re

source_path = Path('Functionalities Checklist - Web Panel Repaired.xlsx')
output_path = Path('test_cases_summary.xlsx')

source = load_workbook(source_path, data_only=True)
rows = []
for ws in source.worksheets:
    for source_row, values in enumerate(ws.iter_rows(min_row=2, values_only=True), start=2):
        app = values[0]
        section = values[1]
        feature = values[2]
        status = values[3]
        description = values[4]
        final_status = values[5]
        link = values[6] if len(values) > 6 else None
        rows.append({
            'id': len(rows) + 1,
            'application': app,
            'section': section,
            'feature': feature,
            'description': description,
            'status': status,
            'final_status': final_status,
            'link': link if isinstance(link, str) else None,
            'source_sheet': ws.title,
            'source_row': source_row,
        })

completed = sum(1 for r in rows if r['final_status'] == 'Made')
to_complete = len(rows) - completed

wb = load_workbook(source_path, data_only=True)
for ws in list(wb.worksheets):
    wb.remove(ws)
summary = wb.create_sheet('Summary')
detail = wb.create_sheet('Test Cases')

navy = '1F4E78'
blue = 'D9EAF7'
light_blue = 'EAF3F8'
green = 'E2F0D9'
amber = 'FFF2CC'
red = 'FCE4D6'
gray = 'F3F6F8'
dark = '1F2937'
thin_gray = Side(style='thin', color='D9E2F3')
medium_navy = Side(style='medium', color=navy)

for ws in (summary, detail):
    ws.sheet_view.showGridLines = False
    ws.sheet_properties.pageSetUpPr.fitToPage = True
    ws.page_setup.fitToWidth = 1
    ws.page_setup.fitToHeight = 0
    ws.sheet_properties.outlinePr.summaryBelow = True

summary['A1'] = 'Web Panel and Mobile Apps Test Case Status'
summary['A1'].font = Font(name='Aptos Display', size=16, bold=True, color=dark)
summary['A2'] = 'Source: Functionalities Checklist - Web Panel Repaired.xlsx | Completion is based on Final Status = Made.'
summary['A2'].font = Font(name='Aptos', size=10, italic=True, color='5B6573')

summary['A4'] = 'Overall status'
summary['A4'].font = Font(name='Aptos', size=11, bold=True, color=navy)
summary['A4'].border = Border(bottom=medium_navy)

kpis = [
    ('Total test cases', len(rows), '0'),
    ('Completed', completed, '0'),
    ('Need to complete', to_complete, '0'),
    ('Completion rate', completed / len(rows), '0.0%'),
]
for idx, (label, value, fmt) in enumerate(kpis, start=5):
    summary.cell(idx, 1, label)
    summary.cell(idx, 1).font = Font(name='Aptos', size=10, bold=True, color=dark)
    summary.cell(idx, 2, value)
    summary.cell(idx, 2).number_format = fmt
    summary.cell(idx, 2).font = Font(name='Aptos', size=14 if idx < 8 else 12, bold=True, color=navy)
    summary.cell(idx, 2).alignment = Alignment(horizontal='right')
    summary.cell(idx, 1).fill = PatternFill('solid', fgColor=gray)
    summary.cell(idx, 2).fill = PatternFill('solid', fgColor=light_blue)
    summary.cell(idx, 1).border = Border(bottom=thin_gray)
    summary.cell(idx, 2).border = Border(bottom=thin_gray)

summary['D4'] = 'By application'
summary['D4'].font = Font(name='Aptos', size=11, bold=True, color=navy)
summary['D4'].border = Border(bottom=medium_navy)
headers = ['Application', 'Total', 'Completed', 'Need to complete', 'Completion rate']
for col, header in enumerate(headers, start=4):
    cell = summary.cell(5, col, header)
    cell.font = Font(name='Aptos', size=10, bold=True, color='FFFFFF')
    cell.fill = PatternFill('solid', fgColor=navy)
    cell.alignment = Alignment(horizontal='center', vertical='center', wrap_text=True)

applications = []
for r in rows:
    if r['application'] not in applications:
        applications.append(r['application'])
for i, app in enumerate(applications, start=6):
    app_rows = [r for r in rows if r['application'] == app]
    total = len(app_rows)
    done = sum(1 for r in app_rows if r['final_status'] == 'Made')
    summary.cell(i, 4, app)
    summary.cell(i, 5, total)
    summary.cell(i, 6, done)
    summary.cell(i, 7, total - done)
    summary.cell(i, 8, done / total)
    summary.cell(i, 8).number_format = '0.0%'
    for col in range(4, 9):
        summary.cell(i, col).border = Border(bottom=thin_gray)
        summary.cell(i, col).alignment = Alignment(vertical='center', wrap_text=True)
    summary.cell(i, 5).alignment = Alignment(horizontal='right')
    summary.cell(i, 6).alignment = Alignment(horizontal='right')
    summary.cell(i, 7).alignment = Alignment(horizontal='right')
    summary.cell(i, 8).alignment = Alignment(horizontal='right')

breakdown_start = 11
summary.cell(breakdown_start, 1, 'Final Status breakdown')
summary.cell(breakdown_start, 1).font = Font(name='Aptos', size=11, bold=True, color=navy)
summary.cell(breakdown_start, 1).border = Border(bottom=medium_navy)
for col, header in enumerate(['Final Status', 'Count', 'Meaning'], start=1):
    cell = summary.cell(breakdown_start + 1, col, header)
    cell.font = Font(name='Aptos', size=10, bold=True, color='FFFFFF')
    cell.fill = PatternFill('solid', fgColor=navy)
    cell.alignment = Alignment(horizontal='center', vertical='center')

statuses = ['Made', 'Partially Made', 'Need Verification', 'Not Made']
meanings = {
    'Made': 'Completed',
    'Partially Made': 'Needs remaining work',
    'Need Verification': 'Needs testing / confirmation',
    'Not Made': 'Needs implementation',
}
for i, status in enumerate(statuses, start=breakdown_start + 2):
    count = sum(1 for r in rows if r['final_status'] == status)
    summary.cell(i, 1, status)
    summary.cell(i, 2, count)
    summary.cell(i, 3, meanings[status])
    for col in range(1, 4):
        summary.cell(i, col).border = Border(bottom=thin_gray)
    if status == 'Made':
        fill = green
    elif status == 'Partially Made':
        fill = amber
    elif status == 'Need Verification':
        fill = blue
    else:
        fill = red
    summary.cell(i, 1).fill = PatternFill('solid', fgColor=fill)

summary['D11'] = 'How to read this workbook'
summary['D11'].font = Font(name='Aptos', size=11, bold=True, color=navy)
summary['D11'].border = Border(bottom=medium_navy)
summary['D12'] = 'Completed = Final Status is Made. Need to complete includes Partially Made, Need Verification, and Not Made.'
summary['D12'].alignment = Alignment(wrap_text=True, vertical='top')
summary['D12'].font = Font(name='Aptos', size=10, color=dark)
summary.merge_cells('D12:H14')

summary['A17'] = 'Test Cases tab contains every checklist item with the original Status and Final Status preserved.'
summary['A17'].font = Font(name='Aptos', size=10, italic=True, color='5B6573')

summary.column_dimensions['A'].width = 23
summary.column_dimensions['B'].width = 14
summary.column_dimensions['C'].width = 28
summary.column_dimensions['D'].width = 30
summary.column_dimensions['E'].width = 12
summary.column_dimensions['F'].width = 12
summary.column_dimensions['G'].width = 17
summary.column_dimensions['H'].width = 17
summary.row_dimensions[1].height = 24
summary.row_dimensions[2].height = 18
summary.row_dimensions[12].height = 24
summary.freeze_panes = 'A5'

detail_headers = ['Test Case ID', 'Application', 'Section', 'Feature / Requirement', 'Description', 'Original Status', 'Final Status', 'Completion Bucket', 'Link', 'Source Sheet', 'Source Row']
detail.append(detail_headers)
for cell in detail[1]:
    cell.font = Font(name='Aptos', size=10, bold=True, color='FFFFFF')
    cell.fill = PatternFill('solid', fgColor=navy)
    cell.alignment = Alignment(horizontal='center', vertical='center', wrap_text=True)
    cell.border = Border(bottom=medium_navy)

for r in rows:
    detail.append([
        r['id'], r['application'], r['section'], r['feature'], r['description'],
        r['status'], r['final_status'],
        'Completed' if r['final_status'] == 'Made' else 'To Complete',
        r['link'], r['source_sheet'], r['source_row']
    ])

for row in detail.iter_rows(min_row=2, max_row=detail.max_row):
    for cell in row:
        cell.font = Font(name='Aptos', size=10, color=dark)
        cell.alignment = Alignment(vertical='top', wrap_text=cell.column in (3, 4, 5))
        cell.border = Border(bottom=thin_gray)
    row[0].alignment = Alignment(horizontal='right', vertical='top')
    row[8].alignment = Alignment(vertical='top', wrap_text=False)
    if row[6].value == 'Made':
        row[6].fill = PatternFill('solid', fgColor=green)
        row[7].fill = PatternFill('solid', fgColor=green)
    else:
        row[6].fill = PatternFill('solid', fgColor=amber)
        row[7].fill = PatternFill('solid', fgColor=amber)
    if row[8].value:
        row[8].hyperlink = row[8].value
        row[8].style = 'Hyperlink'

detail.freeze_panes = 'A2'
detail.auto_filter.ref = f'A1:K{detail.max_row}'
table = Table(displayName='TestCasesTable', ref=f'A1:K{detail.max_row}')
table.tableStyleInfo = TableStyleInfo(name='TableStyleMedium2', showFirstColumn=False, showLastColumn=False, showRowStripes=True, showColumnStripes=False)
detail.add_table(table)

detail.conditional_formatting.add(f'G2:G{detail.max_row}', FormulaRule(formula=['$G2="Made"'], fill=PatternFill('solid', fgColor=green)))
detail.conditional_formatting.add(f'G2:G{detail.max_row}', FormulaRule(formula=['$G2<>"Made"'], fill=PatternFill('solid', fgColor=amber)))
detail.conditional_formatting.add(f'H2:H{detail.max_row}', FormulaRule(formula=['$H2="To Complete"'], fill=PatternFill('solid', fgColor=amber)))

widths = {'A': 13, 'B': 30, 'C': 28, 'D': 38, 'E': 72, 'F': 18, 'G': 18, 'H': 18, 'I': 48, 'J': 26, 'K': 11}
for col, width in widths.items():
    detail.column_dimensions[col].width = width
detail.row_dimensions[1].height = 32
for row_idx in range(2, detail.max_row + 1):
    detail.row_dimensions[row_idx].height = 32

for ws in (summary, detail):
    ws.sheet_view.zoomScale = 90
    ws.sheet_properties.pageSetUpPr.fitToPage = True
    ws.page_margins.left = 0.25
    ws.page_margins.right = 0.25
    ws.page_margins.top = 0.5
    ws.page_margins.bottom = 0.5

summary.sheet_properties.tabColor = navy
detail.sheet_properties.tabColor = '70AD47'
summary.sheet_view.selection[0].activeCell = 'A1'
summary.sheet_view.selection[0].sqref = 'A1'
detail.sheet_view.selection[0].activeCell = 'A1'
detail.sheet_view.selection[0].sqref = 'A1'

wb.save(output_path)
print(f'CREATED {output_path.resolve()}')
print(f'TOTAL={len(rows)} COMPLETED={completed} NEED_TO_COMPLETE={to_complete}')
for app in applications:
    app_rows = [r for r in rows if r['application'] == app]
    done = sum(1 for r in app_rows if r['final_status'] == 'Made')
    print(f'{app}: TOTAL={len(app_rows)} COMPLETED={done} NEED_TO_COMPLETE={len(app_rows)-done}')
