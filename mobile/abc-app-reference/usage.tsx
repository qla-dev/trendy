import { useCallback } from 'react';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { useFocusEffect, useRouter } from 'expo-router';
import { MessageCircle, Mic, Sparkles, X } from 'lucide-react-native';
import { AppButton } from '@/components/common/AppButton';
import { AppCard } from '@/components/common/AppCard';
import { StackHeaderScrollView, StackScreenHeader } from '@/components/navigation/StackScreenHeader';
import { useLanguage } from '@/context/LanguageContext';
import { usePurchaseState } from '@/hooks/usePurchases';
import { localeFor } from '@/lib/dateLabel';
import { useTheme } from '@/theme/ThemeProvider';
import { createGlobalStyles } from '@/theme/styles';

export default function UsageScreen() {
  const { t, language } = useLanguage();
  const { colors } = useTheme();
  const router = useRouter();
  const { data, isPending, refetch } = usePurchaseState();
  useFocusEffect(useCallback(() => { void refetch(); }, [refetch]));
  const number = new Intl.NumberFormat(localeFor(language));
  const g = createGlobalStyles(colors);
  const daily = data?.daily_messages;
  const items = [
    ...(daily ? [{
      label: t('store.dailyMessagesTitle'),
      value: daily.limit > 0 ? t('store.dailyRemaining', { amount: number.format(daily.remaining), limit: number.format(daily.limit) }) : null,
      note: t(daily.limit ? 'store.dailyMessagesDetail' : 'store.dailyLinkAccount'),
      color: colors.indigo,
      Icon: Sparkles,
    }] : []),
    { label: t('store.paidMessagesTitle'), value: t('store.usageRemaining', { amount: number.format(data?.paid_messages ?? data?.messages ?? 0) }), note: t('store.usageMessagesDetail'), color: colors.blue, Icon: MessageCircle },
    { label: t('store.voiceMinutes'), value: t('store.usageRemaining', { amount: number.format(data?.voice_minutes ?? 0) }), note: t('store.usageVoiceDetail'), color: colors.green, Icon: Mic },
  ];

  return (
    <StackHeaderScrollView style={g.screen} contentContainerStyle={g.scrollContent}>
      <StackScreenHeader title={t('store.usageTitle')} left={{
        sfSymbol: 'xmark',
        icon: <X size={22} color={colors.blue} />,
        accessibilityLabel: t('common.close'),
        identifier: 'usage-close',
        onPress: () => { if (router.canGoBack()) router.back(); else router.replace('/settings'); },
      }} />
      {data ? items.map(({ label, value, note, color, Icon }) => (
        <AppCard key={label} style={s.card}>
          <View style={s.row}>
            <View style={[s.icon, { backgroundColor: color + '20' }]}>
              <Icon size={19} color={color} />
            </View>
            <Text style={[s.label, { color: colors.text }]}>{label}</Text>
            {value ? <Text style={[s.value, { color }]}>{value}</Text> : null}
          </View>
          <Text style={[s.note, { color: colors.muted }]}>{note}</Text>
        </AppCard>
      )) : isPending ? <ActivityIndicator color={colors.blue} /> : (
        <AppButton label={t('common.retry')} tone="secondary" onPress={() => void refetch()} full />
      )}
      <AppButton label={t('store.topUp')} onPress={() => router.push('/store')} full />
    </StackHeaderScrollView>
  );
}

const s = StyleSheet.create({
  card: { gap: 10 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 9 },
  icon: { width: 34, height: 34, borderRadius: 11, alignItems: 'center', justifyContent: 'center' },
  label: { fontSize: 15, fontWeight: '700', flex: 1 },
  value: { fontSize: 16, fontWeight: '700' },
  note: { fontSize: 13, lineHeight: 18 },
});
