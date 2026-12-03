import { useCallback, useEffect, useRef, useState, type RefObject } from 'react';
import { api, ApiError } from './api';

type PageInfo = { page: number; hasMore: boolean };
type ListState<P> = { path: string; pages: P[]; busy: boolean; error?: Error };
type RequestScope = { controller: AbortController; busy: boolean };

function pageUrl(path: string, page: number) {
  const [endpoint, query] = path.split('?');
  const params = new URLSearchParams(query);
  params.set('page', String(page));
  return `${endpoint}?${params}`;
}

export function useInfinitePages<P extends PageInfo>(
  path: string | null, onSessionExpired: () => void, delay = 0, needsRefresh?: (page: P) => boolean,
) {
  const [state, setState] = useState<ListState<P>>();
  const active = useRef<RequestScope | null>(null);
  const current = state?.path === path ? state : undefined;
  const last = current?.pages.at(-1);
  const loadPage = useCallback(async (scope: RequestScope, page: number) => {
    if (!path || scope.busy || scope.controller.signal.aborted) return;
    scope.busy = true;
    setState((value) => value?.path === path
      ? { ...value, busy: true, error: undefined } : { path, pages: [], busy: true });
    try {
      const data = await api<P>(pageUrl(path, page), { signal: scope.controller.signal });
      if (!scope.controller.signal.aborted) setState((value) => ({
        path, pages: page === 1 ? [data] : [...(value?.pages ?? []), data], busy: false,
      }));
    } catch (error) {
      if (scope.controller.signal.aborted) return;
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      setState((value) => value?.path === path ? { ...value, busy: false,
        error: error instanceof Error ? error : new Error('Učitavanje nije uspjelo.') } : value);
    } finally {
      scope.busy = false;
    }
  }, [path, onSessionExpired]);

  useEffect(() => {
    if (!path) return;
    const scope = { controller: new AbortController(), busy: false };
    active.current = scope;
    setState({ path, pages: [], busy: true });
    const timer = window.setTimeout(() => void loadPage(scope, 1), delay);
    return () => {
      scope.controller.abort();
      window.clearTimeout(timer);
      if (active.current === scope) active.current = null;
    };
  }, [path, delay, loadPage]);

  const refreshPages = needsRefresh ? current?.pages.filter(needsRefresh).map(({ page }) => page).join(',') : undefined;
  useEffect(() => {
    if (!path || !refreshPages) return;
    const source = path;
    const pages = new Set([1, ...refreshPages.split(',').map(Number)]);
    const controller = new AbortController();
    let timer: number;
    async function refresh() {
      try {
        const updated = await Promise.all([...pages].map((page) => api<P>(pageUrl(source, page), { signal: controller.signal })));
        if (!controller.signal.aborted) setState((value) => value?.path === source
          ? { ...value, pages: value.pages.map((page) => updated.find((data) => data.page === page.page) ?? page) } : value);
      } catch (error) {
        if (!controller.signal.aborted && error instanceof ApiError && error.status === 401) onSessionExpired();
      }
      if (!controller.signal.aborted) timer = window.setTimeout(refresh, 4000);
    }
    timer = window.setTimeout(refresh, 4000);
    return () => { controller.abort(); window.clearTimeout(timer); };
  }, [onSessionExpired, path, refreshPages]);

  const loadMore = useCallback(() => {
    if (active.current && !current?.busy && (!last || last.hasMore)) void loadPage(active.current, (last?.page ?? 0) + 1);
  }, [current?.busy, last, loadPage]);

  return {
    pages: current?.pages ?? [], initialLoading: (!current || current.busy) && !last,
    loadingMore: Boolean(last && current?.busy), error: current?.error,
    hasMore: Boolean(last?.hasMore), loadMore,
  };
}

export function collectRows<P, T>(pages: P[], rowsFor: (page: P) => T[], keyFor: (row: T) => string | number) {
  return [...new Map(pages.flatMap((page) => rowsFor(page).map((row) => [keyFor(row), row] as const))).values()];
}

export function InfiniteTail({ hasMore, loadingMore, error, loadMore, root }: {
  hasMore: boolean; loadingMore: boolean; error?: Error; loadMore: () => void; root?: RefObject<HTMLElement | null>;
}) {
  const marker = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const target = marker.current;
    if (!target || !hasMore || loadingMore || error) return;
    const observer = new IntersectionObserver(([entry]) => {
      if (entry.isIntersecting) loadMore();
    }, { root: root?.current ?? null, rootMargin: '0px 0px 140px 0px' });
    observer.observe(target);
    return () => observer.disconnect();
  }, [error, hasMore, loadingMore, loadMore, root]);

  if (!hasMore) return null;
  return <div ref={marker} className="infinite-tail">
    {loadingMore && <div role="status"><span className="visually-hidden">Učitavanje dodatnih rezultata…</span>
      <span className="skeleton-cell" aria-hidden="true" /></div>}
    {error && <div className="infinite-tail-error">
      <span role="alert">{error.message}</span>
      <button type="button" className="button secondary" onClick={loadMore}>Pokušaj ponovo</button>
    </div>}
  </div>;
}
