import { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useParams, useSearchParams } from 'react-router-dom';
import { ArrowDown, ArrowUp, ArrowUpDown, ReceiptText, SlidersHorizontal } from 'lucide-react';
import { api, ApiError, invoiceNumber, type InvoiceDetail, type InvoicePage } from './api';
import { formatDate, formatNumber, invoiceStatusLabel } from './format';
import './order-dashboard.css';

import InvoiceFilters from './InvoiceFilters';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { fetchExport } from './tableExport';
import { collectRows, InfiniteTail, useInfinitePages } from './InfiniteList';
import { useDisplayedContent } from './contentTransition';
import { checkPayable, InvoiceCheck } from './InvoiceChecks';

function useInvoiceData<T>(path: string) {
  const [result, setResult] = useState<{ path: string; data?: T; error?: Error }>();
  useEffect(() => {
    const controller = new AbortController();
    api<T>(path, { signal: controller.signal })
      .then((data) => setResult({ path, data }))
      .catch((error: Error) => {
        if (!controller.signal.aborted) setResult({ path, error });
      });
    return () => controller.abort();
  }, [path]);
  return result?.path === path ? result : undefined;
}

function ErrorNotice({ error, onSessionExpired }: { error: Error; onSessionExpired: () => void }) {
  useEffect(() => {
    if (error instanceof ApiError && error.status === 401) onSessionExpired();
  }, [error, onSessionExpired]);

  if (error instanceof ApiError) {
    if (error.status === 401) return null;
    if (error.status === 403) return <p role="alert" className="notice">Nemate pristup ovoj aplikaciji.</p>;
    if (error.status === 404) return <p role="alert" className="notice">Dokument nije pronađen.</p>;
    if (error.status === 422) return <p role="alert" className="notice">{error.message}</p>;
    if (error.status === 503) return <p role="alert" className="notice">Pantheon trenutno nije dostupan. Pokušajte ponovo.</p>;
  }
  return <p role="alert" className="notice">Podatke trenutno nije moguće učitati.</p>;
}

const display = (value: string | null) => value?.trim() || '—';

export default function OrderDashboard({ onSessionExpired }: { onSessionExpired: () => void }) {
  const [params, setParams] = useSearchParams();
  const [showFilters, setShowFilters] = useState(true);
  const filterPanel = useRef<HTMLDivElement>(null);
  const displayedFilters = useDisplayedContent(showFilters ? true : null, filterPanel);
  const location = useLocation();
  const q = params.get('q') ?? '';
  const activeSort = params.get('sort') ?? 'key';
  const activeDir = params.get('dir') ?? 'desc';
  const exportParams = new URLSearchParams(params);
  exportParams.delete('page');
  const result = useInfinitePages<InvoicePage>(`invoices?${exportParams}`, onSessionExpired);
  const data = result.pages[0];
  const invoices = collectRows(result.pages, (page) => page.invoices, (invoice) => invoice.acKey.trim());

  function apply(patch: Record<string, string>, replace = false) {
    const next = new URLSearchParams(params);
    next.delete('page');
    for (const [key, value] of Object.entries(patch)) {
      if (value) next.set(key, value);
      else next.delete(key);
    }
    setParams(next, { replace });
  }

  const headings = Object.entries({
    key: 'Pantheon ključ', date: 'Datum', supplier: 'Dobavljač', reference: 'Referenca',
    type: 'Tip', status: 'Status', currency: 'Valuta', vat: 'Ulazni PDV', amount: 'Za plaćanje',
  }).map(([key, label]) => {
    const direction = key === activeSort ? activeDir === 'asc' ? 'ascending' as const : 'descending' as const : undefined;
    const Icon = direction === 'ascending' ? ArrowUp : direction === 'descending' ? ArrowDown : ArrowUpDown;
    return {
      label, direction,
      content: <button type="button" className="table-sort" aria-label={`Sortiraj po: ${label}`}
        onClick={() => apply({ sort: key, dir: key === activeSort && activeDir === 'desc' ? 'asc' : 'desc' })}>{label}<Icon size={13} /></button>,
    };
  });

  return (
    <section className="workspace-page">
      <ScreenHeader icon={ReceiptText} title="Ulazne fakture" description="Nabavke i računi troškova iz Pantheona">
        <HeaderSearch label="Pretraži fakture…" value={q} onSearch={(value) => apply({ q: value }, true)} />
        <button className="button secondary" type="button" aria-expanded={showFilters} aria-controls={showFilters ? 'invoice-filters' : undefined}
          onClick={() => setShowFilters(!showFilters)}><SlidersHorizontal size={17} />Filteri</button>
        <ExportButton title="Ulazne fakture" filename="alkus-ulazne-fakture"
          getData={(signal) => fetchExport(`invoices/export?${exportParams}`, signal)} />
      </ScreenHeader>
      {displayedFilters && <div ref={filterPanel} inert={!showFilters}>
        <InvoiceFilters params={params} data={data} loading={result.initialLoading}
          apply={apply} reset={() => setParams(new URLSearchParams())} onSessionExpired={onSessionExpired} />
      </div>}
              <RecordTable title="Ulazne fakture" headings={headings} className="invoice-table" loading={result.initialLoading}
                empty={invoices.length ? undefined : result.error ? <ErrorNotice error={result.error} onSessionExpired={onSessionExpired} />
                  : 'Nema dokumenata za odabrane kriterije.'}>
                {invoices.map((invoice) => {
                  const key = invoice.acKey.trim();
                  return (
                    <tr key={key} className="invoice-link-row">
                      <th scope="row"><Link className="invoice-row-link" to={`/fakture/${key}`} state={{ listSearch: location.search }}>{invoiceNumber(invoice)}</Link></th>
                      <td>{formatDate(invoice.adDate)}</td>
                      <td>{display(invoice.acIssuer)}</td>
                      <td>{display(invoice.acDoc1)}</td>
                      <td><span className="status">{data?.types[invoice.acDocType.trim()]}</span></td>
                      <td><span className={invoice.acVerifyStatus?.trim() === 'P' ? 'status success' : 'status'}>
                        {invoiceStatusLabel(invoice.acVerifyStatus)}
                      </span></td>
                      <td>{display(invoice.acCurrency)}</td>
                      <td className="number">{formatNumber(invoice.anVATIn)}</td>
                      <td className="number">{formatNumber(invoice.anForPay)}</td>
                    </tr>
                  );
                })}
              </RecordTable>
              <InfiniteTail {...result} />
    </section>
  );
}

