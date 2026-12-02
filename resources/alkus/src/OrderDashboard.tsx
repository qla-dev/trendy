import { useEffect, useState } from 'react';
import { Link, useLocation, useParams, useSearchParams } from 'react-router-dom';
import { ArrowDown, ArrowUp, ArrowUpDown, FileScan, ReceiptText, SlidersHorizontal } from 'lucide-react';
import { api, ApiError, invoiceNumber, type InvoiceDetail, type InvoicePage } from './api';
import './order-dashboard.css';

import InvoiceFilters from './InvoiceFilters';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader, downloadCsv, exportRows } from './records';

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

const formatNumber = (value: number | string, min = 2, max = min) =>
  new Intl.NumberFormat('bs-BA', { minimumFractionDigits: min, maximumFractionDigits: max }).format(Number(value));
const display = (value: string | null) => value?.trim() || '—';
const formatDate = (value: string | null) => value ? value.slice(0, 10).split('-').reverse().join('.') + '.' : '—';

export default function OrderDashboard({ onSessionExpired }: { onSessionExpired: () => void }) {
  const [params, setParams] = useSearchParams();
  const [showFilters, setShowFilters] = useState(true);
  const location = useLocation();
  const result = useInvoiceData<InvoicePage>(`invoices?${params}`);
  const q = params.get('q') ?? '';
  const activeSort = params.get('sort') ?? 'date';
  const activeDir = params.get('dir') ?? 'desc';
  const exportParams = new URLSearchParams(params);
  exportParams.delete('page');

  function apply(patch: Record<string, string>) {
    const next = new URLSearchParams(params);
    next.delete('page');
    for (const [key, value] of Object.entries(patch)) {
      if (value) next.set(key, value);
      else next.delete(key);
    }
    setParams(next);
  }

  function pageUrl(page: number) {
    const next = new URLSearchParams(params);
    if (page > 1) next.set('page', String(page));
    else next.delete('page');
    return `/?${next}`;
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
        <HeaderSearch label="Pretraži fakture…" value={q} onSearch={(value) => apply({ q: value })} />
        <button className="button secondary" type="button" aria-expanded={showFilters} aria-controls={showFilters ? 'invoice-filters' : undefined}
          onClick={() => setShowFilters(!showFilters)}><SlidersHorizontal size={17} />Filteri</button>
        <ExportButton onExport={() => downloadCsv(`invoices/export?${exportParams}`, 'alkus-ulazne-fakture.csv')} />
        <Link className="button primary" to="/obrada"><FileScan size={17} />Obradi fakturu</Link>
      </ScreenHeader>
      {showFilters && <InvoiceFilters params={params} data={result?.data} apply={apply} reset={() => setParams(new URLSearchParams())} />}
              <RecordTable title="Ulazne fakture" headings={headings} className="invoice-table" loading={!result}
                empty={result?.error ? <ErrorNotice error={result.error} onSessionExpired={onSessionExpired} />
                  : !result?.data?.invoices.length ? 'Nema dokumenata za odabrane kriterije.' : undefined}>
                {result?.data?.invoices.map((invoice) => {
                  const key = invoice.acKey.trim();
                  return (
                    <tr key={key}>
                      <th scope="row"><Link to={`/fakture/${key}`} state={{ listSearch: location.search }}>{invoiceNumber(invoice)}</Link></th>
                      <td>{formatDate(invoice.adDate)}</td>
                      <td>{display(invoice.acIssuer)}</td>
                      <td>{display(invoice.acDoc1)}</td>
                      <td><span className="status">{result.data?.types[invoice.acDocType.trim()]}</span></td>
                      <td>{display(invoice.acVerifyStatus ?? null)}</td>
                      <td>{display(invoice.acCurrency)}</td>
                      <td className="number">{formatNumber(invoice.anVATIn)}</td>
                      <td className="number">{formatNumber(invoice.anForPay)}</td>
                    </tr>
                  );
                })}
              </RecordTable>
            {result?.data && (result.data.page > 1 || result.data.hasMore) && (
              <nav className="pagination" aria-label="Stranice faktura">
                {result.data.page > 1 && <Link className="button secondary" to={pageUrl(result.data.page - 1)}>Prethodna</Link>}
                <span>Stranica {result.data.page}</span>
                {result.data.hasMore && <Link className="button secondary" to={pageUrl(result.data.page + 1)}>Sljedeća</Link>}
              </nav>
            )}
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
  return (
    <section className="workspace-page">
      <ScreenHeader icon={ReceiptText} title={invoice ? invoiceNumber(invoice) : key ?? 'Faktura'} description={invoice ? result?.data?.types[invoice.acDocType.trim()] : undefined}>
        <HeaderSearch label="Pretraži stavke…" value={search} onSearch={setSearch} />
        <ExportButton disabled={!lines.length} onExport={() => exportRows(`alkus-${key}-stavke.csv`, headings,
          lines.map((line) => [Number(line.anNo), line.acIdent, line.acName, Number(line.anQty), line.acUM,
            Number(line.anPrice), Number(line.anRebate), Number(line.anVAT), line.acVATCode]))} />
        <Link className="button secondary" to={'/' + (state?.listSearch ?? '')}>Ulazne fakture</Link>
      </ScreenHeader>
        {document && invoice && (
            <dl className="summary panel invoice-panel">
              <div><dt>Dobavljač</dt><dd>{display(invoice.acIssuer)}</dd></div>
              <div><dt>Referenca</dt><dd>{display(invoice.acDoc1)}</dd></div>
              <div><dt>Datum dokumenta</dt><dd>{formatDate(invoice.adDate)}</dd></div>
              <div><dt>Ulazni PDV</dt><dd>{formatNumber(invoice.anVATIn)} {currency}</dd></div>
              <div><dt>Za plaćanje</dt><dd>{formatNumber(invoice.anForPay)} {currency}</dd></div>
            </dl>
        )}
            <h2>Stavke{document && ` (${lines.length})`}</h2>
              <RecordTable title="Stavke dokumenta" headings={['R.br.', 'Artikal', 'Količina', 'Jed. cijena', 'Rabat', 'PDV', 'Veza s narudžbom']} className="invoice-table" loading={!result}
                empty={result?.error ? <ErrorNotice error={result.error} onSessionExpired={onSessionExpired} />
                  : !lines.length ? search ? 'Nema stavki koje odgovaraju pretrazi.' : 'Dokument nema stavki.' : undefined}>
                {lines.map((line) => {
                  const orderLinks = document?.links[line.anQId];
                  return (
                    <tr key={line.anQId}>
                      <td>{line.anNo}</td>
                      <th scope="row">{display(line.acIdent)}<small>{display(line.acName)}</small></th>
                      <td className="number">{formatNumber(line.anQty, 0, 6)} {line.acUM?.trim()}</td>
                      <td className="number">{formatNumber(line.anPrice, 2, 4)} {currency}</td>
                      <td className="number">{formatNumber(line.anRebate, 0, 2)}%</td>
                      <td className="number">{formatNumber(line.anVAT, 0, 2)}% <small>{display(line.acVATCode)}</small></td>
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
