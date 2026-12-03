import { useCallback, useEffect, useLayoutEffect, useRef, useState, type FormEvent } from 'react';
import { ArrowUp, Bot, FileText, MessageCircle, Plus, Shuffle } from 'lucide-react';
import { Link, useLocation } from 'react-router-dom';
import Markdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import type { Root, RootContent } from 'mdast';
import { api, ApiError, postApi } from './api';
import { displayDecimal, formatDate } from './format';
import { pickChatPrompts } from './chatPrompts';
import { TableFrame } from './records';
import { TypewriterText } from './TypewriterText';
import { ChatChartFigure, type ChatChart } from './ChatCharts';

type InvoiceSource = { key: string; reference: string };
type FollowUp = { label: string; prompt: string };
export type ChatMessage = { role: 'user' | 'assistant'; content: string; sources?: InvoiceSource[]; suggestions?: FollowUp[]; charts?: ChatChart[] };
export type ConversationSummary = { id: string; title: string; updatedAt: string };
export type Conversation = ConversationSummary & { messages: ChatMessage[] };
type ChatReply = { answer: string; sources: InvoiceSource[]; suggestions: FollowUp[]; charts?: ChatChart[] };

function historyMessage({ role, content, charts }: ChatMessage) {
  const chartContext = charts?.length ? `\n\nPodaci grafikona: ${JSON.stringify(charts)}`.slice(0, 3800) : '';
  return { role, content: content.slice(0, 5000 - chartContext.length) + chartContext };
}
const thinkingPhrases = ['razmišlja…', 'obrađuje pitanje…', 'priprema odgovor…'];
const greetings = [
  'Šta želiš provjeriti?',
  'Kako ti mogu pomoći danas?',
  'Koju fakturu gledamo?',
  'Šta te zanima o nabavkama?',
  'Treba li ti pregled troškova?',
  'Odakle da počnemo?',
  'Koje iznose želiš uporediti?',
  'Tražiš podatke o dobavljaču?',
  'Šta da potražim u Pantheonu?',
  'Želiš li pregled faktura ili stavki?',
];

function pickGreeting(previous?: string) {
  const choices = greetings.filter((greeting) => greeting !== previous);
  return choices[Math.floor(Math.random() * choices.length)];
}

function fitTextarea(field: HTMLTextAreaElement | null) {
  if (!field) return;
  field.style.height = 'auto';
  field.style.height = `${field.scrollHeight}px`;
}

function localizeAnswer() {
  function visit(node: Root | RootContent, decimal = false) {
    if (node.type === 'text') {
      node.value = node.value.replace(/(?<![\w-])\d{4}-\d{2}-\d{2}(?![\w-])/g, (date) => formatDate(date, date));
      if (decimal && /^[+-]?\d+\.\d+(?:\s*[%A-Za-z]+)?$/.test(node.value.trim())) node.value = displayDecimal(node.value);
    } else if (node.type === 'table') {
      const numericColumns = node.children[0]?.children.map((cell) => cell.children.some((item) =>
        item.type === 'text' && /iznos|količin|cijen|rabat|osnovic|pdv|plaćan|trošak|zbir|ukupno/i.test(item.value)));
      for (const row of node.children.slice(1)) {
        row.children.forEach((cell, index) => visit(cell, numericColumns?.[index]));
      }
    } else if ('children' in node) {
      node.children.forEach((child) => visit(child, decimal));
    }
  }
  return (tree: Root) => visit(tree);
}

function renderMessage(content: string) {
  return <div className="chat-markdown"><Markdown skipHtml remarkPlugins={[remarkGfm, localizeAnswer]}
    components={{
      a: ({ children }) => <span>{children}</span>,
      img: () => null,
      table: ({ children }) => <TableFrame title="Tabela u odgovoru">
        <table className="data-table">{children}</table>
      </TableFrame>,
    }}>{content}</Markdown></div>;
}

function Thinking() {
  const [phrase, setPhrase] = useState(0);
  useEffect(() => {
    const timer = window.setInterval(() => setPhrase((current) => (current + 1) % thinkingPhrases.length), 4500);
    return () => window.clearInterval(timer);
  }, []);

  return (
    <p className="chat-thinking" role="status" aria-label="LaraAI priprema odgovor">
      <Bot size={18} aria-hidden="true" />
      <span aria-hidden="true">LaraAI {thinkingPhrases[phrase]}</span>
    </p>
  );
}

