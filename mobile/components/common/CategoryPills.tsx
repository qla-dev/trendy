import type { ReactNode } from 'react';
import { Pressable, ScrollView, StyleSheet, Text } from 'react-native';
import { ScrollView as GestureScrollView } from 'react-native-gesture-handler';
import * as Haptics from 'expo-haptics';
import { useTheme } from '@/theme/ThemeProvider';
import { GlassPanel } from './GlassPanel';
import { useLiquidGlassActive } from '@/lib/nativeTabBarPreference';

export function CategoryPills<T extends { id: string; name: string }>({
  items, value, allLabel, onChange, renderIcon, inBottomSheet = false,
}: {
  items: readonly T[];
  value?: string;
  allLabel: string;
  onChange: (id?: string) => void;
  renderIcon?: (item: T, color: string) => ReactNode;
  inBottomSheet?: boolean;
}) {
  const { colors, resolvedMode } = useTheme();
  const glass = useLiquidGlassActive();
  const HorizontalScroll = inBottomSheet ? GestureScrollView : ScrollView;

  return (
    <HorizontalScroll horizontal keyboardShouldPersistTaps="handled" showsHorizontalScrollIndicator={false}
      style={styles.scroll} contentContainerStyle={[styles.fields, inBottomSheet && styles.sheetFields]}>
      {[undefined, ...items].map(item => {
        const selected = value === item?.id;
        const tint = selected ? colors.blue : undefined;
        const foreground = selected ? (resolvedMode === 'dark' ? '#151517' : '#FFFFFF') : colors.text;
        return (
          <GlassPanel key={item?.id ?? 'all'} interactive radius={20} tintColor={tint} fallbackColor={tint}
            style={glass ? undefined : { borderWidth: 1, borderColor: selected ? colors.blue : colors.text + '30' }}>
            <Pressable accessibilityRole="button" accessibilityState={{ selected }}
              onPress={() => {
                void Haptics.selectionAsync();
                onChange(selected ? undefined : item?.id);
              }}
              style={({ pressed }) => [styles.field, pressed && styles.pressed]}>
              {item && renderIcon?.(item, foreground)}
              <Text style={[styles.label, { color: foreground }]}>{item?.name ?? allLabel}</Text>
            </Pressable>
          </GlassPanel>
        );
      })}
    </HorizontalScroll>
  );
}

const styles = StyleSheet.create({
  scroll: { flexGrow: 0, flexShrink: 0 },
  fields: { gap: 8, paddingHorizontal: 16, paddingBottom: 12 },
  sheetFields: { paddingBottom: 0 },
  field: { minHeight: 40, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 5, paddingHorizontal: 11 },
  label: { fontSize: 13, fontWeight: '600' },
  pressed: { opacity: 0.7 },
});
