import { useCallback, useId, useLayoutEffect, useRef, useState, type AnimationEvent, type FormEvent, type ReactNode } from 'react';
import { Database, Save, X, type LucideIcon } from 'lucide-react';
import { api, ApiError } from './api';
import { prefersReducedMotion } from './contentTransition';
import { formatNumber } from './format';

export type WarehouseStockItem = {
  id: number | string;
  code: string;
  name: string | null;
  unit: string | null;
  quantity: string | number | null;
};

const stockQuantity = /^-?(?:\d{1,13}(?:\.\d{1,6})?|\.\d{1,6})$/;

// Preset the quantity field cleanly: a zero stock shows "0" (not ",000000"), and a bare
// fraction keeps a leading zero. Other values keep their stored precision, comma-separated.
function presetQuantity(raw: string) {
  const normalized = raw.trim().replace(',', '.');
  if (normalized === '' || Number(normalized) === 0) return '0';
  const withComma = raw.trim().replace('.', ',');
  if (withComma.startsWith(',')) return '0' + withComma;
  if (withComma.startsWith('-,')) return '-0' + withComma.slice(1);
  return withComma;
}

function stockMicrounits(quantity: string) {
  const [whole, fraction = ''] = quantity.replace(/^-/, '').split('.');
  const units = BigInt(whole + fraction.padEnd(6, '0'));
  return quantity.startsWith('-') ? -units : units;
}

export function CenteredFormDialog({ title, icon: Icon, pending = false, onClose, onSubmit, children }: {
  title: string; icon: LucideIcon; pending?: boolean; onClose: () => void;
  onSubmit: (event: FormEvent<HTMLFormElement>) => void; children: ReactNode;
}) {
  const dialog = useRef<HTMLDialogElement>(null);
  const closed = useRef(false);
  const [closing, setClosing] = useState(false);
  const heading = useId();
  useLayoutEffect(() => {
    const element = dialog.current;
    if (!element) return;
    const trigger = document.activeElement;
    element.showModal();
    const input = element.querySelector<HTMLInputElement>('[data-dialog-select]');
    input?.focus();
    input?.select();
    return () => {
      element.close();
      if (trigger instanceof HTMLElement && trigger.isConnected) trigger.focus({ preventScroll: true });
    };
  }, []);

  // Play the closing animation before telling the parent to unmount, so the modal fades out
  // instead of vanishing. Reduced-motion users (and a missing node) close immediately.
  const dismiss = useCallback(() => {
    if (pending || closed.current) return;
    if (prefersReducedMotion() || !dialog.current) { closed.current = true; onClose(); return; }
    setClosing(true);
  }, [pending, onClose]);

  function finishClose(event: AnimationEvent<HTMLDialogElement>) {
    if (!closing || closed.current || event.target !== dialog.current) return;
    closed.current = true;
    onClose();
  }

  return <dialog className={'stock-adjustment' + (closing ? ' is-closing' : '')} ref={dialog} aria-labelledby={heading}
    onAnimationEnd={finishClose}
    onCancel={(event) => { event.preventDefault(); dismiss(); }}
    onClick={(event) => {
      const target = event.target as HTMLElement;
      if (target === event.currentTarget || target.closest('[data-dialog-dismiss]')) dismiss();
    }}>
    <form onSubmit={onSubmit}>
      <header className="stock-adjustment-header">
        <span className="record-icon"><Icon size={19} aria-hidden="true" /></span>
        <h2 id={heading}>{title}</h2>
        <button type="button" className="icon-button" aria-label="Zatvori" disabled={pending} onClick={dismiss}><X size={19} /></button>
      </header>
      {children}
    </form>
  </dialog>;
}

