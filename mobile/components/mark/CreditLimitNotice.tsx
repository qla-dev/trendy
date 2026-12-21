import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useRouter } from 'expo-router';
import { CircleAlert } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import { localeFor } from '@/lib/dateLabel';
import type { PurchaseState } from '@/lib/purchases';

type LimitKind = 'messages' | 'voice' | 'both';

const COPY: Record<LimitKind, { title: string; body: string }> = {
  messages: {
    title: 'store.limitMessagesTitle',
    body: 'store.limitMessagesBody',
  },
  voice: {
    title: 'store.limitVoiceTitle',
    body: 'store.limitVoiceBody',
  },
  both: {
    title: 'store.limitBothTitle',
    body: 'store.limitBothBody',
  },
};

export function CreditLimitNotice({ kind, daily }: { kind: LimitKind; daily?: PurchaseState['daily_messages'] }) {
  const { colors } = useTheme();
  const { t, language } = useLanguage();
  const router = useRouter();
  const copy = COPY[kind];
  const rechargeRoute = kind === 'messages' ? '/store/messages' : kind === 'voice' ? '/store/voice' : '/store';
  const dailyReset = daily?.limit && kind !== 'voice'
    ? new Date(daily.resets_at).toLocaleString(localeFor(language), { weekday: 'short', hour: 'numeric', minute: '2-digit' })
    : null;

  return (
    <View style={[s.root, { backgroundColor: colors.card, borderColor: colors.separator }]}>
      <View style={[s.icon, { backgroundColor: colors.orange + '20' }]}>
        <CircleAlert size={17} color={colors.orange} />
      </View>
      <View style={s.content}>
        <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={[s.title, { color: colors.text }]}>
          {t(copy.title)}
        </Text>
        <Text style={[s.body, { color: colors.muted }]}>{t(copy.body)}</Text>
        {dailyReset ? <Text style={[s.body, { color: colors.muted }]}>{t('store.dailyReset', { time: dailyReset })}</Text> : null}
        <View style={s.actions}>
          <Pressable
            accessibilityRole="button"
            onPress={() => { void Haptics.selectionAsync(); router.push(rechargeRoute); }}
            style={({ pressed }) => [s.button, { backgroundColor: colors.blue, opacity: pressed ? 0.8 : 1 }]}
          >
            <Text style={s.buttonText}>{t('store.topUp')}</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            onPress={() => { void Haptics.selectionAsync(); router.push('/usage'); }}
            style={s.button}
          >
            <Text style={[s.buttonText, { color: colors.blue }]}>{t('store.usageTitle')}</Text>
          </Pressable>
        </View>
      </View>
    </View>
  );
}

const s = StyleSheet.create({
  root: { marginHorizontal: 12, marginBottom: 8, borderRadius: 18, padding: 12, gap: 10, borderWidth: StyleSheet.hairlineWidth, flexDirection: 'row' },
  icon: { width: 32, height: 32, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  content: { flex: 1, gap: 3 },
  title: { fontSize: 14, fontWeight: '700' },
  body: { fontSize: 12, lineHeight: 17 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 4, marginTop: 3 },
  button: { minHeight: 38, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 12, borderRadius: 10 },
  buttonText: { color: '#fff', fontSize: 13, fontWeight: '700' },
});
