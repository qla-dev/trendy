import { useEffect, useState } from 'react';
import { Download, FileText, History } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { api, ApiError } from './api';
import { formatDateTime, formatNumber } from './format';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader, downloadCsv } from './records';

export type ScanSummary = {
  id: number; sourceName: string; sourceMime: string; hasSource: boolean; createdAt: string;
  historyAt?: string;
  status: 'processing' | 'completed' | 'failed'; error: string | null;
  pageCount: number; estimatedTokens: number; billedTokens: number; tokenPriceCents: number; costCents: number;
  calculationSourceId?: number | null;
  isChatReply?: boolean;
};

type HistoryPage = {
  scans: ScanSummary[]; page: number; hasMore: boolean; tokenPriceCents: number;
  month: string | null;
  totals: { documents: number; tokens: number; costCents: number };
};

export const scanMoney = (cents: number) => `${formatNumber(cents / 100)} KM`;
export const scanSource = (id: number) => `/alkus/api/scans/${id}/source`;
export const scanStatusLabels = { completed: 'Očitano', processing: 'U obradi', failed: 'Neuspjelo' };

export default function ScanHistory({ onSessionExpired }: { onSessionExpired: () => void }) {
  const [params, setParams] = useSearchParams();
  const q = params.get('q') ?? '';
  const month = params.get('month');
  const query = params.toString();
  const exportParams = new URLSearchParams(params);
  exportParams.delete('page');
  const [result, setResult] = useState<{ query: string; data?: HistoryPage; error?: string }>();
  const current = result?.query === query ? result : undefined;
  const data = current?.data;

  useEffect(() => {
    const controller = new AbortController();
    let refresh: number;
    let waiting = false;
    async function load() {
      try {
        const data = await api<HistoryPage>(`scans?${query}`, { signal: controller.signal });
        if (controller.signal.aborted) return;
        setResult({ query, data });
        waiting = data.scans.some(({ status }) => status === 'processing');
      } catch (error) {
        if (controller.signal.aborted) return;
        if (error instanceof ApiError && error.status === 401) {
          onSessionExpired();
          return;
        }
        if (!waiting) setResult({ query, error: 'Evidencija AI potrošnje trenutno nije dostupna.' });
      }
      if (waiting && !controller.signal.aborted) refresh = window.setTimeout(load, 4000);
    }
    void load();
    return () => { controller.abort(); window.clearTimeout(refresh); };
  }, [query, onSessionExpired]);

  function turnPage(page: number) {
    const next = new URLSearchParams(params);
    if (page > 1) next.set('page', String(page));
    else next.delete('page');
    setParams(next);
  }

  function setFilter(key: string, value: string) {
    const next = new URLSearchParams(params);
    next.delete('page');
    if (value) next.set(key, value);
    else next.delete(key);
    setParams(next);
  }

  return <section className="workspace-page">
    <ScreenHeader icon={History} title="AI Usage"
      description={data && `${data.month ? data.month.split('-').reverse().join('.') + '. · ' : ''}${data.totals.documents} dokumenata · ${data.totals.tokens} tokena · ${scanMoney(data.totals.costCents)} ukupno · ${scanMoney(data.tokenPriceCents)} po tokenu`}>
      {month && <button className="button secondary" type="button" onClick={() => setFilter('month', '')}>Svi mjeseci</button>}
      <HeaderSearch label="Pretraži aktivnosti…" value={q} onSearch={(value) => setFilter('q', value)} />
      <ExportButton disabled={!data?.scans.length}
        onExport={() => downloadCsv(`scans/export?${exportParams}`, 'alkus-ai-usage.csv')} />
    </ScreenHeader>
    <RecordTable title="AI Usage" headings={['Aktivnost / datoteka', 'Datum', 'Status', 'Stranice', 'Tokeni', 'Trošak', 'Akcije']} fixedActions
      loading={!current} empty={current?.error ? <span role="alert">{current.error}</span>
        : data && !data.scans.length ? 'Nema aktivnosti za prikaz.' : undefined}>
      {data?.scans.map((scan) => <tr key={scan.id}>
        <th scope="row">{scan.sourceName}</th>
        <td>{formatDateTime(scan.historyAt ?? scan.createdAt)}</td>
        <td><span className={scan.status === 'completed' ? 'status success' : 'status'}>
          {scan.isChatReply ? 'Odgovor u chatu' : scan.calculationSourceId != null ? 'Proračun iznosa' : scanStatusLabels[scan.status]}</span>
          {scan.error && <small className="scan-history-error">{scan.error}</small>}</td>
        <td>{scan.isChatReply || scan.calculationSourceId != null ? '—' : scan.pageCount}</td>
        <td>{scan.status === 'processing' ? `~${scan.estimatedTokens}` : scan.billedTokens}</td>
        <td>{scan.status === 'processing' ? `~${scanMoney(scan.estimatedTokens * scan.tokenPriceCents)}` : scanMoney(scan.costCents)}</td>
        <td><div className="record-row-actions">
          {!scan.isChatReply && scan.status === 'completed' && <Link className="icon-button" to={`/obrada?scan=${scan.calculationSourceId ?? scan.id}`}
            title="Otvori nacrt" aria-label="Otvori nacrt"><FileText size={16} aria-hidden="true" /></Link>}
          {scan.hasSource && <a className="icon-button" href={scanSource(scan.id)} title="Preuzmi izvorni dokument"
            aria-label="Preuzmi izvorni dokument"><Download size={16} aria-hidden="true" /></a>}
        </div></td>
      </tr>)}
    </RecordTable>
    {data && (data.page > 1 || data.hasMore) && <nav className="pagination" aria-label="Stranice AI Usage">
      {data.page > 1 && <button type="button" className="button secondary" onClick={() => turnPage(data.page - 1)}>Prethodna</button>}
      <span>Stranica {data.page}</span>
      {data.hasMore && <button type="button" className="button secondary" onClick={() => turnPage(data.page + 1)}>Sljedeća</button>}
    </nav>}
  </section>;
}
