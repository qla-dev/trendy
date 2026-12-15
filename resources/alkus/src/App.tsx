import { useCallback, useEffect, useLayoutEffect, useRef, useState, type FormEvent } from 'react';
import { Navigate, Route, Routes, useLocation, useNavigate } from 'react-router-dom';
import { api, ApiError, postApi, type Session } from './api';
import OrderDashboard, { InvoiceDocument } from './OrderDashboard';
import Chat, { type ChatMessage, type Conversation, type ConversationSummary } from './Chat';
import Extraction, { type Review } from './Extraction';
import Optimizations from './Optimizations';
import ScanHistory from './ScanHistory';
import Profile from './Profile';
import Users from './Users';
import Suppliers from './Suppliers';
import Warehouse from './Warehouse';
import { Workspace } from './Workspace';

function Login({ onLogin, onDismiss, session, sessionError, onRetry }: {
  onLogin: (login: string, password: string) => Promise<void>;
  onDismiss: () => void;
  session: Session | null;
  sessionError: string;
  onRetry: () => void;
}) {
  const [pending, setPending] = useState(false);
  const [error, setError] = useState('');
  const dialog = useRef<HTMLDialogElement>(null);
  const username = useRef<HTMLInputElement>(null);
  const ready = session !== null;

  useLayoutEffect(() => {
    if (dialog.current && !dialog.current.open) dialog.current.showModal();
    username.current?.focus();
  }, [ready]);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending || !session) return;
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
    <dialog className="login-panel" ref={dialog} aria-labelledby="login-title" onCancel={(event) => {
      event.preventDefault();
      if (!pending) onDismiss();
    }}>
      <header className="login-header">
        <h1 id="login-title">Prijava u Orderflow<span>.ai</span></h1>
        <p>Skenirajte i provjerite ulazne fakture uz pomoć umjetne inteligencije.</p>
      </header>
      {session ? <form onSubmit={submit}>
        <label htmlFor="login">Korisničko ime ili e-mail</label>
        <input ref={username} id="login" name="login" autoComplete="username" required maxLength={255} />
        <label htmlFor="password">Lozinka</label>
        <input id="password" name="password" type="password" autoComplete="current-password" required maxLength={255} />
        {error && <p className="notice" role="alert">{error}</p>}
        <button className="button primary" type="submit" disabled={pending}>{pending ? 'Prijava…' : 'Prijavi se'}</button>
      </form> : sessionError ? <div className="login-retry">
        <p className="notice" role="alert">{sessionError}</p>
        <button className="button secondary" type="button" onClick={onRetry}>Pokušaj ponovo</button>
      </div> : <div className="session-loader" role="status"><span className="session-spinner" aria-hidden="true" />Učitavanje…</div>}
    </dialog>
  );
}

