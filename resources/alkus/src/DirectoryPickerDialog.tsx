import { useEffect, useId, useRef } from 'react';
import { createPortal } from 'react-dom';
import { Check, Search, X, type LucideIcon } from 'lucide-react';
import { InfiniteTail, type useInfinitePages } from './InfiniteList';
import { DropdownSkeleton } from './records';
import './suppliers.css';

export type DirectoryOption = { id: string; name: string; details?: string };

export function DirectoryPickerDialog({ title, icon: Icon, searchLabel, placeholder, loadingLabel, emptyLabel,
  query, onQueryChange, list, options, selectedId, footer, onSelect, onClose }: {
  title: string; icon: LucideIcon; searchLabel: string; placeholder: string; loadingLabel: string; emptyLabel: string;
  query: string; onQueryChange: (query: string) => void;
  list: Pick<ReturnType<typeof useInfinitePages>, 'initialLoading' | 'error' | 'hasMore' | 'loadingMore' | 'loadMore'>;
  options: DirectoryOption[]; selectedId?: string;
  footer?: { label: string; option: DirectoryOption; disabled?: boolean };
  onSelect: (option: DirectoryOption) => void; onClose: () => void;
}) {
  const dialog = useRef<HTMLDialogElement>(null);
  const search = useRef<HTMLInputElement>(null);
  const results = useRef<HTMLDivElement>(null);
  const headingId = useId();

  useEffect(() => {
    dialog.current?.showModal();
    search.current?.focus();
    search.current?.select();
  }, []);

  function choose(option: DirectoryOption) {
    onSelect(option);
    dialog.current?.close();
  }

  return createPortal(<dialog className="supplier-modal" ref={dialog} aria-labelledby={headingId}
    onClose={onClose} onClick={(event) => { if (event.target === event.currentTarget) dialog.current?.close(); }}>
    <div className="supplier-modal-layout">
      <header>
        <span className="record-icon"><Icon size={19} aria-hidden="true" /></span>
        <h2 id={headingId}>{title}</h2>
        <button type="button" className="icon-button theme-toggle" aria-label="Zatvori odabir"
          onClick={() => dialog.current?.close()}><X size={18} aria-hidden="true" /></button>
      </header>
      <div className="supplier-modal-search">
        <Search size={17} aria-hidden="true" />
        <input ref={search} aria-label={searchLabel} placeholder={placeholder} value={query} maxLength={80}
          onChange={(event) => { onQueryChange(event.target.value); results.current?.scrollTo(0, 0); }}
          onKeyDown={(event) => {
            if (event.key !== 'ArrowDown') return;
            event.preventDefault();
            results.current?.querySelector<HTMLButtonElement>('.supplier-option')?.focus();
          }} />
      </div>
      <div className="supplier-modal-results" ref={results} aria-busy={list.initialLoading}>
        {list.initialLoading ? <DropdownSkeleton label={loadingLabel} detailed count={6} />
          : !options.length && list.error ? <p className="notice" role="alert">{list.error.message}</p>
            : options.length ? options.map((option) => <button className="supplier-option" type="button" key={option.id}
              aria-pressed={selectedId === option.id} onClick={() => choose(option)}>
              <Icon size={17} aria-hidden="true" />
              <span><strong>{option.name}</strong>{option.details && <small>{option.details}</small>}</span>
              {selectedId === option.id && <Check size={16} aria-hidden="true" />}
            </button>) : <p className="muted">{emptyLabel}</p>}
        <InfiniteTail {...list} root={results} />
      </div>
      {footer && <footer>
        <button type="button" className="button secondary" disabled={footer.disabled} onClick={() => choose(footer.option)}>{footer.label}</button>
      </footer>}
    </div>
  </dialog>, document.body);
}
