import { useState } from 'react';
import { ChartNoAxesColumn, Download, FileText, History, MessageCircle, ReceiptText, SlidersHorizontal } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { formatDate, formatDateTime, formatMonth, formatNumber } from './format';
import InvoiceFilters from './InvoiceFilters';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { fetchExport } from './tableExport';
import { UsageCosts } from './UsageCosts';
import { collectRows, InfiniteTail, useInfinitePages } from './InfiniteList';
import { compareInvoiceAmounts, invoiceCheckLabel } from './InvoiceChecks';

type InvoiceAmounts = {
  currency: string | null; net: number | null; vat: number | null; total: number | null;
  expectedNet: number | null; expectedTotal: number | null;
};

export type ScanSummary = {
  id: number; sourceName: string; sourceMime: string; hasSource: boolean; createdAt: string;
  historyAt?: string;
  status: 'processing' | 'completed' | 'failed'; error: string | null;
  pageCount: number; estimatedTokens: number; billedTokens: number; tokenPriceCents: number; costCents: number;
  calculationSourceId?: number | null;
  isChatReply?: boolean;
  invoiceAmounts?: InvoiceAmounts;
  workflowStatus?: keyof typeof scanStatusLabels;
  invoice?: {
    supplier: string | null; reference: string | null; key: string | null; number: string | null;
    invoice: string | null; document: string | null; type: string | null; warehouse: string | null;
  };
};

type HistoryPage = {
  scans: ScanSummary[]; page: number; hasMore: boolean; tokenPriceCents: number;
  month: string | null; types: Record<string, string>;
  totals: { documents: number; replies: number; tokens: number; costCents: number };
};

export const scanSource = (id: number) => `/alkus/api/scans/${id}/source`;
export const scanStatusLabels = {
  completed: 'Očitano', processing: 'U obradi', failed: 'Neuspjelo',
  reviewed: 'Provjereno', articles_entered: 'Artikli uneseni', transferred: 'U bazi', duplicate: 'Već postoji',
};
const hasProcessingScans = (page: HistoryPage) => page.scans.some(({ status }) => status === 'processing');
const activityTypes = [
  { id: 'invoices', label: 'Fakture', icon: ReceiptText },
  { id: 'conversations', label: 'Razgovori', icon: MessageCircle },
] as const;

function HistoryAmount({ value, expected, currency }: {
  value?: number | null; expected?: number | null; currency?: string | null;
}) {
  if (value == null) return <td>—</td>;
  const { state, difference } = compareInvoiceAmounts(value, expected);
  const label = invoiceCheckLabel(state);
  const title = state === 'mismatch' && difference !== null
    ? `${label} · Razlika ${formatNumber(Math.abs(difference) / 100)}` : label;

  return <td><span className={`scan-history-amount is-${state}`} title={title}>
    {formatNumber(value)}{currency ? ` ${currency}` : ''}<span className="visually-hidden"> · {title}</span>
  </span></td>;
}

