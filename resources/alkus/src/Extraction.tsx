import { useCallback, useEffect, useLayoutEffect, useRef, useState, type FormEvent } from 'react';
import { createPortal } from 'react-dom';
import { Bot, Calculator, Check, ChevronDown, FileScan, FileText, LoaderCircle, Rocket, UploadCloud, X } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { api, ApiError, postApi, uploadApi } from './api';
import { enterContent, exitContent, prefersReducedMotion } from './contentTransition';
import { canCalculateAmounts, checkGross, checkInvoice, checkLine, invoiceCheckLabel, InvoiceCheck } from './InvoiceChecks';
import { InvoiceOriginalPanel } from './InvoiceOriginalPanel';
import { DateField, DecimalField } from './LocalizedFields';
import { formatNumber } from './format';
import { useOptimizationProfiles } from './optimizationProfiles';
import type { ScanSummary } from './ScanHistory';
import { DropdownSkeleton, ExportButton, FilterPopover, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { TokenIcon } from './TokenIcon';
import { invoiceLineFields as lineFields, invoiceLineHeadings } from './invoiceLines';
import './extraction.css';

type DraftLine = {
  code: string | null; name: string | null; unit: string | null; quantity: number | null;
  unitPrice: number | null; discountPct: number | null; vatPct: number | null; lineNet?: number | null; page: number | null;
  lineGross?: number | null; lineNetCalculated?: boolean; lineGrossCalculated?: boolean;
};
type Draft = {
  supplier: string | null; reference: string | null; date: string | null; currency: string | null;
  net: number | null; vat: number | null; total: number | null;
  lines: DraftLine[]; issues: { message: string; page: number | null; line: number | null }[];
};
type ScanResult = { scan: ScanSummary; draft: Draft | null; optimization?: string | null; requestedOptimization?: string | null };
export type Review = { id: string; scan: ScanSummary; original: Draft; draft: Draft; checked: boolean; optimization?: string | null; requestedOptimization?: string | null };

const headerFields = {
  supplier: 'Dobavljač', reference: 'Broj fakture', date: 'Datum fakture', currency: 'Valuta',
  net: 'Osnovica', vat: 'PDV', total: 'Za plaćanje',
} as const;
const numeric = new Set(['net', 'vat', 'total', 'quantity', 'unitPrice', 'discountPct', 'vatPct', 'lineNet', 'lineGross']);
const maxUploadSize = 10 * 1024 * 1024;
const allowedMimeTypes = new Set(['application/pdf', 'image/jpeg', 'image/png']);
const workflowSteps = [
  { title: 'Dodaj izvornu fakturu', description: 'Original i AI nacrt dostupni su u historiji.' },
  { title: 'Pripremi AI nacrt', description: 'AI očitava dobavljača, iznose i stavke.' },
  { title: 'Provjeri uz original', description: 'Uporedi broj fakture, količine, PDV i ukupan iznos.' },
  { title: 'Prijenos u Pantheon', description: 'Prijenos trenutno nije aktivan.' },
];
const formatFileSize = (size: number) => size >= 1024 * 1024
  ? `${formatNumber(size / (1024 * 1024), 0, 1)} MB`
  : `${Math.ceil(size / 1024)} KB`;
const brief = (value: string | number | null) => typeof value === 'string' ? value.slice(0, 90) : value;

function reviewFrom({ scan, draft, optimization, requestedOptimization }: ScanResult & { draft: Draft }): Review {
  return { id: String(scan.id), scan, original: draft, draft, checked: false, optimization, requestedOptimization };
}

function ScanMetrics({ scan }: { scan: ScanSummary }) {
  return <span className="invoice-scan-metrics">
    <span>
      <TokenIcon />
      Tokeni <strong>{scan.billedTokens}</strong>
    </span>
    <span>Stranice <strong>{scan.pageCount}</strong></span>
  </span>;
}

function AmountHelpButton({ className, calculating, onClick }: {
  className: string; calculating: boolean; onClick: () => void;
}) {
  return <button type="button" className={`button secondary ${className}`} disabled={calculating} onClick={onClick}>
    <Calculator size={16} aria-hidden="true" />{calculating ? 'Računam iznose…' : 'AI pomoć · 2 tokena'}
  </button>;
}

export function draftContext(reviews: Review[], activeId: string | null) {
  const active = reviews.find(({ id }) => id === activeId);
  const changes = active && {
    header: Object.keys(headerFields).flatMap((field) => {
      const key = field as keyof typeof headerFields;
      return active.original[key] === active.draft[key] ? [] : [{ field: headerFields[key], before: brief(active.original[key]), after: brief(active.draft[key]) }];
    }),
    lines: active.draft.lines.flatMap((line, index) => {
      const fields = Object.keys(lineFields).flatMap((field) => {
        const key = field as keyof typeof lineFields;
        const value = active.original.lines[index][key] ?? null;
        return value === (line[key] ?? null) ? [] : [{ field: lineFields[key], before: brief(value), after: brief(line[key] ?? null) }];
      });
      return fields.length ? [{ line: index + 1, page: line.page, fields }] : [];
    }),
  };
  return JSON.stringify({
    drafts: reviews.slice(-8).map(({ draft, checked }) => ({
      reference: draft.reference?.slice(0, 120), supplier: draft.supplier?.slice(0, 120), date: draft.date,
      currency: draft.currency, total: draft.total, status: checked ? 'Provjeren, čeka prijenos' : 'Čeka provjeru',
      issueCount: draft.issues.length,
    })),
    selected: active && {
      reference: brief(active.draft.reference), supplier: brief(active.draft.supplier),
      issues: active.draft.issues.slice(0, 12).map((issue) => ({ ...issue, message: issue.message.slice(0, 175) })),
      changes: { header: changes?.header, lines: changes?.lines.slice(0, 10).map((line) => ({ ...line, fields: line.fields.slice(0, 4) })) },
      truncated: active.draft.issues.length > 12 || (changes?.lines.length ?? 0) > 10 || changes?.lines.some((line) => line.fields.length > 4),
    },
  });
}

export default function Extraction({ token, reviews, activeId, actionSlot, onSelect, onChange, onSessionExpired, onScanCompleted, onAskAboutDrafts }: {
  token: string; reviews: Review[]; activeId: string | null;
  onSelect: (id: string) => void; onChange: (review: Review) => void; onSessionExpired: () => void;
  onScanCompleted: () => void;
  onAskAboutDrafts: () => void;
  actionSlot: HTMLDivElement | null;
}) {
  const [pending, setPending] = useState(false);
  const [scanPhase, setScanPhase] = useState<'uploading' | 'reading' | 'checking'>('uploading');
  const [newInvoiceTransition, setNewInvoiceTransition] = useState<'exit' | 'enter'>();
  const [documentScanId, setDocumentScanId] = useState<number | null>(null);
  const [error, setError] = useState('');
  const [calculating, setCalculating] = useState(false);
  const [calculationError, setCalculationError] = useState('');
  const [file, setFile] = useState<File>();
  const [optimizationAnchor, setOptimizationAnchor] = useState<HTMLButtonElement>();
  const [dragging, setDragging] = useState(false);
  const [search, setSearch] = useState('');
  const [params, setParams] = useSearchParams();
  const requested = params.get('optimizacija') ?? '';
  const catalog = useOptimizationProfiles();
  const optimization = catalog.profiles && Object.hasOwn(catalog.profiles, requested) ? requested : '';
  const waitingForOptimization = Boolean(requested) && catalog.loading;
  const requestedScan = params.get('scan') ?? '';
  const cachedScan = reviews.some(({ id }) => id === requestedScan);
  const [historyError, setHistoryError] = useState<{ id: string; message: string }>();
  const active = requestedScan === activeId ? reviews.find(({ id }) => id === activeId) : undefined;
  const differentScan = /^\d+$/.test(requestedScan) && active?.id !== requestedScan;
  const restoring = differentScan && historyError?.id !== requestedScan;
  const loadingReview = pending || restoring;
  const showIntake = !loadingReview && !active;
  const review = loadingReview || showIntake ? undefined : active;
  const documentOpen = review?.scan.id === documentScanId;
  const lines = review?.draft.lines.map((line, index) => ({ line, index })).filter(({ line, index }) =>
    [line.code, line.name, line.unit, line.page, index + 1].some((value) => String(value ?? '').toLocaleLowerCase().includes(search.toLocaleLowerCase()))) ?? [];
  const headings = invoiceLineHeadings;
  const reviewedDraft = review?.draft;
  const totals = reviewedDraft && checkInvoice(reviewedDraft.lines, reviewedDraft.net, reviewedDraft.vat, reviewedDraft.total);
  const canConfirm = Boolean(reviewedDraft?.reference?.trim() && reviewedDraft.supplier?.trim() && reviewedDraft.currency?.trim()
    && reviewedDraft.total !== null && reviewedDraft.lines.length
    && reviewedDraft.lines.every((line) => (line.name?.trim() || line.code?.trim()) && line.quantity !== null && line.unitPrice !== null));
  const picker = useRef<HTMLInputElement>(null);
  const content = useRef<HTMLDivElement>(null);
  const documentButton = useRef<HTMLButtonElement>(null);
  const requestId = useRef('');
  const uploadLocked = pending;
  const currentStep = pending
    ? ({ uploading: 1, reading: 2, checking: 3 } as const)[scanPhase]
    : review?.checked ? 4 : review || restoring ? 3 : 1;
  const progressMessage = pending
    ? { uploading: 'Šaljem izvornu fakturu…', reading: 'AI očitava fakturu…', checking: 'Pripremam provjeru iznosa…' }[scanPhase]
    : restoring ? 'Učitavam sačuvani nacrt…' : '';

  function selectOptimization(id: string) {
    const next = new URLSearchParams(params);
    if (id) next.set('optimizacija', id);
    else next.delete('optimizacija');
    setParams(next, { replace: true });
    optimizationAnchor?.focus({ preventScroll: true });
    setOptimizationAnchor(undefined);
  }

  useEffect(() => {
    if (!showIntake) setOptimizationAnchor(undefined);
  }, [showIntake]);

  const openIntake = useCallback(() => {
    if (content.current) content.current.scrollTop = 0;
    const next = new URLSearchParams(params);
    next.delete('scan');
    setParams(next, { replace: true });
  }, [params, setParams]);

  useLayoutEffect(() => {
    const panel = content.current;
    if (!panel || !newInvoiceTransition) return;
    if (newInvoiceTransition === 'exit') {
      const animation = exitContent(panel);
      animation.onfinish = () => {
        openIntake();
        setNewInvoiceTransition('enter');
      };
      return () => animation.cancel();
    }
    const animation = enterContent(panel);
    animation.onfinish = () => setNewInvoiceTransition(undefined);
    return () => animation.cancel();
  }, [newInvoiceTransition, openIntake]);

  useEffect(() => {
    if (!/^\d+$/.test(requestedScan)) return;
    if (cachedScan) {
      onSelect(requestedScan);
      return;
    }
    const controller = new AbortController();
    api<ScanResult>(`scans/${requestedScan}`, { signal: controller.signal }).then((result) => {
      if (controller.signal.aborted) return;
      if (!result.draft) {
        setHistoryError({ id: requestedScan, message: 'Za ovo skeniranje nema dostupnog nacrta.' });
        return;
      }
      onChange(reviewFrom({ ...result, draft: result.draft }));
      onSelect(requestedScan);
    }).catch((error) => {
      if (controller.signal.aborted) return;
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else setHistoryError({ id: requestedScan, message: 'Spremljeni nacrt nije moguće učitati.' });
    });
    return () => controller.abort();
  }, [requestedScan, cachedScan, onChange, onSelect, onSessionExpired]);

  // A request created by the user is aborted on navigation.
  const [activeRequest, setActiveRequest] = useState<AbortController>();
  useEffect(() => () => activeRequest?.abort(), [activeRequest]);

  function pickFile(files: FileList | null) {
    if (uploadLocked || !files?.length) return;
    const next = files[0];
    if (files.length > 1) setError('Odaberi jednu fakturu po obradi.');
    else if (!allowedMimeTypes.has(next.type) && !/\.(pdf|jpe?g|png)$/i.test(next.name)) setError('Odaberi PDF, JPG ili PNG.');
    else if (next.size === 0) setError('Dokument je prazan.');
    else if (next.size > maxUploadSize) setError('Dokument je veći od 10 MB.');
    else {
      setFile(next);
      requestId.current = crypto.randomUUID();
      setError('');
    }
    if (picker.current) picker.current.value = '';
  }

  async function extract(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!file || uploadLocked || waitingForOptimization) return;
    const request = new AbortController();
    setActiveRequest(request);
    setPending(true);
    setScanPhase('uploading');
    setSearch('');
    if (content.current) content.current.scrollTop = 0;
    setError('');
    const upload = new FormData();
    upload.append('invoice', file);
    if (requestId.current) upload.append('requestId', requestId.current);
    if (optimization) upload.append('optimization', optimization);
    try {
      const result = await uploadApi<ScanResult & { draft: Draft }>('ai/extract', token, upload, request.signal,
        () => setScanPhase('reading'));
      setScanPhase('checking');
      await new Promise<void>((resolve) => window.setTimeout(resolve, 120));
      if (request.signal.aborted) return;
      const review = reviewFrom(result);
      onScanCompleted();
      onChange(review);
      onSelect(review.id);
      const next = new URLSearchParams(params);
      next.set('scan', review.id);
      setParams(next, { replace: true });
      setFile(undefined);
    } catch (error) {
      if (request.signal.aborted) return;
      if (error instanceof ApiError && error.code === 'scan_failed') requestId.current = crypto.randomUUID();
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else setError(error instanceof ApiError && error.status === 422 ? 'Odaberite ispravan PDF, JPG ili PNG do 10 MB.'
        : error instanceof ApiError && error.status < 504 ? error.message : 'Obrada dokumenta nije završena.');
    } finally {
      if (!request.signal.aborted) setPending(false);
    }
  }

  function edit(active: Review, key: keyof typeof headerFields, value: string) {
    const parsed = value === '' ? null : numeric.has(key) ? Number(value) : value;
    onChange({ ...active, checked: false, draft: { ...active.draft, [key]: parsed } });
  }

  function editLine(active: Review, index: number, key: keyof typeof lineFields, value: string) {
    const parsed = value === '' ? null : numeric.has(key) ? Number(value) : value;
    const lines = active.draft.lines.map((line, row) => row === index ? {
      ...line, [key]: parsed,
      ...(key === 'lineNet' ? { lineNetCalculated: false } : key === 'lineGross' ? { lineGrossCalculated: false } : {}),
    } : line);
    onChange({ ...active, checked: false, draft: { ...active.draft, lines } });
  }

  async function calculateAmounts(review: Review) {
    setCalculating(true);
    setCalculationError('');
    try {
      const result = await postApi<ScanResult>(`scans/${review.scan.id}/calculate-amounts`, token, {});
      if (!result.draft) return;
      const original = result.draft;
      const lines = review.draft.lines.map((line, index) => {
        const saved = original.lines[index];
        return {
          ...line,
          lineNet: line.lineNet ?? saved?.lineNet,
          lineGross: line.lineGross ?? saved?.lineGross,
          lineNetCalculated: line.lineNet == null ? saved?.lineNetCalculated : line.lineNetCalculated,
          lineGrossCalculated: line.lineGross == null ? saved?.lineGrossCalculated : line.lineGrossCalculated,
        };
      });
      onChange({ ...review, scan: result.scan, checked: false, original, draft: { ...review.draft, lines } });
      onScanCompleted();
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else setCalculationError(error instanceof ApiError ? error.message : 'Proračun iznosa nije uspio.');
    } finally {
      setCalculating(false);
    }
  }

  function closeDocument() {
    setDocumentScanId(null);
    documentButton.current?.focus({ preventScroll: true });
  }

  return (
    <div className={`workspace-page extraction-page${showIntake ? '' : ' has-results'}`}>
      <ScreenHeader icon={FileScan} title="AI obrada faktura"
        description={review ? <ScanMetrics scan={review.scan} /> : 'Pregled i provjera AI nacrta'}>
        <HeaderSearch label="Pretraži stavke nacrta…" value={search} onSearch={setSearch} />
        <ExportButton disabled={!lines.length} title="Stavke AI nacrta" filename="alkus-stavke-nacrta"
          getData={() => ({ columns: headings,
            rows: lines.map(({ line, index }) => [index + 1, ...Object.keys(lineFields).map((key) => line[key as keyof typeof lineFields] ?? null), line.page,
              invoiceCheckLabel(checkLine(line).state), invoiceCheckLabel(checkGross(line).state)]),
          })} />
        <button ref={documentButton} type="button" className="button secondary" disabled={!review?.scan.hasSource}
          aria-expanded={documentOpen} aria-controls={documentOpen ? 'invoice-original-panel' : undefined}
          onClick={() => { if (documentOpen) closeDocument(); else if (review) setDocumentScanId(review.scan.id); }}>
          <FileText size={16} aria-hidden="true" /> Originalni dokument
        </button>
      </ScreenHeader>
      {actionSlot && createPortal(<button type="button" className="button primary topbar-action"
        aria-label="Nova faktura" title="Nova faktura" disabled={loadingReview || newInvoiceTransition === 'exit' || calculating} onClick={() => {
          if (showIntake) {
            picker.current?.click();
            return;
          }
          setDocumentScanId(null);
          setError('');
          if (prefersReducedMotion()) {
            openIntake();
          } else {
            setNewInvoiceTransition('exit');
          }
        }}><FileScan size={16} aria-hidden="true" /><span>Nova faktura</span></button>, actionSlot)}
      <div className="extraction-body">
      <div className="extraction-content" ref={content} tabIndex={0} role="region" aria-label="Faktura i stavke" inert={newInvoiceTransition === 'exit'}>
      {historyError?.id === requestedScan && !pending && <p className="notice" role="status">{historyError.message}</p>}
      {showIntake && <section className="panel extraction-intake" aria-label="Priprema fakture">
        <form className="upload-panel" onSubmit={extract} aria-busy={pending}>
          <input ref={picker} id="invoice-upload" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
            hidden disabled={uploadLocked} onChange={(event) => pickFile(event.target.files)} />
          <div className="invoice-dropzone-frame"
            onDragOver={(event) => {
              event.preventDefault();
              if (!uploadLocked) {
                event.dataTransfer.dropEffect = 'copy';
                setDragging(true);
              }
            }}
            onDragLeave={() => setDragging(false)}
            onDrop={(event) => {
              event.preventDefault();
              setDragging(false);
              pickFile(event.dataTransfer.files);
            }}>
            <button className={`invoice-dropzone${dragging ? ' is-dragging' : ''}`} type="button" disabled={uploadLocked}
              aria-describedby="invoice-upload-formats" onClick={() => picker.current?.click()}>
              <span className="invoice-drop-icon"><UploadCloud size={25} aria-hidden="true" /></span>
              <span className="invoice-drop-title">{dragging ? 'Pusti fakturu ovdje' : file ? 'Zamijeni fakturu' : 'Prevuci fakturu ovdje'}</span>
              <span className="invoice-picker-label">Odaberi datoteku</span>
              <span id="invoice-upload-formats" className="muted">PDF, JPG ili PNG · do 10 MB</span>
            </button>
            <button type="button" className={`filter-pill invoice-optimization-trigger${optimization ? ' chosen' : ''}`}
              aria-haspopup="dialog" aria-expanded={!!optimizationAnchor}
              aria-controls={optimizationAnchor ? 'invoice-optimization-options' : undefined}
              onClick={(event) => setOptimizationAnchor(optimizationAnchor ? undefined : event.currentTarget)}>
              <Rocket size={16} aria-hidden="true" />
              <span>{catalog.profiles?.[optimization]?.supplier ?? 'Optimizacija prompta'}</span>
              <ChevronDown size={14} aria-hidden="true" />
            </button>
            {optimizationAnchor && <FilterPopover anchor={optimizationAnchor} id="invoice-optimization-options"
              title="Optimizacija prompta" icon={Rocket} loading={catalog.loading}
              onClose={() => setOptimizationAnchor(undefined)}>
              {catalog.loading ? <DropdownSkeleton label="Učitavanje optimizacija…" /> : <div className="filter-options">
                {[['', 'Automatski prepoznaj dobavljača'], ...Object.entries(catalog.profiles ?? {}).map(([id, profile]) => [id, profile.supplier])]
                  .map(([id, title]) => {
                    const selected = optimization === id;
                    return <button type="button" key={id} aria-pressed={selected} data-filter-focus={selected ? '' : undefined}
                      onClick={() => selectOptimization(id)}>
                      <Rocket size={16} aria-hidden="true" /><span>{title}</span>{selected && <Check size={16} aria-hidden="true" />}
                    </button>;
                  })}
                {catalog.failed && <p className="muted" role="status">Optimizacije trenutno nisu dostupne.</p>}
              </div>}
            </FilterPopover>}
          </div>
          {file && <div className="invoice-file-row">
            <FileText size={21} aria-hidden="true" />
            <div><strong title={file.name}>{file.name}</strong><span className="muted">{formatFileSize(file.size)}</span></div>
            {!pending && <button className="icon-button" type="button" title="Ukloni datoteku" aria-label="Ukloni datoteku"
              onClick={() => { setFile(undefined); setError(''); }}><X size={17} /></button>}
          </div>}
          {file && <div className="invoice-intake-actions">
            <p className="muted" role="status">Datoteka je spremna za obradu.</p>
            <button className="button primary" type="submit" disabled={uploadLocked || waitingForOptimization}>
              <FileScan size={17} aria-hidden="true" />Pripremi nacrt
            </button>
          </div>}
          {error && <p className="notice" role="alert">{error}</p>}
        </form>
      </section>}
      {loadingReview && <section className="panel review-panel invoice-review-loading" aria-busy="true">
          <h2>AI nacrt</h2>
          <div className="draft-fields" aria-hidden="true">
            {Object.entries(headerFields).map(([key, label]) => <div key={key} className="draft-field-skeleton">
              <span>{label}</span><span className="skeleton-cell" />
            </div>)}
          </div>
      </section>}
      {review && <section className="panel review-panel">
            <div className="section-heading"><h2>AI nacrt</h2><span className={review.checked ? 'status success' : 'status'}>{review.checked ? 'Provjeren' : 'Za provjeru'}</span></div>
            <div className="draft-fields">
              {Object.entries(headerFields).map(([field, label]) => {
                const key = field as keyof typeof headerFields;
                const value = review.draft[key];
                const update = (next: string) => edit(review, key, next);
                return <label key={key}>{label}
                  {key === 'date' ? <DateField label={label} value={review.draft.date ?? ''} onChange={update} disabled={calculating} />
                    : numeric.has(key) ? <DecimalField value={value as number | null} onChange={update} disabled={calculating} />
                    : <input maxLength={350} value={value ?? ''} disabled={calculating} onChange={(event) => update(event.target.value)} />}
                </label>;
              })}
            </div>
            {review.draft.issues.length > 0 && (
              <div className="notice">
                <h3>Napomene iz očitanja</h3>
                <ul>{review.draft.issues.map((item, index) => <li key={index}>
                  {item.page && `Str. ${item.page} · `}{item.line && `Stavka ${item.line} · `}{item.message}
                </li>)}</ul>
              </div>
            )}
      </section>}
      {(review || loadingReview) && <>
        {loadingReview && <div className="invoice-check-totals" aria-hidden="true">
          {['Zbir stavki i osnovica', 'Ukupno za plaćanje'].map((title) =>
            <section className="panel invoice-check-placeholder" key={title}>
              <h3>{title}</h3><span className="skeleton-cell" /><span className="skeleton-cell" />
            </section>)}
        </div>}
        {totals && <div className="invoice-check-totals">
          <section className="panel"><h3>Zbir stavki i osnovica</h3>
            <div className="invoice-check-actions">
              <InvoiceCheck check={totals.net} calculation="Zbir stavki" />
              {review?.original.lines.some(canCalculateAmounts) && <AmountHelpButton className="invoice-calculation-button"
                calculating={calculating} onClick={() => void calculateAmounts(review)} />}
            </div>
            {calculationError && <p className="notice" role="alert">{calculationError}</p>}
          </section>
          <section className="panel"><h3>Ukupno za plaćanje</h3><InvoiceCheck check={totals.total} calculation="Osnovica + PDV" /></section>
        </div>}
        <RecordTable title="Stavke AI nacrta" headings={headings} className="extract-table" loading={loadingReview}
          empty={!lines.length ? search ? 'Nema stavki koje odgovaraju pretrazi.' : 'Nacrt nema stavki.' : undefined}>
          {review && lines.map(({ line, index }) => <tr key={index}>
            <th scope="row">{index + 1}</th>
            {Object.entries(lineFields).map(([field, label]) => {
              const key = field as keyof typeof lineFields;
              const inputLabel = `${label}, stavka ${index + 1}`;
              const update = (next: string) => editLine(review, index, key, next);
              const saved = review.original.lines[index];
              if (key === 'lineGross' && line.lineGross == null) {
                const canHelp = saved?.lineGross == null && saved?.vatPct != null && saved.vatPct >= 0 && canCalculateAmounts(saved);
                return <td key={key}>
                  {canHelp ? <AmountHelpButton className="invoice-amount-help" calculating={calculating}
                    onClick={() => void calculateAmounts(review)} /> : '—'}
                </td>;
              }
              return <td key={key}>{numeric.has(key)
                ? <DecimalField aria-label={inputLabel} value={line[key] as number | null | undefined} onChange={update} disabled={calculating} />
                : <input aria-label={inputLabel} maxLength={350} value={line[key] ?? ''} disabled={calculating} onChange={(event) => update(event.target.value)} />}
              </td>;
            })}
            <td>{line.page ?? '—'}</td>
            <td><InvoiceCheck check={checkLine(line)} calculation="Proračun" derived={line.lineNetCalculated} /></td>
            <td><InvoiceCheck check={checkGross(line)} calculation="Proračun" derived={line.lineGrossCalculated} /></td>
          </tr>)}
        </RecordTable>
      </>}
      </div>
      <aside className={`panel invoice-workflow${review ? ' has-review' : ''}`} aria-labelledby="invoice-workflow-title">
        <div className="invoice-workflow-body">
        <h2 id="invoice-workflow-title">Tok obrade</h2>
        <ol>
          {workflowSteps.map(({ title, description }, index) => {
            const step = index + 1;
            const current = step === currentStep;
            const busy = current && Boolean(progressMessage);
            return <li key={title} aria-current={current ? 'step' : undefined} className={step < currentStep ? 'is-complete' : undefined}>
              <span className="invoice-step-number" aria-hidden="true">{step}</span>
              <div><strong>{title}</strong><p>{busy ? progressMessage : description}</p></div>
              {step < currentStep && <Check className="invoice-step-check" size={17} aria-label="Završeno" />}
              {busy && <LoaderCircle size={17} className="invoice-processing-icon invoice-step-active" aria-hidden="true" />}
            </li>;
          })}
        </ol>
        <span className="visually-hidden" role="status">{progressMessage}</span>
        {review && (review.optimization || review.requestedOptimization || !canConfirm) && <div className="invoice-review-actions">
          {review.optimization && <p className="muted">Optimizacija prompta: {catalog.loading
            ? <span className="skeleton-cell" aria-hidden="true" />
            : catalog.profiles?.[review.optimization]?.supplier ?? review.optimization}</p>}
          {review.requestedOptimization && !review.optimization && <p className="notice">
            Očitani dobavljač se ne podudara s odabranom optimizacijom. Pregledaj dobavljača i stavke uz original.
          </p>}
          {!canConfirm && <p className="muted">Za završetak provjere popunite dobavljača, broj, valutu, iznos za plaćanje i osnovne podatke stavki.</p>}
        </div>}
        <Link className="muted invoice-history-link" to="/historija-skeniranja">AI Usage</Link>
        </div>
        {review && <footer className="invoice-review-buttons">
          <button type="button" className="button secondary" onClick={onAskAboutDrafts}><Bot size={17} aria-hidden="true" />Pitaj LaraAI o nacrtima</button>
          <button className="button primary" type="button" disabled={review.checked || !canConfirm || calculating}
            onClick={() => onChange({ ...review, checked: true })}><Check size={17} aria-hidden="true" />Označi provjerenim</button>
        </footer>}
      </aside>
      </div>
      {documentOpen && review && <InvoiceOriginalPanel key={review.scan.id} scan={review.scan} onClose={closeDocument} />}
    </div>
  );
}
