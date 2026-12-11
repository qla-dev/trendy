import { api } from './api';

export type ExportFormat = 'csv' | 'xlsx' | 'pdf';
export type ExportData = { columns: string[]; rows: (string | number | null)[][] };
export type WorkbookExport = { filename: string; sheets: (ExportData & { name: string })[] };
const decimal = new Intl.NumberFormat('de-DE', { useGrouping: false, maximumFractionDigits: 12 });

export function fetchExport(path: string, signal: AbortSignal) {
  return api<ExportData>(`${path}${path.includes('?') ? '&' : '?'}format=json`, { signal });
}

function csvFile({ columns, rows }: ExportData) {
  const content = [columns, ...rows].map((row) => row.map((cell) => {
    const value = typeof cell === 'number' ? decimal.format(cell) : cell ?? '';
    const safe = typeof cell === 'string' && /^[\s\p{Cf}]*[=+@-]/u.test(value) ? "'" + value : value;
    return '"' + safe.replaceAll('"', '""') + '"';
  }).join(';')).join('\r\n');
  return new Blob(['\uFEFF', content], { type: 'text/csv;charset=utf-8' });
}

async function excelFile({ columns, rows }: ExportData) {
  const { default: writeXlsxFile } = await import('write-excel-file/browser');
  return writeXlsxFile([columns.map((value) => ({ value, fontWeight: 'bold' })), ...rows], {
    sheet: 'Izvoz',
    stickyRowsCount: 1,
    columns: columns.map((header) => ({ width: Math.max(17, Math.min(40, header.length + 5)) })),
  }).toBlob();
}

export async function downloadWorkbook({ filename, sheets }: WorkbookExport) {
  const { default: writeXlsxFile } = await import('write-excel-file/browser');
  return writeXlsxFile(sheets.map(({ name, columns, rows }) => ({
    sheet: name,
    data: [columns.map((value) => ({ value, fontWeight: 'bold' as const })), ...rows],
    stickyRowsCount: 1,
    columns: columns.map((header) => ({ width: Math.max(17, Math.min(40, header.length + 5)) })),
  }))).toFile(filename);
}

async function pdfFile(title: string, { columns, rows }: ExportData) {
  const [{ default: pdfMake }, { default: fonts }] = await Promise.all([
    import('pdfmake/build/pdfmake'), import('pdfmake/build/vfs_fonts'),
  ]);
  const document = pdfMake.createPdf({
    info: { title },
    pageSize: columns.length > 10 ? 'A3' : 'A4',
    pageOrientation: columns.length > 6 ? 'landscape' : 'portrait',
    pageMargins: [28, 30, 28, 30],
    defaultStyle: { fontSize: columns.length > 10 ? 8 : 9 },
    content: [
      { text: title, fontSize: 17, bold: true, margin: [0, 0, 0, 14] },
      { layout: 'lightHorizontalLines', table: {
        headerRows: 1, widths: columns.map(() => '*'),
        body: [
          columns.map((text) => ({ text, bold: true, fillColor: '#f1f3f6' })),
          ...rows.map((row) => row.map((value) => typeof value === 'number' ? decimal.format(value) : value ?? '')),
        ],
      } },
    ],
  }, undefined, undefined, fonts);
  return new Promise<Blob>((resolve) => document.getBlob(resolve));
}

export async function downloadTable(format: ExportFormat, filename: string, title: string, data: ExportData, signal: AbortSignal) {
  const file = format === 'csv' ? csvFile(data) : format === 'xlsx' ? await excelFile(data) : await pdfFile(title, data);
  if (signal.aborted) return;
  const url = URL.createObjectURL(file);
  const link = document.createElement('a');
  link.href = url;
  link.download = `${filename}.${format}`;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
