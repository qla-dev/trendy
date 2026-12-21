import { ActivityIndicator, Pressable, StyleSheet, Text } from 'react-native';
import { GlassPanel } from '@/components/common/GlassPanel';

export function SetupSheetButton({ label, tint, onPress, disabled = false, loading = false }: {
  label: string; tint: string; onPress: () => void; disabled?: boolean; loading?: boolean;
}) {
  const inactive = disabled || loading;
  return (
    <GlassPanel interactive={!inactive} radius={999} tintColor={tint} fallbackColor={tint}>
      <Pressable
        accessibilityRole="button"
        accessibilityState={{ disabled: inactive, busy: loading }}
        disabled={inactive}
        onPress={onPress}
        style={({ pressed }) => [styles.button, { opacity: disabled ? 0.4 : pressed ? 0.7 : 1 }]}
      >
        {loading ? <ActivityIndicator color="#FFF" size="small" /> : null}
        <Text style={styles.label}>{label}</Text>
      </Pressable>
    </GlassPanel>
  );
}

const styles = StyleSheet.create({
  button: { minHeight: 50, paddingHorizontal: 16, flexDirection: 'row', gap: 8, alignItems: 'center', justifyContent: 'center' },
  label: { color: '#FFF', fontSize: 16, fontWeight: '700' },
});
