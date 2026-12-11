import { useCallback, useEffect, useLayoutEffect, useRef, useState, type FormEvent } from 'react';
import { ArrowUp, BarChart3, Bot, Database, Download, FileText, ListChecks, MessageCircle, Plus, ScanSearch, Shuffle, Table2, TrendingUp, type LucideIcon } from 'lucide-react';
import { Link, useLocation } from 'react-router-dom';
import Markdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import type { Root, RootContent } from 'mdast';
import { api, ApiError, postApi } from './api';
import { displayDecimal, formatDate } from './format';
import { pickChatPrompts, type Prompt } from './chatPrompts';
import { TableFrame } from './records';
import { TypewriterText } from './TypewriterText';
import { ChatChartFigure, type ChatChart } from './ChatCharts';
import { downloadWorkbook, type WorkbookExport } from './tableExport';

type InvoiceSource = { key: string; reference: string; url?: string; download?: boolean };
type FollowUp = { label: string; prompt: string };
export type ChatMessage = { role: 'user' | 'assistant'; content: string; sources?: InvoiceSource[]; suggestions?: FollowUp[]; charts?: ChatChart[] };
export type ConversationSummary = { id: string; title: string; updatedAt: string };
export type Conversation = ConversationSummary & { messages: ChatMessage[] };
export type ChatReply = { answer: string; sources: InvoiceSource[]; suggestions: FollowUp[]; charts?: ChatChart[] };
type ChatClient = {
  send: (body: { messages: ReturnType<typeof historyMessage>[]; conversationId?: string; revision: number; draft: string | null }, signal: AbortSignal, onMj2: () => void) => Promise<ChatReply>;
  load: (id: string, signal: AbortSignal) => Promise<Conversation>;
};

function ReportDownload({ url, label }: { url: string; label: string }) {
  const [pending, setPending] = useState(false);
  const [error, setError] = useState('');

  async function download() {
    setPending(true);
    setError('');
    try {
      const endpoint = new URL(url, window.location.origin);
      if (endpoint.origin !== window.location.origin) throw new Error();
      const response = await fetch(endpoint, { headers: { Accept: 'application/json' } });
      if (!response.ok) throw new Error();
      await downloadWorkbook(await response.json() as WorkbookExport);
    } catch {
      setError('Preuzimanje trenutno nije dostupno. Pokušajte ponovo.');
    } finally {
      setPending(false);
    }
  }

  return <>
    <button type="button" disabled={pending} aria-busy={pending} onClick={download}>
      <Download size={14} />{pending ? 'Priprema Excela…' : label}
    </button>
    {error && <span role="alert">{error}</span>}
  </>;
}

function historyMessage({ role, content, charts }: ChatMessage) {
  const chartContext = charts?.length ? `\n\nPodaci grafikona: ${JSON.stringify(charts)}`.slice(0, 3800) : '';
  return { role, content: content.slice(0, 5000 - chartContext.length) + chartContext };
}
const thinkingStepInterval = 2000;
type ThinkingMessage = { text: string; icon: LucideIcon };
const thinkingRows: [ThinkingMessage, ThinkingMessage, ThinkingMessage][] = [
  [
    { text: 'razmišlja…', icon: Bot },
    { text: 'čita tvoje pitanje…', icon: Bot },
    { text: 'određuje šta treba provjeriti…', icon: Bot },
  ],
  [
    { text: 'pristupa Pantheon bazi…', icon: Database },
    { text: 'analizira podatke…', icon: TrendingUp },
    { text: 'provjerava relevantne poslovne zapise…', icon: ScanSearch },
  ],
  [
    { text: 'priprema tabelarni pregled…', icon: Table2 },
    { text: 'provjerava kako prikazati podatke grafikonom…', icon: BarChart3 },
    { text: 'slaže najvažnije rezultate u pregled…', icon: ListChecks },
  ],
];
const messagesPerThinkingRow = thinkingRows[0].length;
const lastThinkingStep = thinkingRows.length * messagesPerThinkingRow - 1;
const mj2ThinkingRows: typeof thinkingRows = [
  [
    { text: 'istražuje specifikacije MJ2 izvještaja…', icon: Bot },
    { text: 'provjerava period i filtere…', icon: Bot },
    { text: 'određuje obuhvat izvještaja…', icon: Bot },
  ],
  [
    { text: 'čita podatke iz Pantheona…', icon: Database },
    { text: 'povezuje radne naloge i dokumente…', icon: ScanSearch },
    { text: 'obračunava vrijednosti izvještaja…', icon: TrendingUp },
  ],
  [
    { text: 'priprema sažetu tabelu…', icon: Table2 },
    { text: 'priprema podatke za Excel…', icon: BarChart3 },
    { text: 'priprema prikaz izvještaja…', icon: ListChecks },
  ],
];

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

