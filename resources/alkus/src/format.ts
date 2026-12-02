export function formatDate(value: string | null | undefined, fallback = '—') {
  const date = /^(\d{4})-(\d{2})-(\d{2})(?:$|[T ])/.exec(value ?? '');
  return date ? `${date[3]}.${date[2]}.${date[1]}` : fallback;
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
