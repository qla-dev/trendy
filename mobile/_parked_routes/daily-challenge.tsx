import { useRef, useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View, type ScrollViewInstance } from 'react-native';
import { Stack, router, useLocalSearchParams } from 'expo-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarCheck, ChevronRight, Lock } from 'lucide-react-native';
import { AppButton } from '@/components/common/AppButton';
import { AppCard } from '@/components/common/AppCard';
import { QuizOptionRow } from '@/components/common/QuizOptionRow';
import { useLanguage } from '@/context/LanguageContext';
import { catalogTopicTitle } from '@/i18n/catalogText';
import { ApiError } from '@/lib/api';
import { formatCalendarDate, localeFor } from '@/lib/dateLabel';
import { challengeReviewQuery, dailyStatusQuery, leaderboardQuery, submitDailyChallenge, useDailyChallenge, type ChallengeReview, type DailyChallenge } from '@/hooks/useDailyChallenge';
import { conversationKey, conversationStorage } from '@/stores/conversationStorage';
import { useTheme } from '@/theme/ThemeProvider';
import { createGlobalStyles } from '@/theme/styles';

export default function DailyChallengeScreen() {
  const { id } = useLocalSearchParams<{ id?: string }>();
  const daily = useDailyChallenge();
  const { t, language } = useLanguage();
  const { colors } = useTheme();
  const g = createGlobalStyles(colors);
  const [result, setResult] = useState<ChallengeReview>();
  const [reviewing, setReviewing] = useState(false);
  const challenge = daily.data?.challenge;
  const history = daily.data?.history ?? [];
  const completed = history.some(item => String(item.id) === id);
  const review = useQuery({ ...challengeReviewQuery(Number(id)), enabled: Boolean(id) && completed && !result });
  const showReview = result ?? review.data;
  const error = daily.error ?? review.error;

  return (
    <View style={g.screen}>
      <Stack.Screen options={{ title: t('challenge.title') }} />
      {!showReview && !completed && id && challenge && String(challenge.id) === id ? (
        <DailyAttempt key={`${id}:${challenge.revision}`} challenge={challenge} onDone={setResult} />
      ) : (
        <ScrollView contentInsetAdjustmentBehavior="automatic" contentContainerStyle={g.headerScrollContent}>
          {error && !showReview ? <>
            <Text accessibilityRole="alert" style={{ color: colors.red }}>{error.message}</Text>
            <AppButton label={t('common.retry')} onPress={() => void (completed ? review.refetch() : daily.refetch())} full />
          </> : showReview ? result && !reviewing ? (
            <AppCard>
              <View style={styles.block}>
                <CalendarCheck size={28} color={colors.green} />
                <Text style={[styles.heading, { color: colors.text }]}>{t('challenge.completed')}</Text>
                <Text style={{ color: colors.muted }}>{t('challenge.completionRule')}</Text>
                <AppButton label={t('challenge.review')} onPress={() => setReviewing(true)} full glass rounded />
              </View>
            </AppCard>
          ) : (
            <>
              <Text style={[styles.heading, { color: colors.text }]}>{catalogTopicTitle(t, showReview.title)}</Text>
              <Text style={{ color: colors.muted }}><Lock size={13} color={colors.muted} /> {t('challenge.locked')}</Text>
              {showReview.questions.map((question, index) => (
                <AppCard key={index}>
                  <View style={styles.block}>
                    <Text style={[styles.question, { color: colors.text }]}>{question.prompt}</Text>
                    {question.options.map((option, optionIndex) => (
                      <QuizOptionRow key={optionIndex} letter={String.fromCharCode(65 + optionIndex)} text={option} selected={question.answer === optionIndex} correct={question.correct === optionIndex} revealed onPress={() => {}} />
                    ))}
                    {question.explanation ? <Text style={{ color: colors.muted }}>{question.explanation}</Text> : null}
                  </View>
                </AppCard>
              ))}
            </>
          ) : daily.isPending || (completed && review.isPending) ? <ActivityIndicator color={colors.blue} /> : id ? (
            <Text style={{ color: colors.muted }}>{t('challenge.unavailable')}</Text>
          ) : (
            <>
              <Text style={[styles.heading, { color: colors.text }]}>{t('challenge.history')}</Text>
              {history.length ? history.map(item => (
                <AppCard key={item.id} onPress={() => router.push({ pathname: '/daily-challenge', params: { id: String(item.id) } })}>
                  <View style={styles.row}>
                    <View style={{ flex: 1, gap: 4 }}>
                      <Text style={[styles.question, { color: colors.text }]}>{catalogTopicTitle(t, item.title)}</Text>
                      <Text style={{ color: colors.muted }}>{formatCalendarDate(item.day, localeFor(language))}</Text>
                    </View>
                    <ChevronRight size={16} color={colors.muted} />
                  </View>
                </AppCard>
              )) : <Text style={{ color: colors.muted }}>{t('challenge.noHistory')}</Text>}
            </>
          )}
        </ScrollView>
      )}
    </View>
  );
}

