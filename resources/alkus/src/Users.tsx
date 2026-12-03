import { useState } from 'react';
import { Layers, ShieldCheck, UsersRound } from 'lucide-react';
import { ApiError } from './api';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { fetchExport } from './tableExport';
import { collectRows, InfiniteTail, useInfinitePages } from './InfiniteList';

type Member = { id: number; name: string; username: string; email: string | null; role: string | null };
type Directory = {
  rolloutReady: boolean; users: Member[]; operator: { username: string; name: string } | null;
  page: number; hasMore: boolean;
  roles: string[];
};

export default function Users({ onSessionExpired }: { onSessionExpired: () => void }) {
  const [q, setQ] = useState('');
  const [role, setRole] = useState('');
  const filters = new URLSearchParams({ ...(q && { q }), ...(role && { role }) }).toString();
  const result = useInfinitePages<Directory>(`users?${filters}`, onSessionExpired);
  const directory = result.pages[0];
  const users = collectRows(result.pages, (page) => page.users, (user) => user.id);
  const loading = result.initialLoading;

  return (
    <div className="workspace-page">
      <ScreenHeader icon={UsersRound} title="Korisnici" description="Članovi kompanije Alkus">
        <HeaderSearch label="Pretraži korisnike…" value={q} onSearch={setQ} />
        <ExportButton disabled={!directory?.rolloutReady} title="Korisnici" filename="alkus-korisnici"
          getData={(signal) => fetchExport(`users/export?${filters}`, signal)} />
      </ScreenHeader>
      {(directory?.rolloutReady || (!directory && loading)) && <div className="filter-pills" role="group" aria-label="Filter uloga" aria-busy={!directory}>
        <button type="button" disabled={!directory} className={`filter-pill${!role ? ' chosen' : ''}`} onClick={() => setRole('')}><Layers size={16} />Sve uloge</button>
        {!directory && <span className="filter-pill" aria-hidden="true"><span className="skeleton-cell" /></span>}
        {directory?.roles?.map((value) => <button key={value} type="button" className={`filter-pill${role === value ? ' chosen' : ''}`}
          onClick={() => setRole(value)}>{value}</button>)}
      </div>}
        {directory?.operator && (
          <div className="directory-operator"><ShieldCheck size={21} /><div><strong>{directory.operator.username}</strong><p>Pristup svim aplikacijama</p></div></div>
        )}
          <RecordTable title="Korisnici kompanije Alkus" headings={['Ime', 'Korisničko ime', 'E-mail', 'Uloga']} loading={loading}
              empty={users.length ? undefined : result.error ? <p role="alert">{result.error instanceof ApiError && result.error.status === 403
                ? 'Nemate pristup korisničkom imeniku.' : 'Imenik trenutno nije dostupan.'}</p> : directory && !directory.rolloutReady
                ? 'Povezivanje korisnika s kompanijama još nije primijenjeno u MySQL-u.'
                : 'Nema korisnika za ovu pretragu.'}>
              {users.map((user) => <tr key={user.id}>
                <th scope="row">{user.name}</th><td>{user.username}</td><td>{user.email || '—'}</td><td>{user.role || 'user'}</td>
              </tr>)}
          </RecordTable>
        <InfiniteTail {...result} />
    </div>
  );
}
