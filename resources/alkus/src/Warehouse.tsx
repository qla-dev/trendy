import { useEffect, useState } from 'react';
import { Check, ChevronDown, History, PencilLine, Warehouse as WarehouseIcon } from 'lucide-react';
import { useSearchParams } from 'react-router-dom';
import { api, ApiError } from './api';
import { formatNumber } from './format';
import { DropdownSkeleton, ExportButton, FilterPopover, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { fetchExport } from './tableExport';
import { StockAdjustment, type WarehouseStockItem } from './StockAdjustment';
import { WarehouseHistory, type WarehouseHistorySource } from './WarehouseHistory';
import './warehouse.css';

export type RecentWarehouseArticles = {
  warehouse: string | null;
  items: { id: number | string; code: string; name: string | null }[];
};

type WarehouseResult = {
  warehouses: string[];
  warehouse: string | null;
  items: WarehouseStockItem[];
  hasMore: boolean;
  canAdjustStock: boolean;
  adjustmentUnavailable: string | null;
};

export default function Warehouse({ token, onSessionExpired }: { token: string; onSessionExpired: () => void }) {
  const [params, setParams] = useSearchParams();
  const [anchor, setAnchor] = useState<HTMLButtonElement>();
  const [response, setResponse] = useState<{ key: string; stock?: WarehouseResult; error?: string }>();
  const [adjustment, setAdjustment] = useState<{ warehouse: string; item: WarehouseStockItem }>();
  const [stockRevision, setStockRevision] = useState(0);
  const [notice, setNotice] = useState<{ key: string; message: string }>();
  const selected = params.get('skladiste') ?? '';
  const query = params.get('q') ?? '';
  const page = Math.max(1, Math.min(10000, parseInt(params.get('page') ?? '', 10) || 1));
  const showingHistory = params.get('view') === 'history';
  const sourceParam = params.get('source');
  const source: WarehouseHistorySource = sourceParam === 'manual' || sourceParam === 'invoice' ? sourceParam : '';
  const stockPage = showingHistory ? 1 : page;
  const key = JSON.stringify([selected, query, stockPage]);
  const result = response?.key === key ? response : undefined;
  const canAdjustStock = Boolean(result?.stock?.canAdjustStock);
  const options = response?.stock?.warehouses ?? [];
  const currentWarehouse = selected || response?.stock?.warehouse || '';

  useEffect(() => {
    const request = new AbortController();
    const filter = new URLSearchParams({ q: query, page: String(stockPage) });
    if (selected) filter.set('warehouse', selected);
    api<WarehouseResult>('warehouse?' + filter, { signal: request.signal }).then((stock) => {
      if (!request.signal.aborted) setResponse({ key, stock });
    }).catch((error) => {
      if (request.signal.aborted) return;
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      setResponse((previous) => ({ key, stock: previous?.stock, error: 'Stanje skladišta trenutno nije dostupno.' }));
    });
    return () => request.abort();
  }, [selected, query, stockPage, key, onSessionExpired, stockRevision]);

  function updateFilter(name: string, value: string) {
    const next = new URLSearchParams(params);
    if (value) next.set(name, value);
    else next.delete(name);
    if (name !== 'page') next.delete('page');
    setParams(next, { replace: true });
  }

  return <section className="workspace-page">
    <ScreenHeader icon={WarehouseIcon} title={showingHistory ? 'Evidencija skladišta' : 'Skladište'}>
      <HeaderSearch label="Pretraži po šifri ili nazivu…" value={query} onSearch={(value) => updateFilter('q', value)} />
      <button type="button" className={'filter-pill warehouse-picker' + (selected ? ' chosen' : '')}
        aria-label={currentWarehouse ? 'Skladište: ' + currentWarehouse : 'Odaberi skladište'} aria-haspopup="dialog"
        aria-expanded={Boolean(anchor)} aria-controls={anchor ? 'warehouse-options' : undefined}
        onClick={(event) => setAnchor(anchor ? undefined : event.currentTarget)}>
        <WarehouseIcon size={16} aria-hidden="true" />
        <span>{currentWarehouse || 'Odaberi skladište'}</span>
        <ChevronDown size={14} aria-hidden="true" />
      </button>
      {anchor && <FilterPopover anchor={anchor} id="warehouse-options" title="Skladište" icon={WarehouseIcon}
        loading={!response} onClose={() => setAnchor(undefined)} onClear={selected ? () => {
          updateFilter('skladiste', '');
          setAnchor(undefined);
          anchor.focus({ preventScroll: true });
        } : undefined}>
        {!response ? <DropdownSkeleton label="Učitavanje skladišta…" /> : <div className="filter-options">
          {options.map((warehouse, index) => <button key={warehouse} type="button" aria-pressed={currentWarehouse === warehouse}
            data-filter-focus={currentWarehouse === warehouse || (!options.includes(currentWarehouse) && index === 0) ? '' : undefined}
            onClick={() => {
              updateFilter('skladiste', warehouse);
              setAnchor(undefined);
              anchor.focus({ preventScroll: true });
            }}>
            <WarehouseIcon size={16} aria-hidden="true" />
            <span>{warehouse}</span>
            {currentWarehouse === warehouse && <Check size={16} aria-hidden="true" />}
          </button>)}
          {!options.length && <p className="muted">Nema dostupnih skladišta.</p>}
        </div>}
      </FilterPopover>}
      <button className="button secondary" type="button" onClick={() => updateFilter('view', showingHistory ? '' : 'history')}>
        {showingHistory ? <WarehouseIcon size={16} aria-hidden="true" /> : <History size={16} aria-hidden="true" />}
        {showingHistory ? 'Stanje zaliha' : 'Evidencija'}
      </button>
      {!showingHistory && <ExportButton title={currentWarehouse || 'Skladište'} filename="alkus-skladiste" getData={(signal) => {
        const filters = new URLSearchParams();
        if (selected) filters.set('warehouse', selected);
        if (query) filters.set('q', query);
        return fetchExport('warehouse/export?' + filters, signal).catch((failure) => {
          if (failure instanceof ApiError && failure.status === 401) onSessionExpired();
          throw failure;
        });
      }} />}
    </ScreenHeader>
    {showingHistory ? <WarehouseHistory warehouse={selected} query={query} source={source} page={page}
      onSourceChange={(value) => updateFilter('source', value)} onPageChange={(value) => updateFilter('page', value > 1 ? String(value) : '')}
      onSessionExpired={onSessionExpired} /> : <>
    {notice?.key === key && <p className="status success" role="status">{notice.message}</p>}
    {!result?.error && result?.stock?.adjustmentUnavailable && <p className="muted">{result.stock.adjustmentUnavailable}</p>}
    <RecordTable title="Artikli" headings={['Šifra', 'Naziv artikla', 'JM', 'Stanje', 'Akcije']}
      fixedActions loading={!result}
      empty={result?.error ? <span role="alert">{result.error}</span> : !result?.stock?.items.length ? 'Nema artikala za prikaz.' : undefined}>
      {!result?.error && result?.stock?.items.map((item) => <tr key={item.id}>
        <th scope="row">{item.code.trim()}</th>
        <td>{item.name?.trim() || '—'}</td>
        <td>{item.unit?.trim() || '—'}</td>
        <td className="number">{formatNumber(item.quantity ?? 0, 0, 6)}</td>
        <td><div className="record-row-actions">
          <button className="button secondary warehouse-adjust-button" type="button" disabled={!canAdjustStock || !result.stock?.warehouse}
            title={result.stock?.adjustmentUnavailable || 'Ručno prilagodi zalihu'}
            aria-label={'Korekcija zalihe: ' + item.code.trim()} onClick={() => {
              if (!result.stock?.warehouse) return;
              setNotice(undefined);
              setAdjustment({ warehouse: result.stock.warehouse, item });
            }}><PencilLine size={16} aria-hidden="true" />Prilagodi</button>
        </div></td>
      </tr>)}
    </RecordTable>
    {(page > 1 || (!result?.error && result?.stock?.hasMore)) && <nav className="warehouse-pages" aria-label="Stranice artikala">
      <button className="button secondary" type="button" disabled={page === 1} onClick={() => updateFilter('page', page > 2 ? String(page - 1) : '')}>Prethodna</button>
      <button className="button secondary" type="button" disabled={page === 10000 || Boolean(result?.error) || !result?.stock?.hasMore}
        onClick={() => updateFilter('page', String(page + 1))}>Sljedeća</button>
    </nav>}
    {adjustment && <StockAdjustment item={adjustment.item} warehouse={adjustment.warehouse} token={token}
      onClose={() => setAdjustment(undefined)}
      onSessionExpired={onSessionExpired}
      onConflict={() => setStockRevision((revision) => revision + 1)}
      onSaved={({ name, quantity }) => {
        setResponse((previous) => previous?.stock?.warehouse === adjustment.warehouse
          ? { ...previous, stock: { ...previous.stock, items: previous.stock.items.map((item) => {
            if (item.id === adjustment.item.id) return { ...item, name, quantity };
            return item.code === adjustment.item.code ? { ...item, name } : item;
          }) } } : previous);
        setStockRevision((revision) => revision + 1);
        setNotice({ key, message: 'Promjene artikla su sačuvane.' });
        setAdjustment(undefined);
      }} />}
    </>}
  </section>;
}
