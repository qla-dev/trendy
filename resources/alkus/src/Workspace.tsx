import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowUpRight, Bot, FileScan, LogOut, MessageCircle, PanelLeftClose, PanelLeftOpen, ReceiptText, SquarePen, UsersRound } from 'lucide-react';
import { Link, NavLink, matchPath, useLocation, useNavigate, type Location } from 'react-router-dom';
import { api, ApiError, invoiceNumber, type Invoice, type InvoicePage, type Session } from './api';
import { ThemeToggle } from './ThemeToggle';
import alkusLogo from './alkus-logo.png';

const navigation = [
  { label: 'Ulazne fakture', to: '/', icon: ReceiptText },
  { label: 'AI obrada', to: '/obrada', icon: FileScan },
  { label: 'LaraAI', to: '/chat', icon: Bot },
  { label: 'Korisnici', to: '/korisnici', icon: UsersRound },
] as const;
type WorkspacePath = (typeof navigation)[number]['to'];
const dockingMedia = '(min-width: 56rem)';

export function Workspace({ user, busy, onLogout, onSessionExpired, conversations, conversationId,
  onOpenConversation, onNewConversation, children }: {
  user: NonNullable<Session['user']>;
  busy: boolean;
  onLogout: () => void;
  onSessionExpired: () => void;
  conversations: { id: number; title: string }[];
  conversationId: number;
  onOpenConversation: (id: number) => void;
  onNewConversation: () => void;
  children: (location: Location) => ReactNode;
}) {
  const [dockPreference, setDockPreference] = useState(() => localStorage.getItem('orderflow.sidebar.docked') === 'true');
  const [canDock, setCanDock] = useState(() => window.matchMedia(dockingMedia).matches);
  const [hovered, setHovered] = useState<WorkspacePath | null>(null);
  const [opened, setOpened] = useState<WorkspacePath | null>(null);
  const [dockPreview, setDockPreview] = useState<{ locationKey: string; section: WorkspacePath } | null>(null);
  const [invoices, setInvoices] = useState<Invoice[]>();
  const [invoiceError, setInvoiceError] = useState(false);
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
  const usesViewport = isChat || Boolean(matchPath('/obrada', pageLocation.pathname));
  const active = navigation.find(({ to }) => to === pageLocation.pathname) ?? navigation[0];
  const docked = dockPreference && canDock;
  const dockedSection = dockPreview?.locationKey === location.key ? dockPreview.section : active.to;
  const panelSection = docked ? dockedSection : hovered ?? opened;
  const panel = navigation.find(({ to }) => to === panelSection);
  const showInvoices = panel?.to === '/';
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

  useLayoutEffect(() => {
    if (location.pathname === displayedLocation.pathname) {
      if (location !== displayedLocation) setDisplayedLocation(location);
      return;
    }
    const panel = content.current;
    if (!panel || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setDisplayedLocation(location);
      return;
    }
    const { opacity, transform } = getComputedStyle(panel);
    const exit = panel.animate([{ opacity, transform }, { opacity: 0, transform: 'translateY(-10px)' }],
      { duration: 200, easing: 'ease-in', fill: 'forwards' });
    exit.onfinish = () => setDisplayedLocation(location);
    return () => exit.cancel();
  }, [location, displayedLocation]);

  useLayoutEffect(() => {
    if (enteredPath.current === displayedLocation.pathname) return;
    enteredPath.current = displayedLocation.pathname;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const enter = content.current?.animate([{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 1, transform: 'translateY(0)' }],
      { duration: 200, easing: 'ease-out' });
    return () => enter?.cancel();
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
              className={`sidebar-item${to === '/' && location.pathname.startsWith('/fakture/') ? ' active' : ''}`}>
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
                <panel.icon size={17} aria-hidden="true" /> {showInvoices ? 'Sve ulazne fakture' : panel.label}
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
                          <small>{[invoiceNumber(invoice), invoice.acDoc1?.trim(), invoice.adDate?.slice(0, 10).split('-').reverse().join('.')].filter(Boolean).join(' · ')}</small>
                        </span>
                      </Link>
                    </li>)}
                  </ul>}
              </>}
            </>}
          </div>
        </aside>
      )}
      </div>
      <div className="workspace-main">
        <header className="workspace-topbar">
          <div className="workspace-identity"><img src={alkusLogo} width="29" height="29" alt="" /> <span>Alkus</span><span className="crumb">{active.label}</span></div>
          <div className="topbar-actions">
            <ThemeToggle />
            <Link to="/chat" className="button secondary topbar-action" aria-label="Pitaj LaraAI"><Bot size={17} /><span>Pitaj LaraAI</span></Link>
          </div>
        </header>
        <main className="workspace-content" id="main-content">
          <div className="workspace-route" ref={content}>{children(pageLocation)}</div>
        </main>
      </div>
    </div>
  );
}
