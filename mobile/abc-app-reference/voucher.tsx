import { useEffect, useRef, useState } from 'react';
import { Keyboard, KeyboardAvoidingView, Platform, StyleSheet, Text, TextInput } from 'react-native';
import { Redirect, useLocalSearchParams, useRouter } from 'expo-router';
import { Gift, X } from 'lucide-react-native';
import { AppButton } from '@/components/common/AppButton';
import { AppCard } from '@/components/common/AppCard';
import { StackHeaderScrollView, StackScreenHeader } from '@/components/navigation/StackScreenHeader';
import { useLanguage } from '@/context/LanguageContext';
import { useInvalidatePurchaseState } from '@/hooks/usePurchases';
import { ApiError, apiRequest } from '@/lib/api';
import { localeFor } from '@/lib/dateLabel';
import { useTheme } from '@/theme/ThemeProvider';
import { createGlobalStyles } from '@/theme/styles';

type Reward = { kind: 'plan'; plan: 'basic' | 'pro'; starts_at: string; ends_at: string }
  | { kind: 'messages' | 'minutes'; amount: number };

export default function VoucherScreen() {
  const { code: linkedCode } = useLocalSearchParams<{ code?: string }>();
  const [code, setCode] = useState(linkedCode ?? '');
  const [reward, setReward] = useState<Reward | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [sending, setSending] = useState(false);
  const requestInFlight = useRef(false);
  const router = useRouter();
  const { t, language } = useLanguage();
  const { colors } = useTheme();
  const refreshBalance = useInvalidatePurchaseState();
  const g = createGlobalStyles(colors);
  const normalized = code.replace(/[\s-]/g, '').toLowerCase();
  const valid = /^[a-f0-9]{24}$/.test(normalized);

  useEffect(() => {
    setCode(linkedCode ?? '');
    setReward(null);
    setError(null);
  }, [linkedCode]);

  const close = () => { if (router.canGoBack()) router.back(); else router.replace('/'); };
  const redeem = async () => {
    if (!valid || requestInFlight.current) return;
    requestInFlight.current = true;
    setSending(true);
    setError(null);
    Keyboard.dismiss();
    try {
      const data = await apiRequest<Reward>('/vouchers/redeem', {
        method: 'POST',
        body: JSON.stringify({ code: normalized }),
      });
      setReward(data);
      void refreshBalance();
    } catch (e) {
      const status = e instanceof ApiError ? e.status : 0;
      setError(t(status === 404 || status === 422 ? 'voucher.invalid' : status === 409 ? 'voucher.used'
        : status === 410 ? 'voucher.expired' : 'voucher.failed'));
    } finally {
      setSending(false);
      requestInFlight.current = false;
    }
  };

  const date = (value: string) => new Date(value).toLocaleDateString(localeFor(language), { dateStyle: 'medium' });
  const result = reward?.kind === 'plan'
    ? t('voucher.planReward', { plan: reward.plan === 'pro' ? 'Pro' : 'Basic', start: date(reward.starts_at), end: date(reward.ends_at) })
    : reward ? t(reward.kind === 'minutes' ? 'voucher.minutesReward' : 'voucher.messagesReward', { count: reward.amount }) : null;

  if (typeof linkedCode !== 'string' || !/^[a-f0-9]{24}$/i.test(linkedCode)) return <Redirect href="/" />;

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={g.screen}>
      <StackHeaderScrollView style={g.screen} contentContainerStyle={g.scrollContent} keyboardShouldPersistTaps="handled">
        <StackScreenHeader title={t('voucher.title')} left={{
          sfSymbol: 'xmark', icon: <X size={22} color={colors.blue} />, accessibilityLabel: t('common.close'),
          identifier: 'voucher-close', onPress: close,
        }} />
        <AppCard style={s.card}>
          <Gift color={colors.blue} size={26} />
          {result ? <>
            <Text accessibilityRole="header" style={[s.title, { color: colors.text }]}>{t('voucher.redeemed')}</Text>
            <Text style={[s.body, { color: colors.muted }]}>{result}</Text>
            <AppButton label={t('common.done')} onPress={close} full />
          </> : <>
            <Text style={[s.body, { color: colors.muted }]}>{t('voucher.description')}</Text>
            <TextInput
              accessibilityLabel={t('voucher.code')}
              placeholder={t('voucher.code')}
              placeholderTextColor={colors.muted}
              value={code}
              onChangeText={value => { setCode(value); setError(null); }}
              autoCapitalize="characters"
              autoCorrect={false}
              editable={!sending}
              maxLength={64}
              onSubmitEditing={() => void redeem()}
              returnKeyType="go"
              style={[s.input, { backgroundColor: colors.input, color: colors.text }]}
            />
            {error ? <Text accessibilityRole="alert" style={{ color: colors.red }}>{error}</Text> : null}
            <AppButton label={t('voucher.redeem')} onPress={() => void redeem()} disabled={!valid} loading={sending} full />
          </>}
        </AppCard>
      </StackHeaderScrollView>
    </KeyboardAvoidingView>
  );
}

const s = StyleSheet.create({
  card: { gap: 13 },
  title: { fontSize: 20, fontWeight: '700' },
  body: { fontSize: 15, lineHeight: 21 },
  input: { borderRadius: 12, paddingHorizontal: 14, paddingVertical: 13, fontSize: 16 },
});
