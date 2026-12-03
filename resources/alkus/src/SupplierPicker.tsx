import { useState } from 'react';
import { ChevronDown, Truck } from 'lucide-react';
import { DirectoryPickerDialog } from './DirectoryPickerDialog';
import { collectRows, useInfinitePages } from './InfiniteList';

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

export function SupplierPickerModal({ value, onSelect, onClose, onSessionExpired, allowManual = false }: {
  value: SupplierSelection; onSelect: (supplier: SupplierSelection) => void;
  onClose: () => void; onSessionExpired: () => void;
  allowManual?: boolean;
}) {
  const [query, setQuery] = useState(() => allowManual ? value.name.slice(0, 80) : '');
  const result = useSuppliers(query, onSessionExpired, 240);
  const options = result.suppliers.map((supplier) => ({
    ...supplier, details: [supplier.code, supplier.post, supplier.country].filter(Boolean).join(' · '),
  }));

  return <DirectoryPickerDialog title="Odaberi dobavljača" icon={Truck} searchLabel="Pretraži dobavljače"
    placeholder="Pretraži po nazivu, šifri ili JIB-u…" loadingLabel="Učitavanje dobavljača…" emptyLabel="Nema dobavljača za ovu pretragu."
    query={query} onQueryChange={setQuery} list={result} options={options} selectedId={value.id}
    footer={allowManual ? { label: 'Koristi uneseni naziv', option: { id: '', name: query.trim() }, disabled: !query.trim() }
      : { label: 'Svi dobavljači', option: { id: '', name: '' } }}
    onSelect={onSelect} onClose={onClose} />;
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
