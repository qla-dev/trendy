import { ScrollView, StyleSheet, Text, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import { FallbackTabHeader, useTabScrollPadding } from '@/components/common/TabHeader';
import { useScreenHeader } from '@/hooks/useScreenHeader';
import { useStreakControl } from '@/hooks/useStreakControl';
import { useHistoryProfileControls } from '@/hooks/useHistoryProfileControls';
import { SpecialtySearchField, SpecialtyCards } from '@/components/common/SpecialtyRow';
import { SectionIntro } from '@/components/common/SectionIntro';
import { Brain, Layers, Siren, TrendingUp } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { useLanguage } from '@/context/LanguageContext';
import { createGlobalStyles } from '@/theme/styles';
import { AppCard } from '@/components/common/AppCard';
import { AppButton } from '@/components/common/AppButton';
import { Badge } from '@/components/common/Badge';
import { ReadingDifficulty } from '@/components/common/ReadingDifficulty';
import { SectionHeader } from '@/components/common/SectionHeader';
import { ProgressRing } from '@/components/common/ProgressRing';
import { useHandbook } from '@/hooks/useHandbook';
import { useHorizontalSnap } from '@/hooks/useHorizontalSnap';
import { studyKindFromContext, studyKindLabels, studySetProgress, studySetTarget, testModeLabels, testPlanFromContext } from '@/lib/handbookStudy';
import { Mark } from '@/services/mark';
import { useCallback, useState } from 'react';

const RESUME_CARD_WIDTH = 220;
const RESUME_CARD_GAP = 12;

export default function HomeScreen() {
  const { colors } = useTheme();
  const { t } = useLanguage();

  const bottomPad = useTabScrollPadding();
  // The bar starts empty. The greeting is this screen's own heading, and the product name only
  // slides into the bar once that heading has scrolled away — there is no large title to tuck up,
  // because the large title and the collapsed bar title are one string natively and these two
  // differ. fitness's SettingsScreen builds the same effect from a nativeTitle and a threshold.
  const [showBarTitle, setShowBarTitle] = useState(false);
  // The day is the store's, not this screen's: the control is on every tab and the day has to be
  // the same one on all of them. Nothing reads it yet — the calendar is a control without a
  // consumer, on purpose, until there is day-scoped content for it to move.
  const streak = useStreakControl();
  const historyProfile = useHistoryProfileControls();
  const usesNativeHeader = useScreenHeader({ title: t('common.appName'),
    nativeTitle: showBarTitle ? t('common.appName') : '',
    left: [streak.native],
    right: historyProfile.native,
    nativeOptions: {
      headerLargeTitleEnabled: false,
      headerLargeTitleShadowVisible: false,
      headerTransparent: true,
      headerShadowVisible: false,
    },
  });
  const g = createGlobalStyles(colors);
  const resumeSnap = useHorizontalSnap(RESUME_CARD_WIDTH + RESUME_CARD_GAP, g.scrollContent.paddingHorizontal);

  const handbook = useHandbook();
  const { data: studySets, refetch: refreshStudySets } = useQuery({
    queryKey: ['unfinished-study-sets'],
    queryFn: ({ signal }) => Mark.unfinishedStudySets(signal),
  });
  useFocusEffect(useCallback(() => { void refreshStudySets(); }, [refreshStudySets]));
  const resumeCards = (studySets ?? []).flatMap(set => {
    const kind = studyKindFromContext(set.context);
    const plan = testPlanFromContext(set.context);
    const count = set.study_item_count ?? 0;
    const target = studySetTarget(set.context);
    if ((!kind && !plan) || count < 1 || count >= target) return [];
    const label = t(plan ? testModeLabels[plan.mode] : kind ? studyKindLabels[kind] : 'quiz.title');
    return [{
      conversationId: String(set.id), title: set.title ?? label, label,
      detail: t('quiz.setGenerated', { count, total: target }), progress: studySetProgress(count, target),
    }];
  });
  const topicsById = new Map(handbook.data?.topics.map(topic => [topic.id, topic]));
  const latestTopics = (handbook.data?.latestTopicIds ?? []).flatMap(id => {
    const topic = topicsById.get(id);
    return topic ? [topic] : [];
  });

  const styles = StyleSheet.create({
    greetingBlock: { paddingTop: 5 },
    greeting: { color: colors.text, fontSize: 34, fontWeight: '700' },
    resumeScroll: { marginHorizontal: -g.scrollContent.paddingHorizontal },
    resumeRow: { paddingHorizontal: g.scrollContent.paddingHorizontal, gap: RESUME_CARD_GAP },
    resumeCard: { width: RESUME_CARD_WIDTH, gap: 8 },
    resumeTitle: { color: colors.text, fontSize: 17, fontWeight: '700' },
    resumeSub: { color: colors.muted, fontSize: 13, lineHeight: 18, flex: 1 },
    resumeFooter: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 'auto' },
    quickRow: { flexDirection: 'row', gap: 12 },
    quick: { flex: 1, alignItems: 'flex-start', gap: 9, padding: 14 },
    quickLabel: { color: colors.text, fontSize: 13.5, fontWeight: '700' },
    topicTitle: { color: colors.text, fontSize: 15, fontWeight: '700' },
    topicSub: { color: colors.muted, fontSize: 12.5, marginTop: 2 },
    topicRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  });

  return (
    <View style={g.screen} collapsable={false}>
      <FallbackTabHeader
        title={t('common.appName')}
        left={[streak.fallback]}
        right={historyProfile.fallback}
      />
      <ScrollView
        style={{ flex: 1 }}
        contentInsetAdjustmentBehavior={usesNativeHeader ? 'automatic' : 'never'}
        automaticallyAdjustsScrollIndicatorInsets={usesNativeHeader}
        scrollEventThrottle={16}
        onScroll={({ nativeEvent }) => {
          // Once iOS has applied its own inset, contentOffset.y rests at -contentInset.top, so the
          // two are added for the threshold to mean "moved away from the top" rather than "past 16".
          const offset = nativeEvent.contentOffset.y + (nativeEvent.contentInset?.top ?? 0);
          setShowBarTitle(offset > 16);
        }}
        contentContainerStyle={{ paddingBottom: bottomPad }} showsVerticalScrollIndicator={false}>

        <View style={g.scrollContent}>
          <View style={styles.greetingBlock}>
            <Text style={styles.greeting}>{t('home.greeting')}</Text>
            <SectionIntro subtitle={t('home.subtitle')} style={{ marginTop: 10, marginBottom: 6 }} />
          </View>
          <View style={{ marginTop: -2 }}>
            <SpecialtySearchField
              placeholder={t('handbook.search')}
              onPress={() => router.push('/handbook')}
            />
          </View>

          {handbook.isPending || handbook.data?.fields.length ? (
            <SpecialtyCards fields={handbook.data?.fields ?? []} loading={handbook.isPending} gutter={g.scrollContent.paddingHorizontal} onSelect={field => router.push({ pathname: '/handbook', params: { field } })} />
          ) : handbook.isError ? (
            <AppButton label={t('common.retry')} tone="secondary" onPress={() => void handbook.refetch()} full />
          ) : null}

          {resumeCards.length ? (
            <>
              <SectionHeader title={t('home.continueStudying')} />
              <ScrollView horizontal showsHorizontalScrollIndicator={false} style={[styles.resumeScroll, resumeSnap.style]} contentContainerStyle={styles.resumeRow} {...resumeSnap.props}>
                {resumeCards.map(card => (
                  <AppCard
                    key={card.conversationId}
                    onPress={() => router.push({ pathname: '/mark', params: { conversationId: card.conversationId } })}
                    style={styles.resumeCard}
                  >
                    <Badge label={card.label} tone="indigo" />
                    <Text numberOfLines={2} style={styles.resumeTitle}>{card.title}</Text>
                    <View style={styles.resumeFooter}>
                      <Text numberOfLines={2} style={styles.resumeSub}>{card.detail}</Text>
                      <ProgressRing progress={card.progress} size={44} stroke={4} />
                    </View>
                  </AppCard>
                ))}
              </ScrollView>
            </>
          ) : null}

          <SectionHeader title={t('home.quickActions')} />
          <View style={styles.quickRow}>
            <AppCard style={styles.quick} onPress={() => router.push({ pathname: '/study-replay', params: { latest: '1' } })}>
              <Layers size={21} color={colors.blue} />
              <Text style={styles.quickLabel}>{t('flashcards.title')}</Text>
            </AppCard>
            <AppCard style={styles.quick} onPress={() => router.push('/triage')}>
              <Siren size={21} color={colors.red} />
              <Text style={styles.quickLabel}>{t('triage.title')}</Text>
            </AppCard>
            <AppCard style={styles.quick} onPress={() => router.push('/progress')}>
              <TrendingUp size={21} color={colors.green} />
              <Text style={styles.quickLabel}>{t('progress.title')}</Text>
            </AppCard>
          </View>

          {latestTopics.length ? <SectionHeader title={t('home.newTopics')} /> : null}
          {latestTopics.map(topic => (
            <AppCard key={topic.id} onPress={() => router.push(`/topic/${topic.id}`)}>
              <View style={styles.topicRow}>
                <Brain size={20} color={colors.indigo} />
                <View style={{ flex: 1, minWidth: 0 }}>
                  <Text numberOfLines={1} ellipsizeMode="tail" style={styles.topicTitle}>{topic.title}</Text>
                  <Text style={styles.topicSub}>{t('handbook.readTime', { minutes: topic.readTimeMinutes })}</Text>
                </View>
                <ReadingDifficulty rating={topic.highYieldRating} />
              </View>
            </AppCard>
          ))}
        </View>
      </ScrollView>
    </View>
  );
}
