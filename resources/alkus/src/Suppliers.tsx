import { useState, type ChangeEvent, type FormEvent } from 'react';
import { Plus, ReceiptText, Rocket, Save, Truck } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { ApiError, postApi } from './api';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { CenteredFormDialog } from './StockAdjustment';
import { supplierSearch, useSuppliers, type Supplier, type SupplierOptimization } from './SupplierPicker';
import { fetchExport } from './tableExport';
import { InfiniteTail } from './InfiniteList';
import austriaFlag from '../../fonts/flag-icon-css/flags/4x3/at.svg';
import bosniaFlag from '../../fonts/flag-icon-css/flags/4x3/ba.svg';
import croatiaFlag from '../../fonts/flag-icon-css/flags/4x3/hr.svg';
import germanyFlag from '../../fonts/flag-icon-css/flags/4x3/de.svg';
import italyFlag from '../../fonts/flag-icon-css/flags/4x3/it.svg';
import montenegroFlag from '../../fonts/flag-icon-css/flags/4x3/me.svg';
import serbiaFlag from '../../fonts/flag-icon-css/flags/4x3/rs.svg';

const countryFlags: Record<string, string> = {
  'austrija': austriaFlag,
  'bosna i hercegovina': bosniaFlag,
  'crna gora': montenegroFlag,
  'hrvatska': croatiaFlag,
  'italija': italyFlag,
  'njemačka': germanyFlag,
  'srbija': serbiaFlag,
};

function SupplierCountry({ name }: { name: string }) {
  const flag = countryFlags[name.trim().toLocaleLowerCase('bs')];
  return <span className="supplier-country">
    {flag && <img src={flag} width={20} height={15} alt="" />}
    {name || '—'}
  </span>;
}

type SupplierForm = { name: string; code: string; address: string; post: string; country: string; taxId: string };

function SupplierCreateDialog({ token, onSaved, onClose, onSessionExpired }: {
  token: string; onSaved: (supplier: Supplier) => void; onClose: () => void; onSessionExpired: () => void;
}) {
  const [form, setForm] = useState<SupplierForm>({ name: '', code: '', address: '', post: '', country: '', taxId: '' });
  const [pending, setPending] = useState(false);
  const [error, setError] = useState('');
  const name = form.name.trim();

  function bind(key: keyof SupplierForm) {
    return { value: form[key], disabled: pending,
      onChange: (event: ChangeEvent<HTMLInputElement>) => setForm((current) => ({ ...current, [key]: event.target.value })) };
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending || !name) return;
    setPending(true);
    setError('');
    try {
      const supplier = await postApi<Omit<Supplier, keyof SupplierOptimization>>('suppliers', token, {
        name, code: form.code.trim(), address: form.address.trim(), post: form.post.trim(),
        country: form.country.trim(), taxId: form.taxId.trim(),
      });
      onSaved({ ...supplier, optimizationProfile: null, optimizationRequested: false });
    } catch (failure) {
      if (failure instanceof ApiError && [401, 419].includes(failure.status)) onSessionExpired();
      else setError(failure instanceof ApiError ? failure.message : 'Dobavljača nije moguće sačuvati.');
    } finally {
      setPending(false);
    }
  }

  return <CenteredFormDialog title="Dodaj dobavljača" icon={Truck} pending={pending} onClose={onClose} onSubmit={save}>
    <label htmlFor="supplier-name">Naziv dobavljača</label>
    <input data-dialog-select id="supplier-name" maxLength={30} required aria-invalid={!name} {...bind('name')} />
    <label htmlFor="supplier-new-code">Šifra</label>
    <input id="supplier-new-code" maxLength={20} {...bind('code')} />
    <label htmlFor="supplier-address">Adresa</label>
    <input id="supplier-address" maxLength={256} {...bind('address')} />
    <div className="supplier-form-row">
      <div><label htmlFor="supplier-post">Pošta</label><input id="supplier-post" maxLength={13} {...bind('post')} /></div>
      <div><label htmlFor="supplier-country">Država</label><input id="supplier-country" maxLength={60} {...bind('country')} /></div>
    </div>
    <label htmlFor="supplier-tax">JIB</label>
    <input id="supplier-tax" maxLength={20} {...bind('taxId')} />
    <p className="muted">Dobavljač se dodaje u Pantheon šifrarnik (testna baza).</p>
    {error && <p className="notice" role="alert">{error}</p>}
    <footer className="stock-adjustment-actions">
      <button type="button" className="button secondary" data-dialog-dismiss disabled={pending}>Zatvori</button>
      <button type="submit" className="button primary" disabled={pending || !name}>
        <Save size={16} aria-hidden="true" />{pending ? 'Sačuvavanje…' : 'Sačuvaj'}
      </button>
    </footer>
  </CenteredFormDialog>;
}

