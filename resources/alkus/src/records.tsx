import { useEffect, useLayoutEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Download, Search, type LucideIcon } from 'lucide-react';
import { ApiError } from './api';
import './records.css';

export function ScreenHeader({ icon: Icon, title, description, children }: {
  icon: LucideIcon; title: string; description?: ReactNode; children?: ReactNode;
}) {
  return <header className="record-header">
    <div className="record-title"><span className="record-icon"><Icon size={20} aria-hidden="true" /></span>
      <div><h1>{title}</h1>{description && <p>{description}</p>}</div>
    </div>
    {children && <div className="record-actions">{children}</div>}
  </header>;
}

export function HeaderSearch({ label, value, onSearch }: { label: string; value: string; onSearch: (value: string) => void }) {
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onSearch(String(new FormData(event.currentTarget).get('q') ?? '').trim());
  }
  return <form className="record-search" role="search" onSubmit={submit} key={value}>
    <input name="q" aria-label={label} placeholder={label} maxLength={80} defaultValue={value} />
    <button type="submit" className="icon-button" aria-label="Pretraži"><Search size={18} /></button>
  </form>;
}

export function ExportButton({ onExport, disabled = false }: { onExport: () => void | Promise<void>; disabled?: boolean }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  async function download() {
    setError('');
    setBusy(true);
    try { await onExport(); }
    catch (error) { setError(error instanceof ApiError ? error.message : 'Izvoz trenutno nije dostupan.'); }
    finally { setBusy(false); }
  }
  return <div className="record-export">
    <button className="button secondary" type="button" disabled={disabled || busy} onClick={download}><Download size={17} />{busy ? 'Izvoz…' : 'Izvoz CSV'}</button>
    {error && <p className="notice export-error" role="alert">{error}</p>}
  </div>;
}

export function TableFrame({ title, children }: { title: string; children: ReactNode }) {
  return <div className="data-frame" role="region" aria-label={title} tabIndex={0}>{children}</div>;
}

export function FilterPopover({ anchor, id, title, icon: Icon, onClear, onClose, children }: {
  anchor: HTMLButtonElement; id: string; title: string; icon: LucideIcon;
  onClear: () => void; onClose: () => void; children: ReactNode;
}) {
  const ref = useRef<HTMLDivElement>(null);
  useLayoutEffect(() => {
    const panel = ref.current;
    if (!panel) return;
    const gap = 10;
    function position() {
      if (!panel) return;
      const rect = anchor.getBoundingClientRect();
      const width = panel.offsetWidth;
      const below = window.innerHeight - rect.bottom - gap * 2;
      const above = rect.top - gap * 2;
      const placeAbove = panel.scrollHeight > below && above > below;
      const available = Math.max(0, placeAbove ? above : below);
      panel.style.maxHeight = `${available}px`;
      panel.style.left = `${Math.max(gap, Math.min(rect.left, document.documentElement.clientWidth - width - gap))}px`;
      panel.style.top = `${placeAbove ? rect.top - gap - panel.offsetHeight : rect.bottom + gap}px`;
    }
    const observer = new ResizeObserver(position);
    observer.observe(panel);
    window.addEventListener('resize', position);
    window.addEventListener('scroll', position, true);
    position();
    panel.querySelector<HTMLElement>('[data-filter-focus]')?.focus({ preventScroll: true });
    return () => {
      observer.disconnect();
      window.removeEventListener('resize', position);
      window.removeEventListener('scroll', position, true);
    };
  }, [anchor]);
  useEffect(() => {
    function dismiss(event: PointerEvent) {
      if (event.target instanceof Node && !ref.current?.contains(event.target) && !anchor.contains(event.target)
        && !(event.target instanceof Element && event.target.closest('.alkus-calendar'))) onClose();
    }
    document.addEventListener('pointerdown', dismiss);
    return () => document.removeEventListener('pointerdown', dismiss);
  }, [anchor, onClose]);

  return createPortal(<div ref={ref} id={id} className="filter-popover" role="dialog" aria-labelledby={id + '-title'}
    onKeyDown={(event) => {
      if (event.key === 'Escape') {
        event.stopPropagation();
        onClose();
        anchor.focus({ preventScroll: true });
      }
    }}
    onBlur={(event) => {
      if (event.relatedTarget !== anchor && !event.currentTarget.contains(event.relatedTarget)
        && !(event.relatedTarget instanceof Element && event.relatedTarget.closest('.alkus-calendar'))
        && !(event.relatedTarget === null && document.querySelector('.alkus-calendar.open'))) onClose();
    }}>
    <div className="filter-popover-heading">
      <span id={id + '-title'}><Icon size={16} aria-hidden="true" />{title}</span>
      <button type="button" onClick={onClear}>Obriši sve</button>
    </div>
    {children}
  </div>, document.body);
}

export function RecordTable({ title, headings, children, className, loading = false, empty, fixedActions = false }: {
  title: string; headings: (string | { label: string; content: ReactNode; direction?: 'ascending' | 'descending' })[];
  children?: ReactNode; className?: string; loading?: boolean; empty?: ReactNode; fixedActions?: boolean;
}) {
  return <TableFrame title={title}>
    {loading && <span className="visually-hidden" role="status">Učitavanje podataka…</span>}
    <table className={`data-table${fixedActions ? ' has-fixed-actions' : ''}${className ? ' ' + className : ''}`} aria-busy={loading}>
      <thead><tr>{headings.map((heading) => typeof heading === 'string'
        ? <th scope="col" key={heading}>{heading}</th>
        : <th scope="col" key={heading.label} aria-sort={heading.direction}>{heading.content}</th>)}</tr></thead>
      <tbody>{loading ? Array.from({ length: 10 }, (_, row) => <tr className="table-skeleton" key={row} aria-hidden="true">
        {headings.map((heading, column) => <td key={typeof heading === 'string' ? heading : heading.label}>
          <span className="skeleton-cell" style={{ width: `${52 + ((row + column * 2) % 4) * 11}%` }} />
        </td>)}
      </tr>) : empty ? <tr><td className="table-empty" colSpan={headings.length}>{empty}</td></tr> : children}</tbody>
    </table>
  </TableFrame>;
}

function saveFile(blob: Blob, filename: string) {
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement('a');
  anchor.href = url;
  anchor.download = filename;
  anchor.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export async function downloadCsv(path: string, filename: string) {
  const response = await fetch(`/alkus/api/${path}`, { headers: { Accept: 'application/json, text/csv' }, credentials: 'same-origin' });
  if (!response.ok) {
    const data = await response.json().catch(() => null);
    throw new ApiError(response.status, data?.message || 'Izvoz trenutno nije dostupan.');
  }
  saveFile(await response.blob(), filename);
}

export function exportRows(filename: string, columns: string[], rows: (string | number | null)[][]) {
  const content = [columns, ...rows].map((row) => row.map((cell) => {
    const value = cell === null ? '' : String(cell);
    const safe = typeof cell === 'string' && /^[\s\uFEFF]*[=+@-]/.test(value) ? "'" + value : value;
    return '"' + safe.replaceAll('"', '""') + '"';
  }).join(';')).join('\r\n');
  saveFile(new Blob(['\uFEFF', content], { type: 'text/csv;charset=utf-8' }), filename);
}
