import { cloneElement, isValidElement, useEffect, useLayoutEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Search, type LucideIcon } from 'lucide-react';
import './records.css';

export { ExportButton } from './ExportButton';

export function ScreenHeader({ icon: Icon, title, description, children }: {
  icon: LucideIcon; title: string; description?: ReactNode; children?: ReactNode;
}) {
  return <header className="record-header">
    <div className="record-title"><span className="record-icon"><Icon size={20} aria-hidden="true" /></span>
      <div><h1>{title}</h1>{description && <p>{description}</p>}</div>
    </div>
    {children && <div className="record-actions">{children}</div>}
  </header>;
}

export function HeaderSearch({ label, value, onSearch }: { label: string; value: string; onSearch: (value: string) => void }) {
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onSearch(String(new FormData(event.currentTarget).get('q') ?? '').trim());
  }
  return <form className="record-search" role="search" onSubmit={submit} key={value}>
    <input name="q" aria-label={label} placeholder={label} maxLength={80} defaultValue={value} />
    <button type="submit" className="icon-button" aria-label="Pretraži"><Search size={18} /></button>
  </form>;
}

export function TableFrame({ title, children, stickyHeading, tableClassName = '', columnCount }: {
  title: string; children: ReactNode; stickyHeading?: ReactNode; tableClassName?: string; columnCount?: number;
}) {
  const frame = useRef<HTMLDivElement>(null);
  const header = useRef<HTMLDivElement>(null);
  const [widths, setWidths] = useState<number[]>([]);
  const hasHeading = Boolean(stickyHeading);

  useLayoutEffect(() => {
    const element = frame.current;
    if (!element || !hasHeading) return;
    const cells = Array.from(element.querySelectorAll('thead th'));
    const measure = () => {
      const next = cells.map((cell) => cell.getBoundingClientRect().width);
      setWidths((previous) => previous.length === next.length && previous.every((width, index) => width === next[index])
        ? previous : next);
    };
    const observer = new ResizeObserver(measure);
    observer.observe(element);
    cells.forEach((cell) => observer.observe(cell));
    measure();
    return () => observer.disconnect();
  }, [columnCount, hasHeading]);

  function syncHeader() {
    if (header.current && frame.current && header.current.scrollLeft !== frame.current.scrollLeft) {
      header.current.scrollLeft = frame.current.scrollLeft;
    }
  }
  useLayoutEffect(syncHeader, [widths]);

  return <div className="table-stack">
    {stickyHeading && widths.length > 0 && <div className="table-sticky-heading" aria-hidden="true">
      <div className="table-sticky-window" ref={header} onMouseDown={(event) => event.preventDefault()}>
        <table className={tableClassName} style={{ width: widths.reduce((total, width) => total + width, 0) }}>
          <colgroup>{widths.map((width, index) => <col key={index} style={{ width }} />)}</colgroup>
          {stickyHeading}
        </table>
      </div>
    </div>}
    <div className="data-frame" ref={frame} role="region" aria-label={title} tabIndex={0} onScroll={hasHeading ? syncHeader : undefined}>
      {children}
    </div>
  </div>;
}

export function DropdownSkeleton({ label, detailed = false, count = 4 }: { label: string; detailed?: boolean; count?: number }) {
  return <div className={`dropdown-skeleton${detailed ? ' dropdown-skeleton-detailed' : ''}`} role="status">
    <span className="visually-hidden">{label}</span>
    {Array.from({ length: count }, (_, index) => <div className="dropdown-skeleton-row" aria-hidden="true" key={index}>
      <span className="skeleton-cell dropdown-skeleton-icon" />
      <div><span className="skeleton-cell" style={{ width: `${46 + index % 3 * 12}%` }} />
        {detailed && <span className="skeleton-cell" style={{ width: `${64 + index % 3 * 11}%` }} />}</div>
    </div>)}
  </div>;
}

