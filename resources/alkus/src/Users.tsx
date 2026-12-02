import { useEffect, useState } from 'react';
import { Layers, ShieldCheck, UsersRound } from 'lucide-react';
import { api, ApiError } from './api';
import { ExportButton, HeaderSearch, RecordTable, ScreenHeader, downloadCsv } from './records';

type Member = { id: number; name: string; username: string; email: string | null; role: string | null };
type Directory = {
  rolloutReady: boolean; users: Member[]; operator: { username: string; name: string } | null;
  page: number; hasMore: boolean;
  roles: string[];
};

export default function Users({ onSessionExpired }: { onSessionExpired: () => void }) {
  const [page, setPage] = useState(1);
  const [q, setQ] = useState('');
  const [role, setRole] = useState('');
  const [directory, setDirectory] = useState<Directory>();
  const [resolved, setResolved] = useState('');
  const [error, setError] = useState('');
  const filters = new URLSearchParams({ ...(q && { q }), ...(role && { role }) }).toString();
  const requestKey = page + ':' + filters;
  const loading = resolved !== requestKey;
  useEffect(() => {
    const controller = new AbortController();
    const params = new URLSearchParams(filters);
    params.set('page', String(page));
    api<Directory>(`users?${params}`, { signal: controller.signal }).then((data) => {
      setDirectory(data);
      setResolved(requestKey);
    }).catch((error) => {
      if (controller.signal.aborted) return;
      setResolved(requestKey);
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else setError(error instanceof ApiError && error.status === 403 ? 'Nemate pristup korisničkom imeniku.' : 'Imenik trenutno nije dostupan.');
    });
    return () => controller.abort();
  }, [filters, page, requestKey, onSessionExpired]);
  function turnPage(next: number) {
    setError('');
    setPage(next);
  }

  return (
    <div className="workspace-page">
      <ScreenHeader icon={UsersRound} title="Korisnici" description="Članovi kompanije Alkus">
        <HeaderSearch label="Pretraži korisnike…" value={q} onSearch={(value) => { setQ(value); turnPage(1); }} />
        <ExportButton disabled={!directory?.rolloutReady} onExport={() => downloadCsv(`users/export?${filters}`, 'alkus-korisnici.csv')} />
      </ScreenHeader>
      {directory?.rolloutReady && <div className="filter-pills" role="group" aria-label="Filter uloga">
        <button type="button" className={`filter-pill${!role ? ' chosen' : ''}`} onClick={() => { setRole(''); turnPage(1); }}><Layers size={16} />Sve uloge</button>
        {directory.roles?.map((value) => <button key={value} type="button" className={`filter-pill${role === value ? ' chosen' : ''}`}
          onClick={() => { setRole(value); turnPage(1); }}>{value}</button>)}
      </div>}
        {directory?.operator && (
          <div className="directory-operator"><ShieldCheck size={21} /><div><strong>{directory.operator.username}</strong><p>Pristup svim aplikacijama</p></div></div>
        )}
          <RecordTable title="Korisnici kompanije Alkus" headings={['Ime', 'Korisničko ime', 'E-mail', 'Uloga']} loading={loading}
              empty={error ? <p role="alert">{error}</p> : directory && !directory.rolloutReady
                ? 'Povezivanje korisnika s kompanijama još nije primijenjeno u MySQL-u.'
                : !directory?.users.length ? 'Nema korisnika na ovoj stranici.' : undefined}>
              {directory?.users.map((user) => <tr key={user.id}>
                <th scope="row">{user.name}</th><td>{user.username}</td><td>{user.email || '—'}</td><td>{user.role || 'user'}</td>
              </tr>)}
          </RecordTable>
        {!loading && !error && directory && (directory.page > 1 || directory.hasMore) && (
          <nav className="pagination" aria-label="Stranice korisnika">
            {directory.page > 1 && <button type="button" className="button secondary" onClick={() => turnPage(page - 1)}>Prethodna</button>}
            <span>Stranica {directory.page}</span>
            {directory.hasMore && <button type="button" className="button secondary" onClick={() => turnPage(page + 1)}>Sljedeća</button>}
          </nav>
        )}
    </div>
  );
}
