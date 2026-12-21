import { Alert, Pressable, StyleSheet, Text, View } from 'react-native';
import { useLanguage } from '@/context/LanguageContext';
import { openLegalPage, type LegalPage } from '@/lib/publicSite';
import { useTheme } from '@/theme/ThemeProvider';

const defaultPages: LegalPage[] = ['privacy', 'terms', 'support'];

export function LegalLinks({ pages = defaultPages }: { pages?: LegalPage[] }) {
  const { t, language } = useLanguage();
  const { colors } = useTheme();

  return (
    <View style={styles.row}>
      {pages.map(page => (
        <Pressable key={page} accessibilityRole="link" style={styles.link} onPress={() => {
          void openLegalPage(page, language).catch(() => Alert.alert(t('legal.openFailed')));
        }}>
          <Text style={{ color: colors.blue, fontWeight: '600' }}>{t(`legal.pages.${page}`)}</Text>
        </Pressable>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'center', columnGap: 16 },
  link: { minHeight: 44, justifyContent: 'center' },
});
