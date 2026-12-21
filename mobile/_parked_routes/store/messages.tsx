import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useRouter } from 'expo-router';
import { MessageCircle } from 'lucide-react-native';
import * as Haptics from 'expo-haptics';
import { useLanguage } from '@/context/LanguageContext';
import { localeFor } from '@/lib/dateLabel';
import { useTheme } from '@/theme/ThemeProvider';
import { PurchaseScreen } from '@/components/common/PurchaseScreen';
import { useStorePrices, usePurchaseState, useInvalidatePurchaseState, priceLabel } from '@/hooks/usePurchases';
import { buyMessages, MESSAGE_PRODUCTS, PurchaseCancelledError } from '@/lib/purchases';

export default function MessagesScreen() {
  const { colors } = useTheme();
  const { t, language } = useLanguage();
  const locale = localeFor(language);
  const router = useRouter();
  const prices = useStorePrices();
  const { data: state } = usePurchaseState();
  const invalidate = useInvalidatePurchaseState();

  const [selected, setSelected] = useState(MESSAGE_PRODUCTS[0].productId);
  const [buying, setBuying] = useState(false);
  const [error, setError] = useState('');
  const product = MESSAGE_PRODUCTS.find(p => p.productId === selected)!;

  const handleBuy = async () => {
    setBuying(true);
    setError('');
    try {
      await buyMessages(selected);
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
      buyLabel={t('store.buyAmount', { amount: t('store.messageCount', { count: product.messages }), price: priceLabel(prices.data, selected, product.listPrice, locale) })}
      buying={buying}
      error={error}
      onBuy={() => void handleBuy()}
    >
      <View style={s.hero}>
        <View style={[s.heroIcon, { backgroundColor: colors.blue + '18' }]}>
          <MessageCircle size={28} color={colors.blue} />
        </View>
        <Text style={[s.heroTitle, { color: colors.text }]}>{t('store.topUpMessages')}</Text>
        <Text style={[s.heroDesc, { color: colors.muted }]}>
          {t('store.textExplanation')}
        </Text>
        {state != null && (
          <Text style={[s.balance, { color: colors.secondaryText }]}>
            {t('store.balanceAmount', { amount: t('store.messageCount', { count: state.messages }) })}
          </Text>
        )}
      </View>

      {MESSAGE_PRODUCTS.map((p) => {
        const active = selected === p.productId;
        return (
          <Pressable
            key={p.productId}
            onPress={() => { void Haptics.selectionAsync(); setSelected(p.productId); }}
            style={[
              s.card,
              { backgroundColor: colors.card, borderColor: active ? colors.blue : 'transparent' },
            ]}
          >
            <View style={[s.radio, { borderColor: active ? colors.blue : colors.muted }]}>
              {active && <View style={[s.radioFill, { backgroundColor: colors.blue }]} />}
            </View>
            <View style={s.cardBody}>
              <Text style={[s.cardTitle, { color: colors.text }]}>{t('store.messageCount', { count: p.messages })}</Text>
              <Text style={[s.cardTag, { color: colors.muted }]}>{t('store.oneTime')}</Text>
            </View>
            <Text style={[s.cardPrice, { color: colors.text }]}>
              {priceLabel(prices.data, p.productId, p.listPrice, locale)}
            </Text>
          </Pressable>
        );
      })}
    </PurchaseScreen>
  );
}

const s = StyleSheet.create({
  hero: { alignItems: 'center', gap: 6, paddingVertical: 12 },
  heroIcon: { width: 56, height: 56, borderRadius: 18, alignItems: 'center', justifyContent: 'center', marginBottom: 4 },
  heroTitle: { fontSize: 22, fontWeight: '800', letterSpacing: -0.4 },
  heroDesc: { fontSize: 14, textAlign: 'center', lineHeight: 20, paddingHorizontal: 8 },
  balance: { fontSize: 13, fontWeight: '600', marginTop: 4 },
  card: { flexDirection: 'row', alignItems: 'center', gap: 14, padding: 16, borderRadius: 18, borderWidth: 2 },
  radio: { width: 22, height: 22, borderRadius: 11, borderWidth: 2, alignItems: 'center', justifyContent: 'center' },
  radioFill: { width: 12, height: 12, borderRadius: 6 },
  cardBody: { flex: 1, gap: 2 },
  cardTitle: { fontSize: 16, fontWeight: '700' },
  cardTag: { fontSize: 12, fontWeight: '600' },
  cardPrice: { fontSize: 17, fontWeight: '800' },
});
