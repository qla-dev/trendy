import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowUpRight, Bot, FileScan, History, LogOut, MessageCircle, PanelLeftClose, PanelLeftOpen, ReceiptText, Rocket, SquarePen, UsersRound } from 'lucide-react';
import { Link, NavLink, matchPath, useLocation, useNavigate, type Location } from 'react-router-dom';
import { api, ApiError, invoiceNumber, type Invoice, type InvoicePage, type Session } from './api';
import { enterContent, exitContent, prefersReducedMotion } from './contentTransition';
import { MonthlyScanUsage } from './MonthlyScanUsage';
import { optimizationProfiles } from './Optimizations';
import { formatDate, formatDateTime } from './format';
import { scanStatusLabels, type ScanSummary } from './ScanHistory';
import { ThemeToggle } from './ThemeToggle';
import alkusLogo from './alkus-logo.png';

const navigation = [
  { label: 'Ulazne fakture', to: '/', icon: ReceiptText },
  { label: 'AI Usage', to: '/historija-skeniranja', icon: History },
  { label: 'Optimizacije', to: '/optimizacije', icon: Rocket },
  { label: 'LaraAI', to: '/chat', icon: Bot },
  { label: 'Korisnici', to: '/korisnici', icon: UsersRound },
] as const;
type WorkspacePath = (typeof navigation)[number]['to'];
const dockingMedia = '(min-width: 56rem)';

