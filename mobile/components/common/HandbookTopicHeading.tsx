import { StyleSheet, Text, View } from 'react-native';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import type { Topic } from '@/types';
import { Badge } from './Badge';
import { ReadingDifficulty } from './ReadingDifficulty';

export function HandbookTopicHeading({ topic }: { topic: Topic }) {
  const { colors } = useTheme();
  const { t } = useLanguage();

  return (
    <View style={styles.heading}>
      <Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>{topic.title}</Text>
      {topic.subtitle ? <Text style={[styles.subtitle, { color: colors.muted }]}>{topic.subtitle}</Text> : null}
      <View style={styles.metadata}>
        <Badge label={topic.category} tone="indigo" />
        <Badge label={t('handbook.readTime', { minutes: topic.readTimeMinutes })} tone="muted" />
        <ReadingDifficulty rating={topic.highYieldRating} />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  heading: { gap: 14 },
  title: { fontSize: 25, fontWeight: '800', letterSpacing: -0.6, marginTop: 8 },
  subtitle: { fontSize: 14, lineHeight: 20, marginTop: 4, marginBottom: 6 },
  metadata: { flexDirection: 'row', alignItems: 'center', gap: 7, flexWrap: 'wrap', marginTop: 6 },
});
