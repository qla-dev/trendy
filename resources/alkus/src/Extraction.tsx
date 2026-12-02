import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Check, FileScan, FileText, LoaderCircle, UploadCloud, X } from 'lucide-react';
import { Link } from 'react-router-dom';
import { ApiError, postApi } from './api';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader, exportRows } from './records';
import './extraction.css';

type DraftLine = {
  code: string | null; name: string | null; unit: string | null; quantity: number | null;
  unitPrice: number | null; discountPct: number | null; vatPct: number | null; page: number | null;
};
type Draft = {
  supplier: string | null; reference: string | null; date: string | null; currency: string | null;
  net: number | null; vat: number | null; total: number | null;
  lines: DraftLine[]; issues: { message: string; page: number | null; line: number | null }[];
};
export type Review = { id: string; file: File; original: Draft; draft: Draft; checked: boolean };

const headerFields = {
  supplier: 'Dobavljač', reference: 'Broj fakture', date: 'Datum fakture', currency: 'Valuta',
  net: 'Osnovica', vat: 'PDV', total: 'Za plaćanje',
} as const;
const lineFields = {
  code: 'Šifra', name: 'Naziv artikla', quantity: 'Količina', unit: 'JM',
  unitPrice: 'Jed. cijena', discountPct: 'Rabat %', vatPct: 'PDV %',
} as const;
const numeric = new Set(['net', 'vat', 'total', 'quantity', 'unitPrice', 'discountPct', 'vatPct']);
const maxUploadSize = 10 * 1024 * 1024;
const maxDrafts = 8;
const allowedMimeTypes = new Set(['application/pdf', 'image/jpeg', 'image/png']);
const workflowSteps = [
  { title: 'Dodaj izvornu fakturu', description: 'Dokument ostaje dostupan uz nacrt tokom sesije.' },
  { title: 'Pripremi AI nacrt', description: 'Iz dokumenta se izdvajaju dobavljač, iznosi i stavke.' },
  { title: 'Provjeri uz original', description: 'Uporedi broj fakture, količine, PDV i ukupan iznos.' },
];
const formatFileSize = (size: number) => size >= 1024 * 1024
  ? `${(size / (1024 * 1024)).toLocaleString('bs-BA', { maximumFractionDigits: 1 })} MB`
  : `${Math.ceil(size / 1024)} KB`;
