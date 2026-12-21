import { useCallback, useState } from 'react';
import { ActivityIndicator, ScrollView, Text, View } from 'react-native';
import { Stack, useFocusEffect } from 'expo-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Flame, Medal, Trophy } from 'lucide-react-native';
import { AppButton } from '@/components/common/AppButton';
import { AppCard } from '@/components/common/AppCard';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { useLanguage } from '@/context/LanguageContext';
import { leaderboardQuery } from '@/hooks/useDailyChallenge';
import { useTheme } from '@/theme/ThemeProvider';
import { createGlobalStyles } from '@/theme/styles';

export default function LeaderboardScreen() {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const g = createGlobalStyles(colors);
  const client = useQueryClient();
  const [metric, setMetric] = useState<'streak' | 'level'>('streak');
  const ranks = useQuery(leaderboardQuery);
  const rows = ranks.data?.[metric] ?? [];
  useFocusEffect(useCallback(() => {
    void client.prefetchQuery({ ...leaderboardQuery, staleTime: 0 });
  }, [client]));

  return (
    <ScrollView style={g.screen} contentInsetAdjustmentBehavior="automatic" contentContainerStyle={g.headerScrollContent}>
      <Stack.Screen options={{ title: t('challenge.leaderboard') }} />
      <SegmentedControl value={metric} onChange={setMetric} options={[
        { value: 'streak', label: t('challenge.longest') }, { value: 'level', label: t('challenge.highest') },
      ]} />
      {ranks.data?.xpSyncFailed ? (
        <AppCard>
          <View style={{ gap: 10 }}>
            <Text accessibilityRole="alert" style={{ color: colors.text }}>{t('challenge.xpSyncFailed')}</Text>
            <AppButton label={t('common.retry')} loading={ranks.isFetching} onPress={() => void ranks.refetch()} full />
          </View>
        </AppCard>
      ) : null}
      {ranks.isPending ? <ActivityIndicator color={colors.blue} /> : ranks.isError ? (
        <AppButton label={t('common.retry')} onPress={() => void ranks.refetch()} full />
      ) : rows.length ? rows.map(row => {
        const Icon = row.rank === 1 ? Trophy : metric === 'streak' ? Flame : Medal;
        const tint = row.rank === 1 || metric === 'streak' ? colors.orange : colors.indigo;
        return (
          <AppCard key={row.self ? 'self' : row.rank} style={row.self ? { borderColor: colors.blue, borderWidth: 1 } : undefined}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
              <Text accessibilityLabel={row.rank === null ? t('challenge.unranked') : undefined} style={{ color: colors.muted, minWidth: 21, textAlign: 'center' }}>{row.rank ?? '–'}</Text>
              <View style={{ width: 35, height: 35, borderRadius: 11, backgroundColor: tint + '22', justifyContent: 'center', alignItems: 'center' }}><Icon size={16} color={tint} /></View>
              <Text numberOfLines={1} style={{ flex: 1, color: colors.text, fontWeight: '700' }}>{row.self ? t('challenge.you') : row.alias}</Text>
              <Text style={{ color: colors.text, fontWeight: '700' }}>{metric === 'streak' ? t('challenge.days', { count: row.best_streak }) : t('learning.level', { level: row.level })}</Text>
            </View>
          </AppCard>
        );
      }) : <Text style={{ color: colors.muted }}>{t('challenge.noRank')}</Text>}
    </ScrollView>
  );
}
