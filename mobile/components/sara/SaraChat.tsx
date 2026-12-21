import { useCallback, useContext, useEffect, useRef, useState } from 'react';
import { Keyboard, Pressable, ScrollView, StyleSheet, Text, View, type ScrollViewInstance } from 'react-native';
import Animated, { useAnimatedStyle } from 'react-native-reanimated';
import { useReanimatedKeyboardAnimation } from 'react-native-keyboard-controller';
import { router } from 'expo-router';
import { History, Table2, X } from 'lucide-react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { MarkComposer } from '@/components/mark/MarkComposer';
import { markReplyTypography } from '@/components/mark/MarkThinking';
import { FallbackTabHeader } from '@/components/common/TabHeader';
import { useScreenHeader } from '@/hooks/useScreenHeader';
import { HeaderHeightContext } from 'expo-router/build/react-navigation/elements/Header/HeaderHeightContext';
import { ConversationSkeleton, ListSkeleton } from '@/components/common/LoadingSkeleton';
import { CustomBottomSheet } from '@/components/common/Sheets';
import { Enalog, type SaraChatMessage, type SaraConversationSummary } from '@/services/enalog';
import { ApiError } from '@/lib/api';
import { saraSuggestions } from '@/lib/saraSuggestions';
import { SaraSuggestions } from './SaraSuggestions';
import { SaraThinking } from './SaraThinking';
import { SaraChartFigure } from './SaraChartFigure';
import { SaraAnswer } from './SaraAnswer';

type ChatMessage = SaraChatMessage & { id: number; failed?: boolean };

/** RFC-4122 v4, so it passes the backend's `uuid` validation rule. No native crypto needed. */
const newConversationId = () =>
  'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
    const r = (Math.random() * 16) | 0;
    const v = c === 'x' ? r : (r & 0x3) | 0x8;
    return v.toString(16);
  });