function AuthenticatedWorkspace({ session, busy, error, signOut, expireSession, guestQuestion, clearGuestQuestion }: {
  session: Session & { user: NonNullable<Session['user']> };
  busy: boolean; error: string; signOut: () => void; expireSession: () => void;
  guestQuestion: string; clearGuestQuestion: () => void;
}) {
  const [reviews, setReviews] = useState<Review[]>([]);
  const [scanUsageRevision, setScanUsageRevision] = useState(0);
  const [activeId, setActiveId] = useState<string | null>(null);
  const [conversationId, setConversationId] = useState<string>(() => crypto.randomUUID());
  const [conversations, setConversations] = useState<(ConversationSummary & { messages?: ChatMessage[] })[]>([]);
  const [conversationsLoading, setConversationsLoading] = useState(true);
  const [conversationsError, setConversationsError] = useState('');
  const [conversationError, setConversationError] = useState<{ id: string; message: string }>();
  const [conversationRevision, setConversationRevision] = useState(0);
  const navigate = useNavigate();
  const location = useLocation();
  const refreshUsage = () => setScanUsageRevision((revision) => revision + 1);
  const selectedConversation = conversations.find(({ id }) => id === conversationId);
  const selectedScanId = new URLSearchParams(location.search).get('scan');
  const selectedReview = selectedScanId ? reviews.find(({ id }) => id === selectedScanId) : undefined;
  const extractionBreadcrumb = location.pathname === '/obrada' && selectedReview
    ? selectedReview.draft.reference?.trim() || selectedReview.scan.invoice?.number || selectedReview.scan.sourceName : undefined;
  const needMessages = Boolean(selectedConversation && !selectedConversation.messages);

  useEffect(() => {
    const controller = new AbortController();
    api<{ conversations: ConversationSummary[] }>('ai/conversations', { signal: controller.signal })
      .then((data) => {
        if (controller.signal.aborted) return;
        setConversations((current) => [...current, ...(data.conversations ?? []).filter(({ id }) => !current.some((item) => item.id === id))]);
        setConversationsLoading(false);
      }).catch((error) => {
        if (controller.signal.aborted) return;
        if (error instanceof ApiError && error.status === 401) expireSession();
        else setConversationsError('Historija razgovora trenutno nije dostupna.');
        setConversationsLoading(false);
      });
    return () => controller.abort();
  }, [expireSession]);

  useEffect(() => {
    if (!needMessages) return;
    const controller = new AbortController();
    api<Conversation>(`ai/conversations/${conversationId}`, { signal: controller.signal }).then((saved) => {
      if (!controller.signal.aborted) setConversations((current) => current.map((item) => item.id === conversationId ? saved : item));
    }).catch((error) => {
      if (controller.signal.aborted) return;
      if (error instanceof ApiError && error.status === 401) expireSession();
      else setConversationError({ id: conversationId, message: 'Razgovor trenutno nije dostupan.' });
    });
    return () => controller.abort();
  }, [conversationId, conversationRevision, expireSession, needMessages]);

  function openConversation(id: string) {
    setConversationError(undefined);
    setConversationRevision((revision) => revision + 1);
    setConversationId(id);
    navigate('/');
  }

  function startConversation() {
    setConversationId(crypto.randomUUID());
    navigate('/', { state: { focusComposer: true } });
  }

  function storeMessages(id: string, next: ChatMessage[]) {
    if (!next.length) {
      startConversation();
      return;
    }
    setConversations((current) => [{
      id, title: current.find((conversation) => conversation.id === id)?.title ?? next[0].content.replace(/\s+/g, ' ').slice(0, 140),
      updatedAt: new Date().toISOString(), messages: next,
    }, ...current.filter((conversation) => conversation.id !== id)]);
  }

  const storeReview = useCallback((review: Review) => {
    setReviews((current) => current.some(({ id }) => id === review.id)
      ? current.map((currentReview) => currentReview.id === review.id ? review : currentReview)
      : [...current, review]);
  }, []);

  return (
    <Workspace user={session.user} busy={busy} onLogout={signOut} onSessionExpired={expireSession}
      conversations={conversations} conversationId={conversationId} conversationsLoading={conversationsLoading} conversationsError={conversationsError}
      scanUsageRevision={scanUsageRevision} breadcrumb={extractionBreadcrumb}
      onOpenConversation={openConversation} onNewConversation={startConversation}>
      {(location, actionSlot, displayedConversationId) => {
        const displayedConversation = conversations.find(({ id }) => id === displayedConversationId);
        const loadingConversation = displayedConversation && !displayedConversation.messages;
        return (
        <>
          {error && <p className="notice" role="alert">{error}</p>}
          <Routes location={location}>
            <Route path="/fakture" element={<OrderDashboard onSessionExpired={expireSession} />} />
            <Route path="/fakture/:key" element={<InvoiceDocument onSessionExpired={expireSession} token={session.csrfToken} />} />
            <Route path="/obrada" element={<Extraction token={session.csrfToken} reviews={reviews} activeId={activeId} actionSlot={actionSlot}
              onSelect={setActiveId} onChange={storeReview} onSessionExpired={expireSession}
              onScanCompleted={refreshUsage} onChatMessages={storeMessages} />} />
            <Route path="/optimizacije" element={<Optimizations />} />
            <Route path="/historija-skeniranja" element={<ScanHistory onSessionExpired={expireSession}
              canGenerateInvoice={session.user.canManageUsers} />} />
            <Route path="/profil" element={<Profile name={session.user.name} onSessionExpired={expireSession} />} />
            <Route path="/" element={loadingConversation
              ? conversationError?.id === displayedConversationId
                ? <p className="notice" role="alert">{conversationError.message} <button type="button" className="button secondary"
                  onClick={() => openConversation(displayedConversationId)}>Pokušaj ponovo</button></p>
                : <div className="session-loader" role="status"><span className="session-spinner" aria-hidden="true" />Učitavanje razgovora…</div>
              : <Chat key={displayedConversationId} token={session.csrfToken} conversationId={displayedConversationId}
              messages={displayedConversation?.messages ?? []}
              onMessages={(next) => storeMessages(displayedConversationId, next)}
              prefillQuestion={guestQuestion} onPrefill={clearGuestQuestion}
              drafts={null} onSessionExpired={expireSession} onReplyCompleted={refreshUsage} />} />
            <Route path="/chat" element={<Navigate to="/" state={location.state} replace />} />
            <Route path="/dobavljaci" element={<Suppliers token={session.csrfToken} canEdit={session.user.canEdit} onSessionExpired={expireSession} />} />
            <Route path="/skladiste" element={<Warehouse token={session.csrfToken} canEdit={session.user.canEdit} onSessionExpired={expireSession} />} />
            <Route path="/korisnici" element={session.user.canManageUsers ? <Users onSessionExpired={expireSession} /> : <Navigate to="/" replace />} />
            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </>
        );
      }}
    </Workspace>
  );
}

