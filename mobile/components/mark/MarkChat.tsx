import { AppState } from 'react-native';
import { randomUUID } from 'expo-crypto';
import { caseHintsKey, caseStartOptionKey, conversationKey, conversationStorage } from '@/stores/conversationStorage';
import { caseTimerKey } from '@/lib/caseTimer';
import { CaseTimer } from '@/components/mark/CaseTimer';
import { CaseHintSheet } from '@/components/mark/CaseHintSheet';
import { useVoiceNote } from '@/lib/voiceNote';
import { isAutomaticPrompt, isLegacyTriagePrompt } from '@/lib/markPrompts';
import {
  forwardRef, useCallback, useContext, useEffect, useImperativeHandle, useMemo, useRef, useState,
  type ReactNode,
} from 'react';
import {
  ActivityIndicator, Pressable, StyleSheet, Text, View,
  type StyleProp, type TextStyle,
} from 'react-native';
import { router, useFocusEffect, useNavigation } from 'expo-router';
import { HeaderHeightContext } from 'expo-router/build/react-navigation/elements/Header/HeaderHeightContext';
import type { NativeStackNavigationProp } from 'expo-router/build/react-navigation/native-stack/types';
import type { ParamListBase } from 'expo-router/build/react-navigation/routers/types';
import { KeyboardChatScrollView, useReanimatedKeyboardAnimation, type KeyboardChatScrollViewRef } from 'react-native-keyboard-controller';
import * as Haptics from 'expo-haptics';
import { ChevronLeft, History, Lightbulb } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { skillName } from '@/i18n/catalogText';
import { useLanguage } from '@/context/LanguageContext';
import { createGlobalStyles } from '@/theme/styles';
import { FallbackTabHeader } from '@/components/common/TabHeader';
import { CONTENT_SNAP_POINTS, CustomBottomSheet, SheetContentFooter } from '@/components/common/Sheets';
import { AppButton } from '@/components/common/AppButton';
import { Badge } from '@/components/common/Badge';
import { BottomScrollEdgeProvider, useBottomScrollEdgeRef } from '@/components/common/BottomScrollEdge';
import { useScreenHeader } from '@/hooks/useScreenHeader';
import { useNativeIOSHeadersActive } from '@/lib/nativeTabBarPreference';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { TypingText } from '@/components/common/TypingText';
import { MarkCallBar } from '@/components/mark/MarkCallBar';
import {
  MarkComposer, type MarkComposerHandle,
} from '@/components/mark/MarkComposer';
import { SymptomsSheet } from '@/components/mark/SymptomsSheet';
import { PracticeSheet } from '@/components/mark/PracticeSheet';
import { Practice } from '@/services/practice';
import { MarkThinking, markReplyTypography, triageThinkingMinimumMs } from '@/components/mark/MarkThinking';
import { MarkQuizCard, readMarkQuiz } from '@/components/mark/MarkQuizCard';
import { MarkComposerPill } from '@/components/mark/MarkComposerPill';
import { studyKindFromContext, studyKindLabels, studySetTarget, testModeLabels, testPlanFromContext } from '@/lib/handbookStudy';
import { SkillSheet } from '@/components/mark/SkillSheet';
import { MarkHistorySheet } from '@/components/mark/MarkHistorySheet';
import { ApiError } from '@/lib/api';
import { useInvalidatePurchaseState, usePurchaseState } from '@/hooks/usePurchases';
import { CreditLimitNotice } from '@/components/mark/CreditLimitNotice';
import {
  introFor, Mark,
  type Modality, type MarkConversation, type MarkMessage, type MarkSkill,
} from '@/services/mark';

/**
 * A turn that is on screen before it is on the server.
 *
 * Lena's chat does exactly this, for the same reason: a message that only appears once the round
 * trip finishes makes the app look like it dropped what you said — and a spoken turn would not
 * appear at all until something thought to refetch. Negative ids keep these apart from stored
 * rows, which are always positive, so the two can share one list without colliding.
 */
type Pending = MarkMessage & { pending: 'sending' | 'failed' | 'local' };

/** How far off the end still counts as being at it, before the thread stops following itself. */
const AT_BOTTOM = 100;


/** Appends stored messages, skipping any already held — a reload can race a save in flight. */
function merge(current: MarkMessage[], arriving: MarkMessage[]): MarkMessage[] {
  const held = new Set(current.map(message => message.id));

  return [...current, ...arriving.filter(message => !held.has(message.id))];
}

/** What a screen hosting the chat can ask it to do, for the inputs the chat does not own. */
export type MarkChatHandle = {
  /** Put a thread on screen. `seed` is its first turn, `call` opens the line as it lands. */
  open: (thread: MarkConversation, options?: { seed?: string; call?: boolean }) => void;
  /** Send a turn from an input somewhere else — the tab bar's search field is one. */
  send: (text: string) => void;
  /** Back to no conversation, so the host can show whatever it shows instead. */
  reset: () => void;
};

export type MarkChatProps = {
  /** A thread to open on mount, for a screen that is reached with one already chosen. */
  conversationId?: string;
  /** '1' when whoever handed the thread over has already asked for the call. */
  autoVoice?: string;
  /** A question asked before the thread existed, delivered as its first turn. */
  seed?: string;
  triage?: string;
  quiz?: string;
  generateNext?: string;
  /** An editable question brought in by a chat link. */
  initialDraft?: string;
  /** False when the text comes from somewhere else, such as the tab bar's search field. */
  composer?: boolean;
  /** False when the host screen already owns the bar — two hooks cannot write the same one. */
  header?: boolean;
  /** What stands in for the thread before there is one: a greeting, the skills, a form. */
  empty?: ReactNode;
};

