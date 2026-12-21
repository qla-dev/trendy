import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useRouter } from 'expo-router';
import { Crown, Check } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { useTheme } from '@/theme/ThemeProvider';
import { PurchaseScreen } from '@/components/common/PurchaseScreen';
import { useLanguage } from '@/context/LanguageContext';
import { AppCard } from '@/components/common/AppCard';
import { localeFor } from '@/lib/dateLabel';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { activeSubscriptionTier, useStorePrices, usePurchaseState, useInvalidatePurchaseState, priceLabel } from '@/hooks/usePurchases';
import { buySubscription, SUBSCRIPTION_PRODUCTS, PurchaseCancelledError } from '@/lib/purchases';

type Tier = 'basic' | 'pro';
type Period = 'monthly' | 'annual';

const TIERS: { key: Tier; name: string; color: string }[] = [
  { key: 'basic', name: 'Basic', color: '#007AFF' },
  { key: 'pro', name: 'Pro', color: '#FF9500' },
];

export default function SubscriptionScreen() {
  const { colors } = useTheme();
  const { t, language } = useLanguage();
  const locale = localeFor(language);
  const router = useRouter();
  const prices = useStorePrices();
  const { data: state } = usePurchaseState();
  const invalidate = useInvalidatePurchaseState();

  const [tier, setTier] = useState<Tier>('pro');
  const [period, setPeriod] = useState<Period>('monthly');
  const [buying, setBuying] = useState(false);
  const [error, setError] = useState('');

  const selectedProduct = SUBSCRIPTION_PRODUCTS.find(p => p.tier === tier && p.period === period)!;
  const monthlyProduct = SUBSCRIPTION_PRODUCTS.find(p => p.tier === tier && p.period === 'monthly')!;
  const billPeriod = period === 'monthly' ? 'store.perMonth' : 'store.perYear';
  const selectedPrice = priceLabel(prices.data, selectedProduct.productId, selectedProduct.listPrice, locale);
  const showListSavings = period === 'annual' && !prices.data?.[selectedProduct.productId] && !prices.data?.[monthlyProduct.productId];
  const periodOptions: { value: Period; label: string }[] = [
    { value: 'monthly', label: t('store.monthly') },
    { value: 'annual', label: t('store.annual') },
  ];
  const features = [
    t('store.monthlyAmount', { amount: t('store.messageCount', { count: selectedProduct.messages }) }),
    t('store.monthlyAmount', { amount: t('store.minuteCount', { count: selectedProduct.minutes }) }),
    ...(tier === 'pro' ? [t('store.priority')] : []),
  ];

  const activeTier = activeSubscriptionTier(state);
  const isCurrentPlan = activeTier === tier;

  const handleBuy = async () => {
    setBuying(true);
    setError('');
    try {
      await buySubscription(selectedProduct.productId);
      await Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      invalidate();
      router.back();
    } catch (e) {
      if (e instanceof PurchaseCancelledError) return;
      setError(t('store.failed'));
    } finally {
      setBuying(false);
    }
  };

  return (
    <PurchaseScreen
      buyLabel={isCurrentPlan ? t('store.subscribed') : t('store.subscribe', { price: t(billPeriod, { price: selectedPrice }) })}
      buying={buying}
      error={error}
      onBuy={() => void handleBuy()}
      disabled={isCurrentPlan}
    >
      <View style={s.hero}>
        <View style={[s.heroIcon, { backgroundColor: colors.orange + '18' }]}>
          <Crown size={28} color={colors.orange} />
        </View>
        <Text style={[s.heroTitle, { color: colors.text }]}>ABC Doctors Pro</Text>
        <Text style={[s.heroDesc, { color: colors.muted }]}>
          {t('store.subscriptionDescription')}
        </Text>
      </View>

      {activeTier && (
        <AppCard>
          <View style={s.currentPlan}>
            <Text style={[s.currentLabel, { color: colors.muted }]}>{t('store.currentPlan')}</Text>
            <Text style={[s.currentValue, { color: colors.text }]}>
              {activeTier === 'pro' ? 'Pro' : 'Basic'}
            </Text>
            {state?.subscription_expires_at && (
              <Text style={[s.currentExpiry, { color: colors.muted }]}>
                {t('store.renews', { date: new Date(state.subscription_expires_at).toLocaleDateString(locale, { dateStyle: 'long' }) })}
              </Text>
            )}
          </View>
        </AppCard>
      )}

      <View style={s.tierRow}>
        {TIERS.map(option => {
          const active = tier === option.key;
          const allowance = SUBSCRIPTION_PRODUCTS.find(p => p.tier === option.key)!;
          return (
            <Pressable
              key={option.key}
              onPress={() => { void Haptics.selectionAsync(); setTier(option.key); }}
              style={[
                s.tierCard,
                { backgroundColor: colors.card, borderColor: active ? option.color : 'transparent' },
              ]}
            >
              <View style={[s.radio, { borderColor: active ? option.color : colors.muted }]}>
                {active && <View style={[s.radioFill, { backgroundColor: option.color }]} />}
              </View>
              <Text style={[s.tierName, { color: colors.text }]}>{option.name}</Text>
              <Text style={[s.tierTagline, { color: colors.muted }]}>{t('store.tierAllowance', {
                messages: t('store.messageCount', { count: allowance.messages }),
                minutes: t('store.minuteCount', { count: allowance.minutes }),
              })}</Text>
            </Pressable>
          );
        })}
      </View>

      <SegmentedControl options={periodOptions} value={period} onChange={setPeriod} />

      <AppCard>
        <View style={s.priceSection}>
          <Text style={[s.priceBig, { color: colors.text }]}>
            {t(billPeriod, { price: selectedPrice })}
          </Text>
        </View>
        {showListSavings && (
          <Text style={[s.monthlyEquiv, { color: colors.green }]}>
            {t('store.saving', {
              price: t('store.perMonth', { price: new Intl.NumberFormat(locale, { style: 'currency', currency: 'USD' }).format(selectedProduct.listPrice / 12) }),
              percent: new Intl.NumberFormat(locale, { style: 'percent' }).format(1 - selectedProduct.listPrice / (12 * monthlyProduct.listPrice)),
            })}
          </Text>
        )}
      </AppCard>

      <AppCard>
        <Text style={[s.featuresTitle, { color: colors.text }]}>
          {t('store.features', { plan: tier === 'pro' ? 'Pro' : 'Basic' })}
        </Text>
        {features.map(feature => (
          <View key={feature} style={s.featureRow}>
            <Check size={16} color={TIERS.find(option => option.key === tier)!.color} />
            <Text style={[s.featureText, { color: colors.text }]}>{feature}</Text>
          </View>
        ))}
      </AppCard>
      <Text style={[s.renewal, { color: colors.muted }]}>{t('legal.renewal')}</Text>
    </PurchaseScreen>
  );
}