export default function ScanHistory({ onSessionExpired, canGenerateInvoice }: {
  onSessionExpired: () => void; canGenerateInvoice: boolean;
}) {
  const [params, setParams] = useSearchParams();
  const [showFilters, setShowFilters] = useState(true);
  const q = params.get('q') ?? '';
  const month = params.get('month');
  const type = params.get('type') === 'conversations' ? 'conversations' : 'invoices';
  const showingCosts = params.get('view') === 'costs';
  const activityParams = new URLSearchParams(params);
  activityParams.delete('view');
  activityParams.delete('page');
  activityParams.set('type', type);
  const result = useInfinitePages<HistoryPage>(showingCosts ? null : `scans?${activityParams}`, onSessionExpired, 0, hasProcessingScans);
  const data = result.pages[0];
  const scans = collectRows(result.pages, (page) => page.scans, (scan) => scan.id);
  const activityCount = data && (type === 'conversations'
    ? data.totals.replies + ' ' + (data.totals.replies === 1 ? 'odgovor' : 'odgovora')
    : data.totals.documents + ' dokumenata');

  function apply(patch: Record<string, string>, replace = false) {
    const next = new URLSearchParams(params);
    next.delete('page');
    for (const [key, value] of Object.entries(patch)) {
      if (value) next.set(key, value);
      else next.delete(key);
    }
    setParams(next, { replace });
  }

  const costsToggle = <button className={`button secondary usage-costs-toggle${showingCosts ? ' is-active' : ''}`} type="button" data-content-toggle
    onClick={() => {
      setParams((previous) => {
        const next = new URLSearchParams(previous);
        if (showingCosts) next.delete('view');
        else next.set('view', 'costs');
        return next;
      });
    }}>{showingCosts ? <History size={17} aria-hidden="true" /> : <ChartNoAxesColumn size={17} aria-hidden="true" />}
    {showingCosts ? 'Pregled' : 'Trošak'}</button>;

  if (showingCosts) return <UsageCosts toggle={costsToggle} onSessionExpired={onSessionExpired} canGenerateInvoice={canGenerateInvoice} />;

  return <section className="workspace-page">
    <ScreenHeader icon={History} title="AI Usage"
      description={data ? `${data.month ? formatMonth(data.month) + ' · ' : ''}${activityCount} · ${formatNumber(data.totals.tokens, 0)} tokena`
        : result.initialLoading && <span className="skeleton-cell" aria-hidden="true" />}>
      {month && <button className="button secondary" type="button" onClick={() => apply({ month: '' })}>Svi mjeseci</button>}
      <HeaderSearch label={type === 'invoices' ? 'Pretraži fakture…' : 'Pretraži aktivnosti…'} value={q} onSearch={(value) => apply({ q: value }, true)} />
      {type === 'invoices' && <button className="button secondary" type="button" aria-expanded={showFilters}
        aria-controls={showFilters ? 'invoice-filters' : undefined} onClick={() => setShowFilters(!showFilters)}>
        <SlidersHorizontal size={17} />Filteri</button>}
      {activityTypes.map(({ id, label, icon: Icon }) => <button key={id} type="button"
        className={'button secondary usage-costs-toggle' + (type === id ? ' is-active' : '')}
        aria-pressed={type === id} onClick={() => { if (type !== id) apply({ type: id === 'invoices' ? '' : id }); }}>
        <Icon size={17} aria-hidden="true" />{label}
      </button>)}
      {costsToggle}
      <ExportButton disabled={!scans.length} title="AI Usage" filename="alkus-ai-usage"
        getData={(signal) => fetchExport(`scans/export?${activityParams}`, signal)} />
    </ScreenHeader>
    {type === 'invoices' && showFilters && <InvoiceFilters params={params} data={data} historyStatuses={scanStatusLabels}
      loading={result.initialLoading} apply={apply} reset={() => setParams(month ? { month } : {})} onSessionExpired={onSessionExpired} />}
    <RecordTable title="AI Usage" headings={['Aktivnost / datoteka', 'Datum', 'Status',
      ...(type === 'invoices' ? ['Pantheon ključ', 'Dobavljač', 'Referenca', 'Datum fakture', 'Tip', 'Valuta', 'Ulazni PDV', 'Iznos bez PDV-a', 'Iznos sa PDV-om'] : []), 'Stranice', 'Tokeni', 'Akcije']} fixedActions
      loading={result.initialLoading} empty={scans.length ? undefined : result.error
        ? <span role="alert">{result.error.message}</span> : 'Nema aktivnosti za prikaz.'}>
      {scans.map((scan) => <tr key={scan.id}>
        <th scope="row">{scan.sourceName}</th>
        <td>{formatDateTime(scan.historyAt ?? scan.createdAt)}</td>
        <td><span className={scan.workflowStatus === 'duplicate' ? 'status warning' : scan.status === 'completed' ? 'status success' : 'status'}>
          {scan.isChatReply ? 'Odgovor u chatu' : scan.calculationSourceId != null ? 'Proračun iznosa' : scanStatusLabels[scan.workflowStatus ?? scan.status]}</span>
          {scan.error && <small className="scan-history-error">{scan.error}</small>}</td>
        {type === 'invoices' && <>
          <td>{scan.invoice?.key ? <Link className="invoice-row-link" to={`/fakture/${scan.invoice.key}`}>{scan.invoice.number || scan.invoice.key}</Link> : '—'}</td>
          <td>{scan.invoice?.supplier || '—'}</td>
          <td>{scan.invoice?.reference || '—'}</td>
          <td>{scan.invoice?.invoice ? formatDate(scan.invoice.invoice) : '—'}</td>
          <td>{data?.types[scan.invoice?.type ?? ''] ?? '—'}</td>
          <td>{scan.invoiceAmounts?.currency || '—'}</td>
          <td>{scan.invoiceAmounts?.vat == null ? '—' : formatNumber(scan.invoiceAmounts.vat)}</td>
          <HistoryAmount value={scan.invoiceAmounts?.net} expected={scan.invoiceAmounts?.expectedNet} currency={scan.invoiceAmounts?.currency} />
          <HistoryAmount value={scan.invoiceAmounts?.total} expected={scan.invoiceAmounts?.expectedTotal} currency={scan.invoiceAmounts?.currency} />
        </>}
        <td>{scan.isChatReply || scan.calculationSourceId != null ? '—' : scan.pageCount}</td>
        <td>{scan.status === 'processing' ? `~${scan.estimatedTokens}` : scan.billedTokens}</td>
        <td><div className="record-row-actions">
          {!scan.isChatReply && scan.status === 'completed' && <Link className="icon-button" to={`/obrada?scan=${scan.calculationSourceId ?? scan.id}`}
            title="Otvori nacrt" aria-label="Otvori nacrt"><FileText size={16} aria-hidden="true" /></Link>}
          {scan.hasSource && <a className="icon-button" href={scanSource(scan.id)} title="Preuzmi izvorni dokument"
            aria-label="Preuzmi izvorni dokument"><Download size={16} aria-hidden="true" /></a>}
        </div></td>
      </tr>)}
    </RecordTable>
    <InfiniteTail {...result} />
  </section>;
}