export function FilterPopover({ anchor, id, title, icon: Icon, onClear, onClose, children, loading = false }: {
  anchor: HTMLButtonElement; id: string; title: string; icon: LucideIcon;
  onClear?: () => void; onClose: () => void; children: ReactNode; loading?: boolean;
}) {
  const ref = useRef<HTMLDivElement>(null);
  useLayoutEffect(() => {
    const panel = ref.current;
    if (!panel) return;
    const gap = 10;
    function position() {
      if (!panel) return;
      const rect = anchor.getBoundingClientRect();
      const width = panel.offsetWidth;
      const below = window.innerHeight - rect.bottom - gap * 2;
      const above = rect.top - gap * 2;
      const placeAbove = panel.scrollHeight > below && above > below;
      const available = Math.max(0, placeAbove ? above : below);
      panel.style.maxHeight = `${available}px`;
      panel.style.left = `${Math.max(gap, Math.min(rect.left, document.documentElement.clientWidth - width - gap))}px`;
      panel.style.top = `${placeAbove ? rect.top - gap - panel.offsetHeight : rect.bottom + gap}px`;
    }
    const observer = new ResizeObserver(position);
    observer.observe(panel);
    window.addEventListener('resize', position);
    window.addEventListener('scroll', position, true);
    position();
    (panel.querySelector<HTMLElement>('[data-filter-focus]') ?? panel).focus({ preventScroll: true });
    return () => {
      observer.disconnect();
      window.removeEventListener('resize', position);
      window.removeEventListener('scroll', position, true);
    };
  }, [anchor, loading]);
  useEffect(() => {
    function dismiss(event: PointerEvent) {
      if (event.target instanceof Node && !ref.current?.contains(event.target) && !anchor.contains(event.target)
        && !(event.target instanceof Element && event.target.closest('.alkus-calendar'))) onClose();
    }
    document.addEventListener('pointerdown', dismiss);
    return () => document.removeEventListener('pointerdown', dismiss);
  }, [anchor, onClose]);

  return createPortal(<div ref={ref} id={id} className="filter-popover" role="dialog" aria-labelledby={id + '-title'} tabIndex={-1}
    onKeyDown={(event) => {
      if (event.key === 'Escape') {
        event.stopPropagation();
        onClose();
        anchor.focus({ preventScroll: true });
      }
    }}
    onBlur={(event) => {
      if (event.relatedTarget !== anchor && !event.currentTarget.contains(event.relatedTarget)
        && !(event.relatedTarget instanceof Element && event.relatedTarget.closest('.alkus-calendar'))
        && !(event.relatedTarget === null && document.querySelector('.alkus-calendar.open'))) onClose();
    }}>
    <div className="filter-popover-heading">
      <span id={id + '-title'}><Icon size={16} aria-hidden="true" />{title}</span>
      {onClear && <button type="button" onClick={onClear}>Obriši sve</button>}
    </div>
    {children}
  </div>, document.body);
}

export function RecordTable({ title, headings, children, className, loading = false, empty, fixedActions = false }: {
  title: string; headings: (string | { label: string; content: ReactNode; direction?: 'ascending' | 'descending' })[];
  children?: ReactNode; className?: string; loading?: boolean; empty?: ReactNode; fixedActions?: boolean;
}) {
  const table = useRef<HTMLTableElement>(null);
  const [skeletonRows, setSkeletonRows] = useState(10);
  useLayoutEffect(() => {
    const element = table.current;
    if (!loading || !element) return;
    const page = element.closest('.workspace-page');
    const main = element.closest('main');
    const viewport = element.closest('.workspace-viewport') !== null;
    const resize = () => {
      const firstRow = element.tBodies[0]?.rows[0];
      if (!firstRow) return;
      const rowBounds = firstRow.getBoundingClientRect();
      const padding = main ? parseFloat(getComputedStyle(main).paddingBottom) : 0;
      const list = viewport ? element.closest('.extraction-content') : null;
      const bottom = list?.getBoundingClientRect().bottom ?? document.documentElement.clientHeight;
      const available = bottom - Math.max(0, rowBounds.top + (list?.scrollTop ?? window.scrollY)) - (list ? 0 : padding) - 2;
      setSkeletonRows(Math.max(1, Math.min(10, Math.floor(available / rowBounds.height))));
    };
    resize();
    const observer = new ResizeObserver(resize);
    observer.observe(element);
    if (page) observer.observe(page);
    window.addEventListener('resize', resize);
    return () => { observer.disconnect(); window.removeEventListener('resize', resize); };
  }, [loading]);

  const tableClassName = `data-table${fixedActions ? ' has-fixed-actions' : ''}${className ? ' ' + className : ''}`;
  function tableHeading(sticky = false) {
    return <thead><tr>{headings.map((heading) => typeof heading === 'string'
      ? <th scope="col" key={heading}>{heading}</th>
      : <th scope="col" key={heading.label} aria-sort={heading.direction}>
        {sticky && isValidElement<{ tabIndex?: number }>(heading.content)
          ? cloneElement(heading.content, { tabIndex: -1 }) : heading.content}
      </th>)}</tr></thead>;
  }

  return <TableFrame title={title} stickyHeading={tableHeading(true)} tableClassName={tableClassName} columnCount={headings.length}>
    {loading && <span className="visually-hidden" role="status">Učitavanje podataka…</span>}
    <table ref={table} className={tableClassName} aria-busy={loading}>
      {tableHeading()}
      <tbody>{loading ? Array.from({ length: skeletonRows }, (_, row) => <tr className="table-skeleton" key={row} aria-hidden="true">
        {headings.map((heading, column) => <td key={typeof heading === 'string' ? heading : heading.label}>
          <span className="skeleton-cell" style={{ width: `${52 + ((row + column * 2) % 4) * 11}%` }} />
        </td>)}
      </tr>) : empty ? <tr><td className="table-empty" colSpan={headings.length}>{empty}</td></tr> : children}</tbody>
    </table>
  </TableFrame>;
}
