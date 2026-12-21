import { ActivityIndicator, Text, View } from 'react-native';
import { router } from 'expo-router';
import { CalendarCheck, ChevronRight, Flame } from 'lucide-react-native';
import type { useDailyChallenge } from '@/hooks/useDailyChallenge';
import { useLanguage } from '@/context/LanguageContext';
import { catalogText } from '@/i18n/catalogText';
import { useTheme } from '@/theme/ThemeProvider';
import { AppCard } from './AppCard';

export function DailyChallengeEntry({ daily }: { daily: ReturnType<typeof useDailyChallenge> }) {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const challenge = daily.data?.challenge;
  const progress = daily.data?.progress;
  const xp = progress ? Math.min(progress.today_xp, progress.xp_goal) : 0;

  const open = () => {
    if (daily.isError) { void daily.refetch(); return; }
    if (challenge && !daily.data?.completed_today) {
      router.push({ pathname: '/topic/[id]', params: { id: challenge.topic_id, challengeId: String(challenge.id) } });
      return;
    }
    router.push({ pathname: '/daily-challenge', params: { id: challenge ? String(challenge.id) : undefined } });
  };

  return (
    <AppCard onPress={daily.isPending ? undefined : open}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
        <View style={{ width: 42, height: 42, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.orange + '22' }}>
          <CalendarCheck size={21} color={colors.orange} />
        </View>
        <View style={{ flex: 1, gap: 3 }}>
          <Text style={{ color: colors.text, fontSize: 16, fontWeight: '700' }}>{t('challenge.title')}</Text>
          <Text numberOfLines={2} style={{ color: colors.muted, fontSize: 13 }}>
            {challenge ? catalogText(t, 'catalogTitles', challenge.topic_id, challenge.title) : t(daily.isError ? 'common.retry' : daily.isPending ? 'challenge.loading' : 'challenge.unavailable')}
          </Text>
        </View>
        {daily.isPending ? <ActivityIndicator color={colors.orange} /> : progress ? (
          <View
            accessible
            accessibilityLabel={t('challenge.status', {
              xp, goal: progress.xp_goal,
              challenge: t(daily.data?.completed_today ? 'challenge.statusDone' : 'challenge.statusIncomplete'),
            })}
            style={{ flexDirection: 'row', alignItems: 'center', gap: 5 }}
          >
            <Flame size={15} color={colors.orange} />
            <Text style={{ color: colors.muted, fontSize: 12, fontVariant: ['tabular-nums'] }}>{xp} / {progress.xp_goal} XP</Text>
          </View>
        ) : <ChevronRight size={17} color={colors.muted} />}
      </View>
    </AppCard>
  );
}
