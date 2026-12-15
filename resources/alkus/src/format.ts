export function formatDate(value: string | null | undefined, fallback = '—') {
  const date = /^(\d{4})-(\d{2})-(\d{2})(?:$|[T ])/.exec(value ?? '');
  return date ? `${date[3]}.${date[2]}.${date[1]}` : fallback;
}

export const shortMonthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Maj', 'Jun', 'Jul', 'Avg', 'Sep', 'Okt', 'Nov', 'Dec'] as const;

export function formatPantheonKeyInput(value: string) {
  const digits = value.replace(/\D/g, '').slice(0, 13).replace(/^(\d{5})00(\d{6})$/, '$1$2');
  return [digits.slice(0, 2), digits.slice(2, 5), digits.slice(5)].filter(Boolean).join('-');
}

export function invoiceStatusLabel(value: string | null | undefined) {
  const code = value?.trim();
  if (code === 'P') return 'Potvrđen';
  if (code === 'N') return 'Nepotvrđen';
  return code || 'Bez statusa';
}

export function invoiceStatusClass(value: string | null | undefined) {
  const code = value?.trim();
  if (code === 'P') return 'success';
  if (code === 'N') return 'warning';
  return '';
}

export function formatMonth(value: string, includeYear = true) {
  const [year, month] = value.split('-');
  const name = shortMonthNames[Number(month) - 1];
  return name ? (includeYear ? `${name} ${year}` : name) : value;
}

const sarajevoTime = new Intl.DateTimeFormat('en-GB', {
  day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
  timeZone: 'Europe/Sarajevo', hourCycle: 'h23',
});

export function formatDateTime(value: string) {
  const { day, month, year, hour, minute } = Object.fromEntries(
    sarajevoTime.formatToParts(new Date(value)).map(({ type, value }) => [type, value]),
  );
  return `${day}.${month}.${year} ${hour}:${minute}`;
}

export function formatNumber(value: number | string, min = 2, max = min) {
  return new Intl.NumberFormat('de-DE', { minimumFractionDigits: min, maximumFractionDigits: max }).format(Number(value));
}

export const decimalPattern = '[+\\-]?(?:[0-9]+(?:[.,][0-9]*)?|[.,][0-9]+)';
export const displayDecimal = (value: number | string | null | undefined) => String(value ?? '').replace('.', ',');

// Money display: at least two decimals, but keep the decimals printed on the invoice (up to six).
export function displayMoney(value: number | string | null | undefined) {
  if (value == null || value === '' || !Number.isFinite(Number(value))) return '—';
  const printed = String(value).split('.')[1]?.length ?? 0;
  return Number(value).toFixed(Math.min(Math.max(printed, 2), 6)).replace('.', ',');
}
