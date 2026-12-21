export type SaraTable = {
  kind: 'table';
  columns: string[];
  align: ('left' | 'center' | 'right')[];
  rows: string[][];
};

type AnswerBlock = SaraTable | { kind: 'text'; content: string };

const entities: Record<string, string> = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ' };

function cell(value: string) {
  // PHP escapes punctuation in product names before building the Markdown row.
  // Decode only after splitting, and never treat decoded text as HTML.
  return value.trim().replace(/<br\s*\/?>/gi, '\n').replace(/\*\*([^*]+)\*\*/g, '$1')
    .replace(/&(amp|lt|gt|quot|apos|nbsp|#\d{1,7});/g, (match, key: string) => {
      if (!key.startsWith('#')) return entities[key];
      const code = Number(key.slice(1));
      return code >= 32 && code <= 0x10ffff ? String.fromCodePoint(code) : match;
    });
}

function splitRow(value: string): string[] {
  const raw = value.trim();
  const result: string[] = [];
  let current = '';
  let pipe = false;
  for (let i = raw.startsWith('|') ? 1 : 0; i < raw.length; i++) {
    if (raw[i] === '\\' && (raw[i + 1] === '|' || raw[i + 1] === '\\')) {
      current += raw[++i];
      pipe = false;
    } else if (raw[i] === '|') {
      result.push(current.trim());
      current = '';
      pipe = true;
    } else {
      current += raw[i];
      pipe = false;
    }
  }
  if (!pipe) result.push(current.trim());
  return result;
}

const numericHeading = /iznos|količin|cijen|rabat|osnovic|pdv|plaćan|trošak|zbir|ukupno|vrijednost|izrada|prodaja|razlika|minut|broj naloga/i;
const decimal = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 6 });

function display(raw: string, numeric: boolean) {
  const value = cell(raw).replace(/^(\d{4})-(\d\d)-(\d\d)$/, '$3.$2.$1');
  // Avoid changing IDs, product codes or already localized monetary values.
  const parts = numeric && /^([+-]?\d+\.\d{1,6})(\s*(?:KM|BAM|%|kom)?)$/.exec(value);
  if (!parts || /^[-+]?\d{1,3}\.\d{3}$/.test(parts[1])) return value;
  return decimal.format(Number(parts[1])) + parts[2];
}

export function saraAnswerBlocks(content: string): AnswerBlock[] {
  const lines = content.replace(/\r\n?/g, '\n').split('\n');
  const blocks: AnswerBlock[] = [];
  let start = 0;
  const prose = (end: number) => {
    const text = lines.slice(start, end).join('\n').trim();
    if (text) blocks.push({ kind: 'text', content: text });
  };
  let fenced = false;
  for (let i = 0; i < lines.length - 1; i++) {
    if (/^\s*(?:~{3,}|\x60{3,})/.test(lines[i])) fenced = !fenced;
    if (fenced || !lines[i].includes('|') || !lines[i + 1].includes('-')) continue;
    const rules = splitRow(lines[i + 1]);
    if (!rules.length || !rules.every(rule => /^:?-+:?$/.test(rule))) continue;
    const columns = splitRow(lines[i]).map(cell);
    if (columns.length !== rules.length) continue;
    const numbers = columns.map(c => numericHeading.test(c));
    const align: SaraTable['align'] = rules.map((rule, index) =>
      rule.startsWith(':') ? (rule.endsWith(':') ? 'center' : 'left') : rule.endsWith(':') || numbers[index] ? 'right' : 'left'
    );
    const rows: string[][] = [];
    let j = i + 2;
    while (j < lines.length && lines[j].includes('|')) {
      const cells = splitRow(lines[j]);
      if (cells.length > columns.length || (cells.length < 2 && columns.length > 1)) break;
      rows.push(columns.map((_, k) => display(cells[k] ?? '', numbers[k])));
      j++;
    }
    if (!rows.length) continue;
    prose(i);
    blocks.push({ kind: 'table', columns, align, rows });
    start = j;
    i = j - 1;
  }
  prose(lines.length);
  return blocks;
}