export function StockAdjustment({ item, warehouse, token, onClose, onSaved, onConflict, onSessionExpired }: {
  item: WarehouseStockItem; warehouse: string; token: string;
  onClose: () => void; onSaved: (stock: { name: string; quantity: string }) => void;
  onConflict: () => void; onSessionExpired: () => void;
}) {
  const expected = String(item.quantity ?? 0);
  const expectedName = item.name?.trim() ?? '';
  const [value, setValue] = useState(() => presetQuantity(expected));
  const [name, setName] = useState(expectedName);
  const [error, setError] = useState('');
  const [pending, setPending] = useState(false);
  const [stale, setStale] = useState(false);
  const normalized = value.trim().replace(',', '.');
  const valid = stockQuantity.test(normalized);
  const delta = valid ? stockMicrounits(normalized) - stockMicrounits(expected) : null;
  const nextName = name.trim();
  const renamed = nextName !== expectedName;
  const canSave = valid && (!renamed || Boolean(nextName)) && (renamed || delta !== 0n);

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending || stale || !canSave) return;
    setPending(true);
    setError('');
    try {
      const result = await api<{ name: string; quantity: string }>('warehouse/stock/' + encodeURIComponent(item.id), {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify({ warehouse, expected, quantity: normalized, ...(renamed ? { name: nextName, expectedName } : {}) }),
      });
      onSaved(result);
    } catch (failure) {
      if (failure instanceof ApiError && [401, 419].includes(failure.status)) onSessionExpired();
      else {
        if (failure instanceof ApiError && failure.status === 409) {
          setStale(true);
          onConflict();
        }
        setError(failure instanceof ApiError ? failure.message : 'Zaliha trenutno nije mogla biti ažurirana.');
      }
    } finally {
      setPending(false);
    }
  }

  return <CenteredFormDialog title="Ručno prilagođavanje zalihe" icon={Database} pending={pending} onClose={onClose} onSubmit={save}>
      <dl className="stock-adjustment-details">
        <div><dt>Šifra</dt><dd>{item.code.trim()}</dd></div>
        <div><dt>Skladište</dt><dd>{warehouse}</dd></div>
        <div><dt>JM</dt><dd>{item.unit?.trim() || '—'}</dd></div>
        <div><dt>Trenutna zaliha</dt><dd>{formatNumber(expected, 0, 6)}</dd></div>
        <div><dt>Promjena</dt><dd aria-live="polite">{delta === null ? '—' : (delta > 0n ? '+' : '') + formatNumber(Number(delta) / 1e6, 0, 6)}</dd></div>
        <div><dt>Novo stanje</dt><dd aria-live="polite">{valid ? formatNumber(normalized, 0, 6) : '—'}</dd></div>
      </dl>
      <label htmlFor="stock-adjustment-name">Naziv artikla</label>
      <input id="stock-adjustment-name" value={name} maxLength={80} aria-describedby="stock-adjustment-name-help"
        aria-invalid={renamed && !nextName} disabled={pending || stale} onChange={(event) => setName(event.target.value)} />
      <p id="stock-adjustment-name-help" className="muted" title="Naziv se mijenja u Pantheon šifrarniku i vrijedi za sva skladišta.">Naziv se mijenja u Pantheon šifrarniku i vrijedi za sva skladišta.</p>
      <label htmlFor="stock-adjustment-quantity">Nova zaliha</label>
      <input data-dialog-select id="stock-adjustment-quantity" inputMode="decimal" value={value} required maxLength={21}
        aria-describedby="stock-adjustment-help" aria-invalid={value !== '' && !valid} disabled={pending || stale}
        onChange={(event) => setValue(event.target.value)} />
      <p id="stock-adjustment-help" className="muted" title="Unesi novo stanje za ovo skladište. Dozvoljene su negativne vrijednosti.">Unesi novo stanje za ovo skladište. Dozvoljene su negativne vrijednosti.</p>
      {error && <p className="notice" role="alert">{error}</p>}
      <footer className="stock-adjustment-actions">
        <button type="button" className="button secondary" data-dialog-dismiss disabled={pending}>Zatvori</button>
        <button type="submit" className="button primary" disabled={!canSave || pending || stale}>
          <Save size={16} aria-hidden="true" />{pending ? 'Sačuvavanje…' : 'Sačuvaj promjene'}
        </button>
      </footer>
  </CenteredFormDialog>;
}
