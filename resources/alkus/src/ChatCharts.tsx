import { useEffect, useRef, useState } from 'react';
import type { Chart, ChartConfiguration } from 'chart.js';
import { formatDate, formatMonth, formatNumber } from './format';
import { TableFrame } from './records';
import './chat-charts.css';

export type ChatChart = {
  type: 'bar' | 'line' | 'area' | 'doughnut' | 'stacked';
  title: string;
  unit: string;
  labels: string[];
  series: { name: string; values: (number | null)[] }[];
};

type CanvasChart = Chart<'bar' | 'line' | 'doughnut', (number | null)[], string>;
type ChartConfig = ChartConfiguration<'bar' | 'line' | 'doughnut', (number | null)[], string>;

const palette = ['#a37634', '#468181', '#8c73b7', '#527ea9', '#c16a5f', '#6d9152', '#af6d93', '#a69b47'];

function chartLabel(label: string) {
  return /^\d{4}-\d{2}$/.test(label) ? formatMonth(label) : formatDate(label, label);
}

function chartConfig(chart: ChatChart, canvas: HTMLCanvasElement): ChartConfig {
  const colors = getComputedStyle(canvas);
  const ink = colors.getPropertyValue('--ink').trim();
  const muted = colors.getPropertyValue('--muted').trim();
  const grid = colors.getPropertyValue('--line').trim();
  const chartAccent = colors.getPropertyValue('--chart-accent').trim();
  const seriesColors = chartAccent ? [chartAccent, ...palette.slice(1)] : palette;
  const isDoughnut = chart.type === 'doughnut';
  const isLine = chart.type === 'line' || chart.type === 'area';
  const stacked = chart.type === 'stacked';

  return {
    type: isDoughnut ? 'doughnut' : isLine ? 'line' : 'bar',
    data: {
      labels: chart.labels.map(chartLabel),
      datasets: chart.series.map(({ name, values }, index) => {
        const color = seriesColors[index];
        return {
          label: name,
          data: values,
          backgroundColor: isDoughnut ? seriesColors.slice(0, chart.labels.length) : chart.type === 'area' ? color + '38' : color,
          borderColor: isDoughnut ? colors.getPropertyValue('--surface').trim() : color,
          borderWidth: isLine || isDoughnut ? 2 : 0,
          ...(isLine ? { fill: chart.type === 'area', pointRadius: 3, pointHoverRadius: 5 } : { borderRadius: 4 }),
        };
      }),
    },
    options: {
      animation: false,
      responsive: true,
      maintainAspectRatio: false,
      locale: 'de-DE',
      color: ink,
      plugins: {
        legend: { display: isDoughnut || chart.series.length > 1, labels: { color: ink, usePointStyle: true, boxWidth: 8 } },
        tooltip: {
          callbacks: {
            label: ({ label, raw, dataset }) => {
              const value = typeof raw === 'number' ? formatNumber(raw, 0, 6) : '—';
              return `${isDoughnut ? label : dataset.label}: ${value}${chart.unit ? ` ${chart.unit}` : ''}`;
            },
          },
        },
      },
      scales: isDoughnut ? undefined : {
        x: { stacked, ticks: { color: muted, maxRotation: 35, maxTicksLimit: 12 }, grid: { display: false } },
        y: { stacked, beginAtZero: chart.type !== 'line', ticks: { color: muted }, grid: { color: grid } },
      },
    },
  };
}

export function ChatChartFigure({ chart }: { chart: ChatChart }) {
  const canvas = useRef<HTMLCanvasElement>(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    const element = canvas.current;
    if (!element) return;
    let active = true;
    let instance: CanvasChart | undefined;
    let observer: MutationObserver | undefined;

    import('chart.js/auto').then(({ default: Chart }) => {
      if (!active) return;
      const draw = () => {
        instance?.destroy();
        instance = new Chart(element, chartConfig(chart, element));
      };
      draw();
      observer = new MutationObserver(draw);
      observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    }).catch(() => {
      if (active) setFailed(true);
    });

    return () => {
      active = false;
      observer?.disconnect();
      instance?.destroy();
    };
  }, [chart]);

  return <figure className="chat-chart" data-chart-type={chart.type}>
    <figcaption><strong>{chart.title}</strong>{chart.unit && <span>{chart.unit}</span>}</figcaption>
    {!failed && <div className="chat-chart-plot">
      <canvas ref={canvas} role="img" aria-label={chart.title} />
    </div>}
    {failed && <p className="muted" role="status">Grafikon se nije mogao učitati.</p>}
    <details open={failed || undefined}>
      <summary>Podaci grafikona</summary>
      <TableFrame title={chart.title}>
        <table className="data-table">
          <thead><tr><th scope="col">Kategorija</th>{chart.series.map(({ name }, index) =>
            <th key={index} scope="col">{name}</th>)}</tr></thead>
          <tbody>{chart.labels.map((label, index) => <tr key={index}>
            <th scope="row">{chartLabel(label)}</th>
            {chart.series.map(({ values }, seriesIndex) =>
              <td key={seriesIndex}>{values[index] === null ? '—' : formatNumber(values[index], 0, 6)}</td>)}
          </tr>)}</tbody>
        </table>
      </TableFrame>
    </details>
  </figure>;
}