export default function App() {
  const [session, setSession] = useState<Session | null>(null);
  const [sessionError, setSessionError] = useState('');
  const [signingOut, setSigningOut] = useState(false);
  const [sessionRevision, setSessionRevision] = useState(0);
  const [dismissedLogin, setDismissedLogin] = useState<string | null>(null);
  const [guestQuestion, setGuestQuestion] = useState('');
  const navigate = useNavigate();
  const location = useLocation();
  const clearGuestQuestion = useCallback(() => setGuestQuestion(''), []);
  const expireSession = useCallback(() => {
    setDismissedLogin(null);
    setSession((current) => current ? { ...current, user: null } : current);
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    setSessionError('');
    api<Session>('session', { signal: controller.signal }).then((value) => {
      if (!controller.signal.aborted) setSession(value);
    }).catch(() => {
      if (!controller.signal.aborted) setSessionError('Prijava trenutno nije dostupna.');
    });
    return () => controller.abort();
  }, [sessionRevision]);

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
      setDismissedLogin(null);
      navigate('/', { replace: true });
    } catch (error) {
      setSessionError(error instanceof ApiError ? error.message : 'Odjava trenutno nije dostupna.');
    } finally {
      setSigningOut(false);
    }
  }

  if (session?.user) {
    if (location.pathname === '/login') return <Navigate to={location.state?.returnTo ?? '/'} replace />;
    return <AuthenticatedWorkspace session={{ ...session, user: session.user }} busy={signingOut}
      error={sessionError} signOut={signOut} expireSession={expireSession}
      guestQuestion={guestQuestion} clearGuestQuestion={clearGuestQuestion} />;
  }

  if (!session && !sessionError) return <main className="session-startup">
    <div className="session-loader" role="status"><span className="session-spinner" aria-hidden="true" />Učitavanje…</div>
  </main>;

  const openLogin = () => setDismissedLogin(null);

  return (
    <>
      <Workspace user={null} busy={false} onLogout={signOut} onSessionExpired={expireSession}
        conversations={[]} conversationId="" scanUsageRevision={0} onOpenConversation={openLogin}
        onNewConversation={openLogin} onLogin={openLogin}>
        {() => <Chat token="" messages={[]} onMessages={openLogin} drafts={null} onSessionExpired={expireSession}
          onReplyCompleted={openLogin} onRequireLogin={(question) => {
            setGuestQuestion(question);
            openLogin();
          }} />}
      </Workspace>
      {(session || sessionError || sessionRevision > 0) && dismissedLogin !== location.key && <Login
        session={session} sessionError={sessionError} onRetry={() => setSessionRevision((revision) => revision + 1)}
        onDismiss={() => setDismissedLogin(location.key)}
        onLogin={async (login, password) => setSession(await sessionAction('login', { login, password }))} />}
    </>
  );
}
