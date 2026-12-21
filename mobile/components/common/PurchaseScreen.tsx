import type { PropsWithChildren } from 'react';
import { ScrollView, StyleSheet, Text, View } from 'react-native';
import { AppButton } from '@/components/common/AppButton';
import { FooterCta } from '@/components/common/Sheets';
import { purchasesAvailable } from '@/lib/purchases';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import { createGlobalStyles } from '@/theme/styles';
import { LegalLinks } from '@/components/common/LegalLinks';

type Props = PropsWithChildren<{
  buyLabel: string;
  buying: boolean;
  disabled?: boolean;
  error: string;
  onBuy: () => void;
}>;

export function PurchaseScreen({ children, buyLabel, buying, disabled, error, onBuy }: Props) {
  const { colors } = useTheme();
  const { t } = useLanguage();
  const g = createGlobalStyles(colors);
  const available = purchasesAvailable();

  return (
    <View style={g.screen}>
      <ScrollView
        style={g.screen}
        contentInsetAdjustmentBehavior="automatic"
        contentContainerStyle={[g.scrollContent, styles.content]}
        showsVerticalScrollIndicator={false}
      >
        {children}
        <LegalLinks pages={['privacy', 'terms']} />
      </ScrollView>
      <FooterCta>
        {error ? <Text accessibilityRole="alert" style={[styles.notice, { color: colors.red }]}>{error}</Text> : null}
        {!available ? <Text style={[styles.notice, { color: colors.orange }]}>{t('store.unavailable')}</Text> : null}
        <AppButton
          label={buying ? t('store.buying') : buyLabel}
          onPress={onBuy}
          disabled={disabled || !available}
          loading={buying}
          full
          glass
          rounded
        />
      </FooterCta>
    </View>
  );
}

const styles = StyleSheet.create({
  content: { paddingTop: 8 },
  notice: { fontSize: 13, fontWeight: '600', textAlign: 'center' },
});
