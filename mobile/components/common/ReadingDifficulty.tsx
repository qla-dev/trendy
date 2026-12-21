import { StyleSheet, View } from 'react-native';
import { Heart } from 'lucide-react-native';
import { useLanguage } from '@/context/LanguageContext';
import { useTheme } from '@/theme/ThemeProvider';
import type { Topic } from '@/types';

export function ReadingDifficulty({ rating }: { rating: Topic['highYieldRating'] }) {
  const { t } = useLanguage();
  const { colors } = useTheme();
  const level = Math.ceil(rating / 2);

  return (
    <View accessible accessibilityRole="image" accessibilityLabel={t('handbook.readingDifficulty', { level })} style={styles.row}>
      {[1, 2, 3].map(heart => {
        const filled = heart <= level;
        return (
          <Heart
            key={heart}
            size={15}
            strokeWidth={1.8}
            color={filled ? colors.pink : colors.muted}
            fill={filled ? colors.pink : 'none'}
          />
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 3 },
});
