import { useEffect, useRef, useState } from 'react';
import { Eye, EyeOff, FileScan, SlidersHorizontal } from 'lucide-react';
import { Link, useLocation, useSearchParams } from 'react-router-dom';
import catalog from '../invoice-optimizations.json';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader, exportRows } from './records';

export const optimizationProfiles: Record<string, {
  supplier: string; aliases: string[]; samples: string; focus: string; rules: string[];
}> = catalog;

const profiles = Object.entries(optimizationProfiles);
const headings = ['Dobavljač', 'Prilagodba prompta', 'Pregledani dokumenti', 'Akcije'];

export default function Optimizations() {
  const [search, setSearch] = useState('');
  const [params, setParams] = useSearchParams();
  const { hash } = useLocation();
  const prompt = useRef<HTMLElement>(null);
  const opened = params.get('prompt');
  const filter = search.toLocaleLowerCase('bs');
  const matches = profiles.filter(([, profile]) =>
    [profile.supplier, profile.focus, ...profile.aliases].some((value) => value.toLocaleLowerCase('bs').includes(filter)));
  const selected = profiles.find(([id]) => id === opened)?.[1];

  useEffect(() => {
    if (selected && hash === '#optimization-prompt') prompt.current?.scrollIntoView({ block: 'nearest' });
  }, [selected, hash]);

  function togglePrompt(id: string) {
    const next = new URLSearchParams(params);
    if (opened === id) next.delete('prompt');
    else next.set('prompt', id);
    setParams(next, { replace: true });
  }

  return <section className="workspace-page">
    <ScreenHeader icon={SlidersHorizontal} title="Optimizacije" description="Promptovi za očitanje faktura po dobavljaču">
      <HeaderSearch label="Pretraži optimizacije…" value={search} onSearch={setSearch} />
      <ExportButton disabled={!matches.length} onExport={() => exportRows('alkus-optimizacije.csv',
        [...headings.slice(0, -1), 'Upute prompta'],
        matches.map(([, { supplier, focus, samples, rules }]) => [supplier, focus, samples, rules.join('\n')]))} />
    </ScreenHeader>
    <RecordTable title="Optimizacije prompta" headings={headings} className="optimization-table" fixedActions
      empty={!matches.length ? 'Nema optimizacija za ovu pretragu.' : undefined}>
      {matches.map(([id, { supplier, focus, samples }]) => <tr key={id}>
        <th scope="row">{supplier}</th>
        <td>{focus}</td>
        <td>{samples}</td>
        <td><div className="record-row-actions">
          <button type="button" className="icon-button" aria-expanded={opened === id} aria-controls={opened === id ? 'optimization-prompt' : undefined}
            title={opened === id ? 'Sakrij prompt' : 'Pogledaj prompt'} aria-label={opened === id ? 'Sakrij prompt' : 'Pogledaj prompt'}
            onClick={() => togglePrompt(id)}>{opened === id ? <EyeOff size={16} aria-hidden="true" /> : <Eye size={16} aria-hidden="true" />}</button>
          <Link className="icon-button" to={`/obrada?optimizacija=${id}`} title="Obradi fakturu"
            aria-label="Obradi fakturu"><FileScan size={16} aria-hidden="true" /></Link>
        </div></td>
      </tr>)}
    </RecordTable>
    {selected && <section ref={prompt} className="panel optimization-prompt" id="optimization-prompt" aria-labelledby="optimization-prompt-title">
      <h2 id="optimization-prompt-title">{selected.supplier}</h2>
      <ul>{selected.rules.map((rule) => <li key={rule}>{rule}</li>)}</ul>
    </section>}
  </section>;
}
