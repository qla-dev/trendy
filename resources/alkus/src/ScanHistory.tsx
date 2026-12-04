import { useState } from 'react';
import { Calculator, ChartNoAxesColumn, Check, Download, FileText, History, Layers, MessageCircle, ReceiptText, SlidersHorizontal } from 'lucide-react';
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
  totals: { documents: number; replies: number; helpers: number; tokens: number; costCents: number };
};

export const scanSource = (id: number) => `/alkus/api/scans/${id}/source`;
export const scanStatusLabels = {
  completed: 'Očitano', processing: 'U obradi', failed: 'Neuspjelo',
  reviewed: 'Provjereno', articles_entered: 'Artikli uneseni', transferred: 'U bazi', duplicate: 'Već postoji',
};
const hasProcessingScans = (page: HistoryPage) => page.scans.some(({ status }) => status === 'processing');
const activityTypes = [
  { id: 'invoices', label: 'Fakture', icon: ReceiptText, total: 'documents', singular: 'dokument', plural: 'dokumenata' },
  { id: 'conversations', label: 'Razgovori', icon: MessageCircle, total: 'replies', singular: 'odgovor', plural: 'odgovora' },
  { id: 'helpers', label: 'Helperi', icon: Calculator, total: 'helpers', singular: 'helper', plural: 'helpera' },
] as const;
type ActivityType = typeof activityTypes[number]['id'];
const allActivities = activityTypes.map(({ id }) => id);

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
  const selected = allActivities.filter((id) => params.getAll('activities[]').includes(id));
  const activities: ActivityType[] = selected.length ? selected : [params.get('type') === 'conversations' ? 'conversations' : 'invoices'];
  const includesInvoices = activities.includes('invoices');
  const allSelected = activities.length === allActivities.length;
  const showingCosts = params.get('view') === 'costs';
  const activityParams = new URLSearchParams(params);
  activityParams.delete('view');
  activityParams.delete('page');
  activityParams.delete('type');
  activityParams.delete('activities[]');
  activities.forEach((activity) => activityParams.append('activities[]', activity));
  const result = useInfinitePages<HistoryPage>(showingCosts ? null : `scans?${activityParams}`, onSessionExpired, 0, hasProcessingScans);
  const data = result.pages[0];
  const scans = collectRows(result.pages, (page) => page.scans, (scan) => scan.id);
  const activityCount = data && activityTypes.filter(({ id }) => activities.includes(id))
    .map(({ total, singular, plural }) => {
      const count = data.totals[total];
      return `${formatNumber(count, 0)} ${count === 1 ? singular : plural}`;
    }).join(' · ');

  function apply(patch: Record<string, string>, replace = false) {
    const next = new URLSearchParams(params);
    next.delete('page');
    for (const [key, value] of Object.entries(patch)) {
      if (value) next.set(key, value);
      else next.delete(key);
    }
    setParams(next, { replace });
  }

  function selectActivities(nextActivities: ActivityType[]) {
    const next = new URLSearchParams(params);
    for (const key of ['page', 'type', 'activities[]']) next.delete(key);
    if (nextActivities.length && !(nextActivities.length === 1 && nextActivities[0] === 'invoices')) {
      nextActivities.forEach((activity) => next.append('activities[]', activity));
    }
    setParams(next);
  }

  const activityOptions = <div className="filter-options" role="group" aria-label="Vrsta aktivnosti">
    <button type="button" aria-pressed={allSelected} data-filter-focus={allSelected ? '' : undefined}
      onClick={() => selectActivities(allActivities)}>
      <Layers size={16} aria-hidden="true" /><span>Sve</span>{allSelected && <Check size={16} aria-hidden="true" />}
    </button>
    {activityTypes.map(({ id, label, icon: Icon }) => {
      const active = activities.includes(id);
      return <button key={id} type="button" aria-pressed={active} data-filter-focus={active && !allSelected ? '' : undefined}
        onClick={() => selectActivities(active ? activities.filter((activity) => activity !== id) : [...activities, id])}>
        <Icon size={16} aria-hidden="true" /><span>{label}</span>{active && <Check size={16} aria-hidden="true" />}
      </button>;
    })}
  </div>;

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
      <HeaderSearch label={includesInvoices && activities.length === 1 ? 'Pretraži fakture…' : 'Pretraži aktivnosti…'} value={q} onSearch={(value) => apply({ q: value }, true)} />
      <button className="button secondary" type="button" aria-expanded={showFilters}
        aria-controls={showFilters ? 'invoice-filters' : undefined} onClick={() => setShowFilters(!showFilters)}>
        <SlidersHorizontal size={17} />Filteri</button>
      {costsToggle}
      <ExportButton disabled={!scans.length} title="AI Usage" filename="alkus-ai-usage"
        getData={(signal) => fetchExport(`scans/export?${activityParams}`, signal)} />
    </ScreenHeader>
    {showFilters && <InvoiceFilters params={params} data={data} historyStatuses={scanStatusLabels}
      activityOptions={activityOptions} showInvoiceFields={includesInvoices}
      loading={result.initialLoading} apply={apply} reset={() => setParams(month ? { month } : {})} onSessionExpired={onSessionExpired} />}
    <RecordTable title="AI Usage" headings={['Aktivnost / datoteka', 'Datum', 'Status',
      ...(includesInvoices ? ['Pantheon ključ', 'Dobavljač', 'Referenca', 'Datum fakture', 'Tip', 'Valuta', 'Ulazni PDV', 'Iznos bez PDV-a', 'Iznos sa PDV-om'] : []), 'Stranice', 'Tokeni', 'Akcije']} fixedActions
      loading={result.initialLoading} empty={scans.length ? undefined : result.error
        ? <span role="alert">{result.error.message}</span> : 'Nema aktivnosti za prikaz.'}>
      {scans.map((scan) => <tr key={scan.id}>
        <th scope="row">{scan.sourceName}</th>
        <td>{formatDateTime(scan.historyAt ?? scan.createdAt)}</td>
        <td><span className={scan.workflowStatus === 'duplicate' ? 'status warning' : scan.status === 'completed' ? 'status success' : 'status'}>
          {scan.isChatReply ? 'Odgovor u chatu' : scan.calculationSourceId != null ? 'Proračun iznosa' : scanStatusLabels[scan.workflowStatus ?? scan.status]}</span>
          {scan.error && <small className="scan-history-error">{scan.error}</small>}</td>
        {includesInvoices && <>
          <td>{scan.invoice?.key ? <Link to={`/fakture/${scan.invoice.key}`}>{scan.invoice.number || scan.invoice.key}</Link> : '—'}</td>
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
