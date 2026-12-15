import { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useParams, useSearchParams } from 'react-router-dom';
import { ArrowDown, ArrowUp, ArrowUpDown, FileScan, ReceiptText, SlidersHorizontal } from 'lucide-react';
import { api, ApiError, postApi, invoiceNumber, type InvoiceDetail, type InvoiceDocumentLine, type InvoicePage } from './api';
import { formatDate, formatNumber, invoiceStatusLabel } from './format';
import './order-dashboard.css';

import InvoiceFilters from './InvoiceFilters';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { fetchExport } from './tableExport';
import { collectRows, InfiniteTail, useInfinitePages } from './InfiniteList';
import { useDisplayedContent } from './contentTransition';
import { checkGross, checkInvoice, checkLine, invoiceCheckLabel, InvoiceCheck, InvoiceTotalChecks, parseInvoiceAmount } from './InvoiceChecks';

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
  const activeSort = params.get('sort') ?? 'date';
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
    key: 'Pantheon ključ', date: 'Datum unosa', supplier: 'Dobavljač', reference: 'Referenca',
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
  const listHeadings = [...headings.slice(0, 5), 'Porijeklo', ...headings.slice(5)];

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
              <RecordTable title="Ulazne fakture" headings={listHeadings} className="invoice-table" loading={result.initialLoading}
                empty={invoices.length ? undefined : result.error ? <ErrorNotice error={result.error} onSessionExpired={onSessionExpired} />
                  : 'Nema dokumenata za odabrane kriterije.'}>
                {invoices.map((invoice) => {
                  const key = invoice.acKey.trim();
                  return (
                    <tr key={key} className="invoice-link-row">
                      <th scope="row"><Link className="invoice-row-link" to={`/fakture/${key}`} state={{ listSearch: location.search }}>{invoiceNumber(invoice)}</Link></th>
                      <td>{formatDate(invoice.adTimeIns)}</td>
                      <td>{display(invoice.acIssuer)}</td>
                      <td>{display(invoice.acDoc1)}</td>
                      <td><span className="status">{data?.types[invoice.acDocType.trim()]}</span></td>
                      <td>{invoice.origin ?? 'Pantheon'}</td>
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

const detailColumns = [
  ['anNo', 'R.br.', 'quantity'], ['acIdent', 'Šifra', 'text'], ['acName', 'Naziv artikla', 'text'], ['acNote', 'Opis stavke', 'text'],
  ['anQty', 'Količina', 'quantity'], ['acUM', 'JM', 'text'], ['anQtyConverted', 'Preračunata količina', 'quantity'],
  ['acUMConverted', 'Preračunata JM', 'text'], ['anPrice', 'Jed. cijena', 'money'], ['anRebate', 'Rabat %', 'percent'],
  ['anPVOCDiscount', 'Iznos rabata', 'money'], ['anPVOCValue', 'Iznos prije rabata', 'money'],
  ['anVATIn', 'PDV %', 'percent'], ['acVATCodeTR', 'PDV šifra', 'text'], ['anPVOCVATBase', 'Iznos bez PDV-a', 'money'],
  ['anPVOCIncVAT', 'Iznos PDV-a', 'money'], ['anPVOCForPay', 'Iznos s PDV-om', 'money'],
] as const;

function lineValue(line: InvoiceDocumentLine, [field, , kind]: (typeof detailColumns)[number]) {
  const value = field === 'anVATIn' ? line.anVATIn ?? line.anVAT
    : field === 'acVATCodeTR' ? line.acVATCodeTR?.trim() || line.acVATCode : line[field];
  return kind === 'text' ? String(value ?? '').trim() || null : parseInvoiceAmount(value);
}

function formatLineValue(value: number | string | null, kind: (typeof detailColumns)[number][2], currency: string) {
  if (value === null) return '—';
  if (typeof value === 'string') return value;
  if (kind === 'money') return [formatNumber(value, 2, 6), currency].filter(Boolean).join(' ');
  if (kind === 'percent') return `${formatNumber(value, 0, 4)}%`;
  return formatNumber(value, 0, 6);
}

function pantheonLineAmounts(line: InvoiceDocumentLine) {
  return {
    quantity: parseInvoiceAmount(line.anQty), unitPrice: parseInvoiceAmount(line.anPrice),
    discountPct: parseInvoiceAmount(line.anRebate), vatPct: parseInvoiceAmount(line.anVATIn ?? line.anVAT),
    lineNet: parseInvoiceAmount(line.anPVOCVATBase), lineGross: parseInvoiceAmount(line.anPVOCForPay),
  };
}

function pantheonAdditionalDiscount(lines: InvoiceDocumentLine[]) {
  const pct = parseInvoiceAmount(lines[0]?.anRebate2);
  if (!pct || !lines.every((line) => parseInvoiceAmount(line.anRebate2) === pct)) return null;

  let subtotal = 0;
  let discounted = 0;
  for (const line of lines) {
    const base = parseInvoiceAmount(line.anPVOCValue);
    const net = parseInvoiceAmount(line.anPVOCVATBase);
    if (base === null || net === null) return { pct, amount: null };
    const firstRebate = parseInvoiceAmount(line.anRebate1) ?? 0;
    subtotal += Math.round((base - Math.round(base * firstRebate) / 100) * 100) / 100;
    discounted += net;
  }
  const hasThirdRebate = lines.some((line) => Boolean(parseInvoiceAmount(line.anRebate3)));
  return { pct, amount: hasThirdRebate ? Math.round(subtotal * pct) / 100 : Math.round((subtotal - discounted) * 100) / 100 };
}

export function InvoiceDocument({ onSessionExpired, token }: { onSessionExpired: () => void; token: string }) {
  const { key } = useParams();
  const { state } = useLocation();
  const result = useInvoiceData<InvoiceDetail>(`invoices/${encodeURIComponent(key ?? '')}`);
  const document = result?.data?.document;
  const invoice = document?.invoice;
  const [search, setSearch] = useState('');
  const [statusOverride, setStatusOverride] = useState<string>();
  const [statusPending, setStatusPending] = useState(false);
  const [statusError, setStatusError] = useState('');
  const currentStatus = statusOverride ?? invoice?.acVerifyStatus?.trim() ?? '';
  useEffect(() => { setStatusOverride(undefined); setStatusError(''); }, [key]);

  async function toggleStatus() {
    if (!invoice || statusPending) return;
    const next = currentStatus === 'P' ? 'N' : 'P';
    setStatusPending(true);
    setStatusError('');
    try {
      const updated = await postApi<{ status: string }>(`invoices/${encodeURIComponent(key ?? '')}/status`, token, { status: next });
      setStatusOverride(updated.status);
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else setStatusError(error instanceof ApiError ? error.message : 'Status nije moguće promijeniti.');
    } finally {
      setStatusPending(false);
    }
  }
  const lines = document?.lines.filter((line) => detailColumns.some((column) =>
    String(lineValue(line, column) ?? '').toLocaleLowerCase().includes(search.trim().toLocaleLowerCase()))) ?? [];
  const headings = detailColumns.map(([, label]): string => label).concat(['Provjera bez PDV-a', 'Provjera s PDV-om', 'Veza s narudžbom']);
  const currency = invoice?.acCurrency?.trim() ?? '';
  const discount = document && pantheonAdditionalDiscount(document.lines);
  const verification = invoice && document && checkInvoice(document.lines.map(pantheonLineAmounts),
    parseInvoiceAmount(invoice.anCurrValue), parseInvoiceAmount(invoice.anVATIn), parseInvoiceAmount(invoice.anForPay));
  const orderLinks = (line: InvoiceDocumentLine) => (document?.links[line.anQId] ?? []).map((link) =>
    `${link.acLnkKey.trim()} / ${link.anLnkNo} · ${formatNumber(link.anQty, 0, 6)}`);
  const summary = [
    ['Dobavljač', invoice && display(invoice.acIssuer)],
    ['Referenca', invoice && display(invoice.acDoc1)],
    ['Datum unosa u Pantheon', invoice && formatDate(invoice.adTimeIns)],
    ['Datum dokumenta', invoice && formatDate(invoice.adDate)],
    ['Dospijeće valute', invoice && formatDate(invoice.adDateDue)],
    ['Status', invoice && invoiceStatusLabel(currentStatus)],
    ...(discount ? [
      ['Dodatni rabat (%)', formatLineValue(discount.pct, 'percent', currency)],
      ['Dodatni rabat', formatLineValue(discount.amount, 'money', currency)],
    ] : []),
    ['Osnovica', invoice && formatLineValue(parseInvoiceAmount(invoice.anCurrValue), 'money', currency)],
    ['Ulazni PDV', invoice && formatLineValue(parseInvoiceAmount(invoice.anVATIn), 'money', currency)],
    ['Za plaćanje', invoice && formatLineValue(parseInvoiceAmount(invoice.anForPay), 'money', currency)],
  ];
  return (
    <section className="workspace-page">
      <ScreenHeader icon={ReceiptText} title={invoice ? invoiceNumber(invoice) : key ?? 'Faktura'} description={invoice ? result?.data?.types[invoice.acDocType.trim()] : undefined}>
        <HeaderSearch label="Pretraži stavke…" value={search} onSearch={setSearch} />
        <Link className="button secondary" to={'/fakture' + (state?.listSearch ?? '')}>
          <ReceiptText size={17} aria-hidden="true" />Ulazne fakture
        </Link>
        {document?.scanId != null && <Link className="button secondary" to={`/obrada?scan=${document.scanId}`} target="_blank" rel="noopener">
          <FileScan size={17} aria-hidden="true" />Orderflow sken
        </Link>}
        {invoice && document?.statusChangeEnabled && <button type="button" className="button secondary" disabled={statusPending}
          aria-busy={statusPending || undefined} title="Promijeni status potvrde u Pantheonu" onClick={toggleStatus}>
          {statusPending ? 'Mijenjam…' : currentStatus === 'P' ? 'Označi kao nepotvrđen' : 'Označi kao potvrđen'}
        </button>}
        <ExportButton disabled={!lines.length} title="Stavke dokumenta" filename={`alkus-${key}-stavke`}
          getData={() => ({ columns: headings,
            rows: lines.map((line) => {
              const amounts = pantheonLineAmounts(line);
              return [...detailColumns.map((column) => lineValue(line, column)), invoiceCheckLabel(checkLine(amounts).state),
                invoiceCheckLabel(checkGross(amounts).state), orderLinks(line).join('\n') || null];
            }),
          })} />
      </ScreenHeader>
        {(!result || invoice) && (
            <dl className="summary panel invoice-panel" aria-busy={!result}>
              {summary.map(([label, value]) => <div key={label}><dt>{label}</dt>
                <dd>{value ?? <span className="skeleton-cell" aria-hidden="true" />}</dd>
              </div>)}
            </dl>
        )}
        {statusError && <p className="notice" role="alert">{statusError}</p>}
        {document?.note && <div className="panel invoice-note-display">
          <h3>Napomena</h3>
          <p>{document.note}</p>
        </div>}
        <InvoiceTotalChecks totals={verification} loading={!result} recordedLabel="Pantheon" />
              <RecordTable title="Stavke dokumenta" headings={headings} className="invoice-table" loading={!result}
                empty={result?.error ? <ErrorNotice error={result.error} onSessionExpired={onSessionExpired} />
                  : !lines.length ? search ? 'Nema stavki koje odgovaraju pretrazi.' : 'Dokument nema stavki.' : undefined}>
                {lines.map((line) => {
                  const links = orderLinks(line);
                  const amounts = pantheonLineAmounts(line);
                  return (
                    <tr key={line.anQId}>
                      {detailColumns.map((column) => {
                        const [field, , kind] = column;
                        const value = formatLineValue(lineValue(line, column), kind, currency);
                        return field === 'acIdent' ? <th key={field} scope="row">{value}</th>
                          : <td key={field} className={field === 'acNote' ? 'invoice-line-note' : kind === 'text' ? undefined : 'number'}>{value}</td>;
                      })}
                      <td><InvoiceCheck check={checkLine(amounts)} calculation="Proračun" recordedLabel="Pantheon" /></td>
                      <td><InvoiceCheck check={checkGross(amounts)} calculation="Proračun" recordedLabel="Pantheon" /></td>
                      <td>{links.length ? links.map((link, index) => <div key={index}>{link}</div>) : '—'}</td>
                    </tr>
                  );
                })}
              </RecordTable>
    </section>
  );
}
