import { Fragment, useCallback, useEffect, useRef, useState, type PropsWithChildren } from 'react';
import { ActivityIndicator, BackHandler, Platform, Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { HeaderCircleButton } from '@/components/common/HeaderCircleButton';
import { router } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import { BottomSheetBackdrop, BottomSheetFooter, BottomSheetModal, BottomSheetScrollView, type BottomSheetBackdropProps, type BottomSheetFooterProps } from '@gorhom/bottom-sheet';
import { FullWindowOverlay } from 'react-native-screens';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { BookOpen, CheckCheck, Layers, ListChecks, MessageSquareText, Minus, Plus, Shuffle, X } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { AppButton } from '@/components/common/AppButton';
import { BottomScrollEdge, BottomScrollEdgeProvider, useBottomScrollEdgeRef } from '@/components/common/BottomScrollEdge';
import { ChoiceCards } from '@/components/common/ChoiceCards';
import { HandbookFieldTabs } from '@/components/common/HandbookFieldTabs';
import { useLanguage } from '@/context/LanguageContext';
import { useHandbook } from '@/hooks/useHandbook';
import { useLearningProgressSnapshot } from '@/hooks/useLearningProgressSnapshot';
import { examCounts, makeTestStudyContext, studyCountsForKind, studyKindLabels, studyKinds, testModeLabels, type StudyKind, type TestMode } from '@/lib/handbookStudy';
import { useLiquidGlassActive } from '@/lib/nativeTabBarPreference';
import { Mark } from '@/services/mark';
import { useTheme } from '@/theme/ThemeProvider';
import { SetupSheetButton } from './SetupSheetButton';

export const testFormats = {
  multiple: { Icon: ListChecks, tone: 'indigo', hint: 'quiz.multipleChoiceHint' },
  truefalse: { Icon: CheckCheck, tone: 'green', hint: 'quiz.trueFalseHint' },
  open: { Icon: MessageSquareText, tone: 'orange', hint: 'quiz.openQuestionHint' },
  flashcards: { Icon: Layers, tone: 'blue', hint: 'quiz.flashcardsHint' },
} as const;
const sheetContainer = Platform.OS === 'ios'
  ? ({ children }: PropsWithChildren) => <FullWindowOverlay>{children}</FullWindowOverlay>
  : undefined;
const all = '';

type TestSetupSheetProps = {
  mode: Exclude<TestMode, 'quick'>; kind: StudyKind; onClose: () => void;
};

export function TestSetupSheet(props: TestSetupSheetProps) {
  return <BottomScrollEdgeProvider><TestSetupContent {...props} /></BottomScrollEdgeProvider>;
}

function TestSetupContent({ mode, kind, onClose }: TestSetupSheetProps) {
  const { t } = useLanguage();
  const { colors, resolvedMode } = useTheme();
  const glass = useLiquidGlassActive();
  const scrollEdgeRef = useBottomScrollEdgeRef();
  const insets = useSafeAreaInsets();
  const footerBottomPadding = Platform.OS === 'ios'
    ? Math.min(Math.max(insets.bottom, 17), 30)
    : Math.max(insets.bottom, 12) + 5;
  const { height } = useWindowDimensions();
  const handbook = useHandbook();
  const learning = useLearningProgressSnapshot();
  const missedIds = mode === 'weak' ? learning.missedQuizIds.slice(0, 20) : [];
  const mistakes = useQuery({
    queryKey: ['missed-study-questions', missedIds],
    queryFn: ({ signal }) => Mark.missedQuestions(missedIds, signal),
    enabled: mode === 'weak',
  });
  const [field, setField] = useState(all);
  const [topicIds, setTopicIds] = useState<string[]>([]);
  const [customCounts, setCustomCounts] = useState({ ...examCounts });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const pending = useRef(false);
  const abandoned = useRef(false);
  const sheet = useRef<BottomSheetModal>(null);
  const nextChat = useRef<{ conversationId: string; seed: string; quiz: '1' } | null>(null);
  const dismiss = useCallback(() => {
    abandoned.current = true;
    sheet.current?.dismiss();
  }, []);

  useEffect(() => {
    sheet.current?.present();
    const listener = BackHandler.addEventListener('hardwareBackPress', () => {
      dismiss();
      return true;
    });
    return () => listener.remove();
  }, [dismiss]);

  const mixed = mode === 'exam' || mode === 'custom';
  const chooseField = mode === 'topic' || mode === 'custom';
  const fields = handbook.data?.fields ?? [];
  const allTopics = handbook.data?.topics ?? [];
  const topics = allTopics.filter(item => !field || item.fieldId === field);
  const selectedTopics = allTopics.filter(item => topicIds.includes(item.id));
  const counts = mixed ? mode === 'exam' ? examCounts : customCounts : studyCountsForKind(kind);
  const total = Object.values(counts).reduce((sum, count) => sum + count, 0);
  const canStart = total > 0 && (mode === 'weak' ? Boolean(mistakes.data?.length)
    : mode === 'topic' ? selectedTopics.length > 0 : selectedTopics.length > 0 || topics.length > 0 || fields.some(item => !field || item.id === field));
  const title = t(testModeLabels[mode]);

  const close = () => {
    abandoned.current = true;
    const chat = nextChat.current;
    nextChat.current = null;
    onClose();
    if (chat) router.push({ pathname: '/mark', params: chat });
  };
  const start = async () => {
    if (!canStart || pending.current || abandoned.current) return;
    pending.current = true;
    void Haptics.selectionAsync();
    setBusy(true);
    setError('');
    try {
      const scope = selectedTopics.length ? selectedTopics.map(item => item.title).join(', ') : fields.find(item => item.id === field)?.name;
      const context = makeTestStudyContext(mode, { field, topics: selectedTopics.map(item => item.id) }, counts, missedIds);
      const thread = await Mark.startConversation('study_buddy', 'text', (scope ? `${title} · ${scope}` : title).slice(0, 120), context);
      if (abandoned.current) return;
      const seed = counts.flashcards !== total
        ? `${t('quiz.testSetup.seed')} ${scope ?? title}`
        : mode === 'weak' ? t('quiz.testSetup.seedCardsWeak', { count: total })
        : scope ? t('quiz.testSetup.seedCardsTopic', { count: total, topic: scope })
        : t('quiz.testSetup.seedCards', { count: total });
      nextChat.current = { conversationId: String(thread.id), seed, quiz: '1' };
      dismiss();
    } catch (failure) {
      if (!abandoned.current) setError((failure as Error).message);
    } finally {
      pending.current = false;
      if (!abandoned.current) setBusy(false);
    }
  };

  const renderBackdrop = useCallback((props: BottomSheetBackdropProps) => (
    <BottomSheetBackdrop {...props} appearsOnIndex={0} disappearsOnIndex={-1} opacity={resolvedMode === 'dark' ? 0.7 : 0.5} pressBehavior="close" />
  ), [resolvedMode]);
  const renderFooter = (props: BottomSheetFooterProps) => (
    <BottomSheetFooter {...props}>
      <BottomScrollEdge style={[styles.footer, !glass && { backgroundColor: colors.card }, { paddingBottom: footerBottomPadding }]}>
        {error ? <Text accessibilityRole="alert" style={{ color: colors.red }}>{error}</Text> : null}
        <SetupSheetButton label={t('quiz.testSetup.start')} tint={colors.blue} loading={busy} disabled={!canStart} onPress={() => void start()} />
      </BottomScrollEdge>
    </BottomSheetFooter>
  );

  return (
    <BottomSheetModal
      ref={sheet}
      containerComponent={sheetContainer}
      backdropComponent={renderBackdrop}
      footerComponent={renderFooter}
      enableDynamicSizing
      maxDynamicContentSize={height - insets.top - 12}
      enablePanDownToClose
      failOffsetX={[-12, 12]}
      topInset={insets.top}
      bottomInset={0}
      backgroundStyle={[styles.sheetBackground, { backgroundColor: colors.card }]}
      handleIndicatorStyle={{ backgroundColor: colors.muted }}
      onAnimate={(_, toIndex) => { if (toIndex === -1) abandoned.current = true; }}
      onDismiss={close}
    >
      <BottomSheetScrollView ref={scrollEdgeRef} contentContainerStyle={styles.content} enableFooterMarginAdjustment>
        <View style={styles.body}>
          <View style={styles.header}>
            <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>{title}</Text>
            <HeaderCircleButton accessibilityLabel={t('common.close')} onPress={dismiss}>
              <X size={22} color={colors.text} />
            </HeaderCircleButton>
          </View>
          <Text style={[styles.note, { color: colors.secondaryText }]}>{t(`quiz.testSetup.${mode}`)}</Text>
        </View>
        {chooseField ? (
          <>
            <Text style={[styles.section, { color: colors.text }]}>{t('quiz.testSetup.field')}</Text>
            <HandbookFieldTabs inBottomSheet fields={fields} value={field || undefined} allLabel={t('quiz.testSetup.allFields')}
              onChange={value => setField(value ?? all)}
            />
            <Text style={[styles.section, { color: colors.text }]}>{t('quiz.testSetup.topicLabel')}</Text>
            <ChoiceCards inBottomSheet horizontalPadding={16}
              getChecked={id => id ? topicIds.includes(id) : topicIds.length === 0}
              onChange={id => setTopicIds(current => !id ? [] : current.includes(id) ? current.filter(item => item !== id) : [...current, id])}
              options={[
                ...(mode === 'topic' ? [] : [{ value: all, label: t('quiz.testSetup.allTopics'), icon: (props: { size: number; color: string }) => <Shuffle {...props} /> }]),
                ...topics.map(item => ({ value: item.id, label: item.title, hint: item.category, icon: (props: { size: number; color: string }) => <BookOpen {...props} /> })),
              ]}
            />
            {handbook.data && !topics.length ? (
              <Text style={[styles.body, styles.note, { color: colors.secondaryText }]}>{t('quiz.testSetup.noTopics')}</Text>
            ) : null}
          </>
        ) : null}
        {mode !== 'weak' && handbook.isPending ? <ActivityIndicator color={colors.blue} /> : null}
        {mode !== 'weak' && handbook.isError && !handbook.data ? (
          <View style={styles.body}><AppButton label={t('common.retry')} full tone="secondary" onPress={() => void handbook.refetch()} /></View>
        ) : null}
        {mixed ? (
          <View style={styles.body}>
            {studyKinds.map(format => {
              const label = t(studyKindLabels[format]);
              const { Icon, tone } = testFormats[format];
              return (
                <View key={format} style={[styles.countRow, { borderColor: colors.separator }]}>
                  <Icon size={20} color={colors[tone]} />
                  <Text style={[styles.countLabel, { color: colors.text }]}>{label}</Text>
                  {mode === 'custom' ? (
                    <View style={styles.stepper}>
                      {([-1, 1] as const).map(change => {
                        const StepIcon = change === -1 ? Minus : Plus;
                        const disabled = customCounts[format] + change < 0 || customCounts[format] + change > 20;
                        return (
                          <Fragment key={change}>
                            {change > 0 ? <Text style={[styles.stepValue, { color: colors.text }]}>{counts[format]}</Text> : null}
                            <Pressable accessibilityRole="button" accessibilityLabel={`${change < 0 ? '−' : '+'} ${label}`}
                              disabled={disabled} accessibilityState={{ disabled }}
                              onPress={() => {
                                void Haptics.selectionAsync();
                                setCustomCounts(current => ({ ...current, [format]: Math.max(0, Math.min(20, current[format] + change)) }));
                              }}
                              style={[styles.step, { backgroundColor: colors.input, opacity: disabled ? 0.4 : 1 }]}
                            >
                              <StepIcon size={18} color={colors.text} />
                            </Pressable>
                          </Fragment>
                        );
                      })}
                    </View>
                  ) : <Text style={[styles.count, { color: colors.text }]}>{counts[format]}</Text>}
                </View>
              );
            })}
          </View>
        ) : null}
        {mode === 'weak' ? (
          <View style={styles.body}>
            {mistakes.isPending ? <ActivityIndicator color={colors.blue} /> : mistakes.isError ? (
              <AppButton label={t('common.retry')} full tone="secondary" onPress={() => void mistakes.refetch()} />
            ) : mistakes.data?.length ? mistakes.data.map((item, index) => (
              <View key={index} style={[styles.mistake, { backgroundColor: colors.input }]}>
                <Text style={[styles.countLabel, { color: colors.text }]}>{item.question}</Text>
                {item.explanation ? <Text style={[styles.note, { color: colors.secondaryText }]}>{item.explanation}</Text> : null}
              </View>
            )) : <Text style={[styles.note, { color: colors.secondaryText }]}>{t('quiz.testSetup.noMistakes')}</Text>}
          </View>
        ) : null}
        <Text style={[styles.section, { color: colors.muted }]}>
          {t(counts.flashcards === total ? 'quiz.testSetup.cardCount' : counts.flashcards ? 'quiz.testSetup.mixedCount' : 'quiz.testSetup.questionCount', { count: total })}
        </Text>
      </BottomSheetScrollView>
    </BottomSheetModal>
  );
}

const styles = StyleSheet.create({
  sheetBackground: { borderTopLeftRadius: 32, borderTopRightRadius: 32 },
  content: { gap: 12, paddingTop: 16, paddingBottom: 6 },
  body: { paddingHorizontal: 16, gap: 10 },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12 },
  title: { flex: 1, fontSize: 19, fontWeight: '800', letterSpacing: -0.3 },
  note: { fontSize: 14, lineHeight: 20 },
  section: { paddingHorizontal: 16, fontSize: 14, fontWeight: '700' },
  countRow: { flexDirection: 'row', alignItems: 'center', gap: 8, minHeight: 46, borderBottomWidth: StyleSheet.hairlineWidth },
  countLabel: { flex: 1, fontSize: 14, fontWeight: '600' },
  count: { minWidth: 26, textAlign: 'right', fontSize: 14, fontWeight: '700', fontVariant: ['tabular-nums'] },
  stepper: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  stepValue: { minWidth: 22, textAlign: 'center', fontSize: 14, fontWeight: '700', fontVariant: ['tabular-nums'] },
  step: { width: 36, height: 36, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  mistake: { padding: 12, borderRadius: 12, gap: 6 },
  footer: { paddingHorizontal: 16, paddingTop: 6, gap: 8 },
});