export default function Chat({ token, conversationId, messages, onMessages, drafts, onSessionExpired, onReplyCompleted, onRequireLogin,
  prefillQuestion, onPrefill }: {
  token: string; messages: ChatMessage[]; onMessages: (messages: ChatMessage[]) => void;
  conversationId?: string;
  drafts: string | null; onSessionExpired: () => void;
  onReplyCompleted: () => void;
  onRequireLogin?: (question: string) => void;
  prefillQuestion?: string;
  onPrefill?: () => void;
}) {
  const location = useLocation();
  const [question, setQuestion] = useState('');
  const [pending, setPending] = useState('');
  const [typingIndex, setTypingIndex] = useState<number | null>(null);
  const [error, setError] = useState('');
  const [withoutDrafts, setWithoutDrafts] = useState<string>();
  const [starters, setStarters] = useState(() => pickChatPrompts());
  const [greeting, setGreeting] = useState(() => pickGreeting());
  const form = useRef<HTMLFormElement>(null);
  const textarea = useRef<HTMLTextAreaElement>(null);
  const history = useRef<HTMLDivElement>(null);
  const latestQuestion = useRef<HTMLElement>(null);
  const historyEnd = useRef<HTMLDivElement>(null);
  const followHistory = useRef(true);
  const automaticScrollTop = useRef<number | null>(null);
  const suggestionArea = useRef<HTMLDivElement>(null);
  const request = useRef<AbortController>(null);
  const empty = messages.length === 0 && !pending;
  const questionIndex = pending ? messages.length : messages.length - 2;
  const followUps = !pending && typingIndex === null ? messages.at(-1)?.suggestions ?? [] : [];
  const scrollToReply = useCallback(() => {
    const panel = history.current;
    const question = latestQuestion.current;
    const end = historyEnd.current;
    if (!panel || !end) return;
    if (!question) {
      end.style.height = '';
      return;
    }
    const { paddingTop, paddingBottom } = getComputedStyle(panel);
    const questionStart = Math.max(0, question.offsetTop - parseFloat(paddingTop));
    // Leave enough space after a short answer to align the latest question at the top.
    end.style.height = `${Math.max(0, Math.ceil(questionStart + panel.clientHeight - end.offsetTop - parseFloat(paddingBottom)))}px`;
    if (!followHistory.current) return;
    panel.scrollTop = questionStart;
    automaticScrollTop.current = panel.scrollTop;
  }, []);
  const finishTyping = useCallback(() => setTypingIndex(null), []);

  useEffect(() => {
    if (!prefillQuestion) return;
    setQuestion(prefillQuestion);
    onPrefill?.();
  }, [onPrefill, prefillQuestion]);

  useEffect(() => () => request.current?.abort(), []);
  useLayoutEffect(() => {
    if (location.state?.focusComposer) textarea.current?.focus({ preventScroll: true });
  }, [location.key, location.state]);
  useLayoutEffect(() => { fitTextarea(textarea.current); }, [question]);
  useEffect(() => {
    const field = textarea.current;
    if (!field) return;
    let width = field.offsetWidth;
    const observer = new ResizeObserver(() => {
      if (field.offsetWidth === width) return;
      width = field.offsetWidth;
      fitTextarea(field);
    });
    observer.observe(field);
    return () => observer.disconnect();
  }, []);
  useLayoutEffect(() => {
    scrollToReply();
  }, [messages.length, pending, typingIndex, scrollToReply]);
  useEffect(() => {
    const panel = history.current;
    if (!panel) return;
    const observer = new ResizeObserver(scrollToReply);
    observer.observe(panel);
    return () => observer.disconnect();
  }, [scrollToReply]);
  useEffect(() => {
    if (!empty) return;
    const timer = window.setInterval(() => {
      const area = suggestionArea.current;
      if (document.hidden || area?.matches(':hover') || area?.contains(document.activeElement)) return;
      setStarters(pickChatPrompts);
    }, 14000);
    return () => window.clearInterval(timer);
  }, [empty]);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const content = question.trim();
    if (!content || pending) return;
    if (onRequireLogin) {
      onRequireLogin(content);
      return;
    }
    const controller = new AbortController();
    request.current = controller;
    const next: ChatMessage[] = [...messages, { role: 'user', content }];
    followHistory.current = true;
    setError('');
    setQuestion('');
    setPending(content);
    try {
      const { answer, sources, suggestions, charts } = await postApi<ChatReply>('ai/chat', token, {
        messages: next.slice(-11).map(historyMessage),
        conversationId,
        revision: messages.length,
        draft: location.state?.includeDrafts === true && withoutDrafts !== location.key ? drafts : null,
      }, controller.signal);
      if (controller.signal.aborted) return;
      onReplyCompleted();
      setTypingIndex(next.length);
      onMessages([...next, { role: 'assistant', content: answer, sources, suggestions, charts }]);
    } catch (error) {
      if (controller.signal.aborted) return;
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else if (error instanceof ApiError && error.code === 'chat_revision_conflict' && conversationId) {
        try {
          const saved = await api<Conversation>(`ai/conversations/${conversationId}`, { signal: controller.signal });
          if (controller.signal.aborted) return;
          onMessages(saved.messages);
          onReplyCompleted();
          if (saved.messages[messages.length]?.content === content) return;
          setError('Učitan je ažurirani razgovor. Ponovite slanje pitanja.');
        } catch {
          if (controller.signal.aborted) return;
          setError('Ažurirani razgovor trenutno nije dostupan.');
        }
      } else setError(error instanceof ApiError && error.status < 504 ? error.message : 'LaraAI trenutno nije dostupna.');
      setQuestion((current) => current || content);
    } finally {
      if (!controller.signal.aborted) setPending('');
    }
  }

  function startConversation() {
    onMessages([]);
    setTypingIndex(null);
    setStarters(pickChatPrompts);
    setGreeting(pickGreeting);
    setQuestion('');
    setError('');
    textarea.current?.focus({ preventScroll: true });
  }

  return (
    <section className={`chat-panel${empty ? ' chat-empty' : ''}`} aria-label="Razgovor s LaraAI">
        <div className="chat-body" ref={history} role="log" aria-label="Historija razgovora" tabIndex={empty ? undefined : 0}
          onScroll={({ currentTarget }) => {
            currentTarget.dataset.scrolled = String(currentTarget.scrollTop > 1);
            const previous = automaticScrollTop.current;
            if (previous !== null && Math.abs(previous - currentTarget.scrollTop) < 1) return;
            automaticScrollTop.current = null;
            followHistory.current = currentTarget.scrollHeight - currentTarget.scrollTop - currentTarget.clientHeight < 48;
          }}>
          <div className="chat-messages">
            {(pending ? [...messages, { role: 'user' as const, content: pending }] : messages).map((message, index) => (
              <article className={`chat-message ${message.role}`} key={index} ref={index === questionIndex ? latestQuestion : undefined}
                aria-busy={index === typingIndex || undefined}>
                {message.role === 'assistant' ? <>
                  {index === typingIndex
                    ? <TypewriterText text={message.content} render={renderMessage} onUpdate={scrollToReply} onComplete={finishTyping} />
                    : message.content && renderMessage(message.content)}
                  {index !== typingIndex && !!message.charts?.length && <div className="chat-charts">
                    {message.charts.map((chart, chartIndex) => <ChatChartFigure key={chartIndex} chart={chart} />)}
                  </div>}
                  {index !== typingIndex && !!message.sources?.length && <nav aria-label="Izvorni Pantheon dokumenti" className="chat-sources">
                    {message.sources.map((source) => <Link key={source.key} to={`/fakture/${source.key}`} title={source.key}><FileText size={14} />{source.reference || source.key}</Link>)}
                  </nav>}
                </> : <p>{message.content}</p>}
              </article>
            ))}
            {pending && <Thinking />}
            <div ref={historyEnd} aria-hidden="true" />
          </div>
        </div>
        {(empty || followUps.length > 0) && <div className="chat-suggestions" ref={suggestionArea} role="group"
          aria-label={empty ? 'Početni prijedlozi' : 'Prijedlozi za nastavak razgovora'}>
          {empty && <div className="chat-welcome">
            <div className="workflow-icon"><Bot size={27} aria-hidden="true" /></div>
            <h2>{greeting}</h2>
          </div>}
          <div className="chat-prompt-row">
          <div className="prompt-grid">
            {empty ? starters.map(({ title, icon: Icon, text }) => (
              <button type="button" key={title} title={text}
                onClick={() => { setQuestion(text); setWithoutDrafts(location.key); textarea.current?.focus({ preventScroll: true }); }}>
                <Icon size={18} aria-hidden="true" /><span>{title}</span>
              </button>
            )) : followUps.map(({ label, prompt }) => (
              <button type="button" key={label} title={prompt} onClick={() => { setQuestion(prompt); textarea.current?.focus({ preventScroll: true }); }}>
                <MessageCircle size={16} aria-hidden="true" /><span>{label}</span>
              </button>
            ))}
          </div>
          {empty && <button type="button" className="icon-button prompt-shuffle" title="Drugi prijedlozi" aria-label="Drugi prijedlozi"
            onClick={() => setStarters(pickChatPrompts)}><Shuffle size={18} /></button>}
          </div>
        </div>}
        <form className="composer" ref={form} onSubmit={submit}>
          {error && <p className="notice" role="alert">{error}</p>}
          <div className="composer-input">
            {messages.length > 0 && <button type="button" className="icon-button" title="Novi razgovor" aria-label="Novi razgovor" disabled={!!pending}
              onClick={startConversation}><Plus size={19} /></button>}
            <textarea aria-label="Pitanje za LaraAI" placeholder="Pitaj LaraAI…" rows={1} ref={textarea} maxLength={3500}
              value={question} onChange={(event) => setQuestion(event.target.value)}
              onKeyDown={(event) => {
                if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
                  event.preventDefault(); form.current?.requestSubmit();
                }
              }} />
            <button type="submit" className="icon-button send-button" aria-label="Pošalji pitanje" disabled={!question.trim() || !!pending}><ArrowUp size={21} /></button>
          </div>
        </form>
    </section>
  );
}
