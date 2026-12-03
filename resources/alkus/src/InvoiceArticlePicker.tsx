import { useState } from 'react';
import { Package } from 'lucide-react';
import { DirectoryPickerDialog, type DirectoryOption } from './DirectoryPickerDialog';
import { collectRows, useInfinitePages } from './InfiniteList';

type ArticlePage = { articles: (DirectoryOption & { unit: string })[]; page: number; hasMore: boolean };

export function InvoiceArticlePicker({ name, selectedId, onSelect, onClose, onSessionExpired }: {
  name: string; selectedId?: string; onSelect: (article: DirectoryOption) => void;
  onClose: () => void; onSessionExpired: () => void;
}) {
  const [query, setQuery] = useState(() => name.slice(0, 80));
  const list = useInfinitePages<ArticlePage>('articles/search?' + new URLSearchParams({ q: query.trim() }), onSessionExpired, 240);
  const options = collectRows(list.pages, (page) => page.articles, (article) => article.id)
    .map((article) => ({ ...article, details: [article.id, article.unit].filter(Boolean).join(' · ') }));

  return <DirectoryPickerDialog title="Odaberi artikal" icon={Package} searchLabel="Pretraži artikle"
    placeholder="Pretraži po nazivu ili šifri…" loadingLabel="Učitavanje artikala…" emptyLabel="Nema artikala za ovu pretragu."
    query={query} onQueryChange={setQuery} list={list} options={options} selectedId={selectedId}
    footer={{ label: 'Koristi uneseni naziv', option: { id: '', name: query.trim() }, disabled: !query.trim() }}
    onSelect={onSelect} onClose={onClose} />;
}
