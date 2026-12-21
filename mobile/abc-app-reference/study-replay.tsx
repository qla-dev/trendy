import { useCallback, useContext, useEffect, useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router, Stack, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { randomUUID } from 'expo-crypto';
import { HeaderHeightContext } from 'expo-router/build/react-navigation/elements/Header/HeaderHeightContext';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useQuery } from '@tanstack/react-query';
import { AppButton } from '@/components/common/AppButton';
import { HeaderCircleButton } from '@/components/common/HeaderCircleButton';
import { EmptyContent } from '@/components/common/EmptyContent';
import { FooterCta } from '@/components/common/Sheets';
import { StackHeaderScrollView } from '@/components/navigation/StackScreenHeader';
import { ClipboardList, History, Layers, MessagesSquare } from 'lucide-react-native';
import { MarkQuizCard, readMarkQuiz } from '@/components/mark/MarkQuizCard';
import { catalogTopicTitle } from '@/i18n/catalogText';
import { useLanguage } from '@/context/LanguageContext';
import { useStudyHistory } from '@/hooks/useStudyHistory';
import { studyKindFromContext, studySetTarget, testPlanFromContext } from '@/lib/handbookStudy';
import { createNativeHeaderIconButtonItem } from '@/lib/nativeHeaderItems';
import { useNativeIOSHeadersActive } from '@/lib/nativeTabBarPreference';
import { Mark } from '@/services/mark';
import { createGlobalStyles } from '@/theme/styles';
import { useTheme } from '@/theme/ThemeProvider';

export default function StudyReplayScreen() {
  const { conversationId, latest, studyKind } = useLocalSearchParams<{
    conversationId?: string;
    latest?: string;
    studyKind?: string;
  }>();
  const [latestId, setLatestId] = useState<number>();

  if (latest === '1') {
    return latestId === undefined
      ? <LatestFlashcards onFound={setLatestId} />
      : <StudyReplay id={latestId} flashcardHint />;
  }

  return <StudyReplay key={conversationId} id={Number(conversationId)} flashcardHint={studyKind === 'flashcards'} />;
}

function LatestFlashcards({ onFound }: { onFound: (id: number) => void }) {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const g = createGlobalStyles(colors);
  const history = useStudyHistory('flashcards');
  const latestId = history.data?.find(thread => (thread.study_item_count ?? 0) > 0)?.id;
  const waiting = history.isFetching || !history.isFetchedAfterMount;

  useEffect(() => {
    if (!waiting && latestId !== undefined) onFound(latestId);
  }, [latestId, onFound, waiting]);

  return (
    <View style={g.screen}>
      <ReplayHeader flashcards />
      {waiting || latestId !== undefined ? (
        <View style={styles.loading}><ActivityIndicator color={colors.blue} /></View>
      ) : history.isError ? (
        <View style={styles.loading}>
          <Text accessibilityRole="alert" style={{ color: colors.red }}>{history.error.message}</Text>
          <AppButton label={t('common.retry')} tone="secondary" full onPress={() => void history.refetch()} />
        </View>
      ) : (
        <EmptyContent icon={Layers} title={t('quiz.emptySavedSets')} />
      )}
    </View>
  );
}

function ReplayHeader({ flashcards, conversationId }: { flashcards: boolean; conversationId?: number }) {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const native = useNativeIOSHeadersActive();
  const title = t(flashcards ? 'quiz.myCards' : 'quiz.myQuizzes');
  const accessibilityLabel = t(flashcards ? 'quiz.myCards' : 'quiz.openConversation');
  const onPress = flashcards
    ? () => router.navigate({ pathname: '/history', params: { studyKind: 'flashcards' } })
    : conversationId === undefined ? undefined
      : () => router.push({ pathname: '/mark', params: { conversationId: String(conversationId) } });
  const Icon = flashcards ? History : MessagesSquare;

  return (
    <Stack.Screen options={{
      title,
      unstable_headerRightItems: native && onPress ? () => [createNativeHeaderIconButtonItem({
        identifier: flashcards ? 'flashcard-history' : 'study-conversation',
        accessibilityLabel,
        sfSymbol: flashcards ? 'clock.arrow.circlepath' : 'bubble.left.and.bubble.right',
        tintColor: colors.blue,
        onPress,
      })] : undefined,
      headerRight: !native && onPress ? () => (
        <HeaderCircleButton accessibilityLabel={accessibilityLabel} onPress={onPress}>
          <Icon size={21} color={colors.blue} />
        </HeaderCircleButton>
      ) : undefined,
    }} />
  );
}

