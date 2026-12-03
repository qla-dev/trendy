import { useState } from 'react';
import { ReceiptText, Rocket, Truck } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { ApiError, postApi } from './api';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader } from './records';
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

export default function Suppliers({ token, onSessionExpired }: { token: string; onSessionExpired: () => void }) {
  const [params, setParams] = useSearchParams();
  const query = params.get('q') ?? '';
  const optimized = params.get('optimized') === '1';
  const result = useSuppliers(query, onSessionExpired, 0, true, optimized);
  const [updates, setUpdates] = useState<Record<string, SupplierOptimization>>({});
  const [pending, setPending] = useState<ReadonlySet<string>>(new Set());
  const [feedback, setFeedback] = useState<{ message: string; failed?: boolean }>();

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
    </ScreenHeader>
    {feedback && <p className="notice" role={feedback.failed ? 'alert' : 'status'}>{feedback.message}</p>}
    <RecordTable title="Dobavljači" headings={['Dobavljač', 'Šifra', 'Adresa', 'Pošta', 'Država', 'JIB', 'Akcije']}
      fixedActions loading={result.initialLoading} empty={result.suppliers.length ? undefined
        : result.error ? <span role="alert">{result.error.message}</span>
        : optimized ? 'Nema optimiziranih dobavljača za ovu pretragu.' : 'Nema dobavljača za ovu pretragu.'}>
      {result.suppliers.map((supplier) => {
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
  </section>;
}
