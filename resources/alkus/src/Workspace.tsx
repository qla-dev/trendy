import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowUpRight, Bot, CircleUserRound, FileScan, History, LogIn, LogOut, MessageCircle, Package, PanelLeftClose, PanelLeftOpen, ReceiptText, Rocket, SquarePen, Truck, UsersRound, Warehouse } from 'lucide-react';
import { Link, NavLink, useLocation, useNavigate, type Location } from 'react-router-dom';
import { api, ApiError, invoiceNumber, type Invoice, type InvoicePage, type Session } from './api';
import { enterContent, exitContent, prefersReducedMotion } from './contentTransition';
import { MonthlyScanUsage } from './MonthlyScanUsage';
import { useOptimizationProfiles } from './optimizationProfiles';
import { DropdownSkeleton } from './records';
import { useSuppliers } from './SupplierPicker';
import { InfiniteTail } from './InfiniteList';
import type { ConversationSummary } from './Chat';
import { formatDate, formatDateTime, formatPantheonKeyInput } from './format';
import { scanStatusLabels, type ScanSummary } from './ScanHistory';
import { ThemeToggle } from './ThemeToggle';
import type { RecentWarehouseArticles } from './Warehouse';
import alkusLogo from './alkus-logo.png';

const navigation = [
  { label: 'Ulazne fakture', to: '/fakture', icon: ReceiptText },
  { label: 'AI Usage', to: '/historija-skeniranja', icon: History },
  { label: 'LaraAI', to: '/', icon: Bot },
  { label: 'Dobavljači', to: '/dobavljaci', icon: Truck },
  { label: 'Korisnici', to: '/korisnici', icon: UsersRound },
  { label: 'Profil', to: '/profil', icon: CircleUserRound },
  { label: 'Skladište', to: '/skladiste', icon: Warehouse },
  { label: 'Optimizacije', to: '/optimizacije', icon: Rocket },
] as const;
type WorkspacePath = (typeof navigation)[number]['to'];
const dockingMedia = '(min-width: 56rem)';
function contentKey({ pathname, search }: Location, conversationId: string) {
  if (pathname === '/') return `/chat:${conversationId}`;
  const params = new URLSearchParams(search);
  if (pathname === '/historija-skeniranja' && params.get('view') === 'costs') return pathname + '?view=costs';
  if (pathname === '/dobavljaci' && params.get('optimized') === '1') return pathname + '?optimized=1';
  return pathname;
}

