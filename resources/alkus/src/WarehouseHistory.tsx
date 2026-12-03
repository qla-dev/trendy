import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, ApiError } from './api';
import { formatDateTime, formatNumber } from './format';
import { RecordTable } from './records';

export type WarehouseHistorySource = '' | 'manual' | 'invoice';

type StockChange = {
  id: string | number; source: 'manual' | 'invoice'; confirmed: boolean; occurredAt: string;
  warehouse: string; code: string; name: string; unit: string; actor: string; previousName?: string | null;
  previous: string | null; quantity: string | null; delta: string;
  documentKey?: string; documentNumber?: string; reference?: string;
};
type ChangePage = { items: StockChange[]; hasMore: boolean };
const sources = [['', 'Sve promjene'], ['manual', 'Ručno'], ['invoice', 'Ulazna faktura']] as const;
const quantity = (value: string | null) => value === null ? '—' : formatNumber(value, 0, 6);

export function WarehouseHistory({ warehouse, query, source, page, onSourceChange, onPageChange, onSessionExpired }: {
  warehouse: string; query: string; source: WarehouseHistorySource; page: number;
  onSourceChange: (source: WarehouseHistorySource) => void; onPageChange: (page: number) => void; onSessionExpired: () => void;
}) {
  const filters = new URLSearchParams({ q: query, page: String(page) });
  if (warehouse) filters.set('warehouse', warehouse);
  if (source) filters.set('source', source);
  const key = filters.toString();
  const [response, setResponse] = useState<{ key: string; data?: ChangePage }>();
  const result = response?.key === key ? response : undefined;

  useEffect(() => {
    const request = new AbortController();
    api<ChangePage>('warehouse/history?' + key, { signal: request.signal }).then((data) => {
      if (!request.signal.aborted) setResponse({ key, data });
    }).catch((error) => {
      if (request.signal.aborted) return;
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else setResponse({ key });
    });
    return () => request.abort();
  }, [key, onSessionExpired]);

  return <>
    <div className="warehouse-history-filters" role="group" aria-label="Porijeklo promjene">
      {sources.map(([value, label]) => <button key={value} type="button" className="button secondary"
        aria-pressed={source === value} onClick={() => onSourceChange(value)}>{label}</button>)}
    </div>
    <RecordTable title="Evidencija promjena zalihe" headings={['Datum i vrijeme', 'Artikal', 'Porijeklo', 'Promjena', 'Prethodno',
      'Novo stanje', 'Korisnik', 'Dokument']} loading={!result}
      empty={result?.data?.items.length ? undefined : result && !result.data
        ? <span role="alert">Evidencija je trenutno nedostupna.</span> : 'Nema promjena za prikaz.'}>
      {result?.data?.items.map((entry) => <tr key={`${entry.source}:${entry.id}`}>
        <td>{formatDateTime(entry.occurredAt)}</td>
        <th scope="row">{entry.code}{entry.name && <small>{entry.name}</small>}
          {entry.previousName != null && <small>Prethodni naziv: {entry.previousName || '—'}</small>}</th>
        <td><span className={`status${entry.source === 'invoice' ? ' success' : ''}`}>
          {entry.source === 'manual' ? 'Ručno' : 'Ulazna faktura'}</span>
          {!entry.confirmed && <small>Upis nije potvrđen</small>}</td>
        <td className="number">{Number(entry.delta) > 0 ? '+' : ''}{quantity(entry.delta)}{entry.unit ? ` ${entry.unit}` : ''}</td>
        <td className="number">{quantity(entry.previous)}</td>
        <td className="number">{quantity(entry.quantity)}</td>
        <td>{entry.actor || '—'}</td>
        <td>{entry.documentKey ? <Link to={`/fakture/${encodeURIComponent(entry.documentKey)}`}>
          {entry.documentNumber || entry.documentKey}</Link> : '—'}
          {entry.reference && <small>{entry.reference}</small>}</td>
      </tr>)}
    </RecordTable>
    {(page > 1 || result?.data?.hasMore) && <nav className="warehouse-pages" aria-label="Stranice evidencije">
      <button className="button secondary" type="button" disabled={page === 1} onClick={() => onPageChange(page - 1)}>Prethodna</button>
      <button className="button secondary" type="button" disabled={!result?.data?.hasMore || page === 10000}
        onClick={() => onPageChange(page + 1)}>Sljedeća</button>
    </nav>}
  </>;
}
