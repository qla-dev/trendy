import { useState, type FormEvent } from 'react';
import { ChevronDown, Pencil, Save, Truck } from 'lucide-react';
import { ApiError, postApi } from './api';
import { DirectoryPickerDialog } from './DirectoryPickerDialog';
import { collectRows, useInfinitePages } from './InfiniteList';
import { CenteredFormDialog } from './StockAdjustment';

export type SupplierSelection = { id: string; name: string };
export type SupplierOptimization = { optimizationProfile: string | null; optimizationRequested: boolean };
export type Supplier = SupplierSelection & SupplierOptimization & { code: string; address: string; post: string; country: string; taxId: string };
type SupplierPage = { suppliers: Supplier[]; page: number; hasMore: boolean; editEnabled?: boolean };

export function supplierSearch(query: string, optimized = false) {
  const params = new URLSearchParams();
  if (query.trim()) params.set('q', query.trim());
  if (optimized) params.set('optimized', '1');
  return params;
}

export function useSuppliers(query: string, onSessionExpired: () => void, delay = 0, enabled = true, optimized = false) {
  const list = useInfinitePages<SupplierPage>(enabled ? `suppliers?${supplierSearch(query, optimized)}` : null, onSessionExpired, delay);
  return { ...list, suppliers: collectRows(list.pages, (page) => page.suppliers, (supplier) => supplier.id) };
}

function SupplierCodeDialog({ token, supplier, onSaved, onClose, onSessionExpired }: {
  token: string; supplier: { id: string; name: string; code: string };
  onSaved: (code: string) => void; onClose: () => void; onSessionExpired: () => void;
}) {
  const [value, setValue] = useState(supplier.code);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState('');
  const next = value.trim();

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending || !next || next === supplier.code.trim()) return;
    setPending(true);
    setError('');
    try {
      const result = await postApi<{ code: string }>(`suppliers/${encodeURIComponent(supplier.id)}/code`, token, { code: next });
      onSaved(result.code);
    } catch (failure) {
      if (failure instanceof ApiError && [401, 419].includes(failure.status)) onSessionExpired();
      else setError(failure instanceof ApiError ? failure.message : 'Šifru dobavljača nije moguće sačuvati.');
    } finally {
      setPending(false);
    }
  }

  return <CenteredFormDialog title="Izmijeni šifru dobavljača" icon={Pencil} pending={pending} onClose={onClose} onSubmit={save}>
    <dl className="stock-adjustment-details">
      <div><dt>Dobavljač</dt><dd>{supplier.name}</dd></div>
      <div><dt>Trenutna šifra</dt><dd>{supplier.code.trim() || '—'}</dd></div>
    </dl>
    <label htmlFor="supplier-code">Šifra dobavljača</label>
    <input data-dialog-select id="supplier-code" value={value} maxLength={30} required disabled={pending}
      aria-invalid={!next} onChange={(event) => setValue(event.target.value)} />
    <p className="muted" title="Šifra se mijenja u Pantheon šifrarniku dobavljača.">Šifra se mijenja u Pantheon šifrarniku dobavljača.</p>
    {error && <p className="notice" role="alert">{error}</p>}
    <footer className="stock-adjustment-actions">
      <button type="button" className="button secondary" data-dialog-dismiss disabled={pending}>Zatvori</button>
      <button type="submit" className="button primary" disabled={pending || !next || next === supplier.code.trim()}>
        <Save size={16} aria-hidden="true" />{pending ? 'Sačuvavanje…' : 'Sačuvaj'}
      </button>
    </footer>
  </CenteredFormDialog>;
}

export function SupplierPickerModal({ value, onSelect, onClose, onSessionExpired, allowManual = false, token }: {
  value: SupplierSelection; onSelect: (supplier: SupplierSelection) => void;
  onClose: () => void; onSessionExpired: () => void;
  allowManual?: boolean; token?: string;
}) {
  const [query, setQuery] = useState(() => allowManual ? value.name.slice(0, 80) : '');
  const [codes, setCodes] = useState<Record<string, string>>({});
  const [editing, setEditing] = useState<{ id: string; name: string; code: string }>();
  const result = useSuppliers(query, onSessionExpired, 240);
  const editEnabled = Boolean(token) && Boolean(result.pages[0]?.editEnabled);
  const options = result.suppliers.map((supplier) => {
    const code = codes[supplier.id] ?? supplier.code;
    return { ...supplier, code, details: [code, supplier.post, supplier.country].filter(Boolean).join(' · ') };
  });

  return <>
    <DirectoryPickerDialog title="Odaberi dobavljača" icon={Truck} searchLabel="Pretraži dobavljače"
      placeholder="Pretraži po nazivu, šifri ili JIB-u…" loadingLabel="Učitavanje dobavljača…" emptyLabel="Nema dobavljača za ovu pretragu."
      query={query} onQueryChange={setQuery} list={result} options={options} selectedId={value.id}
      footer={allowManual ? { label: 'Koristi uneseni naziv', option: { id: '', name: query.trim() }, disabled: !query.trim() }
        : { label: 'Svi dobavljači', option: { id: '', name: '' } }}
      renderAction={editEnabled ? (option) => option.id ? <button type="button" className="icon-button supplier-option-edit"
        aria-label={`Izmijeni šifru: ${option.name}`} title="Izmijeni šifru dobavljača"
        onClick={() => setEditing({ id: option.id, name: option.name,
          code: codes[option.id] ?? options.find((item) => item.id === option.id)?.code ?? '' })}>
        <Pencil size={15} aria-hidden="true" /></button> : null : undefined}
      onSelect={onSelect} onClose={onClose} />
    {editing && token && <SupplierCodeDialog token={token} supplier={editing}
      onSaved={(code) => { setCodes((current) => ({ ...current, [editing.id]: code })); setEditing(undefined); }}
      onClose={() => setEditing(undefined)} onSessionExpired={onSessionExpired} />}
  </>;
}

export function SupplierPicker({ value, onChange, onSessionExpired }: {
  value: SupplierSelection; onChange: (value: SupplierSelection) => void; onSessionExpired: () => void;
}) {
  const [open, setOpen] = useState(false);
  return <>
    <button type="button" className="supplier-picker-trigger" aria-label={value.name ? `Dobavljač: ${value.name}` : 'Odaberi dobavljača'}
      aria-haspopup="dialog" aria-expanded={open} onClick={() => setOpen(true)}>
      <Truck size={17} aria-hidden="true" /><span>{value.name || 'Dobavljač…'}</span><ChevronDown size={15} aria-hidden="true" />
    </button>
    {open && <SupplierPickerModal value={value} onSelect={onChange} onClose={() => setOpen(false)} onSessionExpired={onSessionExpired} />}
  </>;
}
