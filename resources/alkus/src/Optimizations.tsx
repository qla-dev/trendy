import { useEffect, useRef, useState } from 'react';
import { Eye, EyeOff, FileScan, SlidersHorizontal } from 'lucide-react';
import { Link, useLocation, useSearchParams } from 'react-router-dom';
import { useOptimizationProfiles } from './optimizationProfiles';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { useDisplayedContent } from './contentTransition';

const headings = ['Dobavljač', 'Prilagodba prompta', 'Pregledani dokumenti', 'Akcije'];

export default function Optimizations() {
  const catalog = useOptimizationProfiles();
  const profiles = Object.entries(catalog.profiles ?? {});
  const [search, setSearch] = useState('');
  const [params, setParams] = useSearchParams();
  const { hash } = useLocation();
  const prompt = useRef<HTMLElement>(null);
  const opened = params.get('prompt');
  const pendingPrompt = opened && catalog.profiles && Object.hasOwn(catalog.profiles, opened) ? opened : null;
  const displayedPrompt = useDisplayedContent(pendingPrompt, prompt);
  const filter = search.toLocaleLowerCase('bs');
  const matches = profiles.filter(([, profile]) =>
    [profile.supplier, profile.focus, ...profile.aliases].some((value) => value.toLocaleLowerCase('bs').includes(filter)));
  const selected = displayedPrompt ? catalog.profiles?.[displayedPrompt] : undefined;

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
      <ExportButton disabled={!matches.length} title="Optimizacije prompta" filename="alkus-optimizacije"
        getData={() => ({ columns: [...headings.slice(0, -1), 'Upute prompta'],
          rows: matches.map(([, { supplier, focus, samples, rules }]) => [supplier, focus, samples, rules.join('\n')]),
        })} />
    </ScreenHeader>
    <RecordTable title="Optimizacije prompta" headings={headings} className="optimization-table" fixedActions
      loading={catalog.loading} empty={catalog.failed ? <span role="alert">Optimizacije trenutno nisu dostupne.</span>
        : !matches.length ? 'Nema optimizacija za ovu pretragu.' : undefined}>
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
    {selected && <section ref={prompt} className="panel optimization-prompt" id="optimization-prompt"
      aria-labelledby="optimization-prompt-title" inert={displayedPrompt !== pendingPrompt}>
      <h2 id="optimization-prompt-title">{selected.supplier}</h2>
      <ul>{selected.rules.map((rule) => <li key={rule}>{rule}</li>)}</ul>
    </section>}
  </section>;
}
