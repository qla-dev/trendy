export const chartKinds = {
  bar: 'Stubičasti',
  line: 'Linijski',
  area: 'Površinski',
  doughnut: 'Prstenasti',
  stacked: 'Složeni stubičasti',
} as const;

export type ChartKind = keyof typeof chartKinds;
export type SaraChart = {
  type: ChartKind;
  title: string;
  unit: string;
  labels: string[];
  series: { name: string; values: (number | null)[] }[];
};

export const chartColors = ['#a37634', '#468181', '#8c73b7', '#527ea9', '#c16a5f', '#6d9152', '#af6d93', '#a69b47'];
const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Maj', 'Jun', 'Jul', 'Avg', 'Sep', 'Okt', 'Nov', 'Dec'];
const numbers = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 6 });

export function chartNumber(value: number | null) {
  return value === null ? '—' : numbers.format(value);
}

export function chartLabel(label: string) {
  const month = /^(\d{4})-(\d{2})$/.exec(label);
  if (month && months[Number(month[2]) - 1]) return months[Number(month[2]) - 1] + ' ' + month[1];
  const date = /^(\d{4})-(\d{2})-(\d{2})(?:$|[T ])/.exec(label);
  return date ? [date[3], date[2], date[1]].join('.') : label;
}

export function chartQuestion(question: string, type?: ChartKind) {
  const text = question.trim();
  if (!type || !text) return text;
  const instruction = 'Prikaži ' + chartKinds[type].toLowerCase() + ' grafikon (' + type + ') s provjerenim podacima i jedinicama.';
  return text + '\n\n' + instruction;
}

// Stacked bars accumulate positive and negative values on separate sides of zero.
export function chartLayout(chart: SaraChart) {
  const positive = chart.labels.map(() => 0);
  const negative = chart.labels.map(() => 0);
  const ends: number[] = [];
  const series = chart.series.map(({ values }) => values.map((value, index) => {
    if (value === null) return null;
    const totals = value >= 0 ? positive : negative;
    const from = chart.type === 'stacked' ? totals[index] : 0;
    const to = from + value;
    totals[index] = to;
    ends.push(to);
    return { from, to };
  }));
  if (chart.type !== 'line' || !ends.length) ends.push(0);
  const min = Math.min(...ends);
  const max = Math.max(...ends);
  const padding = min === max ? Math.abs(min) * 0.1 || 1 : 0;
  return { series, min: min - (min !== 0 ? padding : 0), max: max + padding };
}
