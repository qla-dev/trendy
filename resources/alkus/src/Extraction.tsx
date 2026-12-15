import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Bot, Calculator, Check, ChevronDown, Coins, FileScan, FileText, LoaderCircle, Package, Percent, Rocket, Truck, UploadCloud, X } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { api, ApiError, postApi, postWithProgress, uploadApi } from './api';
import type { ChatMessage } from './Chat';
import { enterContent, exitContent, prefersReducedMotion } from './contentTransition';
import { canCalculateAmounts, checkGross, checkInvoice, checkLine, invoiceCheckLabel, InvoiceCheck, InvoiceTotalChecks } from './InvoiceChecks';
import { InvoiceOriginalPanel } from './InvoiceOriginalPanel';
import { InvoiceArticlePicker } from './InvoiceArticlePicker';
import { ScanChatSidebar } from './ScanChatSidebar';
import { DateField, DecimalField } from './LocalizedFields';
import { decimalPattern, displayDecimal, displayMoney, formatNumber } from './format';
import { loadOptimizationProfiles, useOptimizationProfiles } from './optimizationProfiles';
import { InvoiceProcessing, type ScanPhase } from './InvoiceProcessing';
import { InvoiceScanPreview } from './InvoiceScanPreview';
import type { ScanSummary } from './ScanHistory';
import { DropdownSkeleton, ExportButton, FilterPopover, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { TokenIcon } from './TokenIcon';
import { SupplierPickerModal } from './SupplierPicker';
import { CenteredFormDialog } from './StockAdjustment';
import { invoiceLineFields as lineFields, invoiceLineHeadings } from './invoiceLines';
import './extraction.css';

type DraftLine = {
  code: string | null; name: string | null; pantheonCode?: string | null; unit: string | null; quantity: number | null;
  unitPrice: number | null; discountPct: number | null; vatPct: number | null; lineNet?: number | null; page: number | null;
  rowNo?: number | null; lineGross?: number | null; lineNetCalculated?: boolean; lineGrossCalculated?: boolean;
};
type Draft = {
  supplier: string | null; reference: string | null; date: string | null; dueDate?: string | null; currency: string | null;
  net: number | null; vat: number | null; total: number | null;
  additionalDiscountPct?: number | null; additionalDiscountAmount?: number | null;
  lines: DraftLine[]; issues: { message: string; page: number | null; line: number | null }[];
};
type Transfer = { key: string; number: string; supplier?: string; reference?: string; duplicate?: boolean };
type TransferOption = { type: string; label: string; key: string; number: string; receiver: string };
type ArticleCheck = { missing: number[]; missingCount: number; codes: (string | null)[]; articleCreationEnabled: boolean };
type ScanResult = { scan: ScanSummary; draft: Draft | null; optimization?: string | null; requestedOptimization?: string | null; expenseTransferEnabled?: boolean; transfer?: Transfer | null; duplicate?: Transfer | null; matchedSupplier?: string | null };
export type Review = { id: string; scan: ScanSummary; original: Draft; draft: Draft; checked: boolean; optimization?: string | null; requestedOptimization?: string | null; expenseTransferEnabled?: boolean; transfer?: Transfer | null; duplicate?: Transfer | null; articleCreationEnabled?: boolean; missingArticles?: number[]; missingArticleCount?: number; pantheonArticleCodes?: (string | null)[]; editingOriginal?: boolean };

const headerFields = {
  supplier: 'Dobavljač', reference: 'Broj fakture', date: 'Datum fakture', dueDate: 'Dospijeće valute', currency: 'Valuta',
  net: 'Osnovica', vat: 'PDV', total: 'Za plaćanje',
} as const;
const discountFields = {
  additionalDiscountPct: 'Dodatni rabat (%)', additionalDiscountAmount: 'Dodatni rabat',
} as const;
type DraftDiscount = Pick<Draft, keyof typeof discountFields>;
const contextFields = { ...headerFields, ...discountFields };
const numeric = new Set(['net', 'vat', 'total', 'quantity', 'unitPrice', 'discountPct', 'vatPct', 'lineNet', 'lineGross']);
// Money columns shown with at least two decimals, keeping the invoice's own precision.
const money = new Set(['unitPrice', 'lineNet', 'lineGross']);
// Popular currencies offered in the Valuta dropdown; the current value is kept even if unlisted.
const POPULAR_CURRENCIES = ['KM', 'BAM', 'EUR', 'USD', 'HRK', 'RSD', 'CHF', 'GBP'];
function currencyOptions(current: string): string[] {
  const value = current.trim();
  return value && !POPULAR_CURRENCIES.includes(value) ? [value, ...POPULAR_CURRENCIES] : POPULAR_CURRENCIES;
}

function InvoiceCurrencyBadge({ value, locked, onChange }: {
  value: string; locked: boolean; onChange: (value: string) => void;
}) {
  const [anchor, setAnchor] = useState<HTMLButtonElement>();
  const id = 'invoice-currency-options';

  return <>
    <button type="button" className="status invoice-discount-badge" aria-label={`Valuta: ${value || 'nije odabrana'}`}
      aria-haspopup="dialog" aria-expanded={Boolean(anchor)} aria-controls={anchor ? id : undefined} disabled={locked}
      onClick={(event) => setAnchor(anchor ? undefined : event.currentTarget)}>
      <Coins size={14} aria-hidden="true" />Valuta · {value || '—'}<ChevronDown size={13} aria-hidden="true" />
    </button>
    {anchor && <FilterPopover anchor={anchor} id={id} icon={Coins} title="Valuta" onClose={() => setAnchor(undefined)}>
      <div className="filter-options" role="group" aria-label="Valuta">
        {currencyOptions(value).map((code, index) => <button key={code} type="button"
          aria-pressed={code === value} data-filter-focus={code === value || (value === '' && index === 0) ? '' : undefined}
          onClick={() => { onChange(code); setAnchor(undefined); anchor.focus({ preventScroll: true }); }}>
          <Coins size={16} aria-hidden="true" /><span>{code}</span>{code === value && <Check size={16} aria-hidden="true" />}
        </button>)}
      </div>
    </FilterPopover>}
  </>;
}
const maxUploadSize = 10 * 1024 * 1024;
const allowedMimeTypes = new Set(['application/pdf', 'image/jpeg', 'image/png']);
const workflowSteps = [
  { title: 'Dodaj izvornu fakturu', description: 'PDF ili slika.' },
  { title: 'Pripremi AI nacrt', description: 'Očitaj fakturu.' },
  { title: 'Provjeri uz original', description: 'Provjeri iznose.' },
  { title: 'Upis novih artikala', description: 'Dopuni u provjeri.' },
  { title: 'Prijenos u Pantheon', description: 'Prijenos nije aktivan.' },
];
const formatFileSize = (size: number) => size >= 1024 * 1024
  ? `${formatNumber(size / (1024 * 1024), 0, 1)} MB`
  : `${Math.ceil(size / 1024)} KB`;
const brief = (value: string | number | null | undefined) => typeof value === 'string' ? value.slice(0, 90) : value ?? null;

function reviewFrom({ scan, draft, optimization, requestedOptimization, expenseTransferEnabled, transfer, duplicate, matchedSupplier }: ScanResult & { draft: Draft }): Review {
  return { id: String(scan.id), scan, original: draft,
    draft: { ...draft, supplier: duplicate?.supplier ?? matchedSupplier ?? draft.supplier, reference: duplicate?.reference ?? draft.reference },
    checked: Boolean(transfer), optimization, requestedOptimization, expenseTransferEnabled, transfer, duplicate };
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

function AmountHelpButton({ className, calculating, disabled, onClick }: {
  className: string; calculating: boolean; disabled: boolean; onClick: () => void;
}) {
  return <button type="button" className={`button secondary ${className}`} disabled={disabled} onClick={onClick}>
    <Calculator size={16} aria-hidden="true" />{calculating ? 'Računam iznose…' : 'AI pomoć · 2 tokena'}
  </button>;
}

function InvoiceDiscountBadge({ draft, locked, onApply }: {
  draft: Draft; locked: boolean; onApply: (discount: DraftDiscount) => void;
}) {
  const [anchor, setAnchor] = useState<HTMLButtonElement>();
  const [error, setError] = useState('');
  const { additionalDiscountPct: pct, additionalDiscountAmount: amount, currency } = draft;
  const values = [
    pct != null ? formatNumber(pct, 0, 6) + '%' : null,
    amount != null ? formatNumber(amount) + (currency ? ' ' + currency : '') : null,
  ].filter(Boolean).join(' · ');
  const id = 'invoice-discount-detail';

  function apply(discount: DraftDiscount) {
    if (locked) return;
    if ((discount.additionalDiscountPct ?? null) !== (pct ?? null)
      || (discount.additionalDiscountAmount ?? null) !== (amount ?? null)) onApply(discount);
    setAnchor(undefined);
    anchor?.focus({ preventScroll: true });
  }

  return <>
    <button type="button" className="status invoice-discount-badge" aria-haspopup="dialog"
      aria-expanded={Boolean(anchor)} aria-controls={anchor ? id : undefined}
      onClick={(event) => {
        setError('');
        setAnchor(anchor ? undefined : event.currentTarget);
      }}>
      <Percent size={14} aria-hidden="true" />
      {values ? `Rabat · ${values}` : 'Rabat'}
      <ChevronDown size={13} aria-hidden="true" />
    </button>
    {anchor && <FilterPopover anchor={anchor} id={id} icon={Percent} title="Dodatni rabat"
      onClose={() => setAnchor(undefined)}
      onClear={locked ? undefined : () => apply({ additionalDiscountPct: null, additionalDiscountAmount: null })}>
      <form className="filter-detail filter-detail-range invoice-discount-form" onSubmit={(event) => {
        event.preventDefault();
        const fields = new FormData(event.currentTarget);
        const read = (name: keyof DraftDiscount) => {
          const value = String(fields.get(name) ?? '').replace(',', '.');
          return value === '' ? null : Number(value);
        };
        const additionalDiscountPct = read('additionalDiscountPct');
        const additionalDiscountAmount = read('additionalDiscountAmount');
        if (additionalDiscountPct != null && (additionalDiscountPct < 0 || additionalDiscountPct > 100)) {
          setError('Postotak rabata mora biti između 0 i 100%.');
        } else if (additionalDiscountAmount != null && (additionalDiscountAmount < 0 || additionalDiscountAmount > 999999999999)) {
          setError('Iznos rabata mora biti između 0 i 999.999.999.999.');
        } else {
          apply({ additionalDiscountPct, additionalDiscountAmount });
        }
      }} onInput={() => setError('')}>
        <label>Postotak (%)
          <input name="additionalDiscountPct" inputMode="decimal" pattern={decimalPattern}
            defaultValue={displayDecimal(pct)} readOnly={locked} data-filter-focus="" />
        </label>
        <label>{currency ? `Iznos (${currency})` : 'Iznos'}
          <input name="additionalDiscountAmount" inputMode="decimal" pattern={decimalPattern}
            defaultValue={displayDecimal(amount)} readOnly={locked} />
        </label>
        {error && <p className="notice" role="alert">{error}</p>}
        {!locked && <button className="button primary" type="submit">Primijeni</button>}
      </form>
    </FilterPopover>}
  </>;
}

function draftContext(active: Review) {
  const changes = {
    header: Object.keys(contextFields).flatMap((field) => {
      const key = field as keyof typeof contextFields;
      return (active.original[key] ?? null) === (active.draft[key] ?? null) ? []
        : [{ field: contextFields[key], before: brief(active.original[key]), after: brief(active.draft[key]) }];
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
    selected: {
      scanId: active.scan.id, fileName: brief(active.scan.sourceName),
      reference: brief(active.draft.reference), supplier: brief(active.draft.supplier),
      date: active.draft.date, currency: active.draft.currency,
      additionalDiscountPct: active.draft.additionalDiscountPct, additionalDiscountAmount: active.draft.additionalDiscountAmount,
      net: active.draft.net, vat: active.draft.vat, total: active.draft.total,
      status: active.transfer ? 'Prenesen u Pantheon' : active.duplicate ? 'Već postoji' : active.checked ? 'Provjeren, čeka prijenos' : 'Čeka provjeru',
      lineCount: active.draft.lines.length, missingArticleCount: active.missingArticleCount ?? null,
      missingArticles: active.missingArticles?.slice(0, 8).map((index) => ({
        line: index + 1, name: brief(active.draft.lines[index]?.name ?? null),
      })),
      issues: active.draft.issues.slice(0, 12).map((issue) => ({ ...issue, message: issue.message.slice(0, 175) })),
      changes: { header: changes.header, lines: changes.lines.slice(0, 10).map((line) => ({ ...line, fields: line.fields.slice(0, 4) })) },
      truncated: active.draft.issues.length > 12 || changes.lines.length > 10 || changes.lines.some((line) => line.fields.length > 4),
    },
  });
}

export default function Extraction({ token, reviews, activeId, actionSlot, onSelect, onChange, onSessionExpired, onScanCompleted, onChatMessages }: {
  token: string; reviews: Review[]; activeId: string | null;
  onSelect: (id: string) => void; onChange: (review: Review) => void; onSessionExpired: () => void;
  onScanCompleted: () => void;
  onChatMessages: (id: string, messages: ChatMessage[]) => void;
  actionSlot: HTMLDivElement | null;
}) {
  const [pending, setPending] = useState(false);
  const [scanPhase, setScanPhase] = useState<ScanPhase>('uploading');
  const [uploadProgress, setUploadProgress] = useState(0);
  const [newInvoiceTransition, setNewInvoiceTransition] = useState<'exit' | 'enter'>();
  const [sidebarMode, setSidebarMode] = useState<{ scanId: number; mode: 'document' | 'note' } | null>(null);
  const [scanChat, setScanChat] = useState<{ id: string; label: string; question: string }>();
  const [directoryPicker, setDirectoryPicker] = useState<{ reviewId: string; field: 'supplier' }
    | { reviewId: string; field: 'article'; index: number }>();
  const [error, setError] = useState('');
  const [calculating, setCalculating] = useState(false);
  const [calculationError, setCalculationError] = useState('');
  const [transferring, setTransferring] = useState(false);
  const [transferWritten, setTransferWritten] = useState(0);
  const [transferDialogId, setTransferDialogId] = useState<string>();
  const [transferPreview, setTransferPreview] = useState<{ options?: TransferOption[]; error?: string }>();
  const [documentType, setDocumentType] = useState('1000');
  const [checkingArticles, setCheckingArticles] = useState(false);
  const [articleProgress, setArticleProgress] = useState<{ written: number; total: number }>();
  const [articleError, setArticleError] = useState<{ id: string; message: string }>();
  const [transferError, setTransferError] = useState<{ id: string; message: string }>();
  const [file, setFile] = useState<File>();
  const [noteEdit, setNoteEdit] = useState<{ id: string; text: string }>();
  const [noteSaving, setNoteSaving] = useState(false);
  const [noteError, setNoteError] = useState('');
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
  const loadingReview = restoring && !pending;
  const showIntake = pending || (!loadingReview && !active);
  const review = loadingReview || showIntake ? undefined : active;
  const previewDate = transferDialogId && transferDialogId === review?.id ? review.draft.date : undefined;
  const transferOption = transferPreview?.options?.find((option) => option.type === documentType);
  const openScanChat = scanChat?.id === review?.id ? scanChat : undefined;
  const openDirectory = directoryPicker?.reviewId === review?.id ? directoryPicker : undefined;
  const documentOpen = review?.scan.id === sidebarMode?.scanId && sidebarMode?.mode === 'document';
  const noteOpen = review?.scan.id === sidebarMode?.scanId && sidebarMode?.mode === 'note';
  const lines = review?.draft.lines.map((line, index) => ({ line, index })).filter(({ line, index }) =>
    [line.code, line.name, line.unit, line.page, index + 1].some((value) => String(value ?? '').toLocaleLowerCase().includes(search.toLocaleLowerCase()))) ?? [];
  const headings = invoiceLineHeadings;
  const reviewedDraft = review?.draft;
  const transferReady = review?.expenseTransferEnabled && review.checked && reviewedDraft?.date
    && ['KM', 'BAM'].includes(reviewedDraft.currency ?? '')
    && reviewedDraft.net !== null && reviewedDraft.vat !== null
    && reviewedDraft.lines.every((line) => line.name?.trim() && [0, 17].includes(line.vatPct ?? -1));
  const draftLocked = calculating || checkingArticles || transferring || Boolean(review?.transfer);
  const totals = reviewedDraft && checkInvoice(reviewedDraft.lines, reviewedDraft.net, reviewedDraft.vat, reviewedDraft.total,
    { pct: reviewedDraft.additionalDiscountPct, amount: reviewedDraft.additionalDiscountAmount });
  const canConfirm = Boolean(reviewedDraft?.reference?.trim() && reviewedDraft.supplier?.trim() && reviewedDraft.currency?.trim()
    && reviewedDraft.total !== null && reviewedDraft.lines.length
    && reviewedDraft.lines.every((line) => (line.name?.trim() || line.code?.trim()) && line.quantity !== null && line.unitPrice !== null));
  const picker = useRef<HTMLInputElement>(null);
  const content = useRef<HTMLDivElement>(null);
  const completedScan = useRef<string | null>(null);
  const documentButton = useRef<HTMLButtonElement>(null);
  const noteButton = useRef<HTMLButtonElement>(null);
  const scanChatButton = useRef<HTMLButtonElement>(null);
  const requestId = useRef('');
  const uploadLocked = pending;
  const hasMissingArticles = Boolean(review?.missingArticles?.length);
  const currentStep = pending
    ? ({ uploading: 1, reading: 2, checking: 3 } as const)[scanPhase]
    : review?.transfer ? 6 : review?.editingOriginal ? 3 : review?.checked || review?.duplicate ? 5
      : review?.missingArticles !== undefined ? 4 : review || restoring ? 3 : 1;
  const editingLines = currentStep === 3;
  const noteText = noteEdit && noteEdit.id === review?.id ? noteEdit.text : (review?.scan.note ?? '');
  // Deceuninck-style documents often omit the per-line VAT rate; offer a one-click fill while editing.
  const vatMissing = Boolean(editingLines && reviewedDraft?.lines.length
    && reviewedDraft.lines.some((line) => ![0, 17].includes(line.vatPct ?? -1)));
  // When a document-level discount is set but the subtotal no longer matches, it was likely already in the lines.
  const discountSuspect = Boolean(!review?.transfer && totals && totals.net.state === 'mismatch'
    && (reviewedDraft?.additionalDiscountAmount != null || reviewedDraft?.additionalDiscountPct != null));
  const progressMessage = pending
    ? { uploading: 'Šaljem fakturu…', reading: 'Očitavam fakturu…', checking: 'Pripremam nacrt…' }[scanPhase]
    : restoring ? 'Učitavam nacrt…' : '';

  function selectOptimization(id: string) {
    const next = new URLSearchParams(params);
    if (id) next.set('optimizacija', id);
    else next.delete('optimizacija');
    setParams(next, { replace: true });
    optimizationAnchor?.focus({ preventScroll: true });
    setOptimizationAnchor(undefined);
  }

  useEffect(() => {
    if (!showIntake || pending) setOptimizationAnchor(undefined);
  }, [showIntake, pending]);

  useEffect(() => {
    if (!transferDialogId || !previewDate) return;
    const request = new AbortController();
    api<{ options: TransferOption[] }>(`scans/${transferDialogId}/transfer-preview?date=${encodeURIComponent(previewDate)}`, { signal: request.signal })
      .then(({ options }) => {
        if (request.signal.aborted) return;
        setTransferPreview({ options });
        setDocumentType(options.find(({ type }) => type === '1000')?.type ?? options[0]?.type ?? '');
      }).catch((failure) => {
        if (request.signal.aborted) return;
        if (failure instanceof ApiError && failure.status === 401) onSessionExpired();
        else setTransferPreview({ error: failure instanceof ApiError ? failure.message : 'Sljedeći Pantheon broj trenutno nije dostupan.' });
      });
    return () => request.abort();
  }, [transferDialogId, previewDate, onSessionExpired]);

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

  useLayoutEffect(() => {
    if (!review?.id || review.id !== completedScan.current) return;
    completedScan.current = null;
    if (!content.current || prefersReducedMotion()) return;
    const animation = enterContent(content.current);
    return () => animation.cancel();
  }, [review?.id]);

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
  const activeRequest = useRef<AbortController | null>(null);
  useEffect(() => () => activeRequest.current?.abort(), []);

  function pickFile(files: FileList | null) {
    if (activeRequest.current || !files?.length) return;
    const next = files[0];
    setFile(undefined);
    if (files.length > 1) setError('Odaberi jednu fakturu po obradi.');
    else if (!allowedMimeTypes.has(next.type) && !/\.(pdf|jpe?g|png)$/i.test(next.name)) setError('Odaberi PDF, JPG ili PNG.');
    else if (next.size === 0) setError('Dokument je prazan.');
    else if (next.size > maxUploadSize) setError('Dokument je veći od 10 MB.');
    else {
      setFile(next);
      requestId.current = crypto.randomUUID();
      void extract(next);
    }
    if (picker.current) picker.current.value = '';
  }

  async function extract(invoice: File) {
    if (activeRequest.current) return;
    const request = new AbortController();
    activeRequest.current = request;
    setPending(true);
    setScanPhase('uploading');
    setUploadProgress(0);
    setSearch('');
    if (content.current) content.current.scrollTop = 0;
    setError('');
    const upload = new FormData();
    upload.append('invoice', invoice);
    if (requestId.current) upload.append('requestId', requestId.current);
    try {
      let selectedOptimization = optimization;
      if (waitingForOptimization) {
        const profiles = await loadOptimizationProfiles().catch(() => undefined);
        if (profiles && Object.hasOwn(profiles, requested)) selectedOptimization = requested;
      }
      if (request.signal.aborted) return;
      if (selectedOptimization) upload.append('optimization', selectedOptimization);
      const result = await uploadApi<ScanResult & { draft: Draft }>('ai/extract', token, upload, request.signal, {
        onProgress: setUploadProgress,
        onUploaded: () => setScanPhase('reading'),
      });
      setScanPhase('checking');
      await new Promise<void>((resolve) => window.setTimeout(resolve, 240));
      if (request.signal.aborted) return;
      const review = reviewFrom(result);
      completedScan.current = review.id;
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
      activeRequest.current = null;
      if (!request.signal.aborted) setPending(false);
    }
  }

  function edit(active: Review, key: keyof typeof headerFields, value: string) {
    const parsed = value === '' ? null : numeric.has(key) ? Number(value) : value;
    setTransferError(undefined);
    const duplicate = (key === 'supplier' || key === 'reference') && active.draft[key] !== parsed ? undefined : active.duplicate;
    onChange({ ...active, checked: false, duplicate, draft: { ...active.draft, [key]: parsed } });
  }

  function editLine(active: Review, index: number, key: keyof typeof lineFields, value: string) {
    const parsed = value === '' ? null : numeric.has(key) ? Number(value) : value;
    const lines = active.draft.lines.map((line, row) => row === index ? {
      ...line, [key]: parsed,
      ...(key === 'name' ? { pantheonCode: null } : {}),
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
    const wasNote = sidebarMode?.mode === 'note';
    setSidebarMode(null);
    (wasNote ? noteButton.current : documentButton.current)?.focus({ preventScroll: true });
  }

  function closeScanChat() {
    setScanChat(undefined);
    scanChatButton.current?.focus({ preventScroll: true });
  }

  function askAboutScan(review: Review) {
    if (openScanChat) {
      closeScanChat();
      return;
    }
    const reference = review.draft.reference?.trim();
    const label = reference ? `Faktura ${reference}` : review.scan.sourceName;
    const subject = reference ? `fakture ${reference}` : `dokumenta „${review.scan.sourceName}“`;
    setScanChat({ id: review.id, label, question: `Možeš li mi ukratko objasniti rezultat skeniranja ${subject} i reći šta trebam provjeriti?` });
  }

  async function checkArticles(review: Review, advance: boolean) {
    const create = advance && Boolean(review.missingArticles?.length);
    setArticleError(undefined);
    setArticleProgress(undefined);
    setCheckingArticles(true);
    try {
      const path = `scans/${review.scan.id}/articles`;
      const articles = review.draft.lines.map(({ name, pantheonCode, unit, vatPct }) => ({ name, pantheonCode, unit, vatPct }));
      const { missing, missingCount, codes, articleCreationEnabled } = create
        ? await postWithProgress<ArticleCheck>(path, token, { create: true, lines: articles }, 'catalog', setArticleProgress)
        : await postApi<ArticleCheck>(path, token, { lines: articles, advance });
      if (missing.length) setSearch('');
      onChange({ ...review, articleCreationEnabled, missingArticles: missing, missingArticleCount: missingCount,
        pantheonArticleCodes: codes, editingOriginal: false, checked: advance && missing.length === 0 });
    } catch (failure) {
      if (failure instanceof ApiError && [401, 419].includes(failure.status)) onSessionExpired();
      else setArticleError({ id: review.id, message: failure instanceof ApiError ? failure.message
        : create ? 'Upis artikala nije potvrđen. Ponovi provjeru.' : 'Provjera artikala nije uspjela.' });
    } finally {
      setCheckingArticles(false);
      setArticleProgress(undefined);
    }
  }

  function selectArticle(review: Review, index: number, article: { id: string; name: string }) {
    const lines = review.draft.lines.map((line, row) => row === index ? {
      ...line, name: article.name, pantheonCode: article.id || null,
    } : line);
    const updated = { ...review, checked: false, draft: { ...review.draft, lines } };
    onChange(updated);
    if (currentStep === 4) void checkArticles(updated, false);
  }

  async function saveNote(review: Review, draft?: string) {
    const current = draft ?? (noteEdit?.id === review.id ? noteEdit.text : (review.scan.note ?? ''));
    const value = current.trim() === '' ? null : current.trim();
    if (value === (review.scan.note ?? null)) {
      setNoteEdit(undefined);
      return;
    }
    setNoteSaving(true);
    setNoteError('');
    try {
      const { note } = await postApi<{ note: string | null }>(`scans/${review.scan.id}/note`, token, { note: value });
      onChange({ ...review, scan: { ...review.scan, note } });
      setNoteEdit(undefined);
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else setNoteError(error instanceof ApiError ? error.message : 'Napomenu nije moguće sačuvati.');
    } finally {
      setNoteSaving(false);
    }
  }

  async function confirmReview(review: Review) {
    await checkArticles(review, false);
  }

  function setAllVat(review: Review, rate: number) {
    setTransferError(undefined);
    onChange({ ...review, checked: false, draft: { ...review.draft, lines: review.draft.lines.map((line) => ({ ...line, vatPct: rate })) } });
  }

  async function transferExpense(review: Review, option: TransferOption) {
    if (transferring) return;
    setTransferDialogId(undefined);
    setTransferError(undefined);
    setTransferWritten(0);
    setTransferring(true);
    try {
      const transfer = await postWithProgress<Transfer>(
        `scans/${review.scan.id}/transfer-expense`, token,
        { draft: { ...review.draft, documentType: option.type, expectedKey: option.key } }, 'transfer',
        ({ written }) => setTransferWritten(written),
      );
      const draft = { ...review.draft, supplier: transfer.supplier ?? review.draft.supplier };
      onChange(transfer.duplicate ? { ...review, draft, duplicate: transfer } : { ...review, draft, transfer, duplicate: undefined });
    } catch (failure) {
      if (failure instanceof ApiError && [401, 419].includes(failure.status)) onSessionExpired();
      else setTransferError({ id: review.id, message: failure instanceof Error ? failure.message : 'Prijenos nije uspio.' });
    } finally {
      setTransferring(false);
    }
  }

  return (
    <div className={`workspace-page extraction-page${showIntake ? '' : ' has-results'}`}>
      <ScreenHeader icon={FileScan} title="AI obrada faktura"
        description={review ? <ScanMetrics scan={review.scan} /> : 'Pregled i provjera AI nacrta'}>
        <HeaderSearch label="Pretraži stavke nacrta…" value={search} onSearch={setSearch} />
        <ExportButton disabled={!lines.length} title="Stavke AI nacrta" filename="alkus-stavke-nacrta"
          getData={() => ({ columns: headings,
            rows: lines.map(({ line, index }) => [line.rowNo ?? index + 1, ...Object.keys(lineFields).map((key) => line[key as keyof typeof lineFields] ?? null), line.page,
              invoiceCheckLabel(checkLine(line).state), invoiceCheckLabel(checkGross(line).state)]),
          })} />
        <button ref={documentButton} type="button" className="button secondary" disabled={!review?.scan.hasSource}
          aria-expanded={documentOpen} aria-controls={documentOpen ? 'invoice-original-panel' : undefined}
          onClick={() => { if (documentOpen) closeDocument(); else if (review) setSidebarMode({ scanId: review.scan.id, mode: 'document' }); }}>
          <FileText size={16} aria-hidden="true" /> Originalni dokument
        </button>
        <button ref={noteButton} type="button" className="button secondary" disabled={!review}
          aria-expanded={noteOpen} aria-controls={noteOpen ? 'invoice-original-panel' : undefined}
          onClick={() => { if (noteOpen) closeDocument(); else if (review) { setNoteError(''); setSidebarMode({ scanId: review.scan.id, mode: 'note' }); } }}>
          <FileText size={16} aria-hidden="true" /> Napomena
        </button>
      </ScreenHeader>
      {actionSlot && createPortal(<button type="button" className="button primary topbar-action"
        aria-label="Nova faktura" title="Nova faktura" disabled={pending || loadingReview || newInvoiceTransition === 'exit' || calculating} onClick={() => {
          if (showIntake) {
            picker.current?.click();
            return;
          }
          setSidebarMode(null);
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
      {review && vatMissing && <div className="notice invoice-hint" role="status">
        <span>Neke stavke nemaju prepoznatu stopu PDV-a. Postavi je na sve stavke:</span>
        <span className="invoice-hint-actions">
          <button type="button" className="button secondary" disabled={draftLocked} onClick={() => setAllVat(review, 17)}>PDV 17% na sve</button>
          <button type="button" className="button secondary" disabled={draftLocked} onClick={() => setAllVat(review, 0)}>PDV 0% na sve</button>
        </span>
      </div>}
      {review && discountSuspect && <div className="notice invoice-hint" role="status">
        <span>Osnovica se ne slaže dok je postavljen dodatni rabat. Ako je taj rabat već uključen u iznose stavki, ukloni ga.</span>
        <button type="button" className="button secondary" disabled={draftLocked} onClick={() => {
          setTransferError(undefined);
          onChange({ ...review, checked: false, draft: { ...review.draft, additionalDiscountPct: null, additionalDiscountAmount: null } });
        }}>Ukloni dodatni rabat</button>
      </div>}
      {showIntake && <section className="panel extraction-intake" aria-label="Priprema fakture">
        <div className="upload-panel">
          <input ref={picker} id="invoice-upload" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
            hidden disabled={uploadLocked} onChange={(event) => pickFile(event.target.files)} />
          {pending && file && <InvoiceScanPreview file={file} />}
          {!pending && <div className="invoice-dropzone-frame"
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
          </div>}
          {file && <div className="invoice-file-row">
            <FileText size={21} aria-hidden="true" />
            <div><strong title={file.name}>{file.name}</strong><span className="muted">{formatFileSize(file.size)}</span></div>
            {!pending && <button className="icon-button" type="button" title="Ukloni datoteku" aria-label="Ukloni datoteku"
              onClick={() => { setFile(undefined); setError(''); }}><X size={17} /></button>}
          </div>}
          {pending && <InvoiceProcessing phase={scanPhase} uploadProgress={uploadProgress} />}
          {error && <p className="notice" role="alert">{error}</p>}
          {file && error && !pending && <button className="button secondary invoice-retry" type="button" onClick={() => void extract(file)}>
            Ponovi obradu
          </button>}
        </div>
      </section>}
      {loadingReview && <section className="panel review-panel invoice-review-loading" aria-busy="true">
          <h2>AI nacrt</h2>
          <div className="draft-fields" aria-hidden="true">
            {Object.entries(headerFields).filter(([key]) => key !== 'currency').map(([key, label]) => <div key={key} className="draft-field-skeleton">
              <span>{label}</span><span className="skeleton-cell" />
            </div>)}
          </div>
      </section>}
      {review && <section className="panel review-panel">
            <div className="section-heading">
              <h2>AI nacrt</h2>
              <div className="invoice-draft-badges">
                <InvoiceCurrencyBadge value={(review.draft.currency ?? '').trim()} locked={draftLocked}
                  onChange={(value) => edit(review, 'currency', value)} />
                <InvoiceDiscountBadge key={review.id} draft={review.draft} locked={draftLocked} onApply={(discount) => {
                  setTransferError(undefined);
                  onChange({ ...review, checked: false, draft: { ...review.draft, ...discount } });
                }} />
                <span className={review.checked ? 'status success' : 'status'}>{review.checked ? 'Provjeren' : 'Za provjeru'}</span>
              </div>
            </div>
            <div className="draft-fields">
              {Object.entries(headerFields).map(([field, label]) => {
                const key = field as keyof typeof headerFields;
                if (key === 'currency') return null;
                const value = review.draft[key];
                const update = (next: string) => edit(review, key, next);
                if (key === 'supplier') return <div key={key} className="draft-supplier-field">
                  <label htmlFor="draft-supplier">{label}</label>
                  <div className="invoice-picker-field">
                    <input id="draft-supplier" maxLength={350} value={review.draft.supplier ?? ''} disabled={draftLocked}
                      onChange={(event) => update(event.target.value)} />
                    <button type="button" className="invoice-picker-trigger" aria-label="Odaberi dobavljača"
                      title="Odaberi dobavljača" aria-haspopup="dialog" aria-expanded={openDirectory?.field === 'supplier'}
                      disabled={draftLocked} onClick={() => setDirectoryPicker({ reviewId: review.id, field: 'supplier' })}>
                      <Truck size={16} aria-hidden="true" /><ChevronDown size={14} aria-hidden="true" />
                    </button>
                  </div>
                </div>;
                return <label key={key}>{label}
                  {key === 'date' || key === 'dueDate' ? <DateField label={label} value={(value as string | null) ?? ''} onChange={update} disabled={draftLocked} />
                    : numeric.has(key) ? <DecimalField value={(value ?? null) as number | null} onChange={update} disabled={draftLocked} />
                    : <input maxLength={350} value={value ?? ''} disabled={draftLocked} onChange={(event) => update(event.target.value)} />}
                </label>;
              })}
            </div>

      </section>}
      {(review || loadingReview) && <>
        <InvoiceTotalChecks totals={totals} loading={loadingReview} />
        {calculationError && <p className="notice" role="alert">{calculationError}</p>}
        <RecordTable title="Stavke AI nacrta" headings={headings} className="extract-table" loading={loadingReview}
          empty={!lines.length ? search ? 'Nema stavki koje odgovaraju pretrazi.' : 'Nacrt nema stavki.' : undefined}>
          {review && lines.map(({ line, index }) => <tr key={index}>
            <th scope="row">{line.rowNo ?? index + 1}</th>
            {Object.entries(lineFields).map(([field, label]) => {
              const key = field as keyof typeof lineFields;
              const value = line[key];
              const missingArticleField = review.missingArticles?.includes(index) && (key === 'code' || key === 'name');
              const missingClass = missingArticleField ? 'missing-article-field' : '';
              const inputLabel = `${label}, stavka ${index + 1}`;
              const update = (next: string) => editLine(review, index, key, next);
              const saved = review.original.lines[index];
              if (editingLines && key === 'lineGross' && line.lineGross == null) {
                const canHelp = saved?.lineGross == null && saved?.vatPct != null && saved.vatPct >= 0 && canCalculateAmounts(saved);
                return <td key={key}>
                  {canHelp ? <AmountHelpButton className="invoice-amount-help" calculating={calculating} disabled={draftLocked}
                    onClick={() => void calculateAmounts(review)} /> : <span className="invoice-line-value">—</span>}
                </td>;
              }
              const pantheonCode = key === 'code' ? review.pantheonArticleCodes?.[index] : null;
              const text = pantheonCode || (typeof value === 'number'
                ? (money.has(key) ? displayMoney(value) : displayDecimal(value)) : value?.trim() || '—');
              const tooltip = pantheonCode && value && value !== pantheonCode ? 'Šifra fakture: ' + value : text;
              const cellContent = !editingLines ? <span className={'invoice-line-value ' + missingClass} title={tooltip}>{text}</span>
                : numeric.has(key) ? <DecimalField aria-label={inputLabel} value={line[key] as number | null | undefined} onChange={update} disabled={draftLocked} />
                  : <input aria-label={inputLabel} className={missingClass}
                    maxLength={350} value={line[key] ?? ''} disabled={draftLocked} onChange={(event) => update(event.target.value)} />;
              return <td key={key}>{key === 'name' && missingArticleField && !review.transfer
                ? <div className="invoice-picker-field">{cellContent}
                  <button type="button" className="invoice-picker-trigger" aria-label={`Odaberi artikal, stavka ${index + 1}`}
                    title="Odaberi artikal" aria-haspopup="dialog"
                    aria-expanded={openDirectory?.field === 'article' && openDirectory.index === index}
                    disabled={draftLocked} onClick={() => setDirectoryPicker({ reviewId: review.id, field: 'article', index })}>
                    <Package size={16} aria-hidden="true" /><ChevronDown size={14} aria-hidden="true" />
                  </button>
                </div> : cellContent}</td>;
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
            const showMissingCount = step === 4 && current;
            const subtitle = busy ? progressMessage : step === 5 && review?.duplicate
              ? `Već postoji · ${review.duplicate.number || review.duplicate.key}` : step === 5 && review?.expenseTransferEnabled
              ? review.transfer?.number || review.transfer?.key || (review.checked && !transferReady
                ? 'Provjeri datum, valutu KM/BAM, iznose i PDV.' : 'Testni prijenos.')
              : step === 4 && review?.missingArticles?.length === 0 ? 'Svi artikli postoje.' : description;
            return <li key={title} aria-current={current ? 'step' : undefined} className={step < currentStep ? 'is-complete' : undefined}>
              <span className="invoice-step-number" aria-hidden="true">{step}</span>
              <div className={showMissingCount ? 'invoice-step-with-count' : undefined}>
                <strong>{title}</strong><p title={subtitle}>{step === 5 && review?.transfer
                  ? <Link to={'/fakture/' + review.transfer.key}>{subtitle}</Link> : subtitle}</p>
                {showMissingCount && <span className="invoice-missing-count" title="Nedostajući artikli">
                  <span className="visually-hidden">Nedostaje artikala: </span>{review?.missingArticleCount ?? 0}
                </span>}
              </div>
              {step < currentStep && <Check className="invoice-step-check" size={17} aria-label="Završeno" />}
              {busy && <LoaderCircle size={17} className="invoice-processing-icon invoice-step-active" aria-hidden="true" />}
              {review && !review.transfer && (step === 3 || step === 4) &&
                <button type="button" className="invoice-step-navigation" aria-label={title}
                  disabled={draftLocked || (step === 4 && !review.draft.lines.length)}
                  onClick={() => {
                    if (current) return;
                    if (step === 3) onChange({ ...review, editingOriginal: true, checked: false });
                    else void checkArticles(review, false);
                  }} />}
            </li>;
          })}
        </ol>
        <span className="visually-hidden" role="status">{!pending && progressMessage}</span>
        {review && ((review.requestedOptimization && !review.optimization) || !canConfirm) && <div className="invoice-review-actions">
          {review.requestedOptimization && !review.optimization && <p className="notice">
            Očitani dobavljač se ne podudara s odabranom optimizacijom. Pregledaj dobavljača i stavke uz original.
          </p>}
          {!canConfirm && <p className="muted">Za završetak provjere popunite dobavljača, broj, valutu, iznos za plaćanje i osnovne podatke stavki.</p>}
        </div>}
        {review?.optimization && <p className="muted invoice-workflow-optimization">Optimizacija prompta: {catalog.loading
          ? <span className="skeleton-cell" aria-hidden="true" />
          : catalog.profiles?.[review.optimization]?.supplier ?? review.optimization}</p>}
        </div>
        {review && <footer className="invoice-review-buttons">
          {articleError?.id === review.id && <p className="notice" role="alert">{articleError.message}</p>}
          {transferError?.id === review.id && <p role="alert">{transferError.message}</p>}
          <button ref={scanChatButton} type="button" className="button secondary" aria-haspopup="dialog"
            aria-expanded={Boolean(openScanChat)} aria-controls={openScanChat ? 'scan-chat-sidebar' : undefined}
            onClick={() => askAboutScan(review)}><Bot size={17} aria-hidden="true" />Pitaj LaraAI</button>
          {currentStep === 3 && <button className="button primary" type="button" disabled={!review.draft.lines.length || draftLocked}
            onClick={() => void confirmReview(review)}>{checkingArticles ? 'Provjera artikala…' : 'Potvrdi provjeru'}</button>}
          {currentStep === 4 && hasMissingArticles && !review.articleCreationEnabled &&
            <p className="muted">Upis artikala je dostupan samo u Alkus testnoj bazi.</p>}
          {currentStep === 4 && <button className="button primary" type="button"
            disabled={draftLocked || (hasMissingArticles && !review.articleCreationEnabled)}
            aria-busy={checkingArticles || undefined} onClick={() => void checkArticles(review, true)}>
            {hasMissingArticles && checkingArticles && <LoaderCircle size={16} className="invoice-processing-icon" aria-hidden="true" />}
            {hasMissingArticles ? checkingArticles
              ? `Upis artikala${articleProgress ? ` ${articleProgress.written}/${articleProgress.total}` : '…'}` : 'Upiši artikle'
              : checkingArticles ? 'Provjera artikala…' : 'Sljedeći korak'}
          </button>}
          {review.transfer ? <Link className="button primary" to={`/fakture/${review.transfer.key}`}>
            <FileText size={17} aria-hidden="true" />Otvori fakturu
          </Link> : review.duplicate ? <Link className="button secondary duplicate-invoice-button" to={`/fakture/${review.duplicate.key}`}
            title="Otvori postojeću fakturu">
            <FileText size={17} aria-hidden="true" />Već postoji
          </Link> : review.checked && <button type="button" className="button primary" disabled={!canConfirm || !transferReady || draftLocked}
            aria-busy={transferring || undefined} aria-haspopup="dialog" onClick={() => {
              setTransferPreview(undefined);
              setTransferDialogId(review.id);
            }}>
            {transferring && <LoaderCircle size={16} className="invoice-processing-icon" aria-hidden="true" />}
            {transferring ? `Prijenos ${transferWritten}/${review.draft.lines.length}` : 'Prijenos u Pantheon bazu'}
          </button>}
        </footer>}
      </aside>
      </div>
      {review && previewDate && <CenteredFormDialog title="Prijenos u Pantheon" icon={FileText}
        onClose={() => setTransferDialogId(undefined)} onSubmit={(event) => {
          event.preventDefault();
          if (transferOption && canConfirm && transferReady && !draftLocked) void transferExpense(review, transferOption);
        }}>
        {transferPreview?.error ? <p className="notice" role="alert">{transferPreview.error}</p>
          : !transferPreview ? <p role="status">Učitavanje Pantheon brojeva…</p>
            : transferPreview.options?.length ? <>
              <label htmlFor="transfer-document-type">Tip dokumenta</label>
              <select id="transfer-document-type" value={documentType} onChange={(event) => setDocumentType(event.target.value)}>
                {transferPreview.options.map((option) => <option key={option.type} value={option.type}>{option.type} · {option.label}</option>)}
              </select>
              {transferOption && <>
                <p aria-live="polite">Želiš li prenijeti fakturu u testni Pantheon kao <strong>{transferOption.number}</strong>?</p>
                <dl className="stock-adjustment-details">
                  <div><dt>Broj fakture dobavljača</dt><dd>{review.draft.reference}</dd></div>
                  <div><dt>Primalac</dt><dd>{transferOption.receiver}</dd></div>
                </dl>
              </>}
            </> : <p className="notice" role="alert">Nema konfigurisanih tipova ulaznih faktura.</p>}
        <footer className="stock-adjustment-actions">
          <button type="button" className="button secondary" data-dialog-dismiss>Odustani</button>
          <button type="submit" className="button primary" disabled={!transferOption || !canConfirm || !transferReady || draftLocked}>Potvrdi prijenos</button>
        </footer>
      </CenteredFormDialog>}
      {review && openDirectory?.field === 'supplier' && <SupplierPickerModal allowManual token={token}
        value={{ id: '', name: review.draft.supplier ?? '' }} onSelect={(supplier) => edit(review, 'supplier', supplier.name)}
        onSessionExpired={onSessionExpired} onClose={() => setDirectoryPicker(undefined)} />}
      {review && openDirectory?.field === 'article' && <InvoiceArticlePicker token={token}
        name={review.draft.lines[openDirectory.index]?.name ?? ''}
        selectedId={review.draft.lines[openDirectory.index]?.pantheonCode ?? undefined}
        onSelect={(item) => selectArticle(review, openDirectory.index, item)}
        onSessionExpired={onSessionExpired} onClose={() => setDirectoryPicker(undefined)} />}
      {review && (documentOpen || noteOpen) && <InvoiceOriginalPanel key={`${review.scan.id}-${sidebarMode?.mode}`}
        scan={review.scan} mode={sidebarMode?.mode} note={noteText} notePending={noteSaving} noteError={noteError}
        onSaveNote={(value) => void saveNote(review, value)} onClose={closeDocument} />}
      {openScanChat && review && <ScanChatSidebar key={review.id} token={token} scanLabel={openScanChat.label} question={openScanChat.question}
        context={draftContext(review)} onClose={closeScanChat} onMessages={onChatMessages}
        onSessionExpired={onSessionExpired} onReplyCompleted={onScanCompleted} />}
    </div>
  );
}