export default function Suppliers({ token, canEdit, onSessionExpired }: { token: string; canEdit: boolean; onSessionExpired: () => void }) {
  const [params, setParams] = useSearchParams();
  const query = params.get('q') ?? '';
  const optimized = params.get('optimized') === '1';
  const result = useSuppliers(query, onSessionExpired, 0, true, optimized);
  const [updates, setUpdates] = useState<Record<string, SupplierOptimization>>({});
  const [pending, setPending] = useState<ReadonlySet<string>>(new Set());
  const [feedback, setFeedback] = useState<{ message: string; failed?: boolean }>();
  const [creating, setCreating] = useState(false);
  const [created, setCreated] = useState<Supplier[]>([]);
  const rows = [...created.filter((supplier) => !result.suppliers.some((row) => row.id === supplier.id)), ...result.suppliers];

  async function requestOptimization(supplier: Supplier) {
    if (pending.has(supplier.id)) return;
    setPending((ids) => new Set(ids).add(supplier.id));
    setFeedback(undefined);
    try {
      const status = await postApi<SupplierOptimization>(`suppliers/${encodeURIComponent(supplier.id)}/optimization-request`, token, {});
      setUpdates((current) => ({ ...current, [supplier.id]: status }));
      setFeedback({ message: status.optimizationRequested ? `Zahtjev za optimizaciju je evidentiran za ${supplier.name}.`
        : `Optimizacija za ${supplier.name} je dostupna.` });
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else setFeedback({ message: error instanceof ApiError && error.status < 500 ? error.message
        : 'Zahtjev nije sačuvan. Pokušajte ponovo.', failed: true });
    } finally {
      setPending((ids) => new Set([...ids].filter((id) => id !== supplier.id)));
    }
  }

  return <section className="workspace-page">
    <ScreenHeader icon={Truck} title="Dobavljači" description="Pantheon šifrarnik dobavljača">
      <HeaderSearch label="Pretraži dobavljače…" value={query} onSearch={(q) => {
        const next = supplierSearch('', optimized);
        if (q) next.set('q', q);
        setParams(next, { replace: true });
      }} />
      <div className="supplier-view-toggle" role="group" aria-label="Prikaz dobavljača">
        <button type="button" aria-pressed={!optimized} data-content-toggle onClick={() => {
          if (optimized) setParams(supplierSearch(query));
        }}>Svi</button>
        <button type="button" aria-pressed={optimized} data-content-toggle onClick={() => {
          if (!optimized) setParams(supplierSearch(query, true));
        }}><Rocket size={16} aria-hidden="true" />Optimizirani</button>
      </div>
      <ExportButton title="Dobavljači" filename="alkus-dobavljaci" disabled={!result.suppliers.length}
        getData={(signal) => fetchExport(`suppliers/export?${supplierSearch(query, optimized)}`, signal)} />
      {canEdit && <button type="button" className="button secondary" onClick={() => setCreating(true)}>
        <Plus size={17} aria-hidden="true" />Dodaj dobavljača</button>}
    </ScreenHeader>
    {feedback && <p className="notice" role={feedback.failed ? 'alert' : 'status'}>{feedback.message}</p>}
    <RecordTable title="Dobavljači" headings={['Dobavljač', 'Šifra', 'Adresa', 'Pošta', 'Država', 'JIB', 'Akcije']}
      fixedActions loading={result.initialLoading} empty={rows.length ? undefined
        : result.error ? <span role="alert">{result.error.message}</span>
        : optimized ? 'Nema optimiziranih dobavljača za ovu pretragu.' : 'Nema dobavljača za ovu pretragu.'}>
      {rows.map((supplier) => {
        const status = supplier.optimizationProfile ? supplier : updates[supplier.id] ?? supplier;
        const sending = pending.has(supplier.id);
        return <tr key={supplier.id}>
        <th scope="row">{supplier.name}</th><td>{supplier.code || '—'}</td><td>{supplier.address || '—'}</td>
        <td>{supplier.post || '—'}</td><td><SupplierCountry name={supplier.country} /></td><td>{supplier.taxId || '—'}</td>
        <td><div className="record-row-actions">
          <Link className="icon-button" aria-label={`Ulazne fakture dobavljača ${supplier.name}`} title="Ulazne fakture"
            to={`/fakture?${new URLSearchParams({ supplier: supplier.name, supplierId: supplier.id })}`}><ReceiptText size={16} aria-hidden="true" /></Link>
          {status.optimizationProfile ? <Link className="icon-button supplier-optimization-ready"
            to={`/optimizacije?prompt=${encodeURIComponent(status.optimizationProfile)}#optimization-prompt`}
            aria-label={`Pogledaj optimizaciju za ${supplier.name}`} title="Optimizacija dostupna"><Rocket size={16} aria-hidden="true" /></Link>
            : status.optimizationRequested ? <span className="icon-button supplier-optimization-requested" role="img"
              aria-label={`Optimizacija zatražena za ${supplier.name}`} title="Optimizacija zatražena"><Rocket size={16} aria-hidden="true" /></span>
            : <button type="button" className="icon-button" disabled={sending} aria-busy={sending}
              aria-label={`Zatraži optimizaciju za ${supplier.name}`} title={sending ? 'Slanje zahtjeva…' : 'Zatraži optimizaciju'}
              onClick={() => requestOptimization(supplier)}><Rocket size={16} aria-hidden="true" /></button>}
        </div></td>
      </tr>;
      })}
    </RecordTable>
    <InfiniteTail {...result} />
    {creating && <SupplierCreateDialog token={token} onClose={() => setCreating(false)} onSessionExpired={onSessionExpired}
      onSaved={(supplier) => {
        setCreated((list) => [supplier, ...list.filter((row) => row.id !== supplier.id)]);
        setFeedback({ message: `Dobavljač ${supplier.name} je dodan u Pantheon šifrarnik.` });
        setCreating(false);
      }} />}
  </section>;
}