export function InvoiceDocument({ onSessionExpired }: { onSessionExpired: () => void }) {
  const { key } = useParams();
  const { state } = useLocation();
  const result = useInvoiceData<InvoiceDetail>(`invoices/${encodeURIComponent(key ?? '')}`);
  const document = result?.data?.document;
  const invoice = document?.invoice;
  const [search, setSearch] = useState('');
  const lines = document?.lines.filter((line) => [line.acIdent, line.acName, line.acVATCode, line.anNo]
    .some((value) => String(value ?? '').toLocaleLowerCase().includes(search.toLocaleLowerCase()))) ?? [];
  const headings = ['R.br.', 'Šifra', 'Naziv', 'Količina', 'JM', 'Jed. cijena', 'Rabat %', 'PDV %', 'PDV šifra'];
  const currency = invoice ? display(invoice.acCurrency) : '';
  const verification = invoice && document && checkPayable(invoice.anForPay, document.lines.map((line) => line.anPVOCForPay));
  const summary = [
    ['Dobavljač', invoice && display(invoice.acIssuer)],
    ['Referenca', invoice && display(invoice.acDoc1)],
    ['Datum dokumenta', invoice && formatDate(invoice.adDate)],
    ['Ulazni PDV', invoice && `${formatNumber(invoice.anVATIn)} ${currency}`],
    ['Za plaćanje', invoice && `${formatNumber(invoice.anForPay)} ${currency}`],
  ];
  return (
    <section className="workspace-page">
      <ScreenHeader icon={ReceiptText} title={invoice ? invoiceNumber(invoice) : key ?? 'Faktura'} description={invoice ? result?.data?.types[invoice.acDocType.trim()] : undefined}>
        <HeaderSearch label="Pretraži stavke…" value={search} onSearch={setSearch} />
        <Link className="button secondary" to={'/fakture' + (state?.listSearch ?? '')}>
          <ReceiptText size={17} aria-hidden="true" />Ulazne fakture
        </Link>
        <ExportButton disabled={!lines.length} title="Stavke dokumenta" filename={`alkus-${key}-stavke`}
          getData={() => ({ columns: headings,
            rows: lines.map((line) => [Number(line.anNo), line.acIdent, line.acName, Number(line.anQty), line.acUM,
              Number(line.anPrice), Number(line.anRebate), Number(line.anVAT), line.acVATCode]),
          })} />
      </ScreenHeader>
        {(!result || invoice) && (
            <dl className="summary panel invoice-panel" aria-busy={!result}>
              {summary.map(([label, value]) => <div key={label}><dt>{label}</dt>
                <dd>{value ?? <span className="skeleton-cell" aria-hidden="true" />}</dd>
              </div>)}
            </dl>
        )}
        {(!result || verification) && <section className="panel invoice-detail-verification" aria-label="Provjera iznosa" aria-busy={!result}>
          {verification ? <InvoiceCheck heading="Provjera" check={verification} recordedLabel="Za plaćanje" calculation="Zbir stavki" />
            : <>
              <h3>Provjera</h3>
              <div className="invoice-detail-check-skeleton" aria-hidden="true">
                <span className="skeleton-cell" /><span className="skeleton-cell" />
              </div>
            </>}
        </section>}
              <RecordTable title="Stavke dokumenta" headings={['R.br.', 'Artikal', 'Količina', 'Jed. cijena', 'Rabat', 'PDV', 'Veza s narudžbom']} className="invoice-table" loading={!result}
                empty={result?.error ? <ErrorNotice error={result.error} onSessionExpired={onSessionExpired} />
                  : !lines.length ? search ? 'Nema stavki koje odgovaraju pretrazi.' : 'Dokument nema stavki.' : undefined}>
                {lines.map((line) => {
                  const orderLinks = document?.links[line.anQId];
                  return (
                    <tr key={line.anQId}>
                      <td>{line.anNo}</td>
                      <th scope="row">{display(line.acIdent)}<small>{display(line.acName)}</small></th>
                      <td className="number">{line.anQty == null ? '—' : formatNumber(line.anQty, 0, 6)} {line.acUM?.trim()}</td>
                      <td className="number">{line.anPrice == null ? '—' : formatNumber(line.anPrice, 2, 4)} {currency}</td>
                      <td className="number">{line.anRebate == null ? '—' : formatNumber(line.anRebate, 0, 2)}%</td>
                      <td className="number">{line.anVAT == null ? '—' : formatNumber(line.anVAT, 0, 2)}% <small>{display(line.acVATCode)}</small></td>
                      <td>{orderLinks?.length ? orderLinks.map((link, index) => (
                        <div key={index}>{link.acLnkKey.trim()} / {link.anLnkNo} · {formatNumber(link.anQty, 0, 6)}</div>
                      )) : '—'}</td>
                    </tr>
                  );
                })}
              </RecordTable>
    </section>
  );
}
