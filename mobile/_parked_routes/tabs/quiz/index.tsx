import { useRef, useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View } from 'react-native';
import { router } from 'expo-router';
import { FallbackTabHeader, useTabScrollPadding } from '@/components/common/TabHeader';
import { useScreenHeader } from '@/hooks/useScreenHeader';
import { Clock, Crosshair, GraduationCap, Shuffle, Sliders } from 'lucide-react-native';
import { useLeaderboardControl } from '@/hooks/useLeaderboardControl';
import { useHistoryProfileControls } from '@/hooks/useHistoryProfileControls';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { createGlobalStyles } from '@/theme/styles';
import { AppCard } from '@/components/common/AppCard';
import { Badge } from '@/components/common/Badge';
import { ChoiceCards } from '@/components/common/ChoiceCards';
import { SectionHeader } from '@/components/common/SectionHeader';
import { SectionIntro } from '@/components/common/SectionIntro';
import { DailyChallengeEntry } from '@/components/common/DailyChallengeEntry';
import { StudyHistorySkeleton } from '@/components/common/StudyHistorySkeleton';
import { useDailyChallenge } from '@/hooks/useDailyChallenge';
import { useStudyHistory } from '@/hooks/useStudyHistory';
import { TestSetupSheet, testFormats } from '@/components/mark/TestSetupSheet';
import { makeTestStudyContext, studyCountsForKind, studyKindLabels, studySetSize, testModeLabels, type StudyKind, type TestMode } from '@/lib/handbookStudy';
import { Mark } from '@/services/mark';

