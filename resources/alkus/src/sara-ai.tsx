import { useEffect, useRef, useState, type MouseEvent } from 'react';
import { createPortal } from 'react-dom';
import { createRoot } from 'react-dom/client';
import { MemoryRouter, useNavigate } from 'react-router-dom';
import { Edit, MessageCircle } from 'lucide-react';
import Chat, { type ChatMessage, type ChatReply, type Conversation, type ConversationSummary } from './Chat';
import { ApiError, readProgressResponse } from './api';
import { pickSaraPrompts, saraGreetings } from './saraAiPrompts';
import './app.css';
import './sara-ai.css';

const base = document.querySelector<HTMLMetaElement>('meta[name="sara-ai-base"]')!.content;
const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')!.content;

async function saraResponse(path: string, options: RequestInit = {}): Promise<Response> {
  const response = await fetch(`${base}/${path}`, {
    ...options,
    headers: { Accept: 'application/json', ...options.headers },
  });
  if (!response.ok) {
    const data = await response.json().catch(() => null);
    throw new ApiError(response.status === 419 ? 401 : response.status, data?.message || 'Zahtjev nije uspio.', data?.code);
  }
  return response;
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  return (await saraResponse(path, options)).json();
}

function refreshTokens(value: number, delta = 0) {
  window.parent.dispatchEvent(new CustomEvent('ai-token-navbar:update', { detail: { value, delta } }));
}

const client = {
  async send(body: object, signal: AbortSignal, onMj2: () => void) {
    const response = await saraResponse('chat?progress=1', {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(body), signal,
    });
    type SaraReply = ChatReply & { tokenTotal: number };
    const result: SaraReply = response.headers.get('Content-Type')?.includes('application/x-ndjson')
      ? await readProgressResponse<SaraReply, { phase: string }>(response, 'reply', ({ phase }) => {
        if (phase === 'mj2') onMj2();
      }, 'SaraAI nije vratila odgovor.')
      : await response.json();
    refreshTokens(result.tokenTotal, 1);
    return result;
  },
  load: (id: string, signal: AbortSignal) => request<Conversation>(`conversations/${encodeURIComponent(id)}`, { signal }),
};

const host = window.parent.document;
const sidebar = host.querySelector('[data-menu-hover="false"] #main-menu-navigation');
const newConversationItem = sidebar?.querySelector('#sara-ai-new-conversation');

function syncTheme() {
  const dark = [host.documentElement, host.body].some((element) => element?.matches('.dark-layout'));
  document.documentElement.dataset.theme = dark ? 'dark' : 'light';
}
syncTheme();
const themeObserver = new MutationObserver(syncTheme);
for (const element of [host.documentElement, host.body]) {
  if (element) themeObserver.observe(element, { attributes: true, attributeFilter: ['class'] });
}

function SaraAi() {
  const navigate = useNavigate();
  const [thread, setThread] = useState<{ id: string; messages: ChatMessage[] }>(() => ({ id: crypto.randomUUID(), messages: [] }));
  const [conversations, setConversations] = useState<ConversationSummary[]>();
  const [historyRevision, setHistoryRevision] = useState(0);
  const [error, setError] = useState('');
  const [historyError, setHistoryError] = useState('');
  const selection = useRef<AbortController | null>(null);
  const initialConversation = useRef(new URL(window.parent.location.href).searchParams.get('conversation'));

  useEffect(() => {
    if (!sidebar) return;
    const controller = new AbortController();
    setHistoryError('');
    request<ConversationSummary[]>('conversations', { signal: controller.signal })
      .then(setConversations)
      .catch(() => { if (!controller.signal.aborted) setHistoryError('Razgovori trenutno nisu dostupni.'); });
    return () => controller.abort();
  }, [historyRevision]);

  useEffect(() => {
    if (initialConversation.current) void openConversation(initialConversation.current, false);
    return () => selection.current?.abort();
  }, []);

  function activateConversation(id?: string) {
    if (sidebar) {
      const page = new URL(window.parent.location.href);
      if (id) page.searchParams.set('conversation', id);
      else page.searchParams.delete('conversation');
      window.parent.history.replaceState(null, '', page);
      if (host.body.classList.contains('menu-open')) host.querySelector<HTMLElement>('.sidenav-overlay')?.click();
      window.focus();
    }
    navigate('/', { replace: true, state: { focusComposer: true } });
  }

  function newConversation() {
    selection.current?.abort();
    setError('');
    setHistoryError('');
    setThread({ id: crypto.randomUUID(), messages: [] });
    activateConversation();
  }

  async function openConversation(id: string, focusComposer = true) {
    selection.current?.abort();
    const controller = new AbortController();
    selection.current = controller;
    setHistoryError('');
    try {
      const conversation = await client.load(id, controller.signal);
      if (controller.signal.aborted) return;
      setThread({ id, messages: conversation.messages });
      setError('');
      if (focusComposer) activateConversation(id);
    } catch {
      if (!controller.signal.aborted) setHistoryError('Razgovor trenutno nije dostupan.');
    }
  }

  function select(event: MouseEvent<HTMLAnchorElement>, id?: string) {
    if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
    event.preventDefault();
    if (id) void openConversation(id);
    else newConversation();
  }

  return <>
    {newConversationItem && createPortal(
      <a className="d-flex align-items-center" href={base} aria-label="Novi razgovor" onClick={select}>
        <Edit className="feather" aria-hidden="true" /><span className="menu-title text-truncate">Novi razgovor</span>
      </a>,
      newConversationItem,
    )}
    {sidebar && createPortal(<>
      {conversations?.map(({ id, title }) => <li key={id} className={`nav-item${id === thread.id ? ' active' : ''}`} data-sara-ai-conversation>
        <a className="d-flex align-items-center" href={`${base}?conversation=${encodeURIComponent(id)}`}
          aria-current={id === thread.id ? 'page' : undefined} aria-label={title} onClick={(event) => select(event, id)}>
          <MessageCircle className="feather" aria-hidden="true" /><span className="menu-title text-truncate">{title}</span>
        </a>
      </li>)}
      {historyError ? <li className="sara-ai-nav-status" role="alert">{historyError}</li>
        : !conversations?.length && <li className="sara-ai-nav-status" role="status">
          {conversations ? 'Još nema razgovora.' : 'Učitavanje razgovora…'}
        </li>}
    </>, sidebar)}
    <main className="sara-ai-chat">
      {error && <p className="notice" role="alert">{error}</p>}
      <Chat key={thread.id} token={token} drafts={null} conversationId={thread.id} messages={thread.messages}
        onMessages={(messages) => {
          if (sidebar && messages.length) {
            const page = new URL(window.parent.location.href);
            page.searchParams.set('conversation', thread.id);
            window.parent.history.replaceState(null, '', page);
          }
          setThread((current) => current.id === thread.id ? { ...current, messages } : current);
        }}
        name="SaraAI" client={client} pickPrompts={pickSaraPrompts} greetingOptions={saraGreetings} sourceLinkTarget="_blank"
        onSessionExpired={() => setError('Sesija je istekla. Osvježite stranicu i prijavite se ponovo.')}
        onReplyCompleted={() => setHistoryRevision((revision) => revision + 1)} onNewConversation={newConversation} />
    </main>
  </>;
}

createRoot(document.getElementById('root')!).render(
  <MemoryRouter initialEntries={[{ pathname: '/', state: { focusComposer: true } }]}>
    <SaraAi />
  </MemoryRouter>,
);