/**
 * One conversation, whatever it is being held in and wherever it is being held.
 *
 * The thread keeps its skill while the user types, records a message, or starts a call.
 *
 * Everything a conversation can be lives here — turns typed and spoken, the call over the top of
 * them, the history behind the corner of the header, the vitals and actions of a simulated
 * patient — which is why it is a component and not a screen: the tab is the same conversation
 * before it has started, and it would otherwise have to build all of it a second time.
 */
export const MarkChat = forwardRef<MarkChatHandle, MarkChatProps>(function MarkChat(props, handle) {
  return <BottomScrollEdgeProvider><MarkChatContent {...props} ref={handle} /></BottomScrollEdgeProvider>;
});

const MarkChatContent = forwardRef<MarkChatHandle, MarkChatProps>(function MarkChatContent({
  conversationId,
  autoVoice,
  seed,
  triage,
  quiz,
  generateNext,
  initialDraft = '',
  composer = true,
  header = true,
  empty,
}, handle) {
  const navigation = useNavigation<NativeStackNavigationProp<ParamListBase>>();
  const { colors } = useTheme();
  const { t, language } = useLanguage();
  const g = createGlobalStyles(colors);
  const { data: purchaseState } = usePurchaseState();
  const invalidatePurchaseState = useInvalidatePurchaseState();
  const noMessages = purchaseState != null && purchaseState.messages <= 0;
  const noVoice = purchaseState != null && purchaseState.voice_minutes <= 0;
  const creditLimit = noMessages && noVoice ? 'both' : noMessages ? 'messages' : noVoice ? 'voice' : null;

  const [conversation, setConversation] = useState<MarkConversation | null>(null);
  const caseTimerEndsAt = conversation ? conversationStorage.getNumber(conversationKey(caseTimerKey(conversation.id))) : undefined;
  const [messages, setMessages] = useState<MarkMessage[]>([]);
  const [draft, setDraft] = useState(initialDraft);
  const canType = conversation?.skill?.supports_text ?? true;
  const canUseVoice = conversation?.skill?.supports_voice ?? true;
  const activeScreen = useRef(true);
  const changeDraft = useCallback((text: string) => {
    setDraft(text);
    if (threadId.current) conversationStorage.set(conversationKey(`draft:${threadId.current}`), text);
  }, []);

  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const dictation = useVoiceNote({
    onText: (text, sendNow) => {
      if (!sendNow || !submit(text, 'voice')) changeDraft([draft.trim(), text].filter(Boolean).join(' '));
    },
    onError: setError,
  });
  const cancelRecording = dictation.cancel;

  /**
   * Mark's turns are revealed as they land; a thread you are re-opening is not. Lena draws the
   * line in the same place — replaying a week-old consultation character by character is a wait,
   * not an effect. `seen` is every message id this screen has already rendered, and exactly one
   * message types at a time: the one that just arrived.
   */
  const seen = useRef(new Set<number>());
  const [typingId, setTypingId] = useState<number | null>(null);

  const [pending, setPending] = useState<Pending[]>([]);
  /** Counts down, so an optimistic id can never be mistaken for a stored one. */
  const nextPendingId = useRef(-1);

  /** The call, when there is one. It runs over the thread rather than in place of it. */
  const drainCall = useRef<(() => Promise<void>) | null>(null);
  const registerDrain = useCallback((drain: (() => Promise<void>) | null) => { drainCall.current = drain; }, []);
  const [calling, setCalling] = useState(false);
  const [historyOpen, setHistoryOpen] = useState(false);
  const [hintOpen, setHintOpen] = useState(false);

  /** What Mark can be, for the sheet behind the plus in the composer. */
  const [skills, setSkills] = useState<MarkSkill[]>([]);
  const [skillsOpen, setSkillsOpen] = useState(false);
  const [composerDetails, setComposerDetails] = useState<{ title: string; description: string } | null>(null);
  const [symptomsOpen, setSymptomsOpen] = useState(false);
  const [practiceOpen, setPracticeOpen] = useState(false);
  const [starting, setStarting] = useState(false);
  const openingThread = useRef(false);

  /**
   * The bar, for the keyboard rather than for the text.
   *
   * A bottom sheet and the keyboard both open from the bottom of the screen, and neither knows
   * about the other: raising the skills over a keyboard that is already up puts the sheet behind
   * it, with the title showing above the keys and the skills themselves unreachable.
   */
  const bar = useRef<MarkComposerHandle>(null);
  /** Keep the keyboard down when the selected skill only accepts speech. */
  const spokenSkill = useRef(false);

  const openSkills = useCallback(() => {
    spokenSkill.current = false;
    bar.current?.blur();
    setSkillsOpen(true);
  }, []);

  const closeSkills = useCallback(() => {
    setSkillsOpen(false);
    // Back where you were. The sheet was opened from the bar, whether it was closed by picking
    // something or by tapping past it, so the bar is where the sheet hands control back.
    if (!spokenSkill.current) bar.current?.focus();
  }, []);

  const openHistory = useCallback(() => {
    bar.current?.blur();
    setHistoryOpen(true);
  }, []);

  const openHint = useCallback(() => {
    bar.current?.blur();
    setHintOpen(true);
  }, []);

  /** Typing grows the thread a character at a time, so the list has to follow it down. */
  const scroller = useRef<KeyboardChatScrollViewRef>(null);
  const edgeRef = useBottomScrollEdgeRef();
  const scrollRef = useCallback((node: KeyboardChatScrollViewRef | null) => {
    scroller.current = node;
    if (composer) edgeRef?.(node);
  }, [composer, edgeRef]);

  /**
   * What following has to know first: how tall the list is, how tall the thread in it is, and
   * whether it is already at the bottom. All three are refs — they are read inside a scroll
   * handler and a layout callback, and a re-render per scroll event is a re-render of the whole
   * conversation.
   */
  const viewport = useRef(0);
  const content = useRef(0);
  const atBottom = useRef(true);
  const dragging = useRef(false);

  /**
   * Reserve space for the composer. The chat scroll view adds the keyboard inset as it moves.
   */
  const [barHeight, setBarHeight] = useState(0);
  const insets = useSafeAreaInsets();
  const { height: keyboardHeight } = useReanimatedKeyboardAnimation();
  const usesNativeHeader = useNativeIOSHeadersActive();
  const headerHeight = useContext(HeaderHeightContext) ?? 0;
  const getKeyboardSpace = useCallback(() => Math.max(0, Math.abs(keyboardHeight.get()) - insets.bottom), [keyboardHeight, insets.bottom]);

  /**
   * The open thread's id, held where a callback can read it without naming it as a dependency —
   * a send or a save that re-created itself on every message would be a new function mid-flight.
   */
  const threadId = useRef<number | null>(null);
  useFocusEffect(useCallback(() => {
    activeScreen.current = true;
    return () => { activeScreen.current = false; setCalling(false); cancelRecording(); };
  }, [cancelRecording]));
  useEffect(() => {
    let wasInBackground = false;
    const listener = AppState.addEventListener('change', state => {
      if (state === 'background') {
        wasInBackground = true;
        setCalling(false);
        cancelRecording();
      } else if (state === 'active' && wasInBackground) {
        wasInBackground = false;
        if (activeScreen.current && threadId.current) void reload(threadId.current);
      }
    });
    return () => listener.remove();
  }, [cancelRecording]);


  /**
   * Arriving with a thread means this screen is a chat, and it is a chat from the first frame.
   * Deciding that from `conversation` instead let the picker render for the one render before the
   * thread came back — which is how opening Konsultant flashed the whole catalogue first.
   */
  /**
   * Pulls the thread down again. This screen is not the only thing writing to it — a voice call
   * saves every turn it hears straight to the server — so what is on screen goes stale the moment
   * anyone speaks. Everything that comes back counts as seen: those turns were already said out
   * loud, and typing them out now would be a replay of the conversation you just had.
   */
  const loadVersion = useRef(0);
  const reload = useCallback(async (id: number) => {
    const version = ++loadVersion.current;
    threadId.current = id;
    try {
      try { await Mark.flushTranscripts(id); } catch { /* Keep unsent turns visible for retry. */ }
      const thread = await Mark.conversation(id);
      if (version !== loadVersion.current) return;
      threadId.current = id;
      setDraft(conversationStorage.getString(conversationKey(`draft:${id}`)) ?? '');
      setConversation(thread);
      const loaded = thread.messages ?? [];
      seen.current = new Set(loaded.map(message => message.id));
      // A thread opens at its latest turn, whatever the last one you were reading was scrolled to.
      atBottom.current = true;
      setMessages(loaded);
      // What came back is the thread. A bubble still queued against it is either in there
      // already or belongs to the thread being left behind — but a local note is neither: the
      // server has never heard of it, so a reload cannot bring it back and does not take it away.
      setPending(Mark.pending().filter(entry => entry.conversation_id === id).map(entry => ({
        id: nextPendingId.current--, conversation_id: id, body: String(entry.payload.body),
        role: entry.payload.role === 'assistant' ? 'assistant' : 'user',
        modality: entry.path !== '/messages' || entry.payload.modality === 'voice' ? 'voice' : 'text',
        sent_at: new Date().toISOString(), pending: 'failed',
        meta: {
          turn_id: entry.key, transcript: entry.path !== '/messages', item_id: entry.key,
          quiz_question: entry.payload.quiz_question === true, automatic_prompt: entry.payload.automatic_prompt === true,
        },
      })));

    } catch (e) {
      setError((e as ApiError).message);
    }
  }, []);

  useEffect(() => {
    if (!conversationId) return;
    cancelRecording();
    setCalling(false);
    void reload(Number(conversationId));
  }, [cancelRecording, conversationId, reload]);

  useEffect(() => { threadId.current = conversation?.id ?? null; }, [conversation]);

  const returning = useRef(false);
  useFocusEffect(useCallback(() => {
    // The first focus is the mount, which has just fetched, or has nothing to fetch yet. The id
    // comes from the ref and not the deps, or a thread started here would re-focus the moment it
    // is created and refetch over its own opening line — which would come back marked as seen
    // and never type.
    if (!returning.current) { returning.current = true; return; }
    if (threadId.current !== null) void reload(threadId.current);
  }, [reload]));

  /**
   * Puts a bubble in the thread straight away and hands it back so it can be delivered.
   * A local note, such as a case hint, is displayed in the chat without sending it to the patient.
   */
  const queue = useCallback((
    role: MarkMessage['role'],
    body: string,
    modality: Modality,
    state: Pending['pending'] = 'sending',
    /** The thread it belongs to, for a turn queued in the same breath as the thread opening. */
    thread: number | null = null,
    meta: MarkMessage['meta'] = null,
  ): Pending => {
    const bubble: Pending = {
      id: nextPendingId.current--,
      conversation_id: thread ?? threadId.current ?? 0,
      role,
      body,
      modality,
      meta: { turn_id: randomUUID(), ...meta },
      sent_at: new Date().toISOString(),
      pending: state,
    };
    // Follow a queued turn or note even when the user has scrolled up to read.
    atBottom.current = true;
    setPending(current => [...current, bubble]);

    return bubble;
  }, []);

  /**
   * Puts a written bubble on the wire and swaps it for the stored copy. Both updates go in
   * together: dropping the bubble a render before the saved message lands leaves a frame where
   * the turn is in neither list, and the thread shrinks by a bubble and springs back.
   */
  const quizSending = useRef(false);
  const deliver = useCallback(async (bubble: Pending) => {
    // The thread comes off the bubble rather than out of state: a question queued in the same
    // breath as the thread opening would otherwise be posted to whatever was open before.
    if (!bubble.conversation_id) return;
    const quizQuestion = bubble.meta?.quiz_question === true;
    if (quizQuestion) quizSending.current = true;
    setPending(current => current.map(m => (m.id === bubble.id ? { ...m, pending: 'sending' } : m)));
    setBusy(true);
    try {
      const { sent, reply, opening } = await Mark.send(
        bubble.conversation_id, bubble.body, bubble.modality, bubble.meta?.turn_id as string,
        quizQuestion, bubble.meta?.automatic_prompt === true,
      );
      void invalidatePurchaseState();
      setPending(current => current.filter(m => m.id !== bubble.id));
      if (threadId.current === bubble.conversation_id) {
        setMessages(current => merge(current, [...(opening ? [opening] : []), sent, reply]));
      }
      setError(null);
    } catch (e) {
      if (e instanceof ApiError && e.status === 402) void invalidatePurchaseState();
      setError((e as ApiError).message);
      setPending(current => current.map(m => (m.id === bubble.id ? { ...m, pending: 'failed' } : m)));
    } finally {
      if (quizQuestion) quizSending.current = false;
      setBusy(false);
    }
  }, [invalidatePurchaseState]);

  /**
   * A call turn, stored behind the bubble that is already showing it. The words were spoken
   * before this ran, so the bubble is the record and the saved copy only takes its place.
   */
  const saveSpoken = useCallback(async (bubble: Pending) => {
    const id = bubble.conversation_id;
    if (!id) return;
    setPending(current => current.map(m => (m.id === bubble.id ? { ...m, pending: 'sending' } : m)));
    try {
      const saved = await Mark.saveTranscript(id, bubble.role === 'assistant' ? 'assistant' : 'user', bubble.body, bubble.meta?.item_id as string | undefined);
      // Heard, not read: the stored copy must not type itself out after the fact.
      setPending(current => current.filter(m => m.id !== bubble.id));
      if (threadId.current === id) {
        seen.current.add(saved.id);
        setMessages(current => merge(current, [saved]));
      }
    } catch {
      // The call is still up; the turn stays on screen as what was said, marked unsaved.
      setPending(current => current.map(m => (m.id === bubble.id ? { ...m, pending: 'failed' } : m)));
    }
  }, []);

  /** Each finished turn of the call, both sides, the moment the words come back. */
  const spoken = useCallback((id: number, role: 'user' | 'assistant', text: string, itemId?: string) => {
    const bubble = queue(role, text, 'voice', 'sending', id, { item_id: itemId ?? randomUUID(), transcript: true });
    void saveSpoken(bubble);
  }, [queue, saveSpoken]);

  /**
   * A thread, from wherever it came: the skills sheet here, or a host screen that opened one.
   * Everything it says is new, so it types, and a spoken one arrives with its line already open.
   */
  const adopt = useCallback((thread: MarkConversation, options?: { seed?: string; call?: boolean; seedModality?: Modality; draft?: string }) => {
    loadVersion.current++;
    threadId.current = thread.id;
    if (options?.draft) changeDraft(options.draft);
    else setDraft(conversationStorage.getString(conversationKey(`draft:${thread.id}`)) ?? '');
    setConversation(thread);
    seen.current = new Set();
    atBottom.current = true;
    setMessages(thread.messages ?? []);
    setPending([]);
    setError(null);
    setOpened(Boolean(options?.call));
    setCalling(Boolean(options?.call) && activeScreen.current && AppState.currentState !== 'background');
    if (options?.seed) void deliver(queue('user', options.seed, options.seedModality ?? 'text', 'sending', thread.id));
  }, [changeDraft, deliver, queue]);

  useEffect(() => {
    Mark.skills().then(setSkills).catch((e: ApiError) => setError(e.message));
  }, []);

  /**
   * Open a thread when a role is selected or the first message or call starts.
   */
  const startSkill = useCallback(async (
    /** The skill's key rather than the row: the first thing typed opens a consultation whether
        or not the catalogue has finished loading. */
    key: string,
    modality: Modality,
    seed?: string,
    callDraft?: string,
  ) => {
    if (openingThread.current) return;
    openingThread.current = true;
    setStarting(true);
    setError(null);
    try {
      const thread = await Mark.startConversation(key, modality);
      adopt(thread, { seed, call: callDraft !== undefined, seedModality: modality, draft: callDraft });
    } catch (e) {
      setError((e as ApiError).message);
      if (seed) setDraft(existing => [existing.trim(), seed].filter(Boolean).join(' '));
    } finally {
      openingThread.current = false;
      setStarting(false);
    }
  }, [adopt]);

  /**
   * A turn, however it was made: typed into the box or said into the microphone. Both end up
   * here because they are the same thing by the time they have words — the skill, the thread and
   * the answer do not care which one it was.
   */
  const submit = useCallback((body: string, modality: Modality, quizQuestion = false, automaticPrompt = false) => {
    const accepts = modality === 'voice' ? canUseVoice : canType;
    if (!body || busy || quizSending.current || openingThread.current || calling || noMessages || !accepts || pending.some(item => item.pending !== 'local')) return false;
    if (conversation) {
      void deliver(queue('user', body, modality, 'sending', conversation.id, {
        quiz_question: quizQuestion, automatic_prompt: automaticPrompt,
      }));

      return true;
    }
    // Nothing open yet: what you said opens a consultation and becomes its first turn, so the
    // empty chat does not make you pick something before it will listen.
    void startSkill('consultant', modality, body);
    return true;
  }, [busy, calling, canType, canUseVoice, conversation, deliver, noMessages, queue, startSkill, pending]);

  const send = useCallback(() => {
    if (submit(draft.trim(), canType ? 'text' : 'voice')) changeDraft('');
  }, [canType, changeDraft, draft, submit]);

  // The server stores one case per conversation, including when reopened from history.
  const patient = conversation?.patient ?? null;
  const activeSkill = conversation?.skill ?? skills.find(skill => skill.id === conversation?.mark_skill_id);
  const skillLabel = patient ? t('sim.symptoms') : conversation?.is_practice ? t('sim.practiceDetails') : (activeSkill ? skillName(t, activeSkill) : t('ai.title'));
  const openComposerDetails = (title: string, description: string) => {
    bar.current?.blur();
    setComposerDetails({ title, description });
  };
  const openSkillDetails = () => {
    if (!conversation) {
      openSkills();
      return;
    }
    if (!patient && !conversation.is_practice) {
      openComposerDetails(skillLabel, activeSkill?.description?.trim() || t('ai.activeSkillDescription'));
      return;
    }
    bar.current?.blur();
    if (patient) setSymptomsOpen(true);
    else setPracticeOpen(true);
  };
  const hintsEnabled = (patient || conversation?.is_practice) && conversation && conversationStorage.getBoolean(caseHintsKey(conversation.id));
  const startOption = conversation ? conversationStorage.getString(caseStartOptionKey(conversation.id)) : undefined;
  const caseDifficulty = startOption === 'easy' || startOption === 'medium' || startOption === 'hard' ? startOption : undefined;

  const seeded = useRef(false);
  const startsTriage = Boolean(seed && (triage === '1' || isLegacyTriagePrompt(seed)));
  const [triageIntroComplete, setTriageIntroComplete] = useState(false);
  useEffect(() => {
    if (!startsTriage) return;
    setTriageIntroComplete(false);
    const timer = setTimeout(() => setTriageIntroComplete(true), triageThinkingMinimumMs);
    return () => clearTimeout(timer);
  }, [conversationId, startsTriage]);
  useEffect(() => {
    if (!seed || seeded.current || !conversation) return;
    const alreadySent = [...messages, ...pending].some(message => message.role === 'user' && (
      message.body === seed || (quiz === '1' && message.meta?.quiz_question === true)
    ));
    if (alreadySent || (canType && submit(seed, 'text', quiz === '1', true))) {
      seeded.current = true;
    }
  }, [canType, conversation, messages, pending, quiz, seed, submit]);

  useImperativeHandle(handle, () => ({
    open: (thread, options) => adopt(thread, options),
    send: text => {
      const body = text.trim();
      if (body && conversation && dictation.state === 'idle') submit(body, 'text');
    },
    reset: () => {
      loadVersion.current++;
      threadId.current = null;
      cancelRecording();
      setConversation(null);
      setMessages([]);
      setPending([]);
      setCalling(false);
      setOpened(false);
      setError(null);
    },
  }), [adopt, cancelRecording, conversation, dictation.state, submit]);

  const retry = useCallback((bubble: Pending) => {
    // A spoken turn was answered inside the call already; sending it again would ask Mark for a
    // second answer to something he has said his piece about.
    if (bubble.meta?.transcript) { void saveSpoken(bubble); return; }
    void deliver(bubble);
  }, [deliver, saveSpoken]);

  /** The call opens over the thread, and its bar closes it. Nothing navigates away any more. */
  const talk = useCallback(() => {
    if (!canUseVoice || busy || starting || calling || noVoice || dictation.state !== 'idle' || pending.some(item => item.pending !== 'local')) return;
    bar.current?.blur();
    if (conversation) setCalling(true);
    else void startSkill('consultant', 'voice', undefined, draft);
  }, [busy, calling, canUseVoice, conversation, dictation.state, draft, noVoice, pending, startSkill, starting]);

  /** A route that explicitly asked to start a live call only does so once. */
  const [opened, setOpened] = useState(false);

  const intro = useMemo(() => introFor(conversation?.skill, language), [conversation?.skill, language]);

  /**
   * Worked out during render as well as held in state: a reply that only becomes the typing one
   * in an effect gets one commit at its full height first, and the thread visibly jumps down and
   * snaps back when the typing takes over at one character. State then carries it to the end,
   * after the effect below has written the id into `seen`.
   */
  const thread = useMemo(() => {
    const turns = [...messages, ...pending.filter(message => message.conversation_id === conversation?.id)];
    const firstUserTurn = turns.find(message => message.role === 'user');
    return turns.filter(message => !isAutomaticPrompt(message) && !(
      message === firstUserTurn && (message.body === seed || isLegacyTriagePrompt(message.body))
    ));
  }, [messages, pending, conversation?.id, seed]);
  const failedPrompt = pending.find(message => message.conversation_id === conversation?.id && message.pending === 'failed'
    && !thread.includes(message));
  const waitingForFirstReply = Boolean(conversation && !thread.length && !error && !failedPrompt && (
    busy || (seed && !seeded.current && !noMessages && canType)
  ));
  const showTriageThinking = startsTriage && !error && !failedPrompt && (!noMessages || seeded.current) && (
    !triageIntroComplete || !conversation || (!seeded.current && canType) ||
    pending.some(message => message.conversation_id === conversation.id && message.body === seed && message.pending === 'sending')
  );

  const latest = messages[messages.length - 1];
  const generatedItems = messages.filter(message => message.role === 'assistant' && readMarkQuiz(message.meta?.quiz));
  const latestQuiz = generatedItems.at(-1);
  const testPlan = testPlanFromContext(conversation?.context);
  const studyKind = studyKindFromContext(conversation?.context) ?? readMarkQuiz(latestQuiz?.meta?.quiz)?.kind;
  const studyLabel = testPlan ? t(testModeLabels[testPlan.mode]) : studyKind ? t(studyKindLabels[studyKind]) : undefined;
  const studyTarget = studySetTarget(conversation?.context);
  const studyFinished = generatedItems.length >= studyTarget;
  const nextKind = testPlan?.kinds[generatedItems.length % studyTarget] ?? studyKind;
  const nextStudyLabel = t(nextKind === 'flashcards'
    ? (studyFinished ? 'quiz.bonusCard' : 'flashcards.nextCard')
    : (studyFinished ? 'quiz.bonusQuestion' : 'quiz.next'));
  const continuedStudy = useRef(false);
  useEffect(() => {
    if (generateNext !== '1' || continuedStudy.current || studyFinished || !latestQuiz || !studyLabel) return;
    if (submit(nextStudyLabel, 'text', true, true)) continuedStudy.current = true;
  }, [generateNext, latestQuiz, nextStudyLabel, studyFinished, studyLabel, submit]);
  const landing = latest && latest.role !== 'user' && !latest.meta?.quiz && !seen.current.has(latest.id) ? latest.id : null;
  const typing = landing ?? typingId;

  useEffect(() => {
    if (landing !== null) setTypingId(landing);
    messages.forEach(message => seen.current.add(message.id));
  }, [landing, messages]);

  const follow = useCallback(() => {
    if (!conversation || !viewport.current || !atBottom.current) return;
    // Under the transparent header, a short thread rests at a negative content offset.
    const restingOffset = usesNativeHeader ? -headerHeight : 0;
    const endOffset = content.current - viewport.current + getKeyboardSpace();
    if (endOffset <= restingOffset) return;
    scroller.current?.scrollTo({ y: endOffset, animated: false });
  }, [conversation, getKeyboardSpace, headerHeight, usesNativeHeader]);
  useEffect(() => navigation.addListener('transitionEnd', follow), [navigation, follow]);
  useEffect(() => {
    // Only `autoVoice` opens the line: whoever started the thread says so when they hand it
    // over. A thread picked out of history is being read, not resumed, and placing a call over
    // it is a session — and a bill — nobody asked for.
    if (!conversation || opened || autoVoice !== '1') return;
    setOpened(true);
    talk();
  }, [autoVoice, conversation, opened, talk]);
  const loadingConversation = Boolean(conversationId && !conversation && !error && empty == null);

  const styles = StyleSheet.create({
    error: { color: colors.red, fontSize: 13.5 },
    empty: { color: colors.muted, fontSize: 14, lineHeight: 20 },
    bubble: { paddingHorizontal: 13, paddingVertical: 9, borderRadius: 18, maxWidth: '85%' },
    mine: { alignSelf: 'flex-end', backgroundColor: colors.blue },
    answer: { alignSelf: 'stretch', maxWidth: '100%' },
    aside: {
      alignSelf: 'center', maxWidth: '94%', backgroundColor: 'transparent',
      borderWidth: StyleSheet.hairlineWidth, borderColor: colors.separator,
    },
    asideText: { color: colors.muted, fontSize: 14.5, lineHeight: 21, fontStyle: 'italic' },
    sending: { opacity: 0.55 },
    failed: { borderWidth: StyleSheet.hairlineWidth, borderColor: colors.red },
    unsent: { color: colors.red, fontSize: 11, fontWeight: '700', marginTop: 4 },
    mineText: { color: '#FFFFFF', ...markReplyTypography },
    // A line with the width of the screen behind it can afford the size a bubble could not.
    hisText: { color: colors.text, ...markReplyTypography },
  });

  return (
    <View style={g.screen}>
      {header ? <ChatHeader onHistory={openHistory} onHint={hintsEnabled ? openHint : undefined} patientName={patient ? `${patient.name}, ${patient.age}` : undefined} practiceTitle={conversation?.is_practice ? (conversation.title ?? t('sim.practiceDetails')) : undefined} /> : null}
      <KeyboardChatScrollView
        ref={scrollRef}
        keyboardLiftBehavior="whenAtEnd"
        offset={insets.bottom}
        keyboardShouldPersistTaps="handled"
        keyboardDismissMode="interactive"
        onLayout={event => {
          viewport.current = event.nativeEvent.layout.height;
          follow();
        }}
        onContentSizeChange={(_width, height) => {
          content.current = height;
          follow();
        }}
        onScrollBeginDrag={() => { dragging.current = true; }}
        onScrollEndDrag={({ nativeEvent }) => {
          if (!nativeEvent.velocity || Math.abs(nativeEvent.velocity.y) < 0.01) dragging.current = false;
        }}
        onMomentumScrollEnd={() => { dragging.current = false; }}
        onScroll={({ nativeEvent: { contentOffset, contentSize, layoutMeasurement } }) => {
          if (!dragging.current) return;
          atBottom.current = contentOffset.y >= contentSize.height - layoutMeasurement.height + getKeyboardSpace() - AT_BOTTOM;
        }}
        scrollEventThrottle={16}
        // Only the native bar insets the content under itself; the fallback one takes real room.
        contentInsetAdjustmentBehavior={usesNativeHeader ? 'automatic' : 'never'}
        contentContainerStyle={[{
          padding: 20, paddingBottom: barHeight + insets.bottom + 12,
          gap: 22, width: '100%', maxWidth: 860, alignSelf: 'center',
        }, loadingConversation && !showTriageThinking && { flexGrow: 1, justifyContent: 'center' }]}
      >
        {error && !composer ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}

        {/* Before there is a thread: whatever the host puts here, or a wait if one is coming. */}
        {!conversation && !error && !showTriageThinking ? (empty ?? (loadingConversation ? <ActivityIndicator color={colors.blue} /> : null)) : null}

        {conversation && !showTriageThinking ? (
          <>
            {thread.length === 0 && !seed && !waitingForFirstReply && !failedPrompt ? (
              <TypingText text={intro} style={styles.empty} />
            ) : null}
            {thread.map(message => {
              const card = message.role === 'assistant' ? readMarkQuiz(message.meta?.quiz) : null;
              if (card) {
                const isLatest = message.id === latestQuiz?.id;
                return (
                  <View key={message.id} style={{ gap: 8 }}>
                    {isLatest ? <Badge
                      label={studyFinished ? t('quiz.setFinished') : t('quiz.setGenerated', { count: generatedItems.length, total: studyTarget })}
                      tone={studyFinished ? 'green' : 'muted'}
                    /> : null}
                    <MarkQuizCard
                      messageId={message.id}
                      quiz={card}
                      busy={pending.some(turn => turn.pending === 'sending' && turn.meta?.quiz_question === true)}
                      disabled={busy || noMessages || calling || pending.some(turn => turn.pending !== 'local')}
                      nextLabel={nextStudyLabel}
                      onNext={isLatest ? () => submit(nextStudyLabel, 'text', true) : undefined}
                    />
                  </View>
                );
              }
              // You wrote your own turns, so there is nothing left to reveal about them.
              const mine = message.role === 'user';
              // A finding is not a turn. It is what you saw, so it sits down the middle.
              const aside = message.role === 'system';
              const state = 'pending' in message ? message.pending : null;

              return (
                <Pressable
                  key={message.id}
                  // Only a bubble that failed does anything when tapped; the rest are not buttons.
                  disabled={state !== 'failed'}
                  onPress={() => retry(message as Pending)}
                  style={[
                    aside || mine ? styles.bubble : styles.answer,
                    aside ? styles.aside : mine ? styles.mine : null,
                    state === 'sending' ? styles.sending : null,
                    state === 'failed' ? styles.failed : null,
                  ]}
                >
                  {mine ? (
                    <Hugging body={message.body} style={styles.mineText} />
                  ) : typing === message.id ? (
                    <TypingText
                      text={message.body}
                      style={styles.hisText}
                      startDelay={120}
                      onDone={() => setTypingId(current => (current === message.id ? null : current))}
                    />
                  ) : (
                    <Text style={aside ? styles.asideText : styles.hisText}>
                      {message.body}
                    </Text>
                  )}
                  {state === 'failed' ? <Text style={styles.unsent}>{t('common.retry')}</Text> : null}
                </Pressable>
              );
            })}
            {failedPrompt && <AppButton label={t('common.retry')} tone="secondary" onPress={() => retry(failedPrompt)} />}
          </>
        ) : null}

        {/* The wait, said out loud. It goes after the last turn rather than inside a bubble:
            nothing has been said yet, and a bubble would be a message that never arrives.

            Not during a call. On the line there is nothing to wait for — he answers out loud as
            you speak, and a line saying he is thinking would be describing the silence between
            two people talking. */}
        {(busy || starting || waitingForFirstReply || showTriageThinking) && !calling ? (
          <MarkThinking triage={showTriageThinking} skill={activeSkill ? skillName(t, activeSkill) : undefined} />
        ) : null}

      </KeyboardChatScrollView>

      {/* Everything that belongs at the bottom travels together: the patient's vitals, the
          live call, and the bar you write in. It is here before there is a conversation too —
          the first thing typed is what opens one. */}
      {composer ? (
        <MarkComposer
          value={draft}
          onChangeText={changeDraft}
          allowText={(canType || Boolean(draft)) && (!conversationId || Boolean(conversation))}
          dictation={canUseVoice && !noMessages && !calling ? {
            ...dictation,
            start: () => { bar.current?.blur(); setError(null); dictation.start(); },
          } : undefined}
          onSend={send}
          onTalk={talk}
          ref={bar}
          onSkills={patient ? () => setSymptomsOpen(true) : conversation?.is_practice ? () => setPracticeOpen(true) : openSkills}
          onSkillDetails={openSkillDetails}
          skillLabel={skillLabel}
          modePills={studyLabel || caseTimerEndsAt || startOption === 'quick' || caseDifficulty ? (
            <>
              {studyLabel ? (
                <MarkComposerPill label={studyLabel} onPress={() => openComposerDetails(studyLabel, t(testPlan ? `quiz.testSetup.${testPlan.mode}` : `quiz.modeDetails.${studyKind}`))} />
              ) : null}
              {caseTimerEndsAt ? (
                <CaseTimer key={caseTimerEndsAt} endsAt={caseTimerEndsAt} onDetails={() => openComposerDetails(t('setup.timer'), t('setup.timerDescription'))} />
              ) : null}
              {startOption === 'quick' ? (
                <MarkComposerPill label={t('setup.quickStart')} onPress={() => openComposerDetails(t('setup.quickStart'), t('setup.quickStartDescription'))} />
              ) : null}
              {caseDifficulty ? (
                <MarkComposerPill label={t(`setup.${caseDifficulty}`)} onPress={() => openComposerDetails(t(`setup.${caseDifficulty}`), t(`setup.difficultyDetails.${caseDifficulty}`))} />
              ) : null}
            </>
          ) : undefined}
          busy={busy || starting || Boolean(conversationId && !conversation)}
          disabled={calling || pending.some(item => item.pending !== 'local')}
          canSend={!noMessages}
          canSpeak={canUseVoice && !noVoice && !calling}
          onHeight={setBarHeight}
          above={
            <>
              {creditLimit ? <CreditLimitNotice kind={creditLimit} daily={purchaseState?.daily_messages} /> : null}
              {error ? <Text accessibilityRole="alert" style={[styles.error, { paddingHorizontal: 12, paddingBottom: 8 }]}>{error}</Text> : null}
              {conversation && calling ? (
                <MarkCallBar
                  key={conversation.id}
                  conversationId={conversation.id}
                  practice={conversation.is_practice}
                  onDrainReady={registerDrain}
                  onTurn={(role, text, itemId) => spoken(conversation.id, role, text, itemId)}
                  onClose={callError => {
                    if (threadId.current !== conversation.id) return;
                    setCalling(false);
                    if (callError) setError(callError);
                    else if (pending.some(turn => turn.pending === 'failed')) void reload(conversation.id);
                  }}
                />
              ) : null}
            </>
          }
        />
      ) : null}

      <SkillSheet
        open={skillsOpen}
        onClose={closeSkills}
        skills={skills}
        activeKey={conversation?.skill?.key ?? null}
        onStart={(skill, modality) => {
          spokenSkill.current = modality === 'voice';
          void startSkill(skill.key, modality);
        }}
        starting={starting}
      />

      <CustomBottomSheet
        open={Boolean(composerDetails && conversation)}
        onClose={() => setComposerDetails(null)}
        title={composerDetails?.title}
        scrollable
        snapPoints={CONTENT_SNAP_POINTS}
        cornerRadius={32}
      >
        <Text style={{ color: colors.secondaryText, fontSize: 15, lineHeight: 22 }}>
          {composerDetails?.description}
        </Text>
        <SheetContentFooter>
          <AppButton label={t('common.ok')} onPress={() => setComposerDetails(null)} full glass rounded />
        </SheetContentFooter>
      </CustomBottomSheet>

      {patient ? (
        <SymptomsSheet
          open={symptomsOpen}
          onClose={() => setSymptomsOpen(false)}
          patient={patient}
        />
      ) : null}

      {conversation?.is_practice && conversation.id ? (
        <PracticeSheet
          open={practiceOpen}
          onClose={() => setPracticeOpen(false)}
          conversationId={conversation.id}
          workflowName={conversation.title}
          finishDisabled={busy || starting || pending.some(item => item.pending !== 'local')}
          onFinish={async () => {
            cancelRecording();
            await drainCall.current?.();
            setCalling(false);
            await Practice.finish(conversation.id);
          }}
        />
      ) : null}

      {hintOpen && hintsEnabled && conversation ? (
        <CaseHintSheet
          key={conversation.id}
          practice={Boolean(conversation.is_practice)}
          userTurns={thread.filter(message => message.role === 'user').length}
          onActivate={hint => queue('system', hint, 'text', 'local', conversation.id)}
          onClose={() => setHintOpen(false)}
        />
      ) : null}

      <MarkHistorySheet
        open={historyOpen}
        onClose={() => setHistoryOpen(false)}
        activeId={conversation?.id ?? null}
        onSelect={id => {
          // The line was opened on the thread being left, so switching threads ends the call.
          setCalling(false);
          cancelRecording();
          void reload(id);
        }}
      />
    </View>
  );
});

