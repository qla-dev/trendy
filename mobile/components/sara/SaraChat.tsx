import { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Keyboard, Pressable, ScrollView, StyleSheet, Text, View, type ScrollViewInstance } from 'react-native';
import Animated, { useAnimatedStyle } from 'react-native-reanimated';
import { useReanimatedKeyboardAnimation } from 'react-native-keyboard-controller';
import { router } from 'expo-router';
import { BarChart3, ChartArea, ChartColumnStacked, ChartLine, ChartPie, Check, History, X } from 'lucide-react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { MarkComposer } from '@/components/mark/MarkComposer';
import { markReplyTypography } from '@/components/mark/MarkThinking';
import TabHeader from '@/components/common/TabHeader';
import { CustomBottomSheet } from '@/components/common/Sheets';
import { Enalog, type SaraChatMessage, type SaraConversationSummary } from '@/services/enalog';
import { ApiError } from '@/lib/api';
import { saraSuggestions } from '@/lib/saraSuggestions';
import { SaraSuggestions } from './SaraSuggestions';
import { SaraThinking } from './SaraThinking';
import { SaraChartFigure } from './SaraChartFigure';
import { chartKinds, chartQuestion, type ChartKind } from '@/lib/saraCharts';

type ChatMessage = SaraChatMessage & { id: number; failed?: boolean };