function pickGreeting(options: string[], previous?: string) {
  const choices = options.filter((greeting) => greeting !== previous);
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

function Thinking({ name, mj2, onUpdate, onCycleComplete }: {
  name: string; mj2: boolean; onUpdate: () => void; onCycleComplete: () => void;
}) {
  const [step, setStep] = useState(0);
  const visible = Math.floor(step / messagesPerThinkingRow) + 1;
  useLayoutEffect(() => { onUpdate(); }, [visible, onUpdate]);
  useEffect(() => {
    const timer = window.setTimeout(() => {
      if (step === lastThinkingStep) onCycleComplete();
      else setStep(step + 1);
    }, thinkingStepInterval);
    return () => window.clearTimeout(timer);
  }, [step, onCycleComplete]);

  return <div role="status" aria-label={`${name} priprema odgovor`} aria-atomic="false">
    {(mj2 ? mj2ThinkingRows : thinkingRows).slice(0, visible).map((phrases, index) => {
      const messageIndex = Math.min(step - index * messagesPerThinkingRow, phrases.length - 1);
      const { text: phrase, icon: Icon } = phrases[messageIndex];
      const text = !mj2 && name === 'SaraAI' && step === 0 ? 'čita podatke…' : phrase;

      return <p className="chat-thinking" key={phrases[0].text}>
        <Icon size={18} aria-hidden="true" />
        <span key={text}>{name} {text}</span>
      </p>;
    })}
  </div>;
}

export default function Chat({ token, conversationId, messages, onMessages, drafts, onSessionExpired, onReplyCompleted, onRequireLogin,
  prefillQuestion, onPrefill, sidebar = false, name = 'LaraAI', greetingOptions = greetings,
  pickPrompts = pickChatPrompts, client, onNewConversation, sourceLinkTarget = '_parent' }: {
  token: string; messages: ChatMessage[]; onMessages: (messages: ChatMessage[]) => void;
  conversationId?: string;
  drafts: string | null; onSessionExpired: () => void;
  onReplyCompleted: () => void;
  onRequireLogin?: (question: string) => void;
  prefillQuestion?: string;
  onPrefill?: () => void;
  sidebar?: boolean;
  name?: string;
  greetingOptions?: string[];
  pickPrompts?: (previous?: Prompt[]) => Prompt[];
  client?: ChatClient;
  onNewConversation?: () => void;
  sourceLinkTarget?: '_parent' | '_blank';
}) {
  const location = useLocation();
  const [question, setQuestion] = useState(prefillQuestion ?? '');
  const [pending, setPending] = useState('');
  const [thinkingMj2, setThinkingMj2] = useState(false);
  const [typingIndex, setTypingIndex] = useState<number | null>(null);
  const [error, setError] = useState('');
  const [starters, setStarters] = useState(() => pickPrompts());
  const [greeting, setGreeting] = useState(() => pickGreeting(greetingOptions));
  const form = useRef<HTMLFormElement>(null);
  const textarea = useRef<HTMLTextAreaElement>(null);
  const history = useRef<HTMLDivElement>(null);
  const latestQuestion = useRef<HTMLElement>(null);
  const historyEnd = useRef<HTMLDivElement>(null);
  const followHistory = useRef(true);
  const automaticScrollTop = useRef<number | null>(null);
  const suggestionArea = useRef<HTMLDivElement>(null);
  const request = useRef<AbortController>(null);
  const thinkingCompletion = useRef<(() => void) | null>(null);
  const completeThinking = useCallback(() => {
    const finish = thinkingCompletion.current;
    thinkingCompletion.current = null;
    finish?.();
  }, []);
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

  useEffect(() => () => {
    request.current?.abort();
    completeThinking();
  }, [completeThinking]);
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
    if (!empty || sidebar) return;
    const timer = window.setInterval(() => {
      const area = suggestionArea.current;
      if (document.hidden || area?.matches(':hover') || area?.contains(document.activeElement)) return;
      setStarters(pickPrompts);
    }, 14000);
    return () => window.clearInterval(timer);
  }, [empty, sidebar, pickPrompts]);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const content = question.trim();
    if (!content || request.current) return;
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
    setThinkingMj2(false);
    setPending(content);
    const normalCycle = new Promise<void>((resolve) => { thinkingCompletion.current = resolve; });
    const onMj2 = () => {
      void normalCycle.then(() => {
        if (controller.signal.aborted || request.current !== controller) return;
        setThinkingMj2(true);
      });
    };
    try {
      const body = {
        messages: next.slice(-11).map(historyMessage),
        conversationId,
        revision: messages.length,
        draft: drafts,
      };
      const { answer, sources, suggestions, charts } = await (client
        ? client.send(body, controller.signal, onMj2)
        : postApi<ChatReply>('ai/chat', token, body, controller.signal));
      if (controller.signal.aborted) return;
      onReplyCompleted();
      setTypingIndex(next.length);
      onMessages([...next, { role: 'assistant', content: answer, sources, suggestions, charts }]);
    } catch (error) {
      if (controller.signal.aborted) return;
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else if (error instanceof ApiError && error.code === 'chat_revision_conflict' && conversationId) {
        try {
          const saved = await (client
            ? client.load(conversationId, controller.signal)
            : api<Conversation>(`ai/conversations/${conversationId}`, { signal: controller.signal }));
          if (controller.signal.aborted) return;
          onMessages(saved.messages);
          onReplyCompleted();
          if (saved.messages[messages.length]?.content === content) return;
          setError('Učitan je ažurirani razgovor. Ponovite slanje pitanja.');
        } catch {
          if (controller.signal.aborted) return;
          setError('Ažurirani razgovor trenutno nije dostupan.');
        }
      } else setError(error instanceof ApiError && error.status < 504 ? error.message : `${name} trenutno nije dostupna.`);
      setQuestion((current) => current || content);
    } finally {
      if (!controller.signal.aborted) {
        request.current = null;
        completeThinking();
        setPending('');
      }
    }
  }

  function startConversation() {
    if (onNewConversation) {
      onNewConversation();
      return;
    }
    onMessages([]);
    setTypingIndex(null);
    setStarters(pickPrompts);
    setGreeting((previous) => pickGreeting(greetingOptions, previous));
    setQuestion('');
    setError('');
    textarea.current?.focus({ preventScroll: true });
  }

  return (
    <section className={`chat-panel${empty ? ' chat-empty' : ''}`} aria-label={`Razgovor s ${name}`}>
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
                    {message.sources.map((source) => {
                      if (source.url && source.download) return <ReportDownload key={source.key} url={source.url} label={source.reference} />;
                      return source.url
                        ? <a key={source.key} href={source.url} target={sourceLinkTarget} rel="noopener" title={source.key}>
                          <FileText size={14} />{source.reference || source.key}
                        </a>
                        : <Link key={source.key} to={`/fakture/${source.key}`} title={source.key}><FileText size={14} />{source.reference || source.key}</Link>;
                    })}
                  </nav>}
                </> : <p>{message.content}</p>}
              </article>
            ))}
            {pending && <Thinking key={thinkingMj2 ? 'mj2' : 'normal'} name={name} mj2={thinkingMj2}
              onUpdate={scrollToReply} onCycleComplete={completeThinking} />}
            <div ref={historyEnd} aria-hidden="true" />
          </div>
        </div>
        {((empty && !sidebar) || followUps.length > 0) && <div className="chat-suggestions" ref={suggestionArea} role="group"
          aria-label={empty ? 'Početni prijedlozi' : 'Prijedlozi za nastavak razgovora'}>
          {empty && <div className="chat-welcome">
            <div className="workflow-icon"><Bot size={27} aria-hidden="true" /></div>
            <h2>{greeting}</h2>
          </div>}
          <div className="chat-prompt-row">
          <div className="prompt-grid">
            {empty ? starters.map(({ title, icon: Icon, text }) => (
              <button type="button" key={title} title={text}
                onClick={() => { setQuestion(text); textarea.current?.focus({ preventScroll: true }); }}>
                <Icon size={18} aria-hidden="true" /><span>{title}</span>
              </button>
            )) : followUps.map(({ label, prompt }) => (
              <button type="button" key={label} title={prompt} onClick={() => { setQuestion(prompt); textarea.current?.focus({ preventScroll: true }); }}>
                <MessageCircle size={16} aria-hidden="true" /><span>{label}</span>
              </button>
            ))}
          </div>
          {empty && <button type="button" className="icon-button prompt-shuffle" title="Drugi prijedlozi" aria-label="Drugi prijedlozi"
            onClick={() => setStarters(pickPrompts)}><Shuffle size={18} /></button>}
          </div>
        </div>}
        <form className="composer" ref={form} onSubmit={submit}>
          {error && <p className="notice" role="alert">{error}</p>}
          <div className="composer-input">
            {messages.length > 0 && <button type="button" className="icon-button" title="Novi razgovor" aria-label="Novi razgovor" disabled={!!pending}
              onClick={startConversation}><Plus size={19} /></button>}
            <textarea aria-label={`Pitanje za ${name}`} placeholder={`Pitaj ${name}…`} rows={1} ref={textarea} maxLength={3500}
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