/**
 * Your own words, in a line exactly as wide as the longest of them.
 *
 * React Native lays a wrapped `Text` out at the full width it was offered, not at the width it
 * actually used. A bubble capped at 85% of the screen is therefore 85% wide from the moment the
 * text runs past one line — so every message longer than a few words comes out the same width,
 * whatever it says, which is what reads as a fixed width.
 *
 * `onTextLayout` reports each line as it is laid out. The widest of them is the width the text
 * really needs, and setting it makes the bubble hug — the way it does everywhere a bubble is a
 * bubble. It settles in one pass: the same lines measure the same way, so the second layout
 * produces the same number and the state stops changing. `Math.ceil` is what guarantees that —
 * a width rounded down by a fraction of a point would re-wrap the last word and shrink again.
 */
function Hugging({ body, style }: { body: string; style: StyleProp<TextStyle> }) {
  const [width, setWidth] = useState<number>();

  return (
    <Text
      style={[style, width === undefined ? null : { width }]}
      onTextLayout={event => {
        const lines = event.nativeEvent.lines;
        if (!lines.length) return;
        const widest = Math.ceil(Math.max(...lines.map(line => line.width)));
        setWidth(current => (current === widest ? current : widest));
      }}
    >
      {body}
    </Text>
  );
}

/**
 * The bar, as a child rather than a hook in the chat itself: a host that already has a header —
 * the Mark tab has one — must not have a second `useScreenHeader` writing over its options, and
 * a hook cannot be skipped while a child can simply not be mounted.
 */
