import { StyleSheet, Text } from 'react-native';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';

export function MarkAIAdvisory({ explainMaterials = false }: { explainMaterials?: boolean }) {
  const { t } = useLanguage();
  const { colors } = useTheme();
  return (
    <Text style={[styles.text, { color: colors.secondaryText }]}>
      {explainMaterials && `${t('ai.materials')}\n\n`}{t('ai.advisory')}
    </Text>
  );
}

const styles = StyleSheet.create({
  text: { fontSize: 13, lineHeight: 19, paddingVertical: 4, textAlign: 'center' },
});
