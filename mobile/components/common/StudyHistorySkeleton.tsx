import { StyleSheet, View } from 'react-native';
import { useTheme } from '@/theme/ThemeProvider';
import { AppCard } from './AppCard';

export function StudyHistorySkeleton({ shortcut = false }: { shortcut?: boolean }) {
  const { colors } = useTheme();
  const fill = { backgroundColor: colors.input };
  return (
    <AppCard>
      <View style={styles.row} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
        <View style={[styles.icon, shortcut && styles.shortcutIcon, fill]} />
        <View style={styles.text}>
          <View style={[styles.title, fill]} />
          {!shortcut ? <View style={[styles.subtitle, fill]} /> : null}
        </View>
        <View style={[styles.badge, fill]} />
      </View>
    </AppCard>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  icon: { width: 19, height: 19, borderRadius: 5 },
  shortcutIcon: { width: 42, height: 42, borderRadius: 12 },
  text: { flex: 1, gap: 6 },
  title: { width: '68%', maxWidth: 170, height: 13, borderRadius: 5 },
  subtitle: { width: '42%', height: 10, borderRadius: 4 },
  badge: { width: 30, height: 20, borderRadius: 10 },
});
