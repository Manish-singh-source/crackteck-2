import { FileBlob, SpreadsheetFile } from '@oai/artifact-tool';

const input = await FileBlob.load('Functionalities Checklist - Web Panel Repaired.xlsx');
const workbook = await SpreadsheetFile.importXlsx(input);
const summary = await workbook.inspect({ kind: 'workbook,sheet,table', maxChars: 12000, tableMaxRows: 12, tableMaxCols: 12, tableMaxCellChars: 120 });
console.log(summary.ndjson);
for (const sheet of workbook.worksheets.items) {
  const used = sheet.getUsedRange();
  if (!used) continue;
  console.log(`SHEET:${sheet.name}`);
  console.log(JSON.stringify({ values: used.values, formulas: used.formulas }));
  const preview = await workbook.render({ sheetName: sheet.name, autoCrop: 'all', scale: 1, format: 'png' });
  const bytes = new Uint8Array(await preview.arrayBuffer());
  await (await import('node:fs/promises')).writeFile(`inspect_${sheet.name.replace(/[^A-Za-z0-9_-]/g, '_')}.png`, bytes);
}