export function Workspace({ user, busy, onLogout, onSessionExpired, conversations, conversationId, scanUsageRevision,
  onOpenConversation, onNewConversation, children }: {
  user: NonNullable<Session['user']>;
  busy: boolean;
  onLogout: () => void;
  onSessionExpired: () => void;
  conversations: { id: number; title: string }[];
  conversationId: number;
  scanUsageRevision: number;
  onOpenConversation: (id: number) => void;
  onNewConversation: () => void;
  children: (location: Location, actionSlot: HTMLDivElement | null) => ReactNode;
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
  const [actionSlot, setActionSlot] = useState<HTMLDivElement | null>(null);
  const sidebar = useRef<HTMLDivElement>(null);
  const launcher = useRef<HTMLButtonElement>(null);
  const panelHeading = useRef<HTMLHeadingElement>(null);
  const location = useLocation();
  const navigate = useNavigate();
  const [displayedLocation, setDisplayedLocation] = useState(location);
  const content = useRef<HTMLDivElement>(null);
  const enteredPath = useRef(location.pathname);
  const pageLocation = location.pathname === displayedLocation.pathname ? location : displayedLocation;
  const isChat = Boolean(matchPath('/chat', pageLocation.pathname));
  const isExtraction = pageLocation.pathname === '/obrada';
  const usesViewport = isChat || isExtraction;
  const active = navigation.find(({ to }) => to === (isExtraction ? '/historija-skeniranja' : pageLocation.pathname)) ?? navigation[0];
  const docked = dockPreference && canDock;
  const dockedSection = dockPreview?.locationKey === location.key ? dockPreview.section : active.to;
  const panelSection = docked ? dockedSection : hovered ?? opened;
  const panel = navigation.find(({ to }) => to === panelSection);
  const showInvoices = panel?.to === '/';
  const showScans = panel?.to === '/historija-skeniranja';
  const showOptimizations = panel?.to === '/optimizacije';
  const initials = user.name.trim().split(/\s+/).slice(0, 2).map((name) => name.charAt(0).toUpperCase()).join('');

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
        .then(({ invoices }) => setInvoices(invoices.slice(0, 8)))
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
    if (location.pathname === displayedLocation.pathname) {
      if (location !== displayedLocation) setDisplayedLocation(location);
      return;
    }
    const panel = content.current;
    if (!panel || prefersReducedMotion()) {
      setDisplayedLocation(location);
      return;
    }
    const exit = exitContent(panel);
    exit.onfinish = () => setDisplayedLocation(location);
    return () => exit.cancel();
  }, [location, displayedLocation]);

  useLayoutEffect(() => {
    if (enteredPath.current === displayedLocation.pathname) return;
    enteredPath.current = displayedLocation.pathname;
    if (!content.current || prefersReducedMotion()) return;
    const enter = enterContent(content.current);
    return () => enter.cancel();
  }, [displayedLocation.pathname]);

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
            aria-current={isChat ? 'page' : undefined} aria-expanded={panel?.to === '/chat'}
            aria-controls={panel?.to === '/chat' ? 'workspace-panel' : undefined}
            onPointerEnter={(event) => { if (!docked && event.pointerType === 'mouse') setHovered('/chat'); }}
            onClick={() => {
              if (location.pathname !== '/chat') {
                closePanel();
                navigate('/chat');
                return;
              }
              if (docked) {
                setDockPreview({ locationKey: location.key, section: '/chat' });
                panelHeading.current?.focus();
                return;
              }
              if (opened === '/chat') closePanel();
              else { setHovered(null); setOpened('/chat'); }
            }}>
            <Bot size={19} aria-hidden="true" />
          </button>
        </div>
        <nav aria-label="Glavni meni" className="sidebar-nav">
          {navigation.filter(({ to }) => to !== '/chat' && (to !== '/korisnici' || user.canManageUsers)).map(({ icon: Icon, label, to }) => (
            <NavLink key={to} to={to} end={to === '/'} aria-label={label} title={label}
              onPointerEnter={(event) => { if (!docked && event.pointerType === 'mouse') setHovered(to); }}
              onClick={closePanel}
              className={`sidebar-item${(to === '/' && location.pathname.startsWith('/fakture/'))
                || (to === '/historija-skeniranja' && isExtraction) ? ' active' : ''}`}>
              <Icon size={19} aria-hidden="true" />
            </NavLink>
          ))}
        </nav>
        <div className="sidebar-account">
          <span className="avatar" title={user.name} aria-label={user.name}>{initials || 'A'}</span>
          <button className="icon-button logout-button" type="button" onClick={onLogout} disabled={busy} aria-label="Odjava" title="Odjava"><LogOut size={18} /></button>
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
          <div className="workspace-panel-content">
            {panel.to === '/chat' ? <>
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
              </ul> : <p className="muted">Još nema razgovora.</p>}
            </> : <>
              <Link className="workspace-panel-action" to={panel.to} onClick={closePanel}>
                <panel.icon size={17} aria-hidden="true" /> {showInvoices ? 'Sve ulazne fakture'
                  : showScans ? 'Sva skeniranja' : showOptimizations ? 'Sve optimizacije' : panel.label}
                <ArrowUpRight size={15} aria-hidden="true" />
              </Link>
              {showInvoices && <>
                <h3>Najnovije fakture</h3>
                {invoiceError ? <p className="muted" role="status">Fakture trenutno nisu dostupne.</p>
                  : !invoices ? <p className="muted" role="status">Učitavanje faktura…</p>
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
                  : !recentScans ? <p className="muted" role="status">Učitavanje skeniranja…</p>
                  : !recentScans.length ? <p className="muted">Nema skeniranih faktura.</p>
                  : <ul className="workspace-panel-list">
                    {recentScans.map((scan) => <li key={scan.id}>
                      <Link className="workspace-panel-row" to={scan.status === 'completed' ? `/obrada?scan=${scan.id}` : panel.to} onClick={closePanel}>
                        <FileScan size={16} aria-hidden="true" />
                        <span><strong>{scan.sourceName}</strong>
                          <small>{formatDateTime(scan.historyAt ?? scan.createdAt)} · {scanStatusLabels[scan.status]}</small>
                        </span>
                      </Link>
                    </li>)}
                  </ul>}
              </>}
              {showOptimizations && <>
                <h3>Dobavljači</h3>
                <ul className="workspace-panel-list">
                  {Object.entries(optimizationProfiles).map(([id, { supplier, focus }]) => <li key={id}>
                    <Link className="workspace-panel-row" to={`/optimizacije?prompt=${encodeURIComponent(id)}#optimization-prompt`} onClick={closePanel}
                      aria-current={new URLSearchParams(location.search).get('prompt') === id ? 'true' : undefined}>
                      <Rocket size={16} aria-hidden="true" />
                      <span><strong>{supplier}</strong><small>{focus}</small></span>
                    </Link>
                  </li>)}
                </ul>
              </>}
            </>}
          </div>
        </aside>
      )}
      </div>
      <div className="workspace-main">
        <header className="workspace-topbar">
          <div className="workspace-identity"><img src={alkusLogo} width="29" height="29" alt="" /> <span className="workspace-name">Alkus</span><span className="crumb">{isExtraction ? 'AI obrada' : active.label}</span></div>
          <div className="topbar-actions">
            <ThemeToggle />
            <MonthlyScanUsage revision={scanUsageRevision} />
            <Link to="/chat" className="button secondary topbar-action" aria-label="Pitaj LaraAI"><Bot size={17} /><span>Pitaj LaraAI</span></Link>
            <div className="topbar-action-slot" ref={setActionSlot}>
              {!isExtraction && <Link to="/obrada" className="button primary topbar-action" aria-label="Nova faktura" title="Nova faktura">
                <FileScan size={16} aria-hidden="true" /><span>Nova faktura</span>
              </Link>}
            </div>
          </div>
        </header>
        <main className="workspace-content" id="main-content">
          <div className="workspace-route" ref={content}>{children(pageLocation, actionSlot)}</div>
        </main>
      </div>
    </div>
  );
}
