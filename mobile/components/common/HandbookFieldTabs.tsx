import { Pressable, ScrollView, StyleSheet, Text } from 'react-native';
import { ScrollView as GestureScrollView } from 'react-native-gesture-handler';
import * as Haptics from 'expo-haptics';
import type { HandbookField } from '@/hooks/useHandbook';
import { useTheme } from '@/theme/ThemeProvider';
import { GlassPanel } from './GlassPanel';
import { HandbookFieldIcon } from './HandbookFieldIcon';

export function HandbookFieldTabs({ fields, value, allLabel, onChange, inBottomSheet = false }: {
  fields: HandbookField[];
  value?: string;
  allLabel: string;
  onChange: (id?: string) => void;
  inBottomSheet?: boolean;
}) {
  const { colors } = useTheme();
  const HorizontalScroll = inBottomSheet ? GestureScrollView : ScrollView;

  return (
    <HorizontalScroll horizontal keyboardShouldPersistTaps="handled" showsHorizontalScrollIndicator={false}
      style={styles.scroll} contentContainerStyle={[styles.fields, inBottomSheet && styles.sheetFields]}>
      {[{ id: undefined, name: allLabel, icon: null }, ...fields].map(item => {
        const selected = value === item.id;
        const tint = selected ? colors.blue : undefined;
        const foreground = selected ? '#FFF' : colors.text;
        return (
          <GlassPanel key={item.id ?? 'all-fields'} interactive radius={18} tintColor={tint} fallbackColor={tint}>
            <Pressable accessibilityRole="button" accessibilityState={{ selected }}
              onPress={() => {
                void Haptics.selectionAsync();
                onChange(selected ? undefined : item.id);
              }}
              style={styles.field}>
              {item.id ? <HandbookFieldIcon icon={item.icon} size={15} color={foreground} /> : null}
              <Text style={[styles.label, { color: foreground }]}>{item.name}</Text>
            </Pressable>
          </GlassPanel>
        );
      })}
    </HorizontalScroll>
  );
}

const styles = StyleSheet.create({
  scroll: { flexGrow: 0 },
  fields: { gap: 8, paddingHorizontal: 16, paddingBottom: 12 },
  sheetFields: { paddingBottom: 0 },
  field: { minHeight: 36, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingHorizontal: 16 },
  label: { fontSize: 13, fontWeight: '600' },
});