export default function QuizScreen() {
  const { colors } = useTheme();
  const { t } = useLanguage();

  const bottomPad = useTabScrollPadding();
  const leaderboard = useLeaderboardControl();
  const historyProfile = useHistoryProfileControls();
  const usesNativeHeader = useScreenHeader({ title: t('tabs.tests'),
    left: [leaderboard.native],
    right: historyProfile.native,
  });
  const g = createGlobalStyles(colors);

  const [setup, setSetup] = useState<Exclude<TestMode, 'quick'> | null>(null);
  const [kind, setKind] = useState<StudyKind>('flashcards');
  const quickPending = useRef(false);
  const [startingQuick, setStartingQuick] = useState(false);
  const [quickError, setQuickError] = useState('');
  const saved = useStudyHistory(kind);
  const daily = useDailyChallenge();
  const hasChallengeHistory = Boolean(daily.data?.history.length);
  const savedCount = kind === 'flashcards'
    ? saved.data?.reduce((total, thread) => total + (thread.study_item_count ?? 0), 0)
    : saved.data?.length;
  const { Icon: SavedIcon, tone: savedTone } = testFormats[kind];
  const savedTint = colors[savedTone];

  const modes = [
    { key: 'quick', icon: Shuffle, tint: colors.blue, xp: 10 },
    { key: 'topic', icon: GraduationCap, tint: colors.indigo, xp: 10 },
    { key: 'exam', icon: Clock, tint: colors.orange, xp: 40 },
    { key: 'weak', icon: Crosshair, tint: colors.red, xp: 10 },
    { key: 'custom', icon: Sliders, tint: colors.green },
  ] as const;

  const startQuick = async () => {
    if (quickPending.current) return;
    quickPending.current = true;
    setStartingQuick(true);
    setQuickError('');
    try {
      const context = makeTestStudyContext('quick', {}, studyCountsForKind(kind));
      const thread = await Mark.startConversation('study_buddy', 'text', t('quiz.quickFire'), context);
      router.push({
        pathname: '/mark',
        params: {
          conversationId: String(thread.id),
          seed: kind === 'flashcards' ? t('quiz.testSetup.seedCards', { count: studySetSize }) : t('quiz.testSetup.seed'),
          quiz: '1',
        },
      });
    } catch (failure) {
      setQuickError((failure as Error).message);
    } finally {
      quickPending.current = false;
      setStartingQuick(false);
    }
  };

  const styles = StyleSheet.create({
    formatScroller: { marginTop: 2, marginHorizontal: -g.scrollContent.paddingHorizontal },
    modeRow: { flexDirection: 'row', alignItems: 'center', gap: 13 },
    iconWrap: { width: 42, height: 42, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
    modeText: { flex: 1, minWidth: 0 },
    modeLabel: { color: colors.text, fontSize: 15.5, fontWeight: '700' },
    modeSubtitle: { color: colors.muted, fontSize: 12.5, marginTop: 2 },
  });

  return (
    <View style={g.screen} collapsable={false}>
      <FallbackTabHeader
        title={t('tabs.tests')}
        left={[leaderboard.fallback]}
        right={historyProfile.fallback}
      />
      <ScrollView
        style={{ flex: 1 }}
        contentInsetAdjustmentBehavior={usesNativeHeader ? 'automatic' : 'never'}
        automaticallyAdjustsScrollIndicatorInsets={usesNativeHeader}
        contentContainerStyle={{ paddingBottom: bottomPad }} showsVerticalScrollIndicator={false}>
        <View style={g.scrollContent}>
          <SectionIntro
            subtitle={t('quiz.subtitle')}
            actionLabel={hasChallengeHistory ? t('challenge.history') : undefined}
            onPress={hasChallengeHistory ? () => router.push('/daily-challenge') : undefined}
          />
          <DailyChallengeEntry daily={daily} />
          <SectionHeader title={t('quiz.chooseType')} />
          <View style={styles.formatScroller}>
            <ChoiceCards
              value={kind}
              onChange={setKind}
              horizontalPadding={g.scrollContent.paddingHorizontal}
              singleLineLabels
              snap
              selectedFirst
              options={(['flashcards', 'multiple', 'truefalse', 'open'] as const).map(value => {
                const { Icon, hint, tone } = testFormats[value];
                return { value, label: t(studyKindLabels[value]), hint: t(hint), tone, icon: props => <Icon {...props} /> };
              })}
            />
          </View>

          {saved.isPending ? <StudyHistorySkeleton shortcut /> : (
            <AppCard onPress={() => router.push({ pathname: '/history', params: { studyKind: kind } })}>
              <View style={styles.modeRow}>
                <View style={[styles.iconWrap, { backgroundColor: savedTint + '22' }]}>
                  <SavedIcon size={21} color={savedTint} />
                </View>
                <View style={styles.modeText}>
                  <Text style={styles.modeLabel}>{t(kind === 'flashcards' ? 'quiz.myCards' : 'quiz.myQuizzes')}</Text>
                </View>
                {savedCount !== undefined ? <View><Badge label={String(savedCount)} tone="blue" /></View> : null}
              </View>
            </AppCard>
          )}
          {modes.map(mode => {
            const Icon = mode.icon;
            return (
              <AppCard
                key={mode.key}
                onPress={() => {
                  if (mode.key === 'quick') void startQuick();
                  else if (!quickPending.current) setSetup(mode.key);
                }}
              >
                <View style={styles.modeRow}>
                  <View style={[styles.iconWrap, { backgroundColor: mode.tint + '22' }]}>
                    <Icon size={21} color={mode.tint} />
                  </View>
                  <View style={styles.modeText}>
                    <Text style={styles.modeLabel}>{t(testModeLabels[mode.key])}</Text>
                    <Text style={styles.modeSubtitle}>{'xp' in mode ? `${mode.xp} XP` : t('quiz.customXp')}</Text>
                  </View>
                  {mode.key === 'quick' && startingQuick ? <ActivityIndicator color={mode.tint} /> : null}
                </View>
              </AppCard>
            );
          })}
          {quickError ? <Text accessibilityRole="alert" style={{ color: colors.red }}>{quickError}</Text> : null}
        </View>
      </ScrollView>
      {setup ? <TestSetupSheet key={setup} mode={setup} kind={kind} onClose={() => setSetup(null)} /> : null}
    </View>
  );
}
