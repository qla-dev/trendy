import { useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Check, ChevronDown, Search, Truck, X } from 'lucide-react';
import { collectRows, InfiniteTail, useInfinitePages } from './InfiniteList';
import { DropdownSkeleton } from './records';
import './suppliers.css';

export type SupplierSelection = { id: string; name: string };
export type SupplierOptimization = { optimizationProfile: string | null; optimizationRequested: boolean };
export type Supplier = SupplierSelection & SupplierOptimization & { code: string; address: string; post: string; country: string; taxId: string };
type SupplierPage = { suppliers: Supplier[]; page: number; hasMore: boolean };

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

export function SupplierPickerModal({ value, onSelect, onClose, onSessionExpired }: {
  value: SupplierSelection; onSelect: (supplier: SupplierSelection) => void;
  onClose: () => void; onSessionExpired: () => void;
}) {
  const dialog = useRef<HTMLDialogElement>(null);
  const search = useRef<HTMLInputElement>(null);
  const results = useRef<HTMLDivElement>(null);
  const title = useId();
  const [query, setQuery] = useState('');
  const result = useSuppliers(query, onSessionExpired, 240);
  const { suppliers } = result;

  useEffect(() => {
    dialog.current?.showModal();
    search.current?.focus();
  }, []);

  function choose(supplier: SupplierSelection) {
    onSelect(supplier);
    dialog.current?.close();
  }

  return createPortal(<dialog className="supplier-modal" ref={dialog} aria-labelledby={title}
    onClose={onClose} onClick={(event) => { if (event.target === event.currentTarget) dialog.current?.close(); }}>
    <div className="supplier-modal-layout">
      <header>
        <span className="record-icon"><Truck size={19} aria-hidden="true" /></span>
        <h2 id={title}>Odaberi dobavljača</h2>
        <button type="button" className="icon-button theme-toggle" aria-label="Zatvori odabir dobavljača"
          onClick={() => dialog.current?.close()}><X size={18} aria-hidden="true" /></button>
      </header>
      <div className="supplier-modal-search">
        <Search size={17} aria-hidden="true" />
        <input ref={search} aria-label="Pretraži dobavljače" placeholder="Pretraži po nazivu, šifri ili JIB-u…" value={query} maxLength={80}
          onChange={(event) => { setQuery(event.target.value); results.current?.scrollTo(0, 0); }}
          onKeyDown={(event) => {
            if (event.key !== 'ArrowDown') return;
            event.preventDefault();
            results.current?.querySelector<HTMLButtonElement>('.supplier-option')?.focus();
          }} />
      </div>
      <div className="supplier-modal-results" ref={results} aria-busy={result.initialLoading}>
        {result.initialLoading ? <DropdownSkeleton label="Učitavanje dobavljača…" detailed count={6} />
          : !suppliers.length && result.error ? <p className="notice" role="alert">{result.error.message}</p>
            : suppliers.length ? suppliers.map((supplier) => <button className="supplier-option" type="button" key={supplier.id}
              aria-pressed={value.id === supplier.id} onClick={() => choose(supplier)}>
              <Truck size={17} aria-hidden="true" />
              <span><strong>{supplier.name}</strong>
                <small>{[supplier.code, supplier.post, supplier.country].filter(Boolean).join(' · ')}</small></span>
              {value.id === supplier.id && <Check size={16} aria-hidden="true" />}
            </button>) : <p className="muted">Nema dobavljača za ovu pretragu.</p>}
        <InfiniteTail {...result} root={results} />
      </div>
      <footer>
        <button type="button" className="button secondary" onClick={() => choose({ id: '', name: '' })}>Svi dobavljači</button>
      </footer>
    </div>
  </dialog>, document.body);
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
