import { useLayoutEffect, useRef, useState } from 'react';
import { Bot, X } from 'lucide-react';
import Chat, { type ChatMessage } from './Chat';

export function ScanChatSidebar({ token, scanLabel, question, context, onClose, onMessages, onSessionExpired, onReplyCompleted }: {
  token: string; scanLabel: string; question: string; context: string;
  onClose: () => void; onMessages: (id: string, messages: ChatMessage[]) => void;
  onSessionExpired: () => void; onReplyCompleted: () => void;
}) {
  const panel = useRef<HTMLElement>(null);
  const [conversationId, setConversationId] = useState(() => crypto.randomUUID());
  const [messages, setMessages] = useState<ChatMessage[]>([]);

  useLayoutEffect(() => {
    const element = panel.current;
    if (!element) return;
    element.showPopover();
    element.querySelector('textarea')?.focus({ preventScroll: true });
    return () => { if (element.matches(':popover-open')) element.hidePopover(); };
  }, []);

  return <aside ref={panel} popover="manual" role="dialog" id="scan-chat-sidebar" className="scan-chat-sidebar"
    aria-labelledby="scan-chat-title" onKeyDown={(event) => {
      if (event.key !== 'Escape' || event.nativeEvent.isComposing) return;
      event.preventDefault();
      event.stopPropagation();
      onClose();
    }}>
    <header className="scan-chat-heading">
      <span className="record-icon"><Bot size={19} aria-hidden="true" /></span>
      <div><h2 id="scan-chat-title">LaraAI</h2><p className="muted" title={scanLabel}>{scanLabel}</p></div>
      <button className="icon-button theme-toggle" type="button" onClick={onClose} aria-label="Zatvori LaraAI"><X size={18} /></button>
    </header>
    <Chat sidebar token={token} conversationId={conversationId} messages={messages} drafts={context} prefillQuestion={question}
      onMessages={(next) => {
        setMessages(next);
        if (next.length) onMessages(conversationId, next);
        else setConversationId(crypto.randomUUID());
      }} onSessionExpired={onSessionExpired} onReplyCompleted={onReplyCompleted} />
  </aside>;
}
