import { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useParams, useSearchParams } from 'react-router-dom';
import { ArrowDown, ArrowUp, ArrowUpDown, BadgeCheck, ChevronDown, FileScan, FileText, ReceiptText, SlidersHorizontal } from 'lucide-react';
import { api, ApiError, postApi, invoiceNumber, type InvoiceDetail, type InvoiceDocumentLine, type InvoicePage } from './api';
import { formatDate, formatNumber, invoiceStatusClass, invoiceStatusLabel } from './format';
import './order-dashboard.css';

import InvoiceFilters from './InvoiceFilters';
import { ExportButton, FilterPopover, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { fetchExport } from './tableExport';
import { collectRows, InfiniteTail, useInfinitePages } from './InfiniteList';
import { useDisplayedContent } from './contentTransition';
import { checkGross, checkInvoice, checkLine, invoiceCheckLabel, InvoiceCheck, InvoiceTotalChecks, parseInvoiceAmount } from './InvoiceChecks';
import { InvoiceOriginalPanel } from './InvoiceOriginalPanel';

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
                      <td><span className={`status ${invoiceStatusClass(invoice.acVerifyStatus)}`}>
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
  const statusButton = useRef<HTMLButtonElement>(null);
  const [statusAnchor, setStatusAnchor] = useState<HTMLButtonElement>();
  const [statusSelection, setStatusSelection] = useState<{ key: string | undefined; value: string | null }>();
  const [statusPending, setStatusPending] = useState(false);
  const [statusError, setStatusError] = useState('');
  const [panelMode, setPanelMode] = useState<'document' | 'note' | null>(null);
  const [noteSelection, setNoteSelection] = useState<{ key: string; note: string | null }>();
  const [notePending, setNotePending] = useState(false);
  const [noteError, setNoteError] = useState('');
  const currentStatus = statusSelection && statusSelection.key === key ? statusSelection.value ?? '' : invoice?.acVerifyStatus?.trim() ?? '';
  useEffect(() => { setStatusSelection(undefined); setStatusAnchor(undefined); setStatusError(''); }, [key]);
  useEffect(() => { setPanelMode(null); setNoteSelection(undefined); setNoteError(''); }, [key]);
  const currentNote = noteSelection && noteSelection.key === key ? noteSelection.note ?? '' : document?.note ?? '';

  async function saveNote(value: string) {
    if (!invoice || notePending) return;
    setNotePending(true);
    setNoteError('');
    try {
      const path = document?.scanId != null
        ? `scans/${document.scanId}/note` : `invoices/${encodeURIComponent(key ?? '')}/note`;
      const updated = await postApi<{ note: string | null }>(path, token, { note: value.trim() || null });
      setNoteSelection({ key: key ?? '', note: updated.note });
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else setNoteError(error instanceof ApiError ? error.message : 'Napomenu nije moguće sačuvati.');
    } finally {
      setNotePending(false);
    }
  }

  async function changeStatus(next: string | null) {
    if (!invoice || statusPending) return;
    setStatusPending(true);
    setStatusError('');
    try {
      const updated = await postApi<{ status: string | null }>(`invoices/${encodeURIComponent(key ?? '')}/status`, token, { status: next });
      setStatusSelection({ key, value: updated.status });
      setStatusAnchor(undefined);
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
    ['Referenca', invoice && display(invoice.acDoc1)],
    ['Unos u Pantheon', invoice && formatDate(invoice.adTimeIns)],
    ['Datum dokumenta', invoice && formatDate(invoice.adDate)],
    ['Dospijeće valute', invoice && formatDate(invoice.adDateDue)],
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
      <ScreenHeader icon={ReceiptText} title={invoice ? invoiceNumber(invoice) : key ?? 'Faktura'} description={invoice ? display(invoice.acIssuer) : undefined}
        breadcrumbs={<><Link to={'/fakture' + (state?.listSearch ?? '')}>Ulazne fakture</Link><span aria-hidden="true">›</span>
          <span>{invoice ? invoiceNumber(invoice) : key ?? 'Faktura'}</span></>}>
        <HeaderSearch label="Pretraži stavke…" value={search} onSearch={setSearch} />
        <button type="button" className="button secondary" disabled={!document?.source?.hasSource}
          title={!document?.source?.hasSource ? 'Originalni dokument nije skeniran u Orderflowu.' : 'Prikaži originalni dokument'}
          onClick={() => setPanelMode('document')}><FileScan size={17} aria-hidden="true" />Originalni dokument</button>
        <button type="button" className="button secondary" disabled={!invoice} onClick={() => { setNoteError(''); setPanelMode('note'); }}>
          <FileText size={17} aria-hidden="true" />Napomena
        </button>
        <ExportButton disabled={!lines.length} title="Stavke dokumenta" filename={`alkus-${key}-stavke`}
          getData={() => ({ columns: headings,
            rows: lines.map((line) => {
              const amounts = pantheonLineAmounts(line);
              return [...detailColumns.map((column) => lineValue(line, column)), invoiceCheckLabel(checkLine(amounts).state),
                invoiceCheckLabel(checkGross(amounts).state), orderLinks(line).join('\n') || null];
            }),
          })} />
        {invoice && document?.statusChangeEnabled && <button ref={statusButton} type="button"
          className={`button status invoice-status-trigger ${invoiceStatusClass(currentStatus)}`}
          disabled={statusPending} aria-busy={statusPending || undefined} aria-haspopup="dialog"
          aria-expanded={Boolean(statusAnchor)} aria-controls={statusAnchor ? 'pantheon-status-options' : undefined}
          title="Promijeni status u Pantheonu"
          onClick={() => setStatusAnchor(statusAnchor ? undefined : statusButton.current ?? undefined)}>
          {statusPending ? 'Mijenjam…' : invoiceStatusLabel(currentStatus)}
          <ChevronDown className="invoice-status-chevron" size={15} aria-hidden="true" />
        </button>}
        {invoice && statusAnchor && <FilterPopover anchor={statusAnchor} id="pantheon-status-options" title="Status u Pantheonu"
          icon={BadgeCheck} onClose={() => setStatusAnchor(undefined)}>
          <div className="pantheon-status-options" role="group" aria-label="Status u Pantheonu">
            {([
              { value: 'P', label: 'Potvrđen' },
              { value: 'N', label: 'Nepotvrđen' },
              { value: null, label: 'Bez statusa' },
            ] as const).map((option) => <button key={option.value ?? 'empty'} type="button"
              className={`status ${invoiceStatusClass(option.value)}`}
              aria-pressed={currentStatus === (option.value ?? '')}
              data-filter-focus={currentStatus === (option.value ?? '') ? '' : undefined}
              onClick={() => void changeStatus(option.value)}>
              {option.label}
            </button>)}
          </div>
        </FilterPopover>}
      </ScreenHeader>
        {(!result || invoice) && (
            <dl className="summary panel invoice-panel" aria-busy={!result}>
              {summary.map(([label, value]) => <div key={label}><dt>{label}</dt>
                <dd>{value ?? <span className="skeleton-cell" aria-hidden="true" />}</dd>
              </div>)}
            </dl>
        )}
        {statusError && <p className="notice" role="alert">{statusError}</p>}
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
      {panelMode && <InvoiceOriginalPanel key={`${key}-${panelMode}`} scan={document?.source ?? undefined} mode={panelMode}
        note={currentNote} notePending={notePending} noteError={noteError} onSaveNote={(value) => void saveNote(value)}
        onClose={() => setPanelMode(null)} />}
    </section>
  );
}