const s = StyleSheet.create({
  hero: { alignItems: 'center', gap: 6, paddingVertical: 12 },
  heroIcon: { width: 56, height: 56, borderRadius: 18, alignItems: 'center', justifyContent: 'center', marginBottom: 4 },
  heroTitle: { fontSize: 24, fontWeight: '800', letterSpacing: -0.5 },
  heroDesc: { fontSize: 14, textAlign: 'center', lineHeight: 20, paddingHorizontal: 8 },
  currentPlan: { alignItems: 'center', gap: 2 },
  currentLabel: { fontSize: 12, fontWeight: '600' },
  currentValue: { fontSize: 20, fontWeight: '800' },
  currentExpiry: { fontSize: 12 },
  tierRow: { flexDirection: 'row', gap: 10 },
  tierCard: { flex: 1, padding: 14, borderRadius: 18, borderWidth: 2, alignItems: 'center', gap: 6 },
  radio: { width: 22, height: 22, borderRadius: 11, borderWidth: 2, alignItems: 'center', justifyContent: 'center' },
  radioFill: { width: 12, height: 12, borderRadius: 6 },
  tierName: { fontSize: 18, fontWeight: '800' },
  tierTagline: { fontSize: 11, fontWeight: '600', textAlign: 'center' },
  priceSection: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'center' },
  priceBig: { fontSize: 32, fontWeight: '800', letterSpacing: -0.8 },
  monthlyEquiv: { fontSize: 13, fontWeight: '700', textAlign: 'center', marginTop: 4 },
  featuresTitle: { fontSize: 15, fontWeight: '700', marginBottom: 10 },
  featureRow: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 6 },
  featureText: { fontSize: 14, fontWeight: '500' },
  renewal: { fontSize: 13, textAlign: 'center', lineHeight: 19 },
});