export function SaraChat() {
  const { colors, resolvedMode } = useTheme();
  const { t } = useLanguage();
  const insets = useSafeAreaInsets();

  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [typingId, setTypingId] = useState<number | null>(null);
  const [input, setInput] = useState('');
  const [busy, setBusy] = useState(false);
  const [report, setReport] = useState(false);
  const [composerHeight, setComposerHeight] = useState(120);
  const { height: keyboardHeight } = useReanimatedKeyboardAnimation();
  const threadSpace = useAnimatedStyle(() => ({
    marginBottom: composerHeight + Math.max(insets.bottom, -keyboardHeight.value),
  }));

  const [historyOpen, setHistoryOpen] = useState(false);
  const [suggestionsOpen, setSuggestionsOpen] = useState(false);
  const [conversations, setConversations] = useState<SaraConversationSummary[] | null>(null);
  const [loadingConversation, setLoadingConversation] = useState(false);
  const [loadingHistory, setLoadingHistory] = useState(false);

  const conversationId = useRef(newConversationId());
  const nextId = useRef(1);
  const scrollRef = useRef<ScrollViewInstance>(null);
  const atBottom = useRef(true);
  const request = useRef<AbortController | null>(null);
  useEffect(() => () => request.current?.abort(), []);

  const scrollToEnd = useCallback(() => {
    requestAnimationFrame(() => scrollRef.current?.scrollToEnd({ animated: true }));
  }, []);

  const send = useCallback(async (prompt?: string) => {
    const text = (prompt ?? input).trim();
    if (!text || text.length > 3500 || busy || request.current) return;
    const controller = new AbortController();
    request.current = controller;
    const userMsg: ChatMessage = { id: nextId.current++, role: 'user', content: text };
    setTypingId(null);
    setMessages(current => [...current, userMsg]);
    if (!prompt) setInput('');
    atBottom.current = true;
    scrollToEnd();
    setBusy(true);
    setReport(false);
    try {
      const reply = await Enalog.saraChat(conversationId.current, [{ role: 'user', content: text }], controller.signal, () => {
        if (request.current === controller && !controller.signal.aborted) setReport(true);
      });
      if (controller.signal.aborted) return;
      if (reply.conversationId) conversationId.current = reply.conversationId;
      const id = nextId.current++;
      setTypingId(id);
      setMessages(current => [...current, {
        id, role: 'assistant', content: reply.answer, suggestions: reply.suggestions, charts: reply.charts,
      }]);
    } catch (e) {
      if (controller.signal.aborted) return;
      const message = e instanceof ApiError ? e.message : (e as Error)?.message ?? t('common.error');
      setMessages(current => [...current, { id: nextId.current++, role: 'assistant', content: message, failed: true }]);
    } finally {
      if (!controller.signal.aborted) {
        request.current = null;
        setBusy(false);
        scrollToEnd();
      }
    }
  }, [busy, input, scrollToEnd, t]);

  const openHistory = useCallback(async () => {
    Keyboard.dismiss();
    setHistoryOpen(true);
    setLoadingHistory(true);
    try {
      setConversations(await Enalog.conversations());
    } catch {
      setConversations([]);
    } finally {
      setLoadingHistory(false);
    }
  }, []);

  const newChat = useCallback(() => {
    request.current?.abort();
    request.current = null;
    setBusy(false);
    setInput('');
    setLoadingConversation(false);
    conversationId.current = newConversationId();
    setTypingId(null);
    setMessages([]);
    setHistoryOpen(false);
  }, []);

  const loadConversation = useCallback(async (id: string) => {
    request.current?.abort();
    const controller = new AbortController();
    request.current = controller;
    setHistoryOpen(false);
    setLoadingConversation(true);
    setTypingId(null);
    setBusy(true);
    try {
      const detail = await Enalog.conversation(id, controller.signal);
      if (controller.signal.aborted) return;
      setInput('');
      atBottom.current = true;
      conversationId.current = detail.id;
      setMessages(detail.messages.map(m => ({ ...m, id: nextId.current++ })));
    } catch {
      /* keep current thread on failure */
    } finally {
      if (!controller.signal.aborted) {
        request.current = null;
        setBusy(false);
        setLoadingConversation(false);
        scrollToEnd();
      }
    }
  }, [scrollToEnd]);

  const styles = StyleSheet.create({
    screen: { flex: 1, backgroundColor: colors.background },
    thread: { flex: 1, minHeight: 0, overflow: 'hidden' },
    content: { paddingHorizontal: 16, paddingVertical: 12, gap: 22 },
    bubble: { paddingHorizontal: 13, paddingVertical: 9, borderRadius: 18, maxWidth: '85%' },
    mine: { alignSelf: 'flex-end', backgroundColor: colors.blue },
    answer: { alignSelf: 'stretch', maxWidth: '100%' },
    mineText: { color: resolvedMode === 'dark' ? '#151517' : '#FFFFFF', ...markReplyTypography },
    hisText: { color: colors.text, ...markReplyTypography },
    failed: { color: colors.red },
    empty: { flexGrow: 1, justifyContent: 'center', paddingHorizontal: 20, paddingVertical: 16 },
    histRow: { paddingVertical: 13, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: colors.separator },
    histTitle: { color: colors.text, fontSize: 15, fontWeight: '600' },
    histDate: { color: colors.muted, fontSize: 12.5, marginTop: 2 },
    histNote: { color: colors.muted, fontSize: 14, textAlign: 'center', paddingVertical: 20 },
    tableAction: { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 48 },
    newBtn: { backgroundColor: colors.blue, borderRadius: 14, paddingVertical: 13, alignItems: 'center' },
    newBtnText: { color: '#FFFFFF', fontSize: 15, fontWeight: '700' },
  });

  const empty = !messages.length && !busy;
  const last = messages[messages.length - 1];
  const suggestions = last?.role === 'assistant' ? last.suggestions : undefined;
  const showSuggestions = () => { Keyboard.dismiss(); setSuggestionsOpen(true); };
  const tooLong = input.trim().length > 3500;
  const close = () => {
    Keyboard.dismiss();
    request.current?.abort();
    if (router.canGoBack()) router.back();
    else router.replace('/');
  };
  const headerHeight = useContext(HeaderHeightContext) ?? 0;
  const nativeHeader = useScreenHeader({
    title: 'Sara',
    left: [{ identifier: 'history', sfSymbol: 'clock.arrow.circlepath', accessibilityLabel: t('history.title'), onPress: openHistory }],
    right: [{ identifier: 'close', sfSymbol: 'xmark', accessibilityLabel: t('common.close'), onPress: close }],
    nativeOptions: { headerLargeTitleEnabled: false, headerBackVisible: false, headerTransparent: true,
      headerShadowVisible: false, animation: 'slide_from_bottom' },
  });
  // Keep the entire viewport below the bar even before iOS reports its first measurement.
  const threadTop = nativeHeader ? Math.max(headerHeight, insets.top + 44) : 0;
  const choose = (prompt: string) => {
    setSuggestionsOpen(false);
    Keyboard.dismiss();
    void send(prompt);
  };

  return (
    <View style={styles.screen}>
      <FallbackTabHeader
        title="Sara"
        left={[{ icon: <History size={21} color={colors.blue} />, accessibilityLabel: t('history.title'), onPress: () => void openHistory() }]}
        right={[{ icon: <X size={22} color={colors.blue} />, accessibilityLabel: t('common.close'), onPress: close }]}
      />

      <Animated.View style={[styles.thread, { marginTop: threadTop }, threadSpace]}>
        {loadingConversation ? <ConversationSkeleton /> : empty ? (
          <ScrollView contentContainerStyle={styles.empty} keyboardShouldPersistTaps="handled"
            contentInsetAdjustmentBehavior="never" showsVerticalScrollIndicator={false} bounces={false}>
            <SaraSuggestions initial onSelect={choose} disabled={busy} />
          </ScrollView>
        ) : (
          <ScrollView
            key="sara-thread"
            ref={scrollRef}
            style={{ flex: 1 }}
            contentContainerStyle={styles.content}
            contentInsetAdjustmentBehavior="never"
            keyboardShouldPersistTaps="handled"
            keyboardDismissMode="interactive"
            onLayout={() => { if (atBottom.current) scrollToEnd(); }}
            onContentSizeChange={() => { if (atBottom.current) scrollToEnd(); }}
            onScroll={({ nativeEvent }) => {
              const distance = nativeEvent.contentSize.height - nativeEvent.contentOffset.y - nativeEvent.layoutMeasurement.height;
              atBottom.current = distance < 80;
            }}
            scrollEventThrottle={32}
          >
            {messages.map(message => {
              const mine = message.role === 'user';
              return (
                <View key={message.id} style={mine ? [styles.bubble, styles.mine] : styles.answer}>
                  {!mine && !message.failed
                    ? <SaraAnswer content={message.content} onTypingDone={typingId === message.id
                        ? () => setTypingId(current => current === message.id ? null : current)
                        : undefined} />
                    : <Text style={mine ? styles.mineText : [styles.hisText, styles.failed]}>{message.content}</Text>}
                  {!mine && typingId !== message.id && message.charts?.map((chart, index) => <SaraChartFigure key={index} chart={chart} />)}
                </View>
              );
            })}
            {busy && !historyOpen && last?.role === 'user' && <SaraThinking report={report} />}
          </ScrollView>
        )}
      </Animated.View>

      <MarkComposer
        value={input}
        onChangeText={setInput}
        onSend={() => void send()}
        onTalk={() => {}}
        onSkills={showSuggestions}
        onSkillDetails={showSuggestions}
        above={tooLong ? (
          <Text accessibilityRole="alert" style={{ color: colors.red, padding: 12 }}>Skrati pitanje na najviše 3500 znakova.</Text>
        ) : empty || loadingConversation ? undefined : (
          <SaraSuggestions key={last?.id} suggestions={suggestions} onSelect={choose} disabled={busy} />
        )}
        skillLabel="Sara"
        disabled={busy}
        canSend={!busy && !tooLong}
        canSpeak={false}
        onHeight={setComposerHeight}
      />

      <CustomBottomSheet open={suggestionsOpen} onClose={() => setSuggestionsOpen(false)} title="Prijedlozi" scrollable>
        <Pressable accessibilityRole="button" style={styles.tableAction} disabled={busy}
          onPress={() => {
            setSuggestionsOpen(false);
            if (input.trim()) setInput(input.trim() + '\nPrikaži rezultate u tabeli.');
            else if (last?.role === 'assistant' && !last.failed) choose('Prikaži podatke iz prethodnog odgovora u tabeli.');
            else setInput('Prikaži u tabeli ');
          }}>
          <Table2 size={20} color={colors.blue} /><Text style={styles.histTitle}>Prikaži u tabeli</Text>
        </Pressable>
        {saraSuggestions(suggestions).map(choice => (
          <Pressable key={choice.prompt} accessibilityRole="button" disabled={busy}
            style={styles.histRow} onPress={() => choose(choice.prompt)}>
            <Text style={styles.histTitle}>{choice.label}</Text>
            <Text style={styles.histDate}>{choice.prompt}</Text>
          </Pressable>
        ))}
      </CustomBottomSheet>

      <CustomBottomSheet open={historyOpen} onClose={() => setHistoryOpen(false)} title={t('history.title')} scrollable>
        {loadingHistory ? (
          <ListSkeleton history count={4} />
        ) : conversations && conversations.length > 0 ? (
          conversations.map(c => (
            <Pressable key={c.id} style={styles.histRow} onPress={() => void loadConversation(c.id)}>
              <Text style={styles.histTitle} numberOfLines={1}>{c.title || 'Razgovor'}</Text>
              {c.updatedAt ? <Text style={styles.histDate}>{String(c.updatedAt).slice(0, 10)}</Text> : null}
            </Pressable>
          ))
        ) : (
          <Text style={styles.histNote}>Još nema razgovora.</Text>
        )}
        <Pressable style={[styles.newBtn, { marginTop: 14 }]} onPress={newChat}>
          <Text style={styles.newBtnText}>Novi razgovor</Text>
        </Pressable>
      </CustomBottomSheet>
    </View>
  );
}
