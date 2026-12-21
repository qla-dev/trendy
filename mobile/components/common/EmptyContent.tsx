import { StyleSheet, Text, View } from 'react-native';
import type { LucideIcon } from 'lucide-react-native';
import { useTheme } from '@/theme/ThemeProvider';

export function EmptyContent({ icon: Icon, title }: { icon: LucideIcon; title: string }) {
  const { colors } = useTheme();

  return (
    <View pointerEvents="box-none" style={styles.content}>
      <Icon size={40} color={colors.muted} />
      <Text style={[styles.title, { color: colors.text }]}>{title}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  content: { ...StyleSheet.absoluteFill, alignItems: 'center', justifyContent: 'center', gap: 12, paddingHorizontal: 24 },
  title: { fontSize: 16, fontWeight: '600', textAlign: 'center' },
});
