import { Pressable, StyleSheet, Text } from 'react-native';
import * as Haptics from 'expo-haptics';
import { useTheme } from '@/theme/ThemeProvider';

export function MarkComposerPill({ label, onPress }: { label: string; onPress: () => void }) {
  const { colors } = useTheme();

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      onPress={() => { void Haptics.selectionAsync(); onPress(); }}
      style={({ pressed }) => [styles.pill, { backgroundColor: colors.input, opacity: pressed ? 0.6 : 1 }]}
    >
      <Text numberOfLines={1} style={[styles.label, { color: colors.muted }]}>{label}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  pill: { flexShrink: 1, paddingHorizontal: 10, paddingVertical: 5, borderRadius: 999 },
  label: { fontSize: 11.5, fontWeight: '700' },
});
