import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { Link, Navigate, Route, Routes, useLocation, useNavigate } from 'react-router-dom';
import { api, ApiError, postApi, type Session } from './api';
import OrderDashboard, { InvoiceDocument } from './OrderDashboard';
import Chat, { type ChatMessage } from './Chat';
import Extraction, { draftContext, type Review } from './Extraction';
import Optimizations from './Optimizations';
import ScanHistory from './ScanHistory';
import Users from './Users';
import { Workspace } from './Workspace';
import { ThemeToggle } from './ThemeToggle';
import alkusLogo from './alkus-logo.png';

function Login({ onLogin }: { onLogin: (login: string, password: string) => Promise<void> }) {
  const [pending, setPending] = useState(false);
  const [error, setError] = useState('');

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    setPending(true);
    setError('');
    try {
      await onLogin(String(data.get('login')), String(data.get('password')));
    } catch (error) {
      setError(error instanceof ApiError && [401, 419, 429].includes(error.status)
        ? error.message : 'Prijava trenutno nije dostupna.');
    } finally {
      setPending(false);
    }
  }

  return (
    <section className="login-panel">
      <div className="login-brand">
        <img src={alkusLogo} width="48" height="48" alt="" />
        <span>Alkus</span>
      </div>
      <h1>Prijava</h1>
      <form onSubmit={submit}>
        <label htmlFor="login">Korisničko ime ili e-mail</label>
        <input id="login" name="login" autoComplete="username" required maxLength={255} />
        <label htmlFor="password">Lozinka</label>
        <input id="password" name="password" type="password" autoComplete="current-password" required maxLength={255} />
        {error && <p className="notice" role="alert">{error}</p>}
        <button className="button primary" type="submit" disabled={pending}>{pending ? 'Prijava…' : 'Prijavi se'}</button>
      </form>
    </section>
  );
}

function AuthenticatedWorkspace({ session, busy, error, signOut, expireSession }: {
  session: Session & { user: NonNullable<Session['user']> };
  busy: boolean; error: string; signOut: () => void; expireSession: () => void;
}) {
  const [reviews, setReviews] = useState<Review[]>([]);
  const [scanUsageRevision, setScanUsageRevision] = useState(0);
  const [activeId, setActiveId] = useState<string | null>(null);
  const [conversationId, setConversationId] = useState(0);
  const [conversations, setConversations] = useState<{ id: number; messages: ChatMessage[] }[]>([]);
  const nextConversationId = useRef(1);
  const navigate = useNavigate();
  const messages = conversations.find(({ id }) => id === conversationId)?.messages ?? [];
  const refreshUsage = () => setScanUsageRevision((revision) => revision + 1);

  function openConversation(id: number) {
    setConversationId(id);
    navigate('/chat');
  }

  function startConversation() {
    openConversation(nextConversationId.current++);
  }

  function storeMessages(next: ChatMessage[]) {
    if (!next.length) {
      startConversation();
      return;
    }
    setConversations((current) => [{ id: conversationId, messages: next }, ...current.filter(({ id }) => id !== conversationId)]);
  }

  const recentConversations = conversations.map(({ id, messages }) => ({
    id, title: messages[0].content.replace(/\s+/g, ' '),
  }));
  const storeReview = useCallback((review: Review) => {
    setReviews((current) => current.some(({ id }) => id === review.id)
      ? current.map((currentReview) => currentReview.id === review.id ? review : currentReview)
      : [...current, review]);
  }, []);

  return (
    <Workspace user={session.user} busy={busy} onLogout={signOut} onSessionExpired={expireSession}
      conversations={recentConversations} conversationId={conversationId}
      scanUsageRevision={scanUsageRevision}
      onOpenConversation={openConversation} onNewConversation={startConversation}>
      {(location, actionSlot) => (
        <>
          {error && <p className="notice" role="alert">{error}</p>}
          <Routes location={location}>
            <Route path="/" element={<OrderDashboard onSessionExpired={expireSession} />} />
            <Route path="/fakture/:key" element={<InvoiceDocument onSessionExpired={expireSession} />} />
            <Route path="/obrada" element={<Extraction token={session.csrfToken} reviews={reviews} activeId={activeId} actionSlot={actionSlot}
              onSelect={setActiveId} onChange={storeReview} onSessionExpired={expireSession}
              onScanCompleted={refreshUsage} />} />
            <Route path="/optimizacije" element={<Optimizations />} />
            <Route path="/historija-skeniranja" element={<ScanHistory onSessionExpired={expireSession} />} />
            <Route path="/chat" element={<Chat key={conversationId} token={session.csrfToken} messages={messages} onMessages={storeMessages}
              drafts={reviews.length ? draftContext(reviews, activeId) : null} onSessionExpired={expireSession} onReplyCompleted={refreshUsage} />} />
            <Route path="/korisnici" element={session.user.canManageUsers ? <Users onSessionExpired={expireSession} /> : <Navigate to="/" replace />} />
            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </>
      )}
    </Workspace>
  );
}

export default function App() {
  const [session, setSession] = useState<Session | null>(null);
  const [sessionError, setSessionError] = useState('');
  const [signingOut, setSigningOut] = useState(false);
  const navigate = useNavigate();
  const location = useLocation();
  const expireSession = useCallback(() => {
    setSession((current) => current ? { ...current, user: null } : current);
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    api<Session>('session', { signal: controller.signal }).then(setSession).catch(() => {
      if (!controller.signal.aborted) setSessionError('Prijava trenutno nije dostupna.');
    });
    return () => controller.abort();
  }, []);

  async function sessionAction(path: 'login' | 'logout', body?: object) {
    try {
      return await postApi<Session>(path, session?.csrfToken ?? '', body ?? {});
    } catch (error) {
      if (error instanceof ApiError && error.status === 419) {
        setSession(await api<Session>('session'));
        throw new ApiError(419, 'Sesija je obnovljena. Ponovite zahtjev.');
      }
      throw error;
    }
  }

  async function signOut() {
    setSigningOut(true);
    setSessionError('');
    try {
      setSession(await sessionAction('logout'));
      navigate('/login', { replace: true });
    } catch (error) {
      setSessionError(error instanceof ApiError ? error.message : 'Odjava trenutno nije dostupna.');
    } finally {
      setSigningOut(false);
    }
  }

  if (session?.user) {
    if (location.pathname === '/login') return <Navigate to={location.state?.returnTo ?? '/'} replace />;
    return <AuthenticatedWorkspace session={{ ...session, user: session.user }} busy={signingOut}
      error={sessionError} signOut={signOut} expireSession={expireSession} />;
  }

  return (
    <>
      <header className="app-header">
        <div className="shell header-content">
          <Link to="/" className="wordmark">Orderflow<span>.ai</span></Link>
          <ThemeToggle />
        </div>
      </header>
      <main className="shell">
        {sessionError && <p className="notice" role="alert">{sessionError}</p>}
        {!session ? (!sessionError && <p role="status">Učitavanje…</p>) : (
          <Routes>
            <Route path="/login" element={
              <Login onLogin={async (login, password) => setSession(await sessionAction('login', { login, password }))} />
            } />
            <Route path="*" element={
              <Navigate to="/login" replace state={{ returnTo: location.pathname + location.search }} />
            } />
          </Routes>
        )}
      </main>
    </>
  );
}
