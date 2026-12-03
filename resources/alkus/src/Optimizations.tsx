import { useEffect, useRef, useState } from 'react';
import { FileScan, SlidersHorizontal } from 'lucide-react';
import { Link, useLocation, useSearchParams } from 'react-router-dom';
import { useOptimizationProfiles } from './optimizationProfiles';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader } from './records';

const headings = ['Dobavljač', 'Prilagodba prompta', 'Pregledani dokumenti', 'Akcije'];

export default function Optimizations() {
  const catalog = useOptimizationProfiles();
  const profiles = Object.entries(catalog.profiles ?? {});
  const [search, setSearch] = useState('');
  const [params] = useSearchParams();
  const { hash } = useLocation();
  const selectedRow = useRef<HTMLTableRowElement>(null);
  const opened = params.get('prompt');
  const filter = search.toLocaleLowerCase('bs');
  const matches = profiles.filter(([, profile]) =>
    [profile.supplier, profile.focus, ...profile.aliases].some((value) => value.toLocaleLowerCase('bs').includes(filter)));

  useEffect(() => {
    if (hash === '#optimization-prompt') selectedRow.current?.scrollIntoView({ block: 'nearest' });
  }, [opened, hash, catalog.profiles]);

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
      {matches.map(([id, { supplier, focus, samples }]) => <tr key={id}
        ref={opened === id ? selectedRow : undefined} id={opened === id ? 'optimization-prompt' : undefined}>
        <th scope="row">{supplier}</th>
        <td>{focus}</td>
        <td>{samples}</td>
        <td><div className="record-row-actions">
          <Link className="icon-button" to={`/obrada?optimizacija=${id}`} title="Obradi fakturu"
            aria-label="Obradi fakturu"><FileScan size={16} aria-hidden="true" /></Link>
        </div></td>
      </tr>)}
    </RecordTable>
  </section>;
}