export function Workspace({ user, busy, onLogout, onSessionExpired, conversations, conversationId, scanUsageRevision, breadcrumb,
  conversationsLoading, conversationsError, onOpenConversation, onNewConversation, onLogin, children }: {
  user: Session['user'];
  busy: boolean;
  onLogout: () => void;
  onSessionExpired: () => void;
  conversations: ConversationSummary[];
  conversationId: string;
  conversationsLoading?: boolean;
  conversationsError?: string;
  scanUsageRevision: number;
  breadcrumb?: string;
  onOpenConversation: (id: string) => void;
  onNewConversation: () => void;
  onLogin?: () => void;
  children: (location: Location, actionSlot: HTMLDivElement | null, conversationId: string) => ReactNode;
}) {
  const [dockPreference, setDockPreference] = useState(() => localStorage.getItem('orderflow.sidebar.docked') === 'true');
  const [canDock, setCanDock] = useState(() => window.matchMedia(dockingMedia).matches);
  const [hovered, setHovered] = useState<WorkspacePath | null>(null);
  const [opened, setOpened] = useState<WorkspacePath | null>(null);
  const [dockPreview, setDockPreview] = useState<{ locationKey: string; section: WorkspacePath } | null>(null);
  const [invoices, setInvoices] = useState<Invoice[]>();
  const [invoiceError, setInvoiceError] = useState(false);
  const [recentScans, setRecentScans] = useState<ScanSummary[]>();
  const [scanError, setScanError] = useState(false);
  const [recentArticles, setRecentArticles] = useState<{ warehouse: string; data?: RecentWarehouseArticles }>();
  const [actionSlot, setActionSlot] = useState<HTMLDivElement | null>(null);
  const [accountOpen, setAccountOpen] = useState(false);
  const account = useRef<HTMLDivElement>(null);
  const accountTrigger = useRef<HTMLButtonElement>(null);
  const sidebar = useRef<HTMLDivElement>(null);
  const launcher = useRef<HTMLButtonElement>(null);
  const panelHeading = useRef<HTMLHeadingElement>(null);
  const panelContent = useRef<HTMLDivElement>(null);
  const location = useLocation();
  const navigate = useNavigate();
  const [displayed, setDisplayed] = useState({ location, conversationId });
  const displayedLocation = displayed.location;
  const requested = useRef(displayed);
  const content = useRef<HTMLDivElement>(null);
  const currentContent = contentKey(location, conversationId);
  const displayedContent = contentKey(displayedLocation, displayed.conversationId);
  const enteredContent = useRef(displayedContent);
  const focusViewToggle = useRef(false);
  const pageLocation = currentContent === displayedContent ? location : displayedLocation;
  const pageConversationId = currentContent === displayedContent ? conversationId : displayed.conversationId;
  const isChat = !user || pageLocation.pathname === '/' || pageLocation.pathname === '/chat';
  const isExtraction = Boolean(user) && pageLocation.pathname === '/obrada';
  const usesViewport = isChat || isExtraction;
  const activePath = isChat ? '/' : isExtraction ? '/historija-skeniranja' : pageLocation.pathname;
  const active = navigation.find(({ to }) => to === activePath) ?? navigation[0];
  const invoiceKey = !isExtraction && /^\/fakture\/([^/]+)$/.exec(pageLocation.pathname)?.[1];
  const currentBreadcrumb = breadcrumb || (invoiceKey ? formatPantheonKeyInput(decodeURIComponent(invoiceKey)) : '');
  const extractionScan = isExtraction ? new URLSearchParams(pageLocation.search).get('scan') : null;
  const sectionHref = isExtraction
    ? extractionScan ? `/obrada?scan=${encodeURIComponent(extractionScan)}` : '/obrada'
    : invoiceKey ? '/fakture' : active.to;
  const docked = Boolean(user) && dockPreference && canDock;
  const dockedSection = dockPreview?.locationKey === location.key ? dockPreview.section : active.to;
  const panelSection = user ? (docked ? dockedSection : hovered ?? opened) : null;
  const panel = navigation.find(({ to }) => to === panelSection);
  const showInvoices = panel?.to === '/fakture';
  const showScans = panel?.to === '/historija-skeniranja';
  const showOptimizations = panel?.to === '/optimizacije';
  const showSuppliers = panel?.to === '/dobavljaci';
  const showWarehouse = panel?.to === '/skladiste';
  const warehouse = location.pathname === '/skladiste' ? new URLSearchParams(location.search).get('skladiste') ?? '' : '';
  const visibleArticles = recentArticles?.warehouse === warehouse ? recentArticles : undefined;
  const catalog = useOptimizationProfiles(showOptimizations);
  const supplierDirectory = useSuppliers('', onSessionExpired, 160, showSuppliers);

  useEffect(() => {
    if (!accountOpen) return;
    const outside = (event: PointerEvent) => {
      if (!account.current?.contains(event.target as Node)) setAccountOpen(false);
    };
    const escape = (event: KeyboardEvent) => {
      if (event.key !== 'Escape') return;
      setAccountOpen(false);
      accountTrigger.current?.focus();
    };
    document.addEventListener('pointerdown', outside);
    document.addEventListener('keydown', escape);
    return () => {
      document.removeEventListener('pointerdown', outside);
      document.removeEventListener('keydown', escape);
    };
  }, [accountOpen]);

  useEffect(() => {
    const media = window.matchMedia(dockingMedia);
    const resize = () => setCanDock(media.matches);
    resize();
    media.addEventListener('change', resize);
    return () => media.removeEventListener('change', resize);
  }, []);

  useEffect(() => {
    if (!panel || docked) return;
    const close = () => { setHovered(null); setOpened(null); };
    const outside = (event: PointerEvent) => {
      if (!sidebar.current?.contains(event.target as Node)) close();
    };
    const escape = (event: KeyboardEvent) => {
      if (event.key !== 'Escape') return;
      if (sidebar.current?.contains(document.activeElement)) launcher.current?.focus();
      close();
    };
    document.addEventListener('pointerdown', outside);
    document.addEventListener('keydown', escape);
    return () => {
      document.removeEventListener('pointerdown', outside);
      document.removeEventListener('keydown', escape);
    };
  }, [panel, docked]);

  useEffect(() => {
    if (!showInvoices) return;
    const controller = new AbortController();
    const timer = window.setTimeout(() => {
      setInvoiceError(false);
      api<InvoicePage>('invoices?sort=date&dir=desc', { signal: controller.signal })
        .then(({ invoices }) => { if (!controller.signal.aborted) setInvoices(invoices.slice(0, 8)); })
        .catch((error) => {
          if (controller.signal.aborted) return;
          if (error instanceof ApiError && error.status === 401) onSessionExpired();
          else setInvoiceError(true);
        });
    }, 160);
    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [showInvoices, onSessionExpired]);

  useEffect(() => {
    if (!showWarehouse) return;
    const controller = new AbortController();
    const timer = window.setTimeout(() => {
      const path = warehouse ? 'warehouse/recent?' + new URLSearchParams({ warehouse }) : 'warehouse/recent';
      api<RecentWarehouseArticles>(path, { signal: controller.signal })
        .then((data) => { if (!controller.signal.aborted) setRecentArticles({ warehouse, data }); })
        .catch((error) => {
          if (controller.signal.aborted) return;
          if (error instanceof ApiError && error.status === 401) onSessionExpired();
          else setRecentArticles({ warehouse });
        });
    }, 160);
    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [showWarehouse, warehouse, onSessionExpired]);

  useEffect(() => {
    if (!showScans) return;
    const controller = new AbortController();
    const timer = window.setTimeout(() => {
      setScanError(false);
      api<{ scans: ScanSummary[] }>('scans/recent', { signal: controller.signal })
        .then(({ scans }) => { if (!controller.signal.aborted) setRecentScans(scans); })
        .catch((error) => {
          if (controller.signal.aborted) return;
          if (error instanceof ApiError && error.status === 401) onSessionExpired();
          else setScanError(true);
        });
    }, 160);
    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [showScans, scanUsageRevision, onSessionExpired]);

  useLayoutEffect(() => {
    const next = { location, conversationId };
    requested.current = next;
    if (currentContent === displayedContent && (location !== displayedLocation || conversationId !== displayed.conversationId)) {
      setDisplayed(next);
    }
  }, [currentContent, displayedContent, location, displayedLocation, conversationId, displayed.conversationId]);

  useLayoutEffect(() => {
    if (currentContent === displayedContent) return;
    const panel = content.current;
    focusViewToggle.current = requested.current.location.pathname === displayedLocation.pathname
      && Boolean(document.activeElement?.matches('[data-content-toggle]'));
    if (!panel || prefersReducedMotion()) {
      setDisplayed(requested.current);
      return;
    }
    const exit = exitContent(panel);
    exit.onfinish = () => setDisplayed(requested.current);
    return () => exit.cancel();
  }, [currentContent, displayedContent, displayedLocation.pathname]);

  useLayoutEffect(() => {
    if (enteredContent.current === displayedContent) return;
    enteredContent.current = displayedContent;
    window.scrollTo(0, 0);
    if (focusViewToggle.current) {
      const toggle = content.current?.querySelector<HTMLElement>('[data-content-toggle][aria-pressed="true"]')
        ?? content.current?.querySelector<HTMLElement>('[data-content-toggle]');
      toggle?.focus({ preventScroll: true });
    }
    focusViewToggle.current = false;
    if (!content.current || prefersReducedMotion()) return;
    const enter = enterContent(content.current);
    return () => enter.cancel();
  }, [displayedContent]);

  function closePanel() {
    setHovered(null);
    setOpened(null);
  }

  function toggleDock() {
    localStorage.setItem('orderflow.sidebar.docked', String(!docked));
    setDockPreference(!docked);
    setDockPreview(docked || !panel ? null : { locationKey: location.key, section: panel.to });
    closePanel();
    if (docked) launcher.current?.focus();
  }

  return (
    <div className={`workspace${docked ? ' sidebar-docked' : ''}${usesViewport ? ' workspace-viewport' : ''}${isChat ? ' workspace-chat' : ''}`}>
      <div className="workspace-navigation" ref={sidebar} onPointerLeave={() => setHovered(null)}>
      <aside className="workspace-sidebar" aria-label="Navigacija radnog prostora">
        <div className="sidebar-brand">
          <button ref={launcher} className="icon-button sidebar-toggle" type="button" aria-label="LaraAI" title="LaraAI"
            aria-current={isChat ? 'page' : undefined} aria-expanded={panel?.to === '/'}
            aria-controls={panel?.to === '/' ? 'workspace-panel' : undefined}
            onPointerEnter={(event) => { if (user && !accountOpen && !docked && event.pointerType === 'mouse') setHovered('/'); }}
            onClick={() => {
              if (!user) { onLogin?.(); return; }
              if (location.pathname !== '/') {
                closePanel();
                navigate('/');
                return;
              }
              if (docked) {
                setDockPreview({ locationKey: location.key, section: '/' });
                panelHeading.current?.focus();
                return;
              }
              if (opened === '/') closePanel();
              else { setHovered(null); setOpened('/'); }
            }}>
            <Bot size={19} aria-hidden="true" />
          </button>
        </div>
        <nav aria-label="Glavni meni" className="sidebar-nav">
          {navigation.filter(({ to }) => to !== '/' && to !== '/korisnici' && to !== '/profil').map(({ icon: Icon, label, to }) => (
            <NavLink key={to} to={to} end={to === '/fakture'} aria-label={label} title={label}
              onPointerEnter={(event) => { if (user && !accountOpen && !docked && event.pointerType === 'mouse') setHovered(to); }}
              onClick={closePanel}
              className={`sidebar-item${(to === '/fakture' && location.pathname.startsWith('/fakture/'))
                || (to === '/historija-skeniranja' && isExtraction) ? ' active' : ''}`}>
              <Icon size={19} aria-hidden="true" />
            </NavLink>
          ))}
        </nav>
        <div className="sidebar-account" ref={account} onBlur={(event) => {
          if (!event.currentTarget.contains(event.relatedTarget)) setAccountOpen(false);
        }}>
          <button ref={accountTrigger} className="icon-button account-trigger" type="button" aria-label={user ? 'Meni računa' : 'Otvori prijavu'}
            aria-expanded={accountOpen} aria-controls={accountOpen ? 'workspace-account-menu' : undefined}
            onClick={() => { closePanel(); if (user) setAccountOpen(!accountOpen); else onLogin?.(); }}>
            <img src={alkusLogo} alt="" width="34" height="34" />
          </button>
          {user && accountOpen && <nav id="workspace-account-menu" className="account-popover" aria-label="Meni računa">
            <div className="account-popover-identity">
              <img src={alkusLogo} alt="" width="30" height="30" />
              <div><strong>{user.name}</strong><small>Alkus</small></div>
            </div>
            <Link to="/historija-skeniranja" className="workspace-panel-row" onClick={() => {
              setAccountOpen(false);
              accountTrigger.current?.focus();
            }}><History size={17} aria-hidden="true" />AI Usage</Link>
            <NavLink to="/profil" className="workspace-panel-row" onClick={() => {
              setAccountOpen(false);
              accountTrigger.current?.focus();
            }}><CircleUserRound size={17} aria-hidden="true" />Profil</NavLink>
            {user.canManageUsers && <Link to="/korisnici" className="workspace-panel-row" onClick={() => {
              setAccountOpen(false);
              accountTrigger.current?.focus();
            }}><UsersRound size={17} aria-hidden="true" />Korisnici</Link>}
            <button type="button" className="workspace-panel-row" onClick={onLogout} disabled={busy}>
              <LogOut size={17} aria-hidden="true" />{busy ? 'Odjava…' : 'Odjava'}
            </button>
          </nav>}
        </div>
      </aside>
      {panel && (
        <aside className="workspace-panel" id="workspace-panel" aria-labelledby="workspace-panel-title">
          <div className="workspace-panel-header">
            <h2 id="workspace-panel-title" ref={panelHeading} tabIndex={-1}>{panel.label}</h2>
            {canDock && <button className="icon-button" type="button" onClick={toggleDock}
              aria-label={docked ? 'Otkači panel' : 'Pričvrsti panel'} title={docked ? 'Otkači panel' : 'Pričvrsti panel'}>
              {docked ? <PanelLeftClose size={18} /> : <PanelLeftOpen size={18} />}
            </button>}
          </div>
          <div className="workspace-panel-content" ref={panelContent}>
            {panel.to === '/' ? <>
              <button className="workspace-panel-action" type="button" onClick={() => { closePanel(); onNewConversation(); }}>
                <SquarePen size={17} /> Novi razgovor
              </button>
              <h3>Nedavni razgovori</h3>
              {conversations.length ? <ul className="workspace-panel-list">
                {conversations.map(({ id, title }) => <li key={id}>
                  <button className="workspace-panel-row" type="button" aria-current={isChat && id === conversationId ? 'true' : undefined}
                    title={title} onClick={() => { closePanel(); onOpenConversation(id); }}>
                    <MessageCircle size={16} aria-hidden="true" /><span>{title}</span>
                  </button>
                </li>)}
              </ul> : conversationsLoading ? <DropdownSkeleton label="Učitavanje razgovora…" />
                : <p className="muted" role="status">{conversationsError || 'Još nema razgovora.'}</p>}
            </> : <>
              <Link className="workspace-panel-action" to={showWarehouse && warehouse
                ? panel.to + '?' + new URLSearchParams({ skladiste: warehouse }) : panel.to} onClick={closePanel}>
                <panel.icon size={17} aria-hidden="true" /> {showInvoices ? 'Sve ulazne fakture'
                  : showScans ? 'Sva skeniranja' : showOptimizations ? 'Sve optimizacije' : showSuppliers ? 'Svi dobavljači'
                    : showWarehouse ? 'Svi artikli' : panel.label}
                <ArrowUpRight size={15} aria-hidden="true" />
              </Link>
              {showWarehouse && <>
                <h3>Najnoviji artikli</h3>
                {!visibleArticles ? <DropdownSkeleton label="Učitavanje artikala…" detailed />
                  : !visibleArticles.data ? <p className="muted" role="status">Artikli trenutno nisu dostupni.</p>
                  : !visibleArticles.data.items.length ? <p className="muted">Nema artikala na skladištu.</p>
                  : <ul className="workspace-panel-list">
                    {visibleArticles.data.items.map(({ id, code, name }) => {
                      const filters = new URLSearchParams({ q: code.trim() });
                      if (visibleArticles.data?.warehouse) filters.set('skladiste', visibleArticles.data.warehouse);
                      return <li key={id}>
                        <Link className="workspace-panel-row" to={'/skladiste?' + filters} onClick={closePanel}>
                          <Package size={16} aria-hidden="true" />
                          <span><strong>{name?.trim() || code.trim()}</strong><small>{code.trim()}</small></span>
                        </Link>
                      </li>;
                    })}
                  </ul>}
              </>}
              {showInvoices && <>
                <h3>Najnovije fakture</h3>
                {invoiceError ? <p className="muted" role="status">Fakture trenutno nisu dostupne.</p>
                  : !invoices ? <DropdownSkeleton label="Učitavanje faktura…" detailed />
                  : !invoices.length ? <p className="muted">Nema ulaznih faktura.</p>
                  : <ul className="workspace-panel-list">
                    {invoices.map((invoice) => <li key={invoice.acKey}>
                      <Link className="workspace-panel-row" to={`/fakture/${encodeURIComponent(invoice.acKey)}`} onClick={closePanel}>
                        <ReceiptText size={16} aria-hidden="true" />
                        <span><strong>{invoice.acIssuer?.trim() || invoiceNumber(invoice)}</strong>
                          <small>{[invoiceNumber(invoice), invoice.acDoc1?.trim(), formatDate(invoice.adDate, '')].filter(Boolean).join(' · ')}</small>
                        </span>
                      </Link>
                    </li>)}
                  </ul>}
              </>}
              {showScans && <>
                <Link className="workspace-panel-action" to="/obrada" onClick={closePanel}>
                  <FileScan size={17} aria-hidden="true" /> Nova faktura
                  <ArrowUpRight size={15} aria-hidden="true" />
                </Link>
                <h3>Najnovija skeniranja</h3>
                {scanError ? <p className="muted" role="status">Skeniranja trenutno nisu dostupna.</p>
                  : !recentScans ? <DropdownSkeleton label="Učitavanje skeniranja…" detailed />
                  : !recentScans.length ? <p className="muted">Nema skeniranih faktura.</p>
                  : <ul className="workspace-panel-list">
                    {recentScans.map((scan) => <li key={scan.id}>
                      <Link className="workspace-panel-row" to={scan.status === 'completed' ? `/obrada?scan=${scan.id}` : panel.to} onClick={closePanel}>
                        <FileScan size={16} aria-hidden="true" />
                        <span><strong>{scan.sourceName}</strong>
                          <small>{formatDateTime(scan.historyAt ?? scan.createdAt)} · {scanStatusLabels[scan.workflowStatus ?? scan.status]}</small>
                        </span>
                      </Link>
                    </li>)}
                  </ul>}
              </>}
              {showOptimizations && <>
                <h3>Dobavljači</h3>
                {catalog.loading ? <DropdownSkeleton label="Učitavanje dobavljača…" detailed />
                  : catalog.failed ? <p className="muted" role="status">Optimizacije trenutno nisu dostupne.</p>
                  : <ul className="workspace-panel-list">
                  {Object.entries(catalog.profiles ?? {}).map(([id, { supplier, focus }]) => <li key={id}>
                    <Link className="workspace-panel-row" to={`/optimizacije?prompt=${encodeURIComponent(id)}#optimization-prompt`} onClick={closePanel}
                      aria-current={new URLSearchParams(location.search).get('prompt') === id ? 'true' : undefined}>
                      <Rocket size={16} aria-hidden="true" />
                      <span><strong>{supplier}</strong><small>{focus}</small></span>
                    </Link>
                  </li>)}
                </ul>}
              </>}
              {showSuppliers && <>
                <h3>Pantheon šifrarnik</h3>
                {supplierDirectory.initialLoading ? <DropdownSkeleton label="Učitavanje dobavljača…" detailed />
                  : !supplierDirectory.suppliers.length ? <p className="muted" role="status">
                    {supplierDirectory.error ? 'Dobavljači trenutno nisu dostupni.' : 'Nema dobavljača.'}
                  </p>
                    : <ul className="workspace-panel-list">
                      {supplierDirectory.suppliers.map(({ id, name, post, country, code }) => <li key={id}>
                        <Link className="workspace-panel-row" to={`/fakture?${new URLSearchParams({ supplierId: id, supplier: name })}`} onClick={closePanel}>
                          <Truck size={16} aria-hidden="true" />
                          <span><strong>{name}</strong><small>{[code, post, country].filter(Boolean).join(' · ')}</small></span>
                        </Link>
                      </li>)}
                    </ul>}
                <InfiniteTail {...supplierDirectory} root={panelContent} />
              </>}
            </>}
          </div>
        </aside>
      )}
      </div>
      <div className="workspace-main">
        <header className="workspace-topbar">
          <div className="workspace-identity"><Link to="/" className="wordmark">Orderflow<span>.ai</span></Link>
            {!docked && <span className="crumb"><Link className="crumb-link" to={sectionHref}>{isExtraction ? 'AI obrada' : active.label}</Link>
              {currentBreadcrumb && <> <span aria-hidden="true">›</span> {currentBreadcrumb}</>}</span>}</div>
          <div className="topbar-actions">
            <ThemeToggle />
            {user ? <>
            <MonthlyScanUsage revision={scanUsageRevision} />
            <button type="button" className="button secondary topbar-action" aria-label="Pitaj LaraAI"
              onClick={() => { closePanel(); onNewConversation(); }}><Bot size={17} aria-hidden="true" /><span>Pitaj LaraAI</span></button>
            <div className="topbar-action-slot" ref={setActionSlot}>
              {!isExtraction && <Link to="/obrada" className="button primary topbar-action" aria-label="Nova faktura" title="Nova faktura">
                <FileScan size={16} aria-hidden="true" /><span>Nova faktura</span>
              </Link>}
            </div>
            </> : <button type="button" className="button primary" onClick={onLogin}>
              <LogIn size={17} aria-hidden="true" />Prijavi se
            </button>}
          </div>
        </header>
        <main className="workspace-content" id="main-content">
          <div className="workspace-route" ref={content}>{children(pageLocation, actionSlot, pageConversationId)}</div>
        </main>
      </div>
    </div>
  );
}
