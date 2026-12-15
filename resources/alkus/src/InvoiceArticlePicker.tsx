import { useState, type FormEvent } from 'react';
import { Package, Pencil, Save } from 'lucide-react';
import { ApiError, postApi } from './api';
import { DirectoryPickerDialog, type DirectoryOption } from './DirectoryPickerDialog';
import { collectRows, useInfinitePages } from './InfiniteList';
import { CenteredFormDialog } from './StockAdjustment';

type Article = DirectoryOption & { unit: string; classification?: string | null; vat?: number | null };
type ArticlePage = { articles: Article[]; page: number; hasMore: boolean; editEnabled?: boolean };

function ArticleRenameDialog({ token, code, name, onSaved, onClose, onSessionExpired }: {
  token: string; code: string; name: string;
  onSaved: (name: string) => void; onClose: () => void; onSessionExpired: () => void;
}) {
  const [value, setValue] = useState(name);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState('');
  const next = value.trim();

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending || !next || next === name.trim()) return;
    setPending(true);
    setError('');
    try {
      const result = await postApi<{ name: string }>('articles/update', token, { code, name: next });
      onSaved(result.name);
    } catch (failure) {
      if (failure instanceof ApiError && [401, 419].includes(failure.status)) onSessionExpired();
      else setError(failure instanceof ApiError ? failure.message : 'Naziv artikla nije moguće sačuvati.');
    } finally {
      setPending(false);
    }
  }

  return <CenteredFormDialog title="Izmijeni naziv artikla" icon={Pencil} pending={pending} onClose={onClose} onSubmit={save}>
    <dl className="stock-adjustment-details">
      <div><dt>Šifra</dt><dd>{code}</dd></div>
      <div><dt>Trenutni naziv</dt><dd>{name.trim() || '—'}</dd></div>
    </dl>
    <label htmlFor="article-rename">Naziv artikla</label>
    <input data-dialog-select id="article-rename" value={value} maxLength={80} required disabled={pending}
      aria-invalid={!next} onChange={(event) => setValue(event.target.value)} />
    <p className="muted" title="Naziv se mijenja u Pantheon šifrarniku i vrijedi za sve dokumente.">Naziv se mijenja u Pantheon šifrarniku i vrijedi za sve dokumente.</p>
    {error && <p className="notice" role="alert">{error}</p>}
    <footer className="stock-adjustment-actions">
      <button type="button" className="button secondary" data-dialog-dismiss disabled={pending}>Zatvori</button>
      <button type="submit" className="button primary" disabled={pending || !next || next === name.trim()}>
        <Save size={16} aria-hidden="true" />{pending ? 'Sačuvavanje…' : 'Sačuvaj'}
      </button>
    </footer>
  </CenteredFormDialog>;
}

export function InvoiceArticlePicker({ name, selectedId, token, onSelect, onClose, onSessionExpired }: {
  name: string; selectedId?: string; token?: string; onSelect: (article: DirectoryOption) => void;
  onClose: () => void; onSessionExpired: () => void;
}) {
  const [query, setQuery] = useState(() => name.slice(0, 80));
  const [renames, setRenames] = useState<Record<string, string>>({});
  const [editing, setEditing] = useState<{ id: string; name: string }>();
  const list = useInfinitePages<ArticlePage>('articles/search?' + new URLSearchParams({ q: query.trim() }), onSessionExpired, 240);
  const editEnabled = Boolean(token) && Boolean(list.pages[0]?.editEnabled);
  const options = collectRows(list.pages, (page) => page.articles, (article) => article.id)
    .map((article) => ({ ...article, name: renames[article.id] ?? article.name,
      details: [article.id, article.unit, article.classification,
        article.vat != null ? `PDV ${article.vat}%` : null].filter(Boolean).join(' · ') }));

  return <>
    <DirectoryPickerDialog title="Odaberi artikal" icon={Package} searchLabel="Pretraži artikle"
      placeholder="Pretraži po nazivu ili šifri…" loadingLabel="Učitavanje artikala…" emptyLabel="Nema artikala za ovu pretragu."
      query={query} onQueryChange={setQuery} list={list} options={options} selectedId={selectedId}
      footer={{ label: 'Koristi uneseni naziv', option: { id: '', name: query.trim() }, disabled: !query.trim() }}
      renderAction={editEnabled ? (option) => option.id ? <button type="button" className="icon-button supplier-option-edit"
        aria-label={`Izmijeni naziv: ${option.name}`} title="Izmijeni naziv artikla"
        onClick={() => setEditing({ id: option.id, name: option.name })}><Pencil size={15} aria-hidden="true" /></button> : null : undefined}
      onSelect={onSelect} onClose={onClose} />
    {editing && token && <ArticleRenameDialog token={token} code={editing.id} name={editing.name}
      onSaved={(saved) => { setRenames((current) => ({ ...current, [editing.id]: saved })); setEditing(undefined); }}
      onClose={() => setEditing(undefined)} onSessionExpired={onSessionExpired} />}
  </>;
}