function StudyReplay({ id, flashcardHint }: { id: number; flashcardHint: boolean }) {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const g = createGlobalStyles(colors);
  const { bottom } = useSafeAreaInsets();
  const glass = useNativeIOSHeadersActive();
  const headerHeight = useContext(HeaderHeightContext) ?? 0;
  const [index, setIndex] = useState(0);
  const [replayId, setReplayId] = useState(randomUUID);
  const [earnedXp, setEarnedXp] = useState(0);
  const [completed, setCompleted] = useState(false);
  const thread = useQuery({ queryKey: ['study-replay', id], queryFn: () => Mark.conversation(id), enabled: Number.isSafeInteger(id) && id > 0 });
  const { refetch } = thread;
  useFocusEffect(useCallback(() => {
    if (completed) void refetch({ cancelRefetch: false });
  }, [completed, refetch]));
  const cards = (thread.data?.messages ?? []).flatMap(message => {
    if (message.role !== 'assistant') return [];
    const quiz = readMarkQuiz(message.meta?.quiz);
    return quiz ? [{ id: message.id, quiz }] : [];
  });
  const current = cards[index];
  const context = thread.data?.context;
  const kind = studyKindFromContext(context);
  const flashcards = (kind ?? (flashcardHint ? 'flashcards' : undefined)) === 'flashcards';
  const header = <ReplayHeader flashcards={flashcards} conversationId={cards.length ? id : undefined} />;

  if (completed || (cards.length > 0 && !current)) {
    const target = studySetTarget(context);
    const incomplete = Boolean(kind || testPlanFromContext(context)) && cards.length < target;
    const canContinue = incomplete && thread.data?.skill?.supports_text !== false;
    const back = () => {
      if (router.canGoBack()) router.back();
      else router.replace({ pathname: '/history', params: { studyKind: flashcards ? 'flashcards' : kind } });
    };
    const replay = () => {
      setReplayId(randomUUID());
      setIndex(0);
      setEarnedXp(0);
      setCompleted(false);
    };
    return (
      <View style={g.screen}>
        {header}
        <StackHeaderScrollView style={g.screen} contentInset={{ bottom: 0 }} contentContainerStyle={[g.headerScrollContent, styles.summary]}>
          <Text accessibilityRole="header" style={[styles.completeTitle, { color: colors.text }]}>{t('quiz.replayComplete')}</Text>
          <Text style={[styles.xp, { color: colors.blue }]}>{t('quiz.replayXp', { xp: earnedXp })}</Text>
          {incomplete && (
            <Text style={[styles.summaryText, { color: colors.secondaryText }]}>
              {t('quiz.replaySetProgress', { count: cards.length, target })}
            </Text>
          )}
        </StackHeaderScrollView>
        <FooterCta inset={bottom}>
          {canContinue ? (
            <>
              <View style={styles.secondaryActions}>
                <View style={styles.action}><AppButton label={t('quiz.replayBack')} tone="secondary" full rounded onPress={back} /></View>
                <View style={styles.action}><AppButton label={t('quiz.replay')} tone="secondary" full rounded onPress={replay} /></View>
              </View>
              <AppButton label={t('quiz.continueGenerating')} full glass rounded onPress={() => {
                router.push({ pathname: '/mark', params: { conversationId: String(id), generateNext: '1' } });
              }} />
            </>
          ) : (
            <>
              <AppButton label={t('quiz.replayBack')} tone="secondary" full rounded onPress={back} />
              <AppButton label={t('quiz.replay')} full glass rounded onPress={replay} />
            </>
          )}
        </FooterCta>
      </View>
    );
  }

  if (!cards.length && !thread.isLoading && !thread.isError) {
    return (
      <View style={g.screen}>
        {header}
        <EmptyContent icon={flashcards ? Layers : ClipboardList} title={t('quiz.emptySavedSets')} />
      </View>
    );
  }

  const question = current ? (
    <>
      <View style={styles.heading}>
        <Text style={[styles.title, { color: colors.text }]}>{thread.data?.title ? catalogTopicTitle(t, thread.data.title) : undefined}</Text>
        <Text style={{ color: colors.secondaryText }}>{index + 1}/{cards.length}</Text>
      </View>
      <MarkQuizCard
        key={`${replayId}:${current.id}`}
        messageId={current.id}
        quiz={current.quiz}
        replayId={replayId}
        fillFlashcard={flashcards}
        nextLabel={index === cards.length - 1 ? t('common.done') : undefined}
        onEarnXp={xp => setEarnedXp(total => total + xp)}
        onNext={() => {
          if (index === cards.length - 1) setCompleted(true);
          else setIndex(index + 1);
        }}
      />
    </>
  ) : null;

  const content = question ?? (thread.isLoading ? <ActivityIndicator color={colors.blue} /> : thread.isError ? (
    <>
      <Text accessibilityRole="alert" style={{ color: colors.red }}>{thread.error.message}</Text>
      <AppButton label={t('common.retry')} tone="secondary" full onPress={() => void thread.refetch()} />
    </>
  ) : null);

  if (flashcards) {
    return (
      <View style={[g.screen, styles.flashcards, { paddingTop: (glass ? headerHeight : 0) + 16, paddingBottom: Math.max(bottom, 12) }]}>
        {header}
        {thread.isLoading ? <View style={styles.loading}>{content}</View> : content}
      </View>
    );
  }

  return (
    <ScrollView
      style={g.screen}
      contentContainerStyle={g.headerScrollContent}
      contentInsetAdjustmentBehavior="automatic"
      keyboardShouldPersistTaps="handled"
    >
      {header}
      {content}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  summary: { flexGrow: 1, justifyContent: 'center', alignItems: 'center', gap: 8 },
  completeTitle: { fontSize: 22, fontWeight: '700', textAlign: 'center' },
  xp: { fontSize: 56, fontWeight: '800', textAlign: 'center', fontVariant: ['tabular-nums'] },
  summaryText: { fontSize: 14, textAlign: 'center' },
  secondaryActions: { flexDirection: 'row', gap: 8 },
  action: { flex: 1 },
  flashcards: { paddingHorizontal: 16, gap: 14 },
  loading: { flex: 1, justifyContent: 'center', paddingHorizontal: 16, gap: 12 },
  heading: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  title: { flex: 1, fontSize: 18, fontWeight: '700' },
});