const brief = (value: string | number | null) => typeof value === 'string' ? value.slice(0, 90) : value;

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
        const value = active.original.lines[index][key];
        return value === line[key] ? [] : [{ field: lineFields[key], before: brief(value), after: brief(line[key]) }];
      });
      return fields.length ? [{ line: index + 1, page: line.page, fields }] : [];
    }),
  };
  return JSON.stringify({
    drafts: reviews.map(({ draft, checked }) => ({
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

export default function Extraction({ token, reviews, activeId, onSelect, onChange, onSessionExpired }: {
  token: string; reviews: Review[]; activeId: string | null;
  onSelect: (id: string) => void; onChange: (review: Review) => void; onSessionExpired: () => void;
}) {
  const [pending, setPending] = useState(false);
  const [error, setError] = useState('');
  const [file, setFile] = useState<File>();
  const [dragging, setDragging] = useState(false);
  const [search, setSearch] = useState('');
  const active = reviews.find(({ id }) => id === activeId);
  const lines = active?.draft.lines.map((line, index) => ({ line, index })).filter(({ line, index }) =>
    [line.code, line.name, line.unit, line.page, index + 1].some((value) => String(value ?? '').toLocaleLowerCase().includes(search.toLocaleLowerCase()))) ?? [];
  const headings = ['R.br.', ...Object.values(lineFields), 'Str.'];
  const reviewedDraft = active?.draft;
  const canConfirm = Boolean(reviewedDraft?.reference?.trim() && reviewedDraft.supplier?.trim() && reviewedDraft.currency?.trim()
    && reviewedDraft.total !== null && reviewedDraft.lines.length
    && reviewedDraft.lines.every((line) => (line.name?.trim() || line.code?.trim()) && line.quantity !== null && line.unitPrice !== null));
  const [preview, setPreview] = useState('');
  const picker = useRef<HTMLInputElement>(null);
  const uploadLocked = pending || reviews.length >= maxDrafts;
  const currentStep = file || pending ? 2 : active?.checked ? 4 : active ? 3 : 1;
  const reviewedCount = reviews.filter((review) => review.checked).length;

  useEffect(() => {
    if (!active?.file) return;
    const url = URL.createObjectURL(active.file);
    setPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [active?.file]);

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
      setError('');
    }
    if (picker.current) picker.current.value = '';
  }

  async function extract(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!file || uploadLocked) return;
    const request = new AbortController();
    setActiveRequest(request);
    setPending(true);
    setError('');
    const upload = new FormData();
    upload.append('invoice', file);
    try {
      const { draft } = await postApi<{ draft: Draft }>('ai/extract', token, upload, request.signal);
      const id = crypto.randomUUID();
      onChange({ id, file, original: draft, draft, checked: false });
      onSelect(id);
      setSearch('');
      setFile(undefined);
    } catch (error) {
      if (request.signal.aborted) return;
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
    const lines = active.draft.lines.map((line, row) => row === index ? { ...line, [key]: parsed } : line);
    onChange({ ...active, checked: false, draft: { ...active.draft, lines } });
  }

  return (
    <div className={`workspace-page extraction-page${active || pending ? ' has-results' : ''}`}>
      <ScreenHeader icon={FileScan} title="AI obrada faktura" description="Pregled i provjera AI nacrta">
        <HeaderSearch label="Pretraži stavke nacrta…" value={search} onSearch={setSearch} />
        <ExportButton disabled={!lines.length} onExport={() => exportRows('alkus-stavke-nacrta.csv', headings,
          lines.map(({ line, index }) => [index + 1, ...Object.keys(lineFields).map((key) => line[key as keyof typeof lineFields]), line.page]))} />
      </ScreenHeader>
      <div className="extraction-content">
      <section className="panel extraction-intake" aria-label="Priprema fakture">
        <form className="upload-panel" onSubmit={extract} aria-busy={pending}>
          <input ref={picker} id="invoice-upload" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
            hidden disabled={uploadLocked} onChange={(event) => pickFile(event.target.files)} />
          <button className={`invoice-dropzone${dragging ? ' is-dragging' : ''}`} type="button" disabled={uploadLocked}
            aria-describedby="invoice-upload-formats" onClick={() => picker.current?.click()}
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
            <span className="invoice-drop-icon"><UploadCloud size={25} aria-hidden="true" /></span>
            <span className="invoice-drop-title">{dragging ? 'Pusti fakturu ovdje' : file ? 'Zamijeni fakturu' : 'Prevuci fakturu ovdje'}</span>
            <span className="invoice-picker-label">Odaberi datoteku</span>
            <span id="invoice-upload-formats" className="muted">PDF, JPG ili PNG · do 10 MB</span>
          </button>
          {file && <div className="invoice-file-row">
            <FileText size={21} aria-hidden="true" />
            <div><strong title={file.name}>{file.name}</strong><span className="muted">{formatFileSize(file.size)}</span></div>
            {!pending && <button className="icon-button" type="button" title="Ukloni datoteku" aria-label="Ukloni datoteku"
              onClick={() => { setFile(undefined); setError(''); }}><X size={17} /></button>}
          </div>}
          <div className="invoice-intake-actions">
            <p className="muted" role="status">{pending ? 'Čitam dokument i izdvajam stavke…'
              : reviews.length >= maxDrafts ? 'U ovoj sesiji možeš otvoriti najviše osam nacrta.' : file ? 'Datoteka je spremna za obradu.' : ''}</p>
            <button className="button primary" type="submit" disabled={!file || uploadLocked}>
              {pending ? <LoaderCircle className="invoice-processing-icon" size={17} aria-hidden="true" /> : <FileScan size={17} aria-hidden="true" />}
              {pending ? 'Pripremam nacrt…' : 'Pripremi nacrt'}
            </button>
          </div>
          {error && <p className="notice" role="alert">{error}</p>}
        </form>
        <aside className="invoice-workflow" aria-label="Tok obrade i pregled sesije">
          <h2>Tok obrade</h2>
          <ol>
            {workflowSteps.map(({ title, description }, index) => {
              const step = index + 1;
              return <li key={title} aria-current={step === currentStep ? 'step' : undefined}
                className={step < currentStep ? 'is-complete' : undefined}>
                <span className="invoice-step-number" aria-hidden="true">{step}</span>
                <div><strong>{title}</strong><p>{description}</p></div>
                {step < currentStep && <Check className="invoice-step-check" size={17} aria-label="Završeno" />}
              </li>;
            })}
          </ol>
          <div className="invoice-session">
            <h3>Nacrti u ovoj sesiji</h3>
            <dl>
              <div><dt>Ukupno</dt><dd>{reviews.length}<span> / {maxDrafts}</span></dd></div>
              <div><dt>Za provjeru</dt><dd>{reviews.length - reviewedCount}</dd></div>
              <div><dt>Provjereni</dt><dd>{reviewedCount}</dd></div>
            </dl>
          </div>
        </aside>
      </section>
      {reviews.length > 0 && (
        <nav className="draft-list" aria-label="Nacrti iz ove sesije">
          {reviews.map(({ id, draft, file, checked }) => (
            <button className={`button secondary draft-tab${id === activeId ? ' selected' : ''}`} type="button" key={id} onClick={() => { setSearch(''); onSelect(id); }} aria-pressed={id === activeId}>
              {checked ? <Check size={16} /> : <FileText size={16} />}<span>{draft.reference || file.name}</span>
            </button>
          ))}
        </nav>
      )}
      {active && (
        <div className="review-grid">
          <section className="panel source-panel" aria-label="Izvorni dokument">
            <h2>Izvorni dokument</h2><p className="muted source-name">{active.file.name}</p>
            {preview && (active.file.type === 'application/pdf' || /\.pdf$/i.test(active.file.name)
              ? <iframe src={preview} title="Pregled izvornog PDF dokumenta" />
              : <img src={preview} alt="Izvorna faktura" />)}
          </section>
          <section className="panel review-panel">
            <div className="section-heading"><h2>AI nacrt</h2><span className={active.checked ? 'status success' : 'status'}>{active.checked ? 'Provjeren' : 'Za provjeru'}</span></div>
            <div className="draft-fields">
              {Object.entries(headerFields).map(([field, label]) => {
                const key = field as keyof typeof headerFields;
                return <label key={key}>{label}<input type={key === 'date' ? 'date' : numeric.has(key) ? 'number' : 'text'}
                  step={numeric.has(key) ? 'any' : undefined} maxLength={350} value={active.draft[key] ?? ''}
                  onChange={(event) => edit(active, key, event.target.value)} /></label>;
              })}
            </div>
            {active.draft.issues.length > 0 && (
              <div className="notice">
                <h3>Napomene iz očitanja</h3>
                <ul>{active.draft.issues.map((item, index) => <li key={index}>
                  {item.page && `Str. ${item.page} · `}{item.line && `Stavka ${item.line} · `}{item.message}
                </li>)}</ul>
              </div>
            )}
            <p className="muted">Nacrti i izmjene vrijede do kraja ove sesije u aplikaciji.</p>
            {!canConfirm && <p className="muted">Za završetak provjere popunite dobavljača, broj, valutu, iznos za plaćanje i osnovne podatke stavki.</p>}
            <div className="section-actions">
              <button className="button primary" type="button" disabled={active.checked || !canConfirm} onClick={() => onChange({ ...active, checked: true })}><Check size={17} />Označi provjerenim</button>
              <Link to="/chat" state={{ includeDrafts: true }} className="button secondary">Pitaj LaraAI o nacrtima</Link>
            </div>
          </section>
        </div>
      )}
      {(active || pending) && <>
        <h2>Stavke{!pending && ` (${lines.length})`}</h2>
        <RecordTable title="Stavke AI nacrta" headings={headings} className="extract-table" loading={pending}
          empty={!lines.length ? search ? 'Nema stavki koje odgovaraju pretrazi.' : 'Nacrt nema stavki.' : undefined}>
          {active && lines.map(({ line, index }) => <tr key={index}>
            <th scope="row">{index + 1}</th>
            {Object.entries(lineFields).map(([field, label]) => {
              const key = field as keyof typeof lineFields;
              return <td key={key}><input aria-label={`${label}, stavka ${index + 1}`} type={numeric.has(key) ? 'number' : 'text'}
                step={numeric.has(key) ? 'any' : undefined} maxLength={350} value={line[key] ?? ''}
                onChange={(event) => editLine(active, index, key, event.target.value)} /></td>;
            })}
            <td>{line.page ?? '—'}</td>
          </tr>)}
        </RecordTable>
      </>}
      </div>
    </div>
  );
}
