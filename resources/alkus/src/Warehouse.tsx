import { useEffect, useState, type ChangeEvent, type FormEvent } from 'react';
import { Check, ChevronDown, History, PencilLine, Plus, Save, Warehouse as WarehouseIcon } from 'lucide-react';
import { useSearchParams } from 'react-router-dom';
import { api, ApiError, postApi } from './api';
import { formatNumber } from './format';
import { DropdownSkeleton, ExportButton, FilterPopover, HeaderSearch, RecordTable, ScreenHeader } from './records';
import { fetchExport } from './tableExport';
import { CenteredFormDialog, StockAdjustment, type WarehouseStockItem } from './StockAdjustment';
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

type ArticleForm = { code: string; name: string; unit: string; vatPct: string };

function WarehouseArticleDialog({ token, warehouse, onSaved, onClose, onSessionExpired }: {
  token: string; warehouse: string; onSaved: (article: { code: string; name: string }) => void;
  onClose: () => void; onSessionExpired: () => void;
}) {
  const [form, setForm] = useState<ArticleForm>({ code: '', name: '', unit: '', vatPct: '17' });
  const [pending, setPending] = useState(false);
  const [error, setError] = useState('');
  const [autoCodePreview, setAutoCodePreview] = useState('');
  const [codePreviewError, setCodePreviewError] = useState(false);
  const name = form.name.trim();
  const unit = form.unit.trim();
  const canSave = Boolean(name && unit);

  useEffect(() => {
    const controller = new AbortController();
    api<{ code: string }>('warehouse/article-code-preview', { signal: controller.signal }).then((result) => {
      if (!controller.signal.aborted) setAutoCodePreview(result.code);
    }).catch((failure: Error) => {
      if (controller.signal.aborted) return;
      if (failure instanceof ApiError && [401, 419].includes(failure.status)) onSessionExpired();
      else setCodePreviewError(true);
    });
    return () => controller.abort();
  }, [onSessionExpired]);

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending || !canSave) return;
    setPending(true);
    setError('');
    try {
      const article = await postApi<{ code: string; name: string }>('warehouse', token, {
        warehouse, code: form.code.trim(), name, unit, vatPct: Number(form.vatPct),
      });
      onSaved(article);
    } catch (failure) {
      if (failure instanceof ApiError && [401, 419].includes(failure.status)) onSessionExpired();
      else setError(failure instanceof ApiError ? failure.message : 'Artikal nije moguće sačuvati.');
    } finally {
      setPending(false);
    }
  }

  return <CenteredFormDialog title="Dodaj artikal" icon={WarehouseIcon} pending={pending} onClose={onClose} onSubmit={save}>
    <dl className="stock-adjustment-details">
      <div><dt>Skladište</dt><dd>{warehouse}</dd></div>
      <div><dt>Početno stanje</dt><dd>0</dd></div>
      <div><dt>Artikal</dt><dd>{name || '—'}</dd></div>
      <div><dt>Šifra artikla</dt><dd>{form.code.trim() || autoCodePreview || (codePreviewError ? 'Pri čuvanju' : 'Učitavanje…')}</dd></div>
    </dl>
    <label htmlFor="article-code">Šifra (opcionalno)</label>
    <input id="article-code" maxLength={16} disabled={pending} placeholder="Automatski (MAT…)"
      value={form.code} onChange={(event: ChangeEvent<HTMLInputElement>) => setForm((current) => ({ ...current, code: event.target.value }))} />
    <label htmlFor="article-name">Naziv artikla</label>
    <input data-dialog-select id="article-name" maxLength={80} required aria-invalid={!name} disabled={pending}
      value={form.name} onChange={(event: ChangeEvent<HTMLInputElement>) => setForm((current) => ({ ...current, name: event.target.value }))} />
    <div className="supplier-form-row">
      <div><label htmlFor="article-unit">Jedinica mjere</label>
        <input id="article-unit" maxLength={10} required aria-invalid={!unit} disabled={pending} placeholder="npr. KOM, M, M2, KG"
          value={form.unit} onChange={(event: ChangeEvent<HTMLInputElement>) => setForm((current) => ({ ...current, unit: event.target.value }))} /></div>
      <div><label htmlFor="article-vat">PDV</label>
        <select id="article-vat" disabled={pending} value={form.vatPct}
          onChange={(event) => setForm((current) => ({ ...current, vatPct: event.target.value }))}>
          <option value="17">17%</option><option value="0">0%</option>
        </select></div>
    </div>
    <p className="muted" title="Artikal se dodaje u Pantheon šifrarnik i evidentira u skladištu (stanje 0).">
      Artikal se dodaje u Pantheon šifrarnik i evidentira u skladištu (stanje 0).
    </p>
    {error && <p className="notice" role="alert">{error}</p>}
    <footer className="stock-adjustment-actions">
      <button type="button" className="button secondary" data-dialog-dismiss disabled={pending}>Zatvori</button>
      <button type="submit" className="button primary" disabled={pending || !canSave}>
        <Save size={16} aria-hidden="true" />{pending ? 'Sačuvavanje…' : 'Sačuvaj'}
      </button>
    </footer>
  </CenteredFormDialog>;
}

export default function Warehouse({ token, canEdit, onSessionExpired }: { token: string; canEdit: boolean; onSessionExpired: () => void }) {
  const [params, setParams] = useSearchParams();
  const [anchor, setAnchor] = useState<HTMLButtonElement>();
  const [response, setResponse] = useState<{ key: string; stock?: WarehouseResult; error?: string }>();
  const [adjustment, setAdjustment] = useState<{ warehouse: string; item: WarehouseStockItem }>();
  const [stockRevision, setStockRevision] = useState(0);
  const [notice, setNotice] = useState<{ key: string; message: string }>();
  const [creating, setCreating] = useState(false);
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
      {!showingHistory && canEdit && <button type="button" className="button secondary" disabled={!currentWarehouse}
        onClick={() => setCreating(true)}><Plus size={17} aria-hidden="true" />Dodaj artikal</button>}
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
    {creating && currentWarehouse && <WarehouseArticleDialog token={token} warehouse={currentWarehouse}
      onClose={() => setCreating(false)} onSessionExpired={onSessionExpired}
      onSaved={(article) => {
        setStockRevision((revision) => revision + 1);
        setNotice({ key, message: `Artikal ${article.code} je dodan u skladište ${currentWarehouse}.` });
        setCreating(false);
      }} />}
    </>}
  </section>;
}
