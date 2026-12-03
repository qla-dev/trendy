import { useEffect, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { ChartNoAxesColumn, FileText, X } from 'lucide-react';
import { api, ApiError } from './api';
import { formatMonth, formatNumber } from './format';
import { ExportButton, RecordTable, ScreenHeader } from './records';
import './usage-costs.css';

const categories = [
  { id: 'chat', label: 'LaraAI poruke' },
  { id: 'scan', label: 'Skeniranje' },
  { id: 'calculation', label: 'Proračun iznosa' },
] as const;
type Category = typeof categories[number]['id'];
type Charge = { month: string; category: Category; tokens: number; costCents: number };
type Usage = { currentMonth: string; rows: Charge[] };

const money = (cents: number) => `${formatNumber(cents / 100)} KM`;
const dateFor = (month: string) => new Date(`${month}-01T00:00:00Z`);

function shiftMonth(month: string, offset: number) {
  const date = dateFor(month);
  date.setUTCMonth(date.getUTCMonth() + offset);
  return date.toISOString().slice(0, 7);
}

function summarizeMonth(month: string, rows: Charge[] = []) {
  const categoriesByMonth = Object.fromEntries(rows.map((row) => [row.category, row])) as Partial<Record<Category, Charge>>;
  return {
    month, categories: categoriesByMonth,
    tokens: rows.reduce((total, row) => total + row.tokens, 0),
    costCents: rows.reduce((total, row) => total + row.costCents, 0),
  };
}

function InvoicePreview({ month, onClose }: { month: string; onClose: () => void }) {
  const dialog = useRef<HTMLDialogElement>(null);
  useEffect(() => { dialog.current?.showModal(); }, []);
  const label = `A4 faktura · ${formatMonth(month)}`;

  return createPortal(<dialog ref={dialog} className="usage-invoice-preview" aria-labelledby="usage-invoice-title" onClose={onClose}>
    <div className="usage-invoice-preview-header">
      <h2 id="usage-invoice-title">{label}</h2>
      <button type="button" className="icon-button" aria-label="Zatvori pregled fakture"
        onClick={() => dialog.current?.close()}><X size={20} aria-hidden="true" /></button>
    </div>
    <iframe title={label} src={`/alkus/api/scans/costs/${month}/invoice`} />
  </dialog>, document.body);
}

export function UsageCosts({ toggle, onSessionExpired, canGenerateInvoice }: {
  toggle: ReactNode; onSessionExpired: () => void; canGenerateInvoice: boolean;
}) {
  const [usage, setUsage] = useState<Usage>();
  const [error, setError] = useState('');
  const [invoiceMonth, setInvoiceMonth] = useState<string | null>(null);
  useEffect(() => {
    const controller = new AbortController();
    api<Usage>('scans/costs', { signal: controller.signal }).then((result) => {
      if (!controller.signal.aborted) setUsage(result);
    }).catch((failure) => {
      if (controller.signal.aborted) return;
      if (failure instanceof ApiError && failure.status === 401) onSessionExpired();
      else setError('Troškovi trenutno nisu dostupni.');
    });
    return () => controller.abort();
  }, [onSessionExpired]);

  const rowsByMonth = new Map<string, Charge[]>();
  if (usage) {
    rowsByMonth.set(usage.currentMonth, []);
    for (const row of usage.rows) {
      const items = rowsByMonth.get(row.month) ?? [];
      items.push(row);
      rowsByMonth.set(row.month, items);
    }
  }
  const months = [...rowsByMonth.keys()].sort().reverse().map((month) => summarizeMonth(month, rowsByMonth.get(month)));
  const trend = usage ? Array.from({ length: 6 }, (_, index) => {
    const month = shiftMonth(usage.currentMonth, index - 5);
    return summarizeMonth(month, rowsByMonth.get(month));
  }) : [];
  const current = trend.at(-1);
  const previous = trend.at(-2);
  const scale = Math.max(1, ...trend.map((month) => month.costCents));
  const loading = !usage && !error;
  const graphMonths = loading ? Array.from({ length: 6 }, () => null) : trend;

  return <section className="workspace-page">
    <ScreenHeader icon={ChartNoAxesColumn} title="AI Usage"
      description="Mjesečna potrošnja za poruke, skeniranje i proračun">
      {toggle}
      <ExportButton disabled={!usage?.rows.length} title="Mjesečni obračun" filename="alkus-ai-troskovi"
        getData={() => ({
          columns: ['Mjesec', ...categories.map(({ label }) => label + ' (KM)'), 'Tokeni', 'Ukupno (KM)'],
          rows: months.map((month) => [month.month, ...categories.map(({ id }) => (month.categories[id]?.costCents ?? 0) / 100),
            month.tokens, month.costCents / 100]),
        })} />
    </ScreenHeader>
    {!error && <section className="panel usage-overview" aria-labelledby="usage-overview-title" aria-busy={loading}>
      <div className="usage-overview-heading">
        <div><h2 id="usage-overview-title">Potrošnja po mjesecima</h2><p className="muted">Posljednjih 6 mjeseci</p></div>
        <dl className="usage-comparison">
          <div><dt>Ovaj mjesec do danas</dt><dd>{current ? money(current.costCents) : <span className="skeleton-cell" aria-hidden="true" />}</dd></div>
          <div><dt>Prethodni mjesec</dt><dd>{previous ? money(previous.costCents) : <span className="skeleton-cell" aria-hidden="true" />}</dd></div>
        </dl>
      </div>
      <ul className="usage-chart" aria-label="Trošak po mjesecima">
        {graphMonths.map((month, index) => month ? <li key={month.month}>
          <time className="usage-chart-month" dateTime={month.month} title={formatMonth(month.month)}>{formatMonth(month.month, false)}</time>
          <span className="usage-chart-track" aria-hidden="true">
            {categories.map(({ id }) => <span key={id} className={`usage-bar-${id}`}
              style={{ width: `${(month.categories[id]?.costCents ?? 0) / scale * 100}%` }} />)}
          </span>
          <strong>{money(month.costCents)}</strong>
        </li> : <li key={index} aria-hidden="true">
          <span className="skeleton-cell usage-month-placeholder" />
          <span className="skeleton-cell usage-chart-track" />
          <strong><span className="skeleton-cell usage-amount-placeholder" /></strong>
        </li>)}
      </ul>
      <ul className="usage-legend">{categories.map(({ id, label }) => <li key={id}><span className={`usage-bar-${id}`} />{label}</li>)}</ul>
    </section>}
    <RecordTable title="Mjesečni obračun"
      headings={['Mjesec', ...categories.map(({ label }) => label), 'Tokeni', 'Ukupno', ...(canGenerateInvoice ? ['Akcije'] : [])]}
      fixedActions={canGenerateInvoice} loading={loading} empty={error && <span role="alert">{error}</span>}>
      {months.map((month) => <tr key={month.month}>
        <th scope="row">{formatMonth(month.month)}
          {month.month === usage?.currentMonth && <small>Faktura će biti dostupna na kraju mjeseca.</small>}
        </th>
        {categories.map(({ id }) => <td key={id}>{money(month.categories[id]?.costCents ?? 0)}</td>)}
        <td>{formatNumber(month.tokens, 0)}</td>
        <td><strong>{money(month.costCents)}</strong></td>
        {canGenerateInvoice && <td><div className="record-row-actions">{current && month.tokens > 0 && month.month < current.month && <button type="button"
          className="icon-button" onClick={() => setInvoiceMonth(month.month)}
          title="Otvori A4 fakturu" aria-label={`Otvori A4 fakturu za ${formatMonth(month.month)}`}>
          <FileText size={16} aria-hidden="true" />
        </button>}</div></td>}
      </tr>)}
    </RecordTable>
    {invoiceMonth && <InvoicePreview month={invoiceMonth} onClose={() => setInvoiceMonth(null)} />}
  </section>;
}