function ChatHeader({ onHistory, onHint, patientName, practiceTitle }: {
  onHistory: () => void;
  onHint?: () => void;
  patientName?: string | null;
  practiceTitle?: string | null;
}) {
  const { colors } = useTheme();
  const { t } = useLanguage();

  const title = patientName ?? practiceTitle ?? t('ai.title');
  const hintAction = onHint ? { accessibilityLabel: t('sim.hintTitle'), onPress: onHint } : undefined;

  /**
   * Use the system's inline title and scroll-edge appearance for the conversation header.
   */
  const usesNativeHeader = useScreenHeader({
    title,
    left: [{ sfSymbol: 'chevron.backward', accessibilityLabel: t('common.back'), identifier: 'mark-back', onPress: () => router.back() }],
    right: [
      { sfSymbol: 'clock.arrow.circlepath', accessibilityLabel: t('history.title'), identifier: 'history', onPress: onHistory },
      ...(hintAction ? [{ ...hintAction, sfSymbol: 'lightbulb', identifier: 'hint' }] : []),
    ],
    nativeOptions: {
      headerLargeTitleEnabled: false,
      headerBackVisible: false,
      headerTransparent: true,
      headerShadowVisible: false,
      headerStyle: undefined,
      headerTitle: undefined,
    },
  });

  if (usesNativeHeader) return null;

  return (
    <FallbackTabHeader
      title={title}
      left={[{
        icon: <ChevronLeft size={21} color={colors.blue} />,
        accessibilityLabel: t('common.cancel'),
        onPress: () => router.back(),
      }]}
      right={[
        ...(hintAction ? [{ ...hintAction, icon: <Lightbulb size={21} color={colors.blue} /> }] : []),
        { icon: <History size={21} color={colors.blue} />, accessibilityLabel: t('history.title'), onPress: onHistory },
      ]}
    />
  );
}