function DailyAttempt({ challenge, onDone }: { challenge: DailyChallenge; onDone: (review: ChallengeReview) => void }) {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const g = createGlobalStyles(colors);
  const client = useQueryClient();
  const key = conversationKey(`daily-challenge:${challenge.id}:${challenge.revision}`);
  const scroll = useRef<ScrollViewInstance>(null);
  const submitting = useRef(false);
  const [answers, setAnswers] = useState<number[]>(() => {
    try {
      const saved: unknown = JSON.parse(conversationStorage.getString(key) ?? '[]');
      return Array.isArray(saved) && saved.length < challenge.questions.length && saved.every((answer, index) =>
        Number.isInteger(answer) && answer >= 0 && answer < challenge.questions[index].options.length) ? saved : [];
    } catch { return []; }
  });
  const [selected, setSelected] = useState<number>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const question = challenge.questions[answers.length];
  const last = answers.length + 1 === challenge.questions.length;

  async function advance() {
    if (selected === undefined || submitting.current) return;
    const next = [...answers, selected];
    if (!last) {
      conversationStorage.set(key, JSON.stringify(next));
      setAnswers(next);
      setSelected(undefined);
      scroll.current?.scrollTo({ y: 0, animated: false });
      return;
    }

    setError(undefined);
    setBusy(true);
    submitting.current = true;
    try {
      const review = await submitDailyChallenge(challenge, next);
      conversationStorage.remove(key);
      client.setQueryData(challengeReviewQuery(challenge.id).queryKey, review);
      onDone(review);
      void client.invalidateQueries({ queryKey: dailyStatusQuery.queryKey });
      void client.invalidateQueries({ queryKey: leaderboardQuery.queryKey });
    } catch (failure) {
      setError((failure as Error).message);
      if (failure instanceof ApiError && failure.status === 409) {
        void client.invalidateQueries({ queryKey: dailyStatusQuery.queryKey });
      }
    } finally {
      setBusy(false);
      submitting.current = false;
    }
  }

  if (!question) return null;
  return (
    <ScrollView ref={scroll} contentInsetAdjustmentBehavior="automatic" contentContainerStyle={g.headerScrollContent}>
      <Text style={{ color: colors.muted }}>{t('quiz.question', { current: answers.length + 1, total: challenge.questions.length })}</Text>
      <Text style={[styles.heading, { color: colors.text }]}>{question.prompt}</Text>
      {question.options.map((option, index) => (
        <QuizOptionRow key={index} letter={String.fromCharCode(65 + index)} text={option} selected={index === selected} correct={false} revealed={false} onPress={() => { if (!busy) setSelected(index); }} />
      ))}
      {error ? <Text accessibilityRole="alert" style={{ color: colors.red }}>{error}</Text> : null}
      <AppButton label={t(last ? 'challenge.finish' : 'quiz.next')} full glass rounded disabled={selected === undefined} loading={busy} onPress={() => void advance()} />
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  heading: { fontSize: 22, fontWeight: '800' },
  question: { fontSize: 16, fontWeight: '700' },
  block: { gap: 10 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
});