const chartIcons = { bar: BarChart3, line: ChartLine, area: ChartArea, stacked: ChartColumnStacked, doughnut: ChartPie };
const trendPrompt = 'Uporedi broj otvorenih radnih naloga po mjesecu u posljednjih šest završenih mjeseci. Prikaži grafikon i istakni najveću promjenu.';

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
  const [input, setInput] = useState('');
  const [busy, setBusy] = useState(false);
  const [report, setReport] = useState(false);
  const [chartMenu, setChartMenu] = useState(false);
  const [chartKind, setChartKind] = useState<ChartKind>();
  const [composerHeight, setComposerHeight] = useState(120);
  const { height: keyboardHeight } = useReanimatedKeyboardAnimation();
  const threadSpace = useAnimatedStyle(() => ({
    marginBottom: composerHeight + Math.max(insets.bottom, -keyboardHeight.value),
  }));

  const [historyOpen, setHistoryOpen] = useState(false);
  const [suggestionsOpen, setSuggestionsOpen] = useState(false);
  const [conversations, setConversations] = useState<SaraConversationSummary[] | null>(null);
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
    const text = chartQuestion(prompt ?? input, chartKind);
    if (!text || text.length > 3500 || busy || request.current) return;
    const controller = new AbortController();
    request.current = controller;
    const userMsg: ChatMessage = { id: nextId.current++, role: 'user', content: text };
    setMessages(current => [...current, userMsg]);
    if (!prompt) setInput('');
    atBottom.current = true;
    scrollToEnd();
    setBusy(true);
    setReport(false);
    setChartKind(undefined);
    try {
      const reply = await Enalog.saraChat(conversationId.current, [{ role: 'user', content: text }], controller.signal, () => {
        if (request.current === controller && !controller.signal.aborted) setReport(true);
      });
      if (controller.signal.aborted) return;
      if (reply.conversationId) conversationId.current = reply.conversationId;
      setMessages(current => [...current, {
        id: nextId.current++, role: 'assistant', content: reply.answer, suggestions: reply.suggestions, charts: reply.charts,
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
  }, [busy, input, chartKind, scrollToEnd, t]);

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
    setChartKind(undefined);
    setInput('');
    conversationId.current = newConversationId();
    setMessages([]);
    setHistoryOpen(false);
  }, []);

  const loadConversation = useCallback(async (id: string) => {
    request.current?.abort();
    const controller = new AbortController();
    request.current = controller;
    setHistoryOpen(false);
    setChartKind(undefined);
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
        scrollToEnd();
      }
    }
  }, [scrollToEnd]);

  const styles = StyleSheet.create({
    screen: { flex: 1, backgroundColor: colors.background },
    thread: { flex: 1, minHeight: 0 },
    content: { paddingHorizontal: 16, paddingVertical: 12, gap: 14 },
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
    chartChoice: { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 44 },
    chartPill: { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 10, paddingVertical: 5,
      borderRadius: 999, backgroundColor: chartKind ? colors.blue : colors.input },
    newBtn: { backgroundColor: colors.blue, borderRadius: 14, paddingVertical: 13, alignItems: 'center' },
    newBtnText: { color: '#FFFFFF', fontSize: 15, fontWeight: '700' },
  });

  const empty = !messages.length && !busy;
  const last = messages[messages.length - 1];
  const suggestions = last?.role === 'assistant' ? last.suggestions : undefined;
  const showSuggestions = () => { Keyboard.dismiss(); setSuggestionsOpen(true); };
  const showCharts = () => { Keyboard.dismiss(); setSuggestionsOpen(false); setChartMenu(true); };
  const chartTint = chartKind ? colors.card : colors.text;
  const ChartIcon = chartKind ? chartIcons[chartKind] : BarChart3;
  const tooLong = chartQuestion(input, chartKind).length > 3500;
  const choose = (prompt: string) => {
    setSuggestionsOpen(false);
    Keyboard.dismiss();
    void send(prompt);
  };

  return (
    <View style={styles.screen}>
      <TabHeader
        title="Sara"
        left={[{ icon: <History size={21} color={colors.blue} />, accessibilityLabel: t('history.title'), onPress: () => void openHistory() }]}
        right={[{ icon: <X size={22} color={colors.blue} />, accessibilityLabel: t('common.close'), onPress: () => router.back() }]}
      />

      <Animated.View style={[styles.thread, threadSpace]}>
        {empty ? (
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
                  {!!message.content && <Text style={mine ? styles.mineText : [styles.hisText, message.failed && styles.failed]}>
                    {message.content}
                  </Text>}
                  {!mine && message.charts?.map((chart, index) => <SaraChartFigure key={index} chart={chart} />)}
                </View>
              );
            })}
            {busy && !historyOpen && (last?.role === 'user'
              ? <SaraThinking report={report} />
              : <ActivityIndicator color={colors.blue} />)}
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
          <Text accessibilityRole="alert" style={{ color: colors.red, padding: 12 }}>Skrati pitanje na najviše 3500 znakova, uključujući zahtjev za grafikon.</Text>
        ) : empty ? undefined : (
          <SaraSuggestions key={last?.id} suggestions={suggestions} onSelect={choose} disabled={busy} />
        )}
        skillLabel="Sara"
        modePills={
          <Pressable accessibilityRole="button" accessibilityLabel="Grafikon" accessibilityState={{ selected: !!chartKind }}
            disabled={busy} onPress={showCharts} style={styles.chartPill}>
            <ChartIcon size={14} color={chartTint} />
            <Text style={{ color: chartTint, fontSize: 12, fontWeight: '700' }}>{chartKind ? chartKinds[chartKind] : 'Grafikon'}</Text>
          </Pressable>
        }
        busy={busy}
        canSend={!busy && !tooLong}
        canSpeak={false}
        onHeight={setComposerHeight}
      />

      <CustomBottomSheet open={chartMenu} onClose={() => setChartMenu(false)} title="Napravi grafikon" scrollable snapPoints={['75%']}>
        <Text style={styles.histDate}>Odaberi prikaz pa napiši šta želiš uporediti.</Text>
        {(Object.keys(chartKinds) as ChartKind[]).map(kind => {
          const Icon = chartIcons[kind];
          return (
            <Pressable key={kind} accessibilityRole="button" accessibilityState={{ selected: chartKind === kind }}
              style={styles.chartChoice} onPress={() => { setChartKind(kind === chartKind ? undefined : kind); setChartMenu(false); }}>
              <Icon size={20} color={colors.blue} />
              <Text style={[styles.histTitle, { flex: 1 }]}>{chartKinds[kind]}</Text>
              {chartKind === kind && <Check size={18} color={colors.blue} />}
            </Pressable>
          );
        })}
        {chartKind && <Pressable accessibilityRole="button" style={styles.chartChoice}
          onPress={() => { setChartKind(undefined); setChartMenu(false); }}>
          <X size={18} color={colors.secondaryText} /><Text style={styles.histTitle}>Ukloni odabir</Text>
        </Pressable>}
        <Pressable accessibilityRole="button" style={styles.histRow} onPress={() => {
          setChartMenu(false); setChartKind('line'); if (!input.trim()) setInput(trendPrompt);
        }}>
          <Text style={styles.histTitle}>Mjesečni trend proizvodnje</Text>
          <Text style={styles.histDate}>{trendPrompt}</Text>
        </Pressable>
      </CustomBottomSheet>

      <CustomBottomSheet open={suggestionsOpen} onClose={() => setSuggestionsOpen(false)} title="Prijedlozi" scrollable>
        <Pressable accessibilityRole="button" style={styles.chartChoice} disabled={busy} onPress={showCharts}>
          <BarChart3 size={20} color={colors.blue} /><Text style={styles.histTitle}>Napravi grafikon</Text>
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
          <ActivityIndicator color={colors.blue} style={{ marginVertical: 24 }} />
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
